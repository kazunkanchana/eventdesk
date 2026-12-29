<?php
// helpers.php: small functions used on many pages.
// Files that contain only PHP leave out the closing tag, so no stray spaces reach the browser.

// e() makes text safe to print inside HTML.
// htmlspecialchars() turns < > " ' & into codes such as &lt; so the browser shows them
// as text instead of running them as HTML or JavaScript.
function e($value)
{
    if ($value === null) {
        $value = '';
    }
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

// current_user() returns the logged-in user (id, name, role) saved in the session at login.
// If nobody is logged in, it returns null.
function current_user()
{
    if (isset($_SESSION['user'])) {
        return $_SESSION['user'];
    }
    return null;
}

// redirect() sends the browser to another page and stops this script.
function redirect($path)
{
    header('Location: ' . $path);   // tells the browser "load this address instead"
    exit;                            // stop here, so nothing below runs
}

// post_value() reads one field from a submitted form.
// It gives back '' if the field was not sent, or if it is not plain text
// (someone could send a list instead of a string by editing the form).
function post_value($name)
{
    if (isset($_POST[$name]) && is_string($_POST[$name])) {
        return $_POST[$name];
    }
    return '';
}

// format_datetime() turns a database date such as 2026-12-05 09:00:00 into 5 Dec 2026, 09:00.
// It gives back a dash when there is no date (for example, an event with no sessions yet),
// and also when the value is not a date that PHP can read.
function format_datetime($value)
{
    if ($value === null || $value === '') {
        return '-';
    }

    // Bug fix: strtotime() gives back false when it cannot read the text as a date.
    // date() then treats false as 0 seconds, which is 1 Jan 1970 (05:30 in Sri Lanka),
    // so a wrong value used to show as a real-looking date. Now it shows a dash instead.
    $timestamp = strtotime($value);
    if ($timestamp === false) {
        return '-';
    }

    return date('j M Y, H:i', $timestamp);
}

// parse_datetime_local() turns the text from a datetime-local box (for example 2026-12-05T09:00)
// into a DateTime. It gives back false if the text is not a real date and time.
function parse_datetime_local($value)
{
    // createFromFormat() reads the text using the pattern we give it.
    // It gives back false if the text does not fit the pattern at all.
    $date = DateTime::createFromFormat('Y-m-d\TH:i', $value);
    if ($date === false) {
        return false;
    }

    // Round-trip check: PHP quietly moves an impossible date such as 30 February to 2 March.
    // Writing the date back as text and comparing it with what was typed catches that.
    $dateAsText = $date->format('Y-m-d\TH:i');
    if ($dateAsText !== $value) {
        return false;
    }

    return $date;
}

// csv_safe_value() makes a piece of text safe to put in a CSV file that someone may open in Excel.
// Excel treats a cell that starts with = + - or @ as a formula, so a participant who signed up with
// the name =HYPERLINK("http://bad.example","Click me") would become a live link in the organiser's
// spreadsheet. This is called CSV injection (or formula injection). Putting a ' in front makes Excel
// show the text as it is, in the same way that e() makes text safe to show in HTML.
function csv_safe_value($value)
{
    if ($value === null) {
        return '';
    }

    $firstCharacter = substr($value, 0, 1);

    // The characters that start a formula, plus tab and carriage return, which Excel also accepts
    $dangerous = array('=', '+', '-', '@', "\t", "\r");

    if (in_array($firstCharacter, $dangerous, true)) {
        return "'" . $value;
    }
    return $value;
}

// show_not_found() shows a "not found" message in the normal layout and stops the script.
function show_not_found($message)
{
    http_response_code(404);
    $pageTitle = 'Not found';
    require __DIR__ . '/header.php';
    echo '<div class="alert alert-warning">' . e($message) . '</div>';
    require __DIR__ . '/footer.php';
    exit;
}
