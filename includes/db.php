<?php
// db.php: opens a connection to the EventDesk database.
// The settings come from config/config.php, which is kept out of Git.

function db()
{
    // Load the settings array from config.php.
    // require (not require_once) gives back the array every time db() is called.
    $config = require __DIR__ . '/../config/config.php';
    $settings = $config['db'];

    // The DSN (Data Source Name) tells PDO which database server and database to use
    $dsn = 'mysql:host=' . $settings['host']
         . ';port=' . $settings['port']
         . ';dbname=' . $settings['name']
         . ';charset=utf8mb4';

    // Options for the connection
    $options = array(
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,        // stop with an error (exception) if a query fails
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,   // give rows as arrays with column names as keys
        // Real prepared statements: MySQL receives the SQL first and the values separately. Without this
        // line PDO puts the escaped values into the SQL text itself before sending it.
        PDO::ATTR_EMULATE_PREPARES => false,
    );

    // Connect, then hand the connection back to the page that called db()
    $pdo = new PDO($dsn, $settings['user'], $settings['password'], $options);
    return $pdo;
}