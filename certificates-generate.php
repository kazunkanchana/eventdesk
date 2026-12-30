<?php
// certificates-generate.php: create the certificates for a completed event (FR-18).
// POST only, owner only, and only for an event marked as completed.
// Every registered participant whose attendance meets the event's minimum gets one certificate
// with its own verification code. Pressing the button again is safe: anyone who already has a
// certificate is skipped, so nobody gets two.

require_once __DIR__ . '/includes/init.php';
require_once __DIR__ . '/includes/attendance.php';   // attendance_percentage(), meets_attendance_rule(), new_verification_code()
require_once __DIR__ . '/includes/activity.php';     // queue_email(), log_activity()
require_role('organiser');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('organiser-events.php');
}

$currentUser = current_user();
$eventId = (int) post_value('event_id');
$pdo = db();

// The event, only if it belongs to this organiser and is completed, with its number of sessions
$statement = $pdo->prepare("SELECT e.event_id, e.title, e.min_attendance_pct,
                                   (SELECT COUNT(*) FROM sessions s WHERE s.event_id = e.event_id) AS session_count
                            FROM events e
                            WHERE e.event_id = :event_id
                              AND e.organiser_id = :organiser_id
                              AND e.status = 'completed'");
$statement->execute(array('event_id' => $eventId, 'organiser_id' => $currentUser['id']));
$event = $statement->fetch();

if ($event === false) {
    redirect('report.php?event_id=' . $eventId . '&not_generated=1');
}

// Everyone still registered (cancelled registrations never get a certificate), with how many
// sessions they attended and whether they already have a certificate
$statement = $pdo->prepare("SELECT r.registration_id, r.user_id,
                                   (SELECT COUNT(*) FROM attendance a
                                     WHERE a.registration_id = r.registration_id) AS attended,
                                   (SELECT COUNT(*) FROM certificates c
                                     WHERE c.registration_id = r.registration_id) AS has_certificate
                            FROM registrations r
                            WHERE r.event_id = :event_id AND r.status = 'registered'");
$statement->execute(array('event_id' => $eventId));
$registrations = $statement->fetchAll();

// Prepared once, run once for each person who qualifies
$insert = $pdo->prepare('INSERT INTO certificates (registration_id, verification_code, attendance_pct)
                         VALUES (:registration_id, :verification_code, :attendance_pct)');

$issued = 0;         // how many new certificates this press of the button made
$notQualified = 0;   // how many people attended too few sessions

// All the certificates of one press are saved together. Without the transaction, an error halfway
// would leave some people with a certificate and an email, and others with nothing.
$pdo->beginTransaction();

foreach ($registrations as $row) {
    // Already has one from an earlier press: skip to the next person.
    // (The UNIQUE rule on certificates.registration_id would refuse a second one anyway.)
    if ($row['has_certificate'] > 0) {
        continue;
    }

    // The attendance rule from includes/attendance.php, tested in tests/AttendanceTest.php
    $percentage = attendance_percentage($row['attended'], $event['session_count']);
    $qualifies = meets_attendance_rule($percentage, $event['min_attendance_pct']);

    if ($qualifies === false) {
        $notQualified = $notQualified + 1;
        continue;   // below the minimum: no certificate
    }

    // A random 12-character code. With 32 possible characters in each place there are about
    // 1.2 billion billion codes, so two the same is practically impossible, and the UNIQUE rule on
    // verification_code would refuse it if it ever happened.
    $code = new_verification_code();

    $insert->execute(array(
        'registration_id' => $row['registration_id'],
        'verification_code' => $code,
        'attendance_pct' => $percentage,   // saved as it was on the day, as the design report says
    ));
    $issued = $issued + 1;

    // Tell the participant. The email waits in the queue, so this page stays fast.
    $lines = array(
        'Your certificate for "' . $event['title'] . '" is ready.',
        'You can download it as a PDF from My registrations. Its verification code is ' . $code . '.',
    );
    queue_email($pdo, $row['user_id'], 'certificate_ready', 'Your certificate is ready: ' . $event['title'],
        $lines, 'Open My registrations', 'my-registrations.php');
}

if ($issued > 0) {
    log_activity($pdo, $currentUser['id'], 'Certificates issued', $issued . ' for "' . $event['title'] . '"');
}
$pdo->commit();

// Back to the report, which shows how many were made (Post/Redirect/Get, so a refresh does not repeat it)
redirect('report.php?event_id=' . $eventId . '&issued=' . $issued . '&not_qualified=' . $notQualified);
