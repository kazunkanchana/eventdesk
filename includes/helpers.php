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
// It gives back a dash when there is no date (for example, an event with no sessions yet).
function format_datetime($value)
{
    if ($value === null || $value === '') {
        return '-';
    }
    return date('j M Y, H:i', strtotime($value));
}