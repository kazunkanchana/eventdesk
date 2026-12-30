<?php
// attendance.php: the attendance rule for certificates (FR-17, FR-18, NFR-10).
// Like registration.php, it uses no database, so PHPUnit can test it on its own (tests/AttendanceTest.php).

// attendance_percentage() gives back the share of an event's sessions that a participant attended,
// as a number from 0 to 100 with two decimal places (for example 66.67). This is the same form as
// the attendance_pct column in the certificates table, which is DECIMAL(5,2).
function attendance_percentage($attended, $sessionCount)
{
    // PDO gives COUNT(*) back as text, so (int) turns both values into whole numbers first
    $attended = (int) $attended;
    $sessionCount = (int) $sessionCount;

    // An event with no sessions has nothing to measure, and dividing by zero is an error in PHP 8
    if ($sessionCount <= 0) {
        return 0.0;
    }

    $percentage = $attended / $sessionCount * 100;
    $percentage = round($percentage, 2);   // round() always gives back a float, for example 75.0
    return $percentage;
}

// meets_attendance_rule() says whether a participant earns a certificate.
// It is true when their percentage is at least the event's minimum (min_attendance_pct, for example 75).
// "At least" means >=, so exactly 75% with a 75% minimum passes (tested as a boundary value).
function meets_attendance_rule($percentage, $minimum)
{
    $minimum = (int) $minimum;   // min_attendance_pct also comes from the database as text

    if ($percentage >= $minimum) {
        return true;
    }
    return false;
}

// new_verification_code() makes a random 12-character code, such as K7Q2M9XH4TPA, for one certificate.
// Anyone can type it on verify.php to check the certificate is real (FR-20).
// The characters leave out 0, O, 1 and I, because people mix them up when they type a code.
function new_verification_code()
{
    $characters = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';   // 24 letters and 8 digits, 32 in all
    $lastPosition = strlen($characters) - 1;            // positions are counted from 0, so 31

    $code = '';
    for ($i = 0; $i < 12; $i = $i + 1) {
        // random_int() is cryptographically secure, like random_bytes() for the QR token,
        // so nobody can predict the next code and make a fake certificate that verifies
        $position = random_int(0, $lastPosition);
        $code = $code . $characters[$position];   // [ ] reads one character of a string
    }

    return $code;
}


// check_in_problem() gives back the reason nobody can be checked in to a session now, or '' if they can.
// Check-in is open only on the day of the session. The three values are text such as 2026-12-31 09:00:00.
function check_in_problem($startTime, $endTime, $now)
{
    // The first 10 characters are the date (2026-12-31). Dates written like this can be compared
    // as text, because the largest unit comes first.
    $firstDay = substr($startTime, 0, 10);
    $lastDay = substr($endTime, 0, 10);      // different only when a session runs past midnight
    $today = substr($now, 0, 10);

    if ($today < $firstDay) {
        $timestamp = strtotime($startTime);
        return 'Check-in for this session opens on ' . date('j M Y', $timestamp) . '.';
    }
    if ($today > $lastDay) {
        $timestamp = strtotime($endTime);
        return 'Check-in for this session closed on ' . date('j M Y', $timestamp) . '.';
    }
    return '';
}

// is_code_format() says whether a text looks like one of our certificate codes: 12 of the characters
// that new_verification_code() uses. It does not say that the certificate exists.
function is_code_format($code)
{
    // ^ is the start, $ is the end, {12} means exactly twelve, D stops a line break at the end
    if (preg_match('/^[A-HJ-NP-Z2-9]{12}$/D', $code) === 1) {
        return true;
    }
    return false;
}
