<?php
// checkin-scan.php: the check-in API (FR-14).
// The scanner on checkin.php sends a QR token here, and this page answers in JSON, not HTML.

require_once __DIR__ . '/includes/init.php';

// Tell the browser (or curl) that the answer is JSON, not a web page
header('Content-Type: application/json');

// send_json() sends one JSON answer with an HTTP status code, then stops the script
function send_json($httpCode, $answer)
{
    http_response_code($httpCode);   // for example 200 OK, 401 not logged in
    echo json_encode($answer);
    exit;                             // stop here, so nothing below runs
}

// A check-in changes the database, so only POST requests are accepted
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    send_json(405, array('status' => 'bad_request', 'message' => 'Send the check-in with POST.'));
}

// The scanner needs a JSON answer, so we do not use require_role() here (it would send the login page)
$currentUser = current_user();

if ($currentUser === null) {
    send_json(401, array('status' => 'not_allowed', 'message' => 'Please log in again.'));
}

if ($currentUser['role'] !== 'organiser') {
    send_json(403, array('status' => 'not_allowed', 'message' => 'Only organisers can check people in.'));
}

// Read the two values the scanner sends
$sessionId = (int) post_value('session_id');
$qrToken = post_value('qr_token');

if ($sessionId === 0 || $qrToken === '') {
    send_json(400, array('status' => 'bad_request', 'message' => 'Send a session_id and a qr_token.'));
}

$pdo = db();

// Find the session, but only if its event belongs to this organiser
$statement = $pdo->prepare('SELECT s.session_id, s.event_id
                            FROM sessions s
                            JOIN events e ON e.event_id = s.event_id
                            WHERE s.session_id = :session_id AND e.organiser_id = :organiser_id');
$statement->execute(array('session_id' => $sessionId, 'organiser_id' => $currentUser['id']));
$session = $statement->fetch();

if ($session === false) {
    send_json(404, array('status' => 'not_found', 'message' => 'Session not found.'));
}

// Test answer: only a logged-in organiser sending POST gets this far
$answer = array(
    'status' => 'test',
    'message' => 'The check-in API is working.',
    'session_id' => $session['session_id'],
);

echo json_encode($answer);
