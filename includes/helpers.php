<?php
// helpers.php: small functions used on many pages.
// Files that contain only PHP leave out the closing tag, so no stray spaces reach the browser.

// e() makes text safe to print inside HTML.
// htmlspecialchars() turns < > " ' & into codes such as &lt; so the browser shows them as text
// instead of running them as HTML or JavaScript.
function e(?string $value): string
{
    return htmlspecialchars($value ?? '', ENT_QUOTES, 'UTF-8');
}

// current_user() returns the logged-in user (id, name, role) saved in the session at login,
// or null if nobody is logged in.
function current_user(): ?array
{
    return $_SESSION['user'] ?? null;
}

// redirect() sends the browser to another page and stops this script.
function redirect(string $path): never
{
    header('Location: ' . $path);   // tells the browser "load this address instead"
    exit;                            // stop here, so nothing below runs
}