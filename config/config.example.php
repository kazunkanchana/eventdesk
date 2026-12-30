<?php
// Template for database settings.
// Copy to config.php and fill in the real password.
// config.php is in .gitignore and must never be committed.

return array(
    // true shows PHP errors on the page while developing. Use false for the demo and on a real server.
    'show_errors' => false,

    'db' => array(
        'host'     => 'localhost',
        'port'     => 3306,
        'name'     => 'eventdesk',
        'user'     => 'eventdesk_app',
        'password' => 'CHANGE_ME',
    ),

    'mail' => array(
        'host'       => 'sandbox.smtp.mailtrap.io',
        'port'       => 2525,
        'username'   => 'PASTE_YOUR_MAILTRAP_USERNAME',
        'password'   => 'PASTE_YOUR_MAILTRAP_PASSWORD',
        'from_email' => 'noreply@eventdesk.test',
        'from_name'  => 'EventDesk',
        // 'pause_seconds' => 0,   // seconds between two emails: 11 if this line is left out (Mailtrap needs it)
        'site_url'   => 'http://localhost/eventdesk',
    ),
);