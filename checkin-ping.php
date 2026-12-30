<?php
// checkin-ping.php: keeps the organiser logged in while the check-in page is open.
// checkin.js calls it every 5 minutes. Loading init.php is what counts: it writes down the time of the
// last activity, so the 30-minute rule does not log the organiser out between two groups of people.

require_once __DIR__ . '/includes/init.php';

header('Content-Type: application/json');

if (current_user() === null || session_user_is_valid() === false) {
    http_response_code(401);
    echo json_encode(array('status' => 'not_allowed'));
    exit;
}

echo json_encode(array('status' => 'ok'));
