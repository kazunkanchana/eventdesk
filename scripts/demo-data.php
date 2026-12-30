<?php
// demo-data.php: fills EventDesk with realistic sample data for a demonstration, and removes it again.
// Run it from the command line, in the project folder:
//   C:\xampp\php\php.exe scripts\demo-data.php           adds the sample data
//   C:\xampp\php\php.exe scripts\demo-data.php --remove  removes only the sample data
//
// All dates are worked out from today, so run it on the day of the demonstration.
// Everything belongs to one sample organiser, and every sample address ends in @demo.test, so --remove
// knows what to delete and never touches other events or accounts. No emails are sent by this script.

$howPhpStarted = php_sapi_name();
if ($howPhpStarted !== 'cli') {
    http_response_code(403);
    echo 'This script runs only from the command line.';
    exit;
}

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/accounts.php';     // password_problem()
require_once __DIR__ . '/../includes/attendance.php';   // attendance_percentage(), meets_attendance_rule(), new_verification_code()
date_default_timezone_set('Asia/Colombo');

$pdo = db();
$organiserEmail = 'organiser@demo.test';

// ---------- The functions ----------

// remove_demo_data() deletes the sample data. Rows that point to other rows go first, or the foreign
// keys would refuse the delete. Sessions need no line: ON DELETE CASCADE removes them with their event.
function remove_demo_data($pdo)
{
    $demoUsers = "SELECT user_id FROM users WHERE email LIKE '%@demo.test'";
    $demoEvents = "SELECT event_id FROM events WHERE organiser_id IN ($demoUsers)";
    $demoRegistrations = "SELECT registration_id FROM registrations
                          WHERE event_id IN ($demoEvents) OR user_id IN ($demoUsers)";

    $pdo->beginTransaction();
    $pdo->exec("DELETE FROM certificates WHERE registration_id IN ($demoRegistrations)");
    $pdo->exec("DELETE FROM attendance WHERE registration_id IN ($demoRegistrations)");
    $pdo->exec("DELETE FROM email_log WHERE user_id IN ($demoUsers) OR registration_id IN ($demoRegistrations)");
    $pdo->exec("DELETE FROM email_queue WHERE user_id IN ($demoUsers)");
    $pdo->exec("DELETE FROM activity_log WHERE user_id IN ($demoUsers)");
    // MySQL cannot read a table in a subquery while it deletes from it, so these ids are read first
    $ids = $pdo->query("SELECT event_id FROM events WHERE organiser_id IN ($demoUsers)")->fetchAll(PDO::FETCH_COLUMN);
    $deleteRegistrations = $pdo->prepare('DELETE FROM registrations WHERE event_id = :event_id');
    $deleteEvent = $pdo->prepare('DELETE FROM events WHERE event_id = :event_id');
    foreach ($ids as $id) {
        $deleteRegistrations->execute(array('event_id' => $id));
        $deleteEvent->execute(array('event_id' => $id));
    }
    $pdo->exec("DELETE FROM registrations WHERE user_id IN ($demoUsers)");
    $pdo->exec("DELETE FROM login_attempts WHERE email LIKE '%@demo.test'");
    $pdo->exec("DELETE FROM users WHERE email LIKE '%@demo.test'");
    $pdo->commit();
}

// day_time() gives a date for the database: day_time(-2, '09:00') is 9 in the morning, two days ago
function day_time($days, $clock)
{
    $day = date('Y-m-d', strtotime($days . ' days'));
    return $day . ' ' . $clock . ':00';
}

// add_event() saves one event with its sessions. $sessionDays is a list such as array(-2, -1, 0).
function add_event($pdo, $organiserId, $title, $description, $venue, $capacity, $status, $sessionDays)
{
    $statement = $pdo->prepare('INSERT INTO events (organiser_id, title, description, venue, capacity,
                                                    registration_deadline, min_attendance_pct, status, created_at)
                                VALUES (:organiser_id, :title, :description, :venue, :capacity,
                                        :deadline, 75, :status, :created_at)');
    $statement->execute(array(
        'organiser_id' => $organiserId,
        'title' => $title,
        'description' => $description,
        'venue' => $venue,
        'capacity' => $capacity,
        'deadline' => day_time($sessionDays[0] - 2, '17:00'),   // registration closes two days before
        'status' => $status,
        'created_at' => day_time($sessionDays[0] - 40, '10:00'),
    ));
    $eventId = (int) $pdo->lastInsertId();

    $statement = $pdo->prepare('INSERT INTO sessions (event_id, title, start_time, end_time)
                                VALUES (:event_id, :title, :start_time, :end_time)');
    $number = 1;
    foreach ($sessionDays as $day) {
        $statement->execute(array(
            'event_id' => $eventId,
            'title' => 'Session ' . $number,
            'start_time' => day_time($day, '09:00'),
            'end_time' => day_time($day, '16:00'),
        ));
        $number = $number + 1;
    }
    return $eventId;
}

// register_people() registers a part of the sample people: $howMany of them, starting at $from in the list
function register_people($pdo, $eventId, $people, $from, $howMany, $firstSessionDay)
{
    $statement = $pdo->prepare('INSERT INTO registrations (event_id, user_id, qr_token, registered_at)
                                VALUES (:event_id, :user_id, :qr_token, :registered_at)');
    for ($i = 0; $i < $howMany; $i++) {
        $position = ($from + $i) % count($people);   // % starts again at the beginning of the list
        $daysBefore = 3 + mt_rand(0, 25);
        $clock = sprintf('%02d:%02d', mt_rand(7, 21), mt_rand(0, 59));   // for example 08:05
        $registeredAt = day_time(min($firstSessionDay - $daysBefore, -1), $clock);
        $statement->execute(array(
            'event_id' => $eventId,
            'user_id' => $people[$position],
            'qr_token' => bin2hex(random_bytes(32)),
            'registered_at' => $registeredAt,
        ));
    }
}

// add_attendance() checks in about $percent out of 100 registered people for each session in $days
function add_attendance($pdo, $eventId, $organiserId, $days, $percent)
{
    $statement = $pdo->prepare('SELECT registration_id FROM registrations WHERE event_id = :event_id ORDER BY registration_id');
    $statement->execute(array('event_id' => $eventId));
    $registrationIds = $statement->fetchAll(PDO::FETCH_COLUMN);

    $findSession = $pdo->prepare('SELECT session_id FROM sessions WHERE event_id = :event_id AND start_time = :start_time');
    $insert = $pdo->prepare('INSERT INTO attendance (registration_id, session_id, method, checked_in_at, checked_in_by)
                             VALUES (:registration_id, :session_id, :method, :checked_in_at, :checked_in_by)');

    foreach ($days as $day) {
        $findSession->execute(array('event_id' => $eventId, 'start_time' => day_time($day, '09:00')));
        $sessionId = $findSession->fetchColumn();

        foreach ($registrationIds as $registrationId) {
            if (mt_rand(1, 100) > $percent) {
                continue;   // this person did not come
            }
            $method = 'qr';
            if (mt_rand(1, 10) === 1) {
                $method = 'manual';   // about one in ten forgot the QR code
            }
            $insert->execute(array(
                'registration_id' => $registrationId,
                'session_id' => $sessionId,
                'method' => $method,
                'checked_in_at' => day_time($day, sprintf('08:%02d', mt_rand(30, 59))),
                'checked_in_by' => $organiserId,
            ));
        }
    }
}

// add_certificates() gives a certificate to everyone who meets the attendance rule. It uses the same
// functions as certificates-generate.php, so the sample data follows the real rule.
function add_certificates($pdo, $eventId, $sessionCount, $issuedAt)
{
    $statement = $pdo->prepare('SELECT r.registration_id,
                                       (SELECT COUNT(*) FROM attendance a WHERE a.registration_id = r.registration_id) AS attended
                                FROM registrations r
                                WHERE r.event_id = :event_id');
    $statement->execute(array('event_id' => $eventId));
    $rows = $statement->fetchAll();

    $insert = $pdo->prepare('INSERT INTO certificates (registration_id, verification_code, attendance_pct, issued_at)
                             VALUES (:registration_id, :verification_code, :attendance_pct, :issued_at)');
    foreach ($rows as $row) {
        $percentage = attendance_percentage($row['attended'], $sessionCount);
        if (meets_attendance_rule($percentage, 75) === true) {
            $insert->execute(array(
                'registration_id' => $row['registration_id'],
                'verification_code' => new_verification_code(),
                'attendance_pct' => $percentage,
                'issued_at' => $issuedAt,
            ));
        }
    }
}

// ---------- The script starts here ----------

$option = '';
if (isset($argv[1])) {
    $option = $argv[1];   // the word after the file name on the command line
}

if ($option === '--remove') {
    remove_demo_data($pdo);
    echo 'The sample data has been removed.' . PHP_EOL;
    exit;
}

$statement = $pdo->prepare('SELECT COUNT(*) FROM users WHERE email = :email');
$statement->execute(array('email' => $organiserEmail));
if ((int) $statement->fetchColumn() > 0) {
    echo 'The sample data is already there. Remove it first with --remove.' . PHP_EOL;
    exit(1);
}

echo 'Choose a password for the sample accounts (at least 8 characters, it shows as you type): ';
$password = rtrim(fgets(STDIN), "\r\n");
$problem = password_problem($password);
if ($problem !== '') {
    echo $problem . PHP_EOL;
    exit(1);
}

mt_srand(4301);   // a fixed start for mt_rand(), so the figures are the same every time

$pdo->beginTransaction();

// 1. One organiser and 60 participants, all with the same password and a confirmed address
$passwordHash = password_hash($password, PASSWORD_DEFAULT);
$insertUser = $pdo->prepare("INSERT INTO users (full_name, email, password_hash, role, email_verified_at, account_status, created_at)
                             VALUES (:full_name, :email, :password_hash, :role, :verified_at, 'active', :created_at)");
$insertUser->execute(array(
    'full_name' => 'Anura Senarath', 'email' => $organiserEmail, 'password_hash' => $passwordHash,
    'role' => 'organiser', 'verified_at' => day_time(-90, '10:00'), 'created_at' => day_time(-90, '09:55'),
));
$organiserId = (int) $pdo->lastInsertId();

$firstNames = array('Dilani', 'Ruwan', 'Kumari', 'Asanka', 'Nadeesha', 'Tharindu', 'Ishara', 'Chamara', 'Malini', 'Suresh',
    'Fathima', 'Arjun', 'Priyanka', 'Lahiru', 'Sanduni', 'Mohamed', 'Kavitha', 'Nuwan', 'Hashini', 'Pradeep');
$lastNames = array('Jayasuriya', 'Bandara', 'Herath', 'Weerasinghe', 'Silva', 'Ekanayake', 'Gunawardena', 'Dissanayake',
    'Rathnayake', 'Kumar', 'Rizwan', 'Selvam', 'Fonseka', 'Wickramasinghe', 'Perera', 'Ismail', 'Nadarajah', 'Abeykoon',
    'Liyanage', 'Karunaratne');

$people = array();
for ($i = 0; $i < 60; $i++) {
    $round = intdiv($i, 20);   // 0, 1 or 2: each round pairs the names in a different way
    $firstName = $firstNames[$i % 20];
    $lastName = $lastNames[($i + $round * 7) % 20];
    $insertUser->execute(array(
        'full_name' => $firstName . ' ' . $lastName,
        'email' => 'participant' . ($i + 1) . '@demo.test',
        'password_hash' => $passwordHash,
        'role' => 'participant',
        'verified_at' => day_time(-80 + $i, '11:00'),
        'created_at' => day_time(-80 + $i, '10:50'),
    ));
    $people[] = (int) $pdo->lastInsertId();
}

// 2. The events that are used live in the demonstration.
//    Coming events start 14 days from now or later, so Task Scheduler sends no reminders for them.

// Check-in: the third session is today. People have already been checked in, but participant1 has not.
$event = add_event($pdo, $organiserId, 'Good Agricultural Practices Training',
    'Three days on soil, water, pest control and record keeping for extension officers and lead farmers.',
    'Peradeniya Training Centre', 40, 'published', array(-2, -1, 0));
register_people($pdo, $event, $people, 0, 34, -2);
add_attendance($pdo, $event, $organiserId, array(-2, -1), 88);
add_attendance($pdo, $event, $organiserId, array(0), 45);
$statement = $pdo->prepare('DELETE a FROM attendance a
                            JOIN registrations r ON r.registration_id = a.registration_id
                            JOIN sessions s ON s.session_id = a.session_id
                            WHERE r.user_id = :user_id AND r.event_id = :event_id AND s.start_time = :start_time');
$statement->execute(array('user_id' => $people[0], 'event_id' => $event, 'start_time' => day_time(0, '09:00')));

// Complete and issue certificates: the event ended yesterday, with 4 people so only a few emails go out
$event = add_event($pdo, $organiserId, 'Seed Saving Workshop', 'Choosing, drying and storing seed from your own harvest.',
    'Matale Agrarian Centre', 15, 'published', array(-3, -1));
register_people($pdo, $event, $people, 10, 4, -3);
add_attendance($pdo, $event, $organiserId, array(-3), 100);
$statement = $pdo->prepare('SELECT MIN(registration_id) FROM registrations WHERE event_id = :event_id');
$statement->execute(array('event_id' => $event));
$absentId = (int) $statement->fetchColumn();
add_attendance($pdo, $event, $organiserId, array(-1), 100);
$statement = $pdo->prepare('DELETE FROM attendance WHERE registration_id = :registration_id ORDER BY attendance_id DESC LIMIT 1');
$statement->execute(array('registration_id' => $absentId));   // 1 of 2 sessions is 50%, so no certificate

// Cancel: only 2 people are registered, so only 2 emails go out
$event = add_event($pdo, $organiserId, 'Greenhouse Management', 'Temperature, watering and disease control in small greenhouses.',
    'Nuwara Eliya Field Office', 20, 'published', array(16));
register_people($pdo, $event, $people, 20, 2, 16);

// The last place: 12 places and 11 registered. participant60 is not one of them.
$event = add_event($pdo, $organiserId, 'Drip Irrigation Basics', 'Planning and installing a low-cost drip system for vegetable plots.',
    'Matale Agrarian Centre', 12, 'published', array(21, 22));
register_people($pdo, $event, $people, 30, 11, 21);

// Approve: waits for the admin
add_event($pdo, $organiserId, 'Safe Use of Pesticides', 'Reading labels, protective clothing and safe storage.',
    'Kandy Town Hall', 40, 'pending', array(18));

// Delete: a draft with two sessions, to show ON DELETE CASCADE
add_event($pdo, $organiserId, 'Rainwater Harvesting', 'Tanks, gutters and filters for a farm house.',
    'Kurunegala District Office', 25, 'draft', array(30, 31));

// 3. More coming and past events, so that search, sorting and the lists have something to work on
$event = add_event($pdo, $organiserId, 'Compost Making for Home Gardens', 'A practical morning on making compost from kitchen and garden waste.',
    'Kundasale Farm School', 25, 'published', array(14));
register_people($pdo, $event, $people, 5, 18, 14);
$event = add_event($pdo, $organiserId, 'Farm Record Keeping', 'Simple records for costs, harvests and sales.',
    'Gampaha Training Hall', 30, 'published', array(25));
register_people($pdo, $event, $people, 40, 9, 25);

$pastEvents = array(
    array('Soil Testing for Beginners', 'Peradeniya Training Centre', 30, array(-20, -19, -18), 27),
    array('Mushroom Cultivation', 'Kundasale Farm School', 25, array(-34), 22),
    array('Organic Fertiliser Workshop', 'Gampaha Training Hall', 40, array(-41, -40), 31),
    array('Post-Harvest Handling of Vegetables', 'Dambulla Economic Centre', 50, array(-55, -54, -53, -52), 38),
    array('Beekeeping Introduction', 'Kandy Town Hall', 20, array(-62), 16),
);
$from = 0;
foreach ($pastEvents as $past) {
    $days = $past[3];
    $lastDay = $days[count($days) - 1];
    $event = add_event($pdo, $organiserId, $past[0], 'A training event for farmers and extension officers.',
        $past[1], $past[2], 'completed', $days);
    register_people($pdo, $event, $people, $from, $past[4], $days[0]);
    add_attendance($pdo, $event, $organiserId, $days, 86);
    add_certificates($pdo, $event, count($days), day_time($lastDay + 1, '10:00'));
    $from = $from + 13;
}

$pdo->commit();

echo 'The sample data is ready: 1 organiser, 60 participants and 13 events.' . PHP_EOL;
echo '  Organiser:    ' . $organiserEmail . PHP_EOL;
echo '  Participants: participant1@demo.test to participant60@demo.test' . PHP_EOL;
echo 'Remove it afterwards with:  C:\xampp\php\php.exe scripts\demo-data.php --remove' . PHP_EOL;
