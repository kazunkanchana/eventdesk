<?php
// init.php: the first file every page loads.

// Errors: hide the details from visitors and write them to PHP's error log instead (see errors.php).
// While developing, add 'show_errors' => true to config/config.php to see them on the page.
require_once __DIR__ . '/errors.php';
$config = require __DIR__ . '/../config/config.php';
$showErrors = false;
if (isset($config['show_errors'])) {
    $showErrors = $config['show_errors'];
}
if ($showErrors === true) {
    ini_set('display_errors', '1');
} else {
    ini_set('display_errors', '0');
    ini_set('log_errors', '1');
    set_exception_handler('show_error_page');   // PHP calls this function for an exception nobody caught
}

// Other websites may not show EventDesk inside a frame. Otherwise a page could cover our buttons with
// its own picture and make people press them without knowing (this is called clickjacking).
header('X-Frame-Options: DENY');

// Keep session files for at least an hour. PHP may delete them after 24 minutes by default, which
// would end the login before our own 30-minute rule below.
ini_set('session.gc_maxlifetime', '3600');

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

// Log out someone who has done nothing for 30 minutes, for example on a shared computer.
// The check-in page asks checkin-ping.php every 5 minutes, so it stays open during an event.
if (current_user() !== null) {
    $lastActivity = time();
    if (isset($_SESSION['last_activity'])) {
        $lastActivity = $_SESSION['last_activity'];
    }

    $secondsIdle = time() - $lastActivity;
    if ($secondsIdle > 30 * 60) {
        unset($_SESSION['user']);
        $_SESSION['timed_out'] = true;   // so the login page can say what happened
    }
    $_SESSION['last_activity'] = time();
}

// Every form post must carry the secret code from this visitor's session (see csrf_field() in helpers.php).
// The check is here, in the file every page loads, so no form handler can forget it.
// The check-in API is left out: it is called by checkin.js and Postman, not by a form, and
// the samesite cookie setting above already stops other sites from using a visitor's login.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && basename($_SERVER['SCRIPT_NAME']) !== 'checkin-scan.php') {
    require_csrf_token();
}
