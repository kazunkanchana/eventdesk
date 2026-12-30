<?php
// create-admin.php: makes an admin account (FR-27).
// Nobody can sign up as an admin on the website. The person who runs the server makes the first
// admin with this script, from the command line, in the project folder:
//   C:\xampp\php\php.exe scripts\create-admin.php

// Refuse to run from a web browser, like send-reminders.php
$howPhpStarted = php_sapi_name();
if ($howPhpStarted !== 'cli') {
    http_response_code(403);
    echo 'This script runs only from the command line.';
    exit;
}

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/accounts.php';   // password_problem()
date_default_timezone_set('Asia/Colombo');

// ask() shows a question and gives back what was typed
function ask($question)
{
    echo $question;
    $answer = fgets(STDIN);      // reads one line from the keyboard
    return rtrim($answer, "\r\n");   // without the Enter at the end
}

$fullName = trim(ask('Full name: '));
$email = trim(ask('Email address: '));
$password = ask('Password (at least 8 characters, it shows as you type): ');

if ($fullName === '') {
    echo 'Please give a name.' . PHP_EOL;
    exit(1);
}
if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
    echo 'That is not a valid email address.' . PHP_EOL;
    exit(1);
}
$problem = password_problem($password);
if ($problem !== '') {
    echo $problem . PHP_EOL;
    exit(1);
}

$passwordHash = password_hash($password, PASSWORD_DEFAULT);
$now = date('Y-m-d H:i:s');

// The email address counts as confirmed, because the person at the server typed it
$pdo = db();
$statement = $pdo->prepare("INSERT INTO users (full_name, email, password_hash, role, email_verified_at, account_status)
                            VALUES (:full_name, :email, :password_hash, 'admin', :verified_at, 'active')");

try {
    $statement->execute(array(
        'full_name' => $fullName,
        'email' => $email,
        'password_hash' => $passwordHash,
        'verified_at' => $now,
    ));
} catch (PDOException $exception) {
    if ($exception->getCode() === '23000') {
        echo 'An account with this email already exists.' . PHP_EOL;
        exit(1);
    }
    throw $exception;
}

echo 'The admin account has been created. You can now log in at login.php.' . PHP_EOL;
