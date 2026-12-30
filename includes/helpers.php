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

// event_status_badge() gives back the Bootstrap colour class for an event's status.
function event_status_badge($status)
{
    if ($status === 'pending') {
        return 'bg-warning text-dark';
    }
    if ($status === 'published') {
        return 'bg-success';
    }
    if ($status === 'completed') {
        return 'bg-dark';
    }
    if ($status === 'cancelled') {
        return 'bg-danger';
    }
    return 'bg-secondary';   // draft
}

// account_status_badge() does the same for the status of an account.
function account_status_badge($status)
{
    if ($status === 'active') {
        return 'bg-success';
    }
    if ($status === 'pending') {
        return 'bg-warning text-dark';
    }
    return 'bg-secondary';   // rejected or suspended
}

// email_type_label() turns the email_type saved in email_log, such as event_cancelled, into Event cancelled.
function email_type_label($emailType)
{
    $label = str_replace('_', ' ', $emailType);
    return ucfirst($label);
}

// menu_link() prints one link of the menu bar, and marks it when it is the page that is open now.
// aria-current tells the same thing to people who use a screen reader.
// An address with an id, such as event-form.php?id=3, is one event and not the menu page "New event".
function menu_link($fileName, $text)
{
    $currentFile = basename($_SERVER['SCRIPT_NAME']);   // for example index.php
    $extra = '';
    if ($currentFile === $fileName && isset($_GET['id']) === false) {
        $extra = ' active" aria-current="page';
    }
    echo '<li class="nav-item"><a class="nav-link' . $extra . '" href="' . e($fileName) . '">' . e($text) . '</a></li>';
}

// csrf_token() gives back this visitor's secret code, and makes one the first time it is needed.
// CSRF means another website makes your browser send a form to EventDesk while you are logged in.
// That site cannot read our pages, so it does not know the code and its form is refused.
function csrf_token()
{
    if (isset($_SESSION['csrf_token']) === false) {
        $randomBytes = random_bytes(32);
        $_SESSION['csrf_token'] = bin2hex($randomBytes);
    }
    return $_SESSION['csrf_token'];
}

// csrf_field() gives back the hidden field that every POST form needs.
function csrf_field()
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

// require_csrf_token() stops the script when the code is missing or wrong. init.php calls it.
function require_csrf_token()
{
    $sentToken = post_value('csrf_token');

    // hash_equals() compares two texts and always takes the same time, so the code cannot be
    // guessed by measuring how quickly the answer comes back
    if (hash_equals(csrf_token(), $sentToken) === false) {
        http_response_code(403);
        $pageTitle = 'Please try again';
        require __DIR__ . '/header.php';
        echo '<div class="alert alert-warning">This form has expired. Please go back, reload the page and try again.</div>';
        require __DIR__ . '/footer.php';
        exit;
    }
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
