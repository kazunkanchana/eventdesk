<?php
// registration-cancel.php: cancel the participant's own registration (FR-10).
// It only accepts the POST request sent by the Cancel button on my-registrations.php.
// The row is not deleted. Its status changes to 'cancelled', so the report can still count it,
// and the place is free again because the other pages only count rows with status 'registered'.

require_once __DIR__ . '/includes/init.php';
require_once __DIR__ . '/includes/email-sender.php';   // send_or_queue_email()
require_role('participant');

// Cancelling changes the database, so only a form sent with POST may do it
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('my-registrations.php');
}

$currentUser = current_user();
$registrationId = (int) post_value('registration_id');

// PHP's clock (Sri Lankan time, set in init.php), as in register.php
$now = date('Y-m-d H:i:s');

// One query with every rule, like event-publish.php:
// - user_id: only the participant's own registration. The id comes from the browser, so without this
//   line anyone could change the hidden field and cancel another person's registration.
// - status: it is still registered (not cancelled already)
// - EXISTS: the event is not completed or cancelled, and its registration deadline is still ahead. It may be waiting
//   for approval after a change, and that change can be the reason someone wants to cancel.
// - NOT EXISTS: the person has not been checked in to any session (state diagram, Figure 4)
// If any rule fails, no row matches, so nothing changes and rowCount() is 0.
$pdo = db();
$statement = $pdo->prepare("UPDATE registrations
                            SET status = 'cancelled', cancelled_at = :cancelled_at
                            WHERE registration_id = :registration_id
                              AND user_id = :user_id
                              AND status = 'registered'
                              AND EXISTS (SELECT 1 FROM events
                                          WHERE events.event_id = registrations.event_id
                                            AND events.status NOT IN ('completed', 'cancelled')
                                            AND events.registration_deadline > :now)
                              AND NOT EXISTS (SELECT 1 FROM attendance
                                              WHERE attendance.registration_id = registrations.registration_id)");
$statement->execute(array(
    'cancelled_at' => $now,
    'registration_id' => $registrationId,
    'user_id' => $currentUser['id'],
    'now' => $now,
));

if ($statement->rowCount() === 1) {
    // Confirm it by email, like the registration itself
    $statement = $pdo->prepare('SELECT e.event_id, e.title
                                FROM registrations r
                                JOIN events e ON e.event_id = r.event_id
                                WHERE r.registration_id = :registration_id');
    $statement->execute(array('registration_id' => $registrationId));
    $event = $statement->fetch();

    $lines = array(
        'You have cancelled your registration for "' . $event['title'] . '". Your QR code for this event no longer works.',
        'You can register again before the deadline, if places are left.',
    );
    send_or_queue_email($pdo, $currentUser['id'], 'registration_cancelled', 'Registration cancelled: ' . $event['title'],
        $lines, 'Open the event', 'event.php?id=' . $event['event_id']);

    redirect('my-registrations.php?cancelled=1');
} else {
    redirect('my-registrations.php?not_cancelled=1');
}
