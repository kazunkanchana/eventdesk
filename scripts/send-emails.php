<?php
// send-emails.php: sends every email that is still waiting in email_queue (FR-32).
// Usually nothing is left for it to do: the browser sends the emails straight away (see emails-send.php).
// This script is the safety net, for when the browser was closed too early or the mail service was down.
// It is run from the command line, never from a browser:
//   C:\xampp\php\php.exe scripts\send-emails.php
// Windows Task Scheduler runs it every 5 minutes through scripts\run-reminders.bat (see the README).

// Refuse to run from a web browser, like send-reminders.php
$howPhpStarted = php_sapi_name();
if ($howPhpStarted !== 'cli') {
    http_response_code(403);
    echo 'This script runs only from the command line.';
    exit;
}

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/email-sender.php';   // send_next_email(), count_waiting_emails()
date_default_timezone_set('Asia/Colombo');

$pdo = db();
$now = date('Y-m-d H:i:s');
echo '[' . $now . '] ' . count_waiting_emails($pdo) . ' email(s) waiting' . PHP_EOL;

$sentCount = 0;
$failedCount = 0;

while (true) {
    $result = send_next_email($pdo);

    if ($result === 'sent') {
        $sentCount = $sentCount + 1;
    } elseif ($result === 'wait') {
        sleep(1);   // the last email went out a moment ago, so look again in a second
    } elseif ($result === 'busy') {
        echo '  a page is already sending emails' . PHP_EOL;
        break;
    } elseif ($result === 'failed') {
        $failedCount = $failedCount + 1;
        break;      // the mail service may be down, so the next run tries again
    } else {
        break;      // 'none': the list is empty
    }
}

echo '  done: ' . $sentCount . ' sent, ' . $failedCount . ' failed' . PHP_EOL;

if ($failedCount > 0) {
    exit(1);
}
exit(0);
