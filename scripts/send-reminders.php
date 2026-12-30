<?php
// send-reminders.php: emails a reminder to everyone registered for an event whose first session
// starts within the next 24 hours (FR-13). It sends the same details as the confirmation email,
// including the QR code, through send_reminder_email() in includes/mailer.php.
//
// It is run from the command line, never from a browser:
//   C:\xampp\php\php.exe scripts\send-reminders.php
// Windows Task Scheduler runs it every 5 minutes through scripts\run-reminders.bat (see the README).
// email_log remembers who already got a reminder, so running it again sends nothing twice.

// 1. Refuse to run from a web browser. php_sapi_name() says how PHP was started: 'cli' means the
// command line. Without this check, anyone who found the address could make the server send emails.
// (scripts/.htaccess also blocks the folder in Apache, so this is a second lock on the same door.)
$howPhpStarted = php_sapi_name();
if ($howPhpStarted !== 'cli') {
    http_response_code(403);
    echo 'This script runs only from the command line.';
    exit;
}

require_once __DIR__ . '/../includes/db.php';        // db()
require_once __DIR__ . '/../includes/helpers.php';   // e() and format_datetime(), which mailer.php uses
require_once __DIR__ . '/../includes/mailer.php';    // send_reminder_email()
date_default_timezone_set('Asia/Colombo');            // the same time zone as the web pages (init.php)

$pdo = db();

// 2. The time window: from now until 24 hours from now. Both times are worked out in PHP and passed
// to the query, like the deadline checks on the pages, so PHP and MySQL never disagree about the time.
$now = date('Y-m-d H:i:s');
$timestamp = strtotime('+24 hours');
$windowEnd = date('Y-m-d H:i:s', $timestamp);

// 3. The registrations that need a reminder now:
//   - the registration is still active, the event is published (not a draft, not completed, not
//     cancelled) and the admin has not suspended its organiser
//   - the event's first session starts inside the window
//   - no reminder has been sent for this registration yet. NOT EXISTS looks in email_log for a
//     'reminder' row with status 'sent'. A failed email does not count, so the next run tries again.
// The first session of each event comes from a small table made inside the query (a derived table):
// one row per event with MIN(start_time), joined like any other table under the name f.
$statement = $pdo->prepare("SELECT r.registration_id, u.full_name, e.title, f.first_session
                            FROM registrations r
                            JOIN users u ON u.user_id = r.user_id
                            JOIN events e ON e.event_id = r.event_id
                            JOIN users o ON o.user_id = e.organiser_id
                            JOIN (SELECT event_id, MIN(start_time) AS first_session
                                  FROM sessions
                                  GROUP BY event_id) f ON f.event_id = e.event_id
                            WHERE r.status = 'registered'
                              AND e.status = 'published'
                              AND o.account_status = 'active'
                              AND f.first_session > :now
                              AND f.first_session <= :window_end
                              AND NOT EXISTS (SELECT 1 FROM email_log l
                                              WHERE l.registration_id = r.registration_id
                                                AND l.email_type = 'reminder'
                                                AND l.status = 'sent')
                            ORDER BY f.first_session, r.registration_id");
$statement->execute(array('now' => $now, 'window_end' => $windowEnd));
$reminders = $statement->fetchAll();

echo '[' . $now . '] ' . count($reminders) . ' reminder(s) to send for events starting before ' . $windowEnd . PHP_EOL;

// 4. Send them one by one. Mailtrap's free test inbox refuses emails that arrive only a few seconds
// apart (a confirmation email failed that way during testing), so the script waits between emails.
// sleep() pauses the script for that many seconds.
$pauseSeconds = 10;
$sentCount = 0;
$failedCount = 0;
$number = 0;

foreach ($reminders as $row) {
    $number = $number + 1;
    if ($number > 1) {
        sleep($pauseSeconds);
    }

    $sent = send_reminder_email($pdo, $row['registration_id']);   // also writes the email_log row

    if ($sent === true) {
        $sentCount = $sentCount + 1;
        echo '  sent:   registration ' . $row['registration_id'] . ', ' . $row['full_name'] . ', ' . $row['title'] . PHP_EOL;
    } else {
        $failedCount = $failedCount + 1;
        echo '  FAILED: registration ' . $row['registration_id'] . ', ' . $row['full_name'] . ', ' . $row['title'] . ' (will try again next run)' . PHP_EOL;
    }
}

echo '  done: ' . $sentCount . ' sent, ' . $failedCount . ' failed' . PHP_EOL;

// 5. The exit code tells Task Scheduler how the run went: 0 means all fine, 1 means something failed.
// Task Scheduler shows it as "Last Run Result" (0x0 or 0x1).
if ($failedCount > 0) {
    exit(1);
}
exit(0);
