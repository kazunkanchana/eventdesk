<?php
// mailer.php: sends EventDesk emails with PHPMailer (FR-11) and records each one in email_log.
// It uses e() and format_datetime() from helpers.php, so the page must load init.php first.

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;
use Endroid\QrCode\QrCode;
use Endroid\QrCode\Writer\PngWriter;

require_once __DIR__ . '/../vendor/autoload.php';

// send_confirmation_email() emails a participant the details of one registration with its QR code,
// straight after they register (FR-11). register.php calls it.
function send_confirmation_email($pdo, $registrationId)
{
    $sent = send_registration_email($pdo, $registrationId, 'confirmation');
    return $sent;
}

// send_reminder_email() sends the same details again shortly before the event (FR-13).
// scripts/send-reminders.php calls it for each registration whose event starts within 24 hours.
function send_reminder_email($pdo, $registrationId)
{
    $sent = send_registration_email($pdo, $registrationId, 'reminder');
    return $sent;
}

// send_registration_email() does the real work for both emails above, because they carry the same
// details (event, venue, first session and QR code) and differ only in the subject and the first line.
// $emailType is 'confirmation' or 'reminder'; it is also the email_type saved in email_log.
// It gives back true if the email was sent and false if not. Either way the registration stays saved.
function send_registration_email($pdo, $registrationId, $emailType)
{
    // 1. Everything the email needs, in one query: the token, the person and the event
    $statement = $pdo->prepare('SELECT r.qr_token, u.user_id, u.full_name, u.email, e.title, e.venue,
                                       (SELECT MIN(s.start_time) FROM sessions s WHERE s.event_id = e.event_id) AS first_session
                                FROM registrations r
                                JOIN users u ON u.user_id = r.user_id
                                JOIN events e ON e.event_id = r.event_id
                                WHERE r.registration_id = :registration_id');
    $statement->execute(array('registration_id' => $registrationId));
    $row = $statement->fetch();

    if ($row === false) {
        return false;
    }

    // 2. The QR code as PNG picture data, to put inside the email
    $qrCode = new QrCode($row['qr_token']);
    $writer = new PngWriter();
    $result = $writer->write($qrCode);
    $qrPicture = $result->getString();

    // 3. The mail settings from config.php
    $config = require __DIR__ . '/../config/config.php';
    $settings = $config['mail'];

    // 4. The message, once as HTML and once as plain text
    $firstSession = format_datetime($row['first_session']);
    $link = $settings['site_url'] . '/my-registrations.php';

    // The only parts that differ between the two emails
    $subject = 'You are registered: ' . $row['title'];
    $intro = 'You are registered for';
    if ($emailType === 'reminder') {
        $subject = 'Reminder: ' . $row['title'] . ' starts soon';
        $intro = 'This is a reminder that you are registered for';
    }

    $html = '<p>Dear ' . e($row['full_name']) . ',</p>';
    $html = $html . '<p>' . e($intro) . ' <strong>' . e($row['title']) . '</strong>.</p>';
    $html = $html . '<p>Venue: ' . e($row['venue']) . '<br>First session: ' . e($firstSession) . '</p>';
    $html = $html . '<p>Show this QR code at the desk for every session:</p>';
    $html = $html . '<p><img src="cid:qrcode" alt="Your check-in QR code" width="220" height="220"></p>';
    $html = $html . '<p>You can also see it any time on <a href="' . e($link) . '">My registrations</a>.</p>';
    $html = $html . '<p>EventDesk</p>';

    $text = 'Dear ' . $row['full_name'] . ",\n\n";
    $text = $text . $intro . ' ' . $row['title'] . ".\n";
    $text = $text . 'Venue: ' . $row['venue'] . "\n";
    $text = $text . 'First session: ' . $firstSession . "\n\n";
    $text = $text . 'Your QR code is on My registrations: ' . $link . "\n";

    // 5. Try to send it. If anything goes wrong, PHPMailer throws an Exception and we land in catch.
    $status = 'sent';
    try {
        $mail = new PHPMailer(true);
        $mail->isSMTP();
        $mail->Host = $settings['host'];
        $mail->Port = $settings['port'];
        $mail->SMTPAuth = true;
        $mail->Username = $settings['username'];
        $mail->Password = $settings['password'];
        $mail->CharSet = 'UTF-8';

        $mail->setFrom($settings['from_email'], $settings['from_name']);
        $mail->addAddress($row['email'], $row['full_name']);

        $mail->isHTML(true);
        $mail->Subject = $subject;
        $mail->addStringEmbeddedImage($qrPicture, 'qrcode', 'qr-code.png', 'base64', 'image/png');
        $mail->Body = $html;
        $mail->AltBody = $text;

        $mail->send();
    } catch (Exception $exception) {
        $status = 'failed';
    }

    // 6. Record the email in email_log, whether it was sent or not
    $statement = $pdo->prepare('INSERT INTO email_log (user_id, registration_id, email_type, status)
                                VALUES (:user_id, :registration_id, :email_type, :status)');
    $statement->execute(array(
        'user_id' => $row['user_id'],
        'registration_id' => $registrationId,
        'email_type' => $emailType,
        'status' => $status,
    ));

    if ($status === 'sent') {
        return true;
    }
    return false;
}

// send_verification_email() makes a new random code for one account, saves it with the time,
// and emails a link that confirms the address. It gives back true if the email was sent.
function send_verification_email($pdo, $userId)
{
    // 1. A new random code for the link, made the same way as the QR token
    $randomBytes = random_bytes(32);
    $token = bin2hex($randomBytes);

    // 2. Save the code and the time it was sent in this user's row
    $statement = $pdo->prepare('UPDATE users
                                SET verification_token = :token, verification_sent_at = NOW()
                                WHERE user_id = :user_id');
    $statement->execute(array('token' => $token, 'user_id' => $userId));

    // 3. Who to send it to
    $statement = $pdo->prepare('SELECT full_name, email FROM users WHERE user_id = :user_id');
    $statement->execute(array('user_id' => $userId));
    $user = $statement->fetch();

    if ($user === false) {
        return false;
    }

    // 4. The settings, and the link the person will click
    $config = require __DIR__ . '/../config/config.php';
    $settings = $config['mail'];
    $link = $settings['site_url'] . '/verify-email.php?token=' . $token;

    // 5. The message, once as HTML and once as plain text
    $html = '<p>Dear ' . e($user['full_name']) . ',</p>';
    $html = $html . '<p>Please confirm your email address to activate your EventDesk account.</p>';
    $html = $html . '<p><a href="' . e($link) . '">Confirm my email address</a></p>';
    $html = $html . '<p>The link works for 24 hours. If you did not sign up for EventDesk, you can ignore this email.</p>';
    $html = $html . '<p>EventDesk</p>';

    $text = 'Dear ' . $user['full_name'] . ",\n\n";
    $text = $text . "Please confirm your email address to activate your EventDesk account:\n";
    $text = $text . $link . "\n\n";
    $text = $text . "The link works for 24 hours. If you did not sign up for EventDesk, you can ignore this email.\n";

    // 6. Try to send it, with the same settings as the confirmation email
    $status = 'sent';
    try {
        $mail = new PHPMailer(true);
        $mail->isSMTP();
        $mail->Host = $settings['host'];
        $mail->Port = $settings['port'];
        $mail->SMTPAuth = true;
        $mail->Username = $settings['username'];
        $mail->Password = $settings['password'];
        $mail->CharSet = 'UTF-8';

        $mail->setFrom($settings['from_email'], $settings['from_name']);
        $mail->addAddress($user['email'], $user['full_name']);

        $mail->isHTML(true);
        $mail->Subject = 'Confirm your email address for EventDesk';
        $mail->Body = $html;
        $mail->AltBody = $text;

        $mail->send();
    } catch (Exception $exception) {
        $status = 'failed';
    }

    // 7. Record the email in email_log. A verification email is not about a registration, so that column is NULL.
    $statement = $pdo->prepare("INSERT INTO email_log (user_id, registration_id, email_type, status)
                                VALUES (:user_id, NULL, 'verification', :status)");
    $statement->execute(array('user_id' => $userId, 'status' => $status));

    if ($status === 'sent') {
        return true;
    }
    return false;
}

// send_account_email() sends a short email about an account or an event, with one link.
// The password reset, organiser approval and event approval emails below all use it.
// $lines is a list of plain sentences. It gives back true if the email was sent.
function send_account_email($pdo, $userId, $emailType, $subject, $lines, $linkText, $linkPage)
{
    // 1. Who to send it to
    $statement = $pdo->prepare('SELECT full_name, email FROM users WHERE user_id = :user_id');
    $statement->execute(array('user_id' => $userId));
    $user = $statement->fetch();

    if ($user === false) {
        return false;
    }

    // 2. The settings, and the full address of the link
    $config = require __DIR__ . '/../config/config.php';
    $settings = $config['mail'];
    $link = $settings['site_url'] . '/' . $linkPage;

    // 3. The message, once as HTML and once as plain text
    $html = '<p>Dear ' . e($user['full_name']) . ',</p>';
    $text = 'Dear ' . $user['full_name'] . ",\n\n";

    foreach ($lines as $line) {
        $html = $html . '<p>' . e($line) . '</p>';
        $text = $text . $line . "\n\n";
    }

    $html = $html . '<p><a href="' . e($link) . '">' . e($linkText) . '</a></p><p>EventDesk</p>';
    $text = $text . $linkText . ': ' . $link . "\n";

    // 4. Try to send it, with the same settings as the other emails
    $status = 'sent';
    try {
        $mail = new PHPMailer(true);
        $mail->isSMTP();
        $mail->Host = $settings['host'];
        $mail->Port = $settings['port'];
        $mail->SMTPAuth = true;
        $mail->Username = $settings['username'];
        $mail->Password = $settings['password'];
        $mail->CharSet = 'UTF-8';

        $mail->setFrom($settings['from_email'], $settings['from_name']);
        $mail->addAddress($user['email'], $user['full_name']);

        $mail->isHTML(true);
        $mail->Subject = $subject;
        $mail->Body = $html;
        $mail->AltBody = $text;

        $mail->send();
    } catch (Exception $exception) {
        $status = 'failed';
    }

    // 5. Record it in email_log. These emails are not about a registration, so that column is NULL.
    $statement = $pdo->prepare('INSERT INTO email_log (user_id, registration_id, email_type, status)
                                VALUES (:user_id, NULL, :email_type, :status)');
    $statement->execute(array('user_id' => $userId, 'email_type' => $emailType, 'status' => $status));

    if ($status === 'sent') {
        return true;
    }
    return false;
}

// send_password_reset_email() makes a new random code, saves only its fingerprint, and emails the link (FR-25).
function send_password_reset_email($pdo, $userId)
{
    $randomBytes = random_bytes(32);
    $token = bin2hex($randomBytes);

    // The database keeps the sha256 fingerprint, not the code. Someone who could read the users table
    // would still not be able to open the link and take over the account.
    $tokenHash = hash('sha256', $token);
    $now = date('Y-m-d H:i:s');

    $statement = $pdo->prepare('UPDATE users
                                SET reset_token_hash = :token_hash, reset_sent_at = :sent_at
                                WHERE user_id = :user_id');
    $statement->execute(array('token_hash' => $tokenHash, 'sent_at' => $now, 'user_id' => $userId));

    $lines = array(
        'We received a request to reset the password of your EventDesk account.',
        'The link below works once, for 1 hour. If you did not ask for it, you can ignore this email and your password stays the same.',
    );
    $sent = send_account_email($pdo, $userId, 'password_reset', 'Reset your EventDesk password',
        $lines, 'Choose a new password', 'reset-password.php?token=' . $token);
    return $sent;
}
