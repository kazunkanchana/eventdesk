<?php
// register.php: saves a participant's registration for one event (FR-08, FR-09).
// It only accepts the POST request sent by the Register button on event.php.

require_once __DIR__ . '/includes/init.php';
require_once __DIR__ . '/includes/registration.php';
require_once __DIR__ . '/includes/mailer.php';
require_role('participant');

// Registering changes the database, so only a form post is accepted
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('index.php');
}

$currentUser = current_user();
$eventId = (int) post_value('event_id');
$pdo = db();

// Two people can press Register for the last place at the same moment. Without a lock, both could read
// "1 place left" and both would get it. So the reading and the saving happen in one transaction, and
// FOR UPDATE locks the event's row: the second person waits here until the first one is finished,
// and then reads the new number.
$pdo->beginTransaction();
$statement = $pdo->prepare('SELECT event_id FROM events WHERE event_id = :event_id FOR UPDATE');
$statement->execute(array('event_id' => $eventId));
$statement->fetch();

// Load the event again from the database. The id came from the browser, so it is not trusted.
$statement = $pdo->prepare("SELECT e.event_id, e.title, e.capacity, e.registration_deadline, e.status,
                                   o.account_status AS organiser_status,
                                   (SELECT COUNT(*) FROM registrations r
                                     WHERE r.event_id = e.event_id AND r.status = 'registered') AS registered_count
                            FROM events e
                            JOIN users o ON o.user_id = e.organiser_id
                            WHERE e.event_id = :event_id");
$statement->execute(array('event_id' => $eventId));
$event = $statement->fetch();

if ($event === false) {
    $pdo->rollBack();   // end the transaction without saving anything
    show_not_found('Event not found.');
}

// Has this participant already registered for this event?
$statement = $pdo->prepare("SELECT COUNT(*) FROM registrations
                            WHERE event_id = :event_id AND user_id = :user_id AND status = 'registered'");
$statement->execute(array('event_id' => $eventId, 'user_id' => $currentUser['id']));
$count = $statement->fetchColumn();   // the single number the query gave back, as text ('0' or '1')
$count = (int) $count;                // turn the text into a whole number

$alreadyRegistered = false;
if ($count > 0) {
    $alreadyRegistered = true;
}

// The four rules from Chapter 6: published, before the deadline, not registered yet, places left
$now = date('Y-m-d H:i:s');   // the current time as text, in Sri Lankan time (set in init.php)
$problem = registration_problem($event, $alreadyRegistered, $now);

// Nobody new can register while the admin has suspended the organiser
if ($problem === '' && $event['organiser_status'] !== 'active') {
    $problem = 'Registration for this event is paused.';
}

if ($problem !== '') {
    $pdo->rollBack();   // end the transaction without saving anything
    $pageTitle = 'Registration not possible';
    require __DIR__ . '/includes/header.php';
    echo '<div class="alert alert-warning">' . e($problem) . '</div>';
    echo '<p><a href="event.php?id=' . e($eventId) . '">Back to the event</a></p>';
    require __DIR__ . '/includes/footer.php';
    exit;
}

// Every registration gets its own random token. Later it becomes the QR code.
$randomBytes = random_bytes(32);    // 32 random bytes from a secure source
$token = bin2hex($randomBytes);     // each byte becomes 2 characters (0-9, a-f), so 64 in total

// Did this participant register for this event before and then cancel (FR-10)?
// The database allows one row per person per event (uq_registrations_event_user), so a second INSERT
// would fail with error 1062. The old row is used again instead.
$statement = $pdo->prepare("SELECT registration_id FROM registrations
                            WHERE event_id = :event_id AND user_id = :user_id AND status = 'cancelled'");
$statement->execute(array('event_id' => $eventId, 'user_id' => $currentUser['id']));
$cancelledRow = $statement->fetch();   // the row, or false if there is none

if ($cancelledRow !== false) {
    // Register again: switch the old row back on with the new token, so the old QR code stays useless
    $registrationId = (int) $cancelledRow['registration_id'];

    $statement = $pdo->prepare("UPDATE registrations
                                SET status = 'registered', qr_token = :qr_token,
                                    registered_at = :registered_at, cancelled_at = NULL
                                WHERE registration_id = :registration_id");
    $statement->execute(array(
        'qr_token' => $token,
        'registered_at' => $now,
        'registration_id' => $registrationId,
    ));
} else {
    // First time: add a new row
    $statement = $pdo->prepare('INSERT INTO registrations (event_id, user_id, qr_token)
                                VALUES (:event_id, :user_id, :qr_token)');
    $statement->execute(array('event_id' => $eventId, 'user_id' => $currentUser['id'], 'qr_token' => $token));

    // The id MySQL gave the new registration row
    $registrationId = $pdo->lastInsertId();
    $registrationId = (int) $registrationId;
}

// Save the registration and unlock the event. The email comes after this, because sending it takes
// a few seconds and other people should not have to wait for that.
$pdo->commit();

// Send the confirmation email with the QR code (FR-11). A failed email does not undo the registration.
$emailSent = send_confirmation_email($pdo, $registrationId);

// Post/Redirect/Get: send the browser to another page, so a refresh does not post the form again
if ($emailSent === true) {
    redirect('my-registrations.php?registered=' . $eventId);
}
redirect('my-registrations.php?registered=' . $eventId . '&email_failed=1');