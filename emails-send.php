<?php
// emails-send.php: sends one waiting email and answers in JSON (FR-32).
// assets/js/emails.js calls it in the background, again and again, until no email is waiting. So the
// page itself opens at once, and nobody has to run a script by hand after cancelling an event.
//   {"result": "sent", "waiting": 2}

require_once __DIR__ . '/includes/init.php';           // this also checks the CSRF token
require_once __DIR__ . '/includes/email-sender.php';   // send_next_email(), count_waiting_emails()

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('index.php');
}

header('Content-Type: application/json');

$currentUser = current_user();
if ($currentUser === null || $currentUser['role'] === 'participant' || session_user_is_valid() === false) {
    http_response_code(403);
    echo json_encode(array('result' => 'not_allowed', 'waiting' => 0));
    exit;
}

// PHP lets only one request at a time use a session. Give it back now, because sending an email can
// take a few seconds, and the same person's next page would have to wait for it.
session_write_close();

$pdo = db();
$result = send_next_email($pdo);
$waiting = count_waiting_emails($pdo);

echo json_encode(array('result' => $result, 'waiting' => $waiting));
