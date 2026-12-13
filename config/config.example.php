<?php
// Template for database settings.
// Copy to config.php and fill in the real password.
// config.php is in .gitignore and must never be committed.

return array(
    'db' => array(
        'host'     => 'localhost',
        'port'     => 3306,
        'name'     => 'eventdesk',
        'user'     => 'eventdesk_app',
        'password' => 'CHANGE_ME',
    ),
    'organiser_code_hash' => 'CHANGE_ME (make one with password_hash)',

    'mail' => array(
        'host'       => 'sandbox.smtp.mailtrap.io',
        'port'       => 2525,
        'username'   => 'PASTE_YOUR_MAILTRAP_USERNAME',
        'password'   => 'PASTE_YOUR_MAILTRAP_PASSWORD',
        'from_email' => 'noreply@eventdesk.test',
        'from_name'  => 'EventDesk',
        'site_url'   => 'http://localhost/eventdesk',
    ),
);