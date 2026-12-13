<?php
// logout.php: end the user's session (FR-02).

require_once __DIR__ . '/includes/init.php';

$_SESSION = array();   // forget everything stored in the session

// Tell the browser to delete the session cookie (an expiry time in the past deletes it)
$cookieName = session_name();    // the name of PHP's session cookie (PHPSESSID by default)
$oneHourAgo = time() - 3600;     // time() is now in seconds; 3600 seconds is one hour
setcookie($cookieName, '', $oneHourAgo, '/');

session_destroy();   // delete the session data on the server

redirect('login.php?logged_out=1');