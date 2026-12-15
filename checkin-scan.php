<?php
// checkin-scan.php: the check-in API (FR-14).
// The scanner on checkin.php sends a QR token here, and this page answers in JSON, not HTML.

require_once __DIR__ . '/includes/init.php';

// Tell the browser (or curl) that the answer is JSON, not a web page
header('Content-Type: application/json');

$answer = array(
    'status' => 'test',
    'message' => 'The check-in API is working.',
);

echo json_encode($answer);