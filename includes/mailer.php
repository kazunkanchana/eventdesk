<?php
// mailer.php: sends EventDesk emails with PHPMailer (FR-11) and records each one in email_log.
// It uses e() and format_datetime() from helpers.php, so the page must load init.php first.

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;
use Endroid\QrCode\QrCode;
use Endroid\QrCode\Writer\PngWriter;

require_once __DIR__ . '/../vendor/autoload.php';

// send_confirmation_email() emails a participant the details of one registration with its QR code.
// It gives back true if the email was sent and false if not. Either way the registration stays saved.
function send_confirmation_email($pdo, $registrationId)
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

    $html = '<p>Dear ' . e($row['full_name']) . ',</p>';
    $html = $html . '<p>You are registered for <strong>' . e($row['title']) . '</strong>.</p>';
    $html = $html . '<p>Venue: ' . e($row['venue']) . '<br>First session: ' . e($firstSession) . '</p>';
    $html = $html . '<p>Show this QR code at the desk for every session:</p>';
    $html = $html . '<p><img src="cid:qrcode" alt="Your check-in QR code" width="220" height="220"></p>';
    $html = $html . '<p>You can also see it any time on <a href="' . e($link) . '">My registrations</a>.</p>';
    $html = $html . '<p>EventDesk</p>';

    $text = 'Dear ' . $row['full_name'] . ",\n\n";
    $text = $text . 'You are registered for ' . $row['title'] . ".\n";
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
        $mail->Subject = 'You are registered: ' . $row['title'];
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
        'email_type' => 'confirmation',
        'status' => $status,
    ));

    if ($status === 'sent') {
        return true;
    }
    return false;
}