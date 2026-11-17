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