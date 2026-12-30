<?php
// report-csv.php: downloads an event's participant report as a CSV file (FR-22).
// The rows are the same as the Participants table on report.php, worked out with the same functions,
// so the file and the page always agree. A spreadsheet such as Excel can open the file.
//   report-csv.php?event_id=4   downloads the report of event 4

require_once __DIR__ . '/includes/init.php';
require_once __DIR__ . '/includes/attendance.php';   // attendance_percentage() and meets_attendance_rule()
require_one_of_roles(array('organiser', 'admin'));

$currentUser = current_user();
$pdo = db();

$eventId = 0;
if (isset($_GET['event_id'])) {
    $eventId = (int) $_GET['event_id'];
}

// 1. The event. An organiser may download only their own events, the admin every event (as on report.php).
// Someone else's event, or an id that does not exist, gets the normal "not found" page.
$ownerRule = '';
$params = array('event_id' => $eventId);
if ($currentUser['role'] !== 'admin') {
    $ownerRule = ' AND e.organiser_id = :organiser_id';
    $params['organiser_id'] = $currentUser['id'];
}
$statement = $pdo->prepare('SELECT e.event_id, e.title, e.status, e.min_attendance_pct
                            FROM events e
                            WHERE e.event_id = :event_id' . $ownerRule);
$statement->execute($params);
$event = $statement->fetch();

if ($event === false) {
    show_not_found('Event not found.');
}

// 2. How many sessions the event has, for the attendance percentage
$statement = $pdo->prepare('SELECT COUNT(*) AS session_count FROM sessions WHERE event_id = :event_id');
$statement->execute(array('event_id' => $eventId));
$countRow = $statement->fetch();
$sessionCount = (int) $countRow['session_count'];

// 3. The registered participants: the same query as the Participants table on report.php.
// Cancelled registrations are left out, and LEFT JOIN keeps people who have no certificate.
$statement = $pdo->prepare("SELECT u.full_name, u.email, c.verification_code,
                                   (SELECT COUNT(*) FROM attendance a WHERE a.registration_id = r.registration_id) AS attended
                            FROM registrations r
                            JOIN users u ON u.user_id = r.user_id
                            LEFT JOIN certificates c ON c.registration_id = r.registration_id
                            WHERE r.event_id = :event_id AND r.status = 'registered'
                            ORDER BY u.full_name");
$statement->execute(array('event_id' => $eventId));
$participants = $statement->fetchAll();

// 4. Tell the browser that a file is coming, not a web page.
// Content-Type says it is CSV text in UTF-8. Content-Disposition: attachment makes the browser
// save it as a download with this file name. The name uses only the event id, never the title,
// so nothing the organiser typed can end up inside a header.
$fileName = 'eventdesk-report-event-' . $event['event_id'] . '.csv';
header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="' . $fileName . '"');

// 5. php://output is a "file" that writes straight into the answer sent to the browser,
// so fputcsv() can be used on it in the same way as on a file saved on disk
$output = fopen('php://output', 'w');

// Three bytes called a BOM (byte order mark) at the very start tell Excel the file is UTF-8.
// Without them Excel may show names in Sinhala or Tamil as strange characters.
fwrite($output, "\xEF\xBB\xBF");

// fputcsv() writes one row: it puts commas between the values and quotes around any value
// that has a comma, a quote or a line break in it. The last three values are the separator (,),
// the quote character (") and the escape character. '' turns PHP's old backslash escape off,
// which follows the CSV standard (RFC 4180) and avoids a deprecation notice in PHP 8.4.
$headings = array('Name', 'Email', 'Sessions attended', 'Sessions in event', 'Attendance %', 'Certificate', 'Certificate code');
fputcsv($output, $headings, ',', '"', '');

foreach ($participants as $person) {

    // The same attendance rule as report.php and the certificates
    $percentage = attendance_percentage($person['attended'], $sessionCount);
    $percentText = '';
    if ($sessionCount > 0) {
        $percentText = $percentage;   // a plain number such as 66.67, so a spreadsheet can sort it
    }

    // Issued, Not eligible (completed event, below the minimum) or Not issued, as on report.php
    $certificate = 'Not issued';
    $code = '';
    if ($person['verification_code'] !== null) {
        $certificate = 'Issued';
        $code = $person['verification_code'];
    } elseif ($event['status'] === 'completed') {
        $qualifies = meets_attendance_rule($percentage, $event['min_attendance_pct']);
        if ($qualifies === false) {
            $certificate = 'Not eligible';
        }
    }

    // Text that people typed goes through csv_safe_value() (helpers.php), against CSV injection
    $name = csv_safe_value($person['full_name']);
    $email = csv_safe_value($person['email']);

    $row = array($name, $email, $person['attended'], $sessionCount, $percentText, $certificate, $code);
    fputcsv($output, $row, ',', '"', '');
}

fclose($output);
exit;   // nothing else (such as the footer) may be added to the file
