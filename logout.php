<?php
// logout.php: end the user's session (FR-02).

require_once __DIR__ . '/includes/init.php';

$_SESSION = [];   // forget everything stored in the session

// Tell the browser to delete the session cookie (an expiry time in the past deletes it)
setcookie(session_name(), '', time() - 3600, '/');

session_destroy();   // delete the session data on the server

redirect('login.php?logged_out=1');