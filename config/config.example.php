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
);