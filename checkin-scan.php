<?php
// checkin-scan.php: the check-in API (FR-14, FR-16).
// The scanner and the manual search on checkin.php send a QR token here, and this page answers in JSON, not HTML.

require_once __DIR__ . '/includes/init.php';
require_once __DIR__ . '/includes/attendance.php';   // check_in_problem()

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

// The same check that protects the pages: the account is still active and the password has not changed
if (session_user_is_valid() === false) {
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
$statement = $pdo->prepare('SELECT s.session_id, s.event_id, s.start_time, s.end_time, e.status
                            FROM sessions s
                            JOIN events e ON e.event_id = s.event_id
                            WHERE s.session_id = :session_id AND e.organiser_id = :organiser_id');
$statement->execute(array('session_id' => $sessionId, 'organiser_id' => $currentUser['id']));
$session = $statement->fetch();

if ($session === false) {
    send_json(404, array('status' => 'not_found', 'message' => 'Session not found.'));
}

// Check-in is open while the event is published. It also stays open while a change waits for the admin
// (pending), so correcting a room number on the morning of the event does not close the door.
// After the event is completed, a late check-in would change the attendance behind the certificates.
if ($session['status'] !== 'published' && $session['status'] !== 'pending') {
    send_json(409, array('status' => 'event_closed', 'message' => 'Check-in is closed for this event.'));
}

// Check-in is open only on the day of the session, so nobody can be marked present in advance
$now = date('Y-m-d H:i:s');
$problem = check_in_problem($session['start_time'], $session['end_time'], $now);
if ($problem !== '') {
    send_json(409, array('status' => 'not_today', 'message' => $problem));
}

// Find the registration with this QR token, but only for the event this session belongs to.
// Checking the event stops a QR code for one workshop being used to check in to another.
// The JOIN brings in the participant's name, so the scanner can show who was checked in.
$statement = $pdo->prepare('SELECT r.registration_id, r.status, u.full_name
                            FROM registrations r
                            JOIN users u ON u.user_id = r.user_id
                            WHERE r.qr_token = :qr_token AND r.event_id = :event_id');
$statement->execute(array('qr_token' => $qrToken, 'event_id' => $session['event_id']));
$registration = $statement->fetch();   // one row as an array, or false if nothing matched

// No match: a wrong or made-up token, or a QR code for a different event
if ($registration === false) {
    send_json(404, array('status' => 'not_registered', 'message' => 'This QR code is not registered for this event.'));
}

// The participant registered but then cancelled, so they should not be checked in
if ($registration['status'] === 'cancelled') {
    send_json(409, array('status' => 'cancelled', 'message' => 'This registration was cancelled.'));
}

// How the person was checked in. The camera on checkin.php sends method=qr, and the manual search
// on the same page sends method=manual (FR-16). Requests that send no method, such as the Postman
// tests, count as qr. Only the two values allowed by the ENUM in the attendance table can get through.
$method = 'qr';
if (post_value('method') === 'manual') {
    $method = 'manual';
}

// Record that this registration attended this session.
// attendance_id and checked_in_at are filled in by MySQL (AUTO_INCREMENT and DEFAULT CURRENT_TIMESTAMP).
$statement = $pdo->prepare('INSERT INTO attendance (registration_id, session_id, method, checked_in_by)
                            VALUES (:registration_id, :session_id, :method, :checked_in_by)');

// A second scan of the same person breaks the UNIQUE rule uq_attendance_once (one row per registration
// per session). MySQL then refuses the INSERT with error 1062 and PDO throws an exception, which we catch.
// We let the database decide instead of running a SELECT first: two organisers scanning the same person
// at the same moment could both see "not checked in yet", but only one INSERT can pass the UNIQUE rule.
try {
    $statement->execute(array(
        'registration_id' => $registration['registration_id'],
        'session_id' => $sessionId,
        'method' => $method,
        'checked_in_by' => $currentUser['id'],   // who did it, for the attendance list
    ));
} catch (PDOException $exception) {
    // errorInfo[1] holds MySQL's own error number; 1062 means "duplicate entry"
    if ($exception->errorInfo[1] === 1062) {
        // Find when this person was first checked in for this session
        $statement = $pdo->prepare('SELECT checked_in_at
                                    FROM attendance
                                    WHERE registration_id = :registration_id AND session_id = :session_id');
        $statement->execute(array('registration_id' => $registration['registration_id'], 'session_id' => $sessionId));
        $firstScan = $statement->fetch();   // a row (array), not the time itself

        // strtotime() turns the database text (2026-12-16 19:19:07) into a timestamp; date() shows it as 19:19
        $firstTime = date('H:i', strtotime($firstScan['checked_in_at']));

        // Being scanned twice is normal at the door, so this is a 200 answer, not an error
        send_json(200, array(
            'status' => 'already_checked_in',
            'name' => $registration['full_name'],
            'time' => $firstTime,
            'message' => 'Already checked in at ' . $firstTime . '.',
        ));
    }
    // Any other database problem is a real error, so throw it again and let PHP report it
    throw $exception;
}

// Only reached when the INSERT worked: this is the first scan for this session
send_json(200, array(
    'status' => 'checked_in',                  // what happened
    'name' => $registration['full_name'],      // who (from the Step 4a query)
    'time' => date('H:i'),                     // when, for example 14:30
));