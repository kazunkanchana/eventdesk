<?php
// init.php: the first file every page loads.

// Start (or carry on) the visitor's session, with safer cookie settings.
session_start(array(
    'cookie_httponly' => true,   // JavaScript in the page cannot read the session cookie
    'cookie_samesite' => 'Lax',  // the browser does not send the cookie with form posts from other sites
));

require_once __DIR__ . '/db.php';        // db(): the shared database connection from Chapter 3
require_once __DIR__ . '/helpers.php';   // e(), current_user(), redirect()
require_once __DIR__ . '/auth.php';      // require_login(), require_role()
// Use Sri Lankan time for all date checks (XAMPP's PHP is set to Europe/Berlin by default)
date_default_timezone_set('Asia/Colombo');