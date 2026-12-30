<?php
// send-emails.php: sends the emails that wait in email_queue (FR-32), such as "event cancelled".
// It is run from the command line, never from a browser:
//   C:\xampp\php\php.exe scripts\send-emails.php
// Windows Task Scheduler runs it every 5 minutes through scripts\run-reminders.bat (see the README).
//
// Why not send them straight from the page? One email takes a second or more, so an organiser who
// cancels an event with 100 people would wait for minutes in front of an empty page.

// Refuse to run from a web browser, like send-reminders.php
$howPhpStarted = php_sapi_name();
if ($howPhpStarted !== 'cli') {
    http_response_code(403);
    echo 'This script runs only from the command line.';
    exit;
}

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/mailer.php';   // send_account_email()
date_default_timezone_set('Asia/Colombo');

$pdo = db();
$now = date('Y-m-d H:i:s');

// Only one copy may run at a time, or two copies could send the same email. GET_LOCK() is a lock with
// a name that MySQL keeps until this script ends. It gives back 0 if another copy already has it.
$statement = $pdo->query("SELECT GET_LOCK('eventdesk_send_emails', 0)");
$gotLock = (int) $statement->fetchColumn();
if ($gotLock !== 1) {
    echo '[' . $now . '] another copy is already sending emails' . PHP_EOL;
    exit;
}

// Oldest first, and only emails that have failed fewer than 3 times
$statement = $pdo->query('SELECT * FROM email_queue WHERE attempts < 3 ORDER BY queue_id');
$emails = $statement->fetchAll();
echo '[' . $now . '] ' . count($emails) . ' email(s) waiting' . PHP_EOL;

// Mailtrap's free test inbox refuses emails that arrive too quickly, so wait between them
$pauseSeconds = 10;
$sentCount = 0;
$failedCount = 0;
$number = 0;

foreach ($emails as $email) {
    $number = $number + 1;
    if ($number > 1) {
        sleep($pauseSeconds);
    }

    $lines = explode("\n", $email['message']);
    $sent = send_account_email($pdo, $email['user_id'], $email['email_type'], $email['subject'],
        $lines, $email['link_text'], $email['link_page']);   // this also writes the email_log row

    if ($sent === true) {
        // Sent: take it out of the waiting list. email_log keeps the record.
        $statement = $pdo->prepare('DELETE FROM email_queue WHERE queue_id = :queue_id');
        $statement->execute(array('queue_id' => $email['queue_id']));
        $sentCount = $sentCount + 1;
        echo '  sent:   ' . $email['subject'] . ' (user ' . $email['user_id'] . ')' . PHP_EOL;
    } else {
        // Failed: leave it for the next run, and count the attempt
        $statement = $pdo->prepare('UPDATE email_queue SET attempts = attempts + 1 WHERE queue_id = :queue_id');
        $statement->execute(array('queue_id' => $email['queue_id']));
        $failedCount = $failedCount + 1;
        echo '  FAILED: ' . $email['subject'] . ' (user ' . $email['user_id'] . ')' . PHP_EOL;
    }
}

echo '  done: ' . $sentCount . ' sent, ' . $failedCount . ' failed' . PHP_EOL;

if ($failedCount > 0) {
    exit(1);
}
exit(0);
