<?php
// email-sender.php: sends the emails that wait in email_queue (FR-32), one at a time.
// Two files use it, so the rules are written only once:
//   emails-send.php          called by the browser, straight after an organiser or admin did something
//   scripts/send-emails.php  run by Windows Task Scheduler, for anything that is still waiting

require_once __DIR__ . '/mailer.php';     // send_account_email()
require_once __DIR__ . '/activity.php';   // count_waiting_emails()

// send_or_queue_email() sends one email straight away. If that fails, the email goes into the waiting list,
// so it is tried again later and never lost. The pages of participants and visitors use it, because
// the waiting list is only worked through while an organiser or an admin has a page open.
function send_or_queue_email($pdo, $userId, $emailType, $subject, $lines, $linkText, $linkPage)
{
    $sent = send_account_email($pdo, $userId, $emailType, $subject, $lines, $linkText, $linkPage);
    if ($sent === false) {
        queue_email($pdo, $userId, $emailType, $subject, $lines, $linkText, $linkPage);
    }
}

// send_next_email() sends the email that has waited longest. It gives back one word:
//   'none'    no email is waiting
//   'busy'    another copy is sending at this moment
//   'wait'    the last email went out only a few seconds ago
//   'sent'    one email was sent
//   'failed'  one email could not be sent. It stays in the list, and is tried 3 times at most.
function send_next_email($pdo)
{
    // Mailtrap's free test inbox refuses emails that arrive too quickly, so leave 11 seconds between them
    // (its limit is one email every 10 seconds).
    // A real mail service is faster: set 'pause_seconds' => 0 in the mail part of config.php.
    $config = require __DIR__ . '/../config/config.php';
    $pauseSeconds = 11;
    if (isset($config['mail']['pause_seconds'])) {
        $pauseSeconds = (int) $config['mail']['pause_seconds'];
    }

    // Two pages can be open at the same time, and both could take the same email. GET_LOCK() is a lock
    // with a name, kept by MySQL. It gives back 0 if someone else already has it.
    $statement = $pdo->query("SELECT GET_LOCK('eventdesk_send_emails', 0)");
    $gotLock = (int) $statement->fetchColumn();
    if ($gotLock !== 1) {
        return 'busy';
    }

    $result = send_oldest_waiting_email($pdo, $pauseSeconds);

    $pdo->query("SELECT RELEASE_LOCK('eventdesk_send_emails')")->fetchColumn();
    return $result;
}

// send_oldest_waiting_email() does the work for send_next_email(), while it holds the lock.
function send_oldest_waiting_email($pdo, $pauseSeconds)
{
    // Emails that have not failed yet come first, so one bad address cannot hold up the others
    $statement = $pdo->query('SELECT * FROM email_queue WHERE attempts < 3 ORDER BY attempts, queue_id LIMIT 1');
    $email = $statement->fetch();
    if ($email === false) {
        return 'none';
    }

    // email_log has the time of every email. MySQL wrote those times, so MySQL's own clock is used here too.
    $statement = $pdo->prepare('SELECT COUNT(*) FROM email_log WHERE sent_at > NOW() - INTERVAL :seconds SECOND');
    $statement->bindValue('seconds', $pauseSeconds, PDO::PARAM_INT);
    $statement->execute();
    $sentJustNow = (int) $statement->fetchColumn();
    if ($pauseSeconds > 0 && $sentJustNow > 0) {
        return 'wait';
    }

    $lines = explode("\n", $email['message']);
    $sent = send_account_email($pdo, $email['user_id'], $email['email_type'], $email['subject'],
        $lines, $email['link_text'], $email['link_page']);   // this also writes the email_log row

    if ($sent === true) {
        // Sent: take it out of the waiting list. email_log keeps the record.
        $statement = $pdo->prepare('DELETE FROM email_queue WHERE queue_id = :queue_id');
        $statement->execute(array('queue_id' => $email['queue_id']));
        return 'sent';
    }

    $statement = $pdo->prepare('UPDATE email_queue SET attempts = attempts + 1 WHERE queue_id = :queue_id');
    $statement->execute(array('queue_id' => $email['queue_id']));
    return 'failed';
}
