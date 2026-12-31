<?php
// activity.php: writes down who did what (FR-34), and puts emails in the waiting list (FR-32).
// Both only add a row to a table, so they can be part of a transaction.

// log_activity() adds one line to the activity log, which the admin reads on admin-log.php.
function log_activity($pdo, $userId, $action, $details)
{
    $now = date('Y-m-d H:i:s');
    $details = mb_substr($details, 0, 500);   // the column holds 500 characters

    $statement = $pdo->prepare('INSERT INTO activity_log (user_id, action, details, created_at)
                                VALUES (:user_id, :action, :details, :created_at)');
    $statement->execute(array(
        'user_id' => $userId,
        'action' => $action,
        'details' => $details,
        'created_at' => $now,
    ));
}

// queue_email() puts one email in the waiting list. email-sender.php sends it a moment later.
// $lines is a list of plain sentences, as in send_account_email() in mailer.php.
function queue_email($pdo, $userId, $emailType, $subject, $lines, $linkText, $linkPage)
{
    $message = implode("\n", $lines);         // joins the sentences, one on each line
    $subject = mb_substr($subject, 0, 255);   // the column holds 255 characters

    $statement = $pdo->prepare('INSERT INTO email_queue (user_id, email_type, subject, message, link_text, link_page)
                                VALUES (:user_id, :email_type, :subject, :message, :link_text, :link_page)');
    $statement->execute(array(
        'user_id' => $userId,
        'email_type' => $emailType,
        'subject' => $subject,
        'message' => $message,
        'link_text' => $linkText,
        'link_page' => $linkPage,
    ));
}

// queue_email_to_registered() puts the same email in the waiting list for everyone registered for an event.
// It gives back how many people that is. Cancelled registrations are left out.
function queue_email_to_registered($pdo, $eventId, $emailType, $subject, $lines, $linkText, $linkPage)
{
    $statement = $pdo->prepare("SELECT user_id FROM registrations
                                WHERE event_id = :event_id AND status = 'registered'");
    $statement->execute(array('event_id' => $eventId));
    $people = $statement->fetchAll();

    foreach ($people as $person) {
        queue_email($pdo, $person['user_id'], $emailType, $subject, $lines, $linkText, $linkPage);
    }
    return count($people);
}

// queue_email_to_admins() puts the same email in the waiting list for every admin,
// for example when a new organiser or an event is waiting for a decision.
function queue_email_to_admins($pdo, $emailType, $subject, $lines, $linkText, $linkPage)
{
    $statement = $pdo->query("SELECT user_id FROM users WHERE role = 'admin' AND account_status = 'active'");
    $admins = $statement->fetchAll();

    foreach ($admins as $admin) {
        queue_email($pdo, $admin['user_id'], $emailType, $subject, $lines, $linkText, $linkPage);
    }
}

// count_waiting_emails() says how many emails still have to be sent. An email that has failed 3 times
// is not counted: it waits until the admin presses "Send again" on admin-emails.php.
function count_waiting_emails($pdo)
{
    $statement = $pdo->query('SELECT COUNT(*) FROM email_queue WHERE attempts < 3');
    $count = (int) $statement->fetchColumn();
    return $count;
}
