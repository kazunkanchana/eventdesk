<?php
// certificate-pdf.php: lets a participant download their certificate as a PDF file (FR-19).
// The PDF is made fresh each time from the certificates table, so only the record is stored, not the file.
// dompdf (installed with Composer) turns a small HTML page into the PDF.
//   certificate-pdf.php?registration_id=7   downloads the certificate of registration 7

use Dompdf\Dompdf;
use Dompdf\Options;

require_once __DIR__ . '/includes/init.php';
require_once __DIR__ . '/vendor/autoload.php';   // Composer's loader, for dompdf
require_role('participant');                      // only participants have certificates

$currentUser = current_user();
$pdo = db();

$registrationId = 0;
if (isset($_GET['registration_id'])) {
    $registrationId = (int) $_GET['registration_id'];
}

// 1. The certificate, only if the registration belongs to the person who is logged in.
// r.user_id = :user_id is the owner check: changing the number in the address cannot give
// someone else's certificate. A registration with no certificate finds no row (JOIN, not LEFT JOIN).
$statement = $pdo->prepare('SELECT u.full_name, e.title, e.venue, c.verification_code, c.attendance_pct, c.issued_at,
                                   (SELECT MIN(s.start_time) FROM sessions s WHERE s.event_id = e.event_id) AS first_session,
                                   (SELECT MAX(s.end_time) FROM sessions s WHERE s.event_id = e.event_id) AS last_session
                            FROM certificates c
                            JOIN registrations r ON r.registration_id = c.registration_id
                            JOIN users u ON u.user_id = r.user_id
                            JOIN events e ON e.event_id = r.event_id
                            WHERE c.registration_id = :registration_id AND r.user_id = :user_id');
$statement->execute(array('registration_id' => $registrationId, 'user_id' => $currentUser['id']));
$certificate = $statement->fetch();

if ($certificate === false) {
    show_not_found('Certificate not found. Open it from the My registrations page.');
}

// 2. The dates and figures for the certificate, worked out here so the HTML below stays simple
$timestamp = strtotime($certificate['first_session']);
$firstDay = date('j F Y', $timestamp);     // for example 5 December 2026

$timestamp = strtotime($certificate['last_session']);
$lastDay = date('j F Y', $timestamp);

$eventDates = $firstDay;
if ($lastDay !== $firstDay) {
    $eventDates = $firstDay . ' to ' . $lastDay;   // an event over more than one day
}

$timestamp = strtotime($certificate['issued_at']);
$issuedDay = date('j F Y', $timestamp);

$percent = round($certificate['attendance_pct']);   // 83.33 in the table is shown as 83

// The address where anyone can check this certificate (FR-20), from the site_url setting in config.php
$config = require __DIR__ . '/config/config.php';
$verifyLink = $config['mail']['site_url'] . '/verify.php?code=' . $certificate['verification_code'];

// 3. The certificate as an HTML page. dompdf reads HTML like a browser does, so everything that
// came from the database still goes through e(). Without it, a name such as <b>Kasun</b>
// would be read as HTML inside the PDF.
// The <style> block is plain CSS; dompdf understands most simple CSS, but not Bootstrap.
$html = '<html><head><meta charset="UTF-8"><style>
    @page { margin: 0; }
    body { font-family: "DejaVu Sans", sans-serif; margin: 0; color: #1f2d24; }
    .frame { margin: 28px; padding: 40px 50px; border: 6px double #1e6b3a; height: 620px; text-align: center; }
    .brand { font-size: 14px; letter-spacing: 3px; color: #1e6b3a; }
    h1 { font-size: 38px; margin: 18px 0 6px 0; color: #1e6b3a; }
    .small { font-size: 13px; color: #555555; }
    .name { font-size: 30px; font-weight: bold; margin: 18px 0; border-bottom: 1px solid #999999; padding-bottom: 8px; }
    .event { font-size: 20px; font-weight: bold; margin: 10px 0; }
    .footer { margin-top: 90px; font-size: 11px; color: #555555; }
</style></head><body>';

$html = $html . '<div class="frame">';
$html = $html . '<div class="brand">EVENTDESK</div>';
$html = $html . '<h1>Certificate of Attendance</h1>';
$html = $html . '<div class="small">This is to certify that</div>';
$html = $html . '<div class="name">' . e($certificate['full_name']) . '</div>';
$html = $html . '<div class="small">attended</div>';
$html = $html . '<div class="event">' . e($certificate['title']) . '</div>';
$html = $html . '<div class="small">' . e($certificate['venue']) . ', ' . e($eventDates) . '</div>';
$html = $html . '<p class="small">Attendance: ' . e($percent) . '% of the sessions</p>';
$html = $html . '<div class="footer">';
$html = $html . 'Issued on ' . e($issuedDay) . '. Certificate code: <strong>' . e($certificate['verification_code']) . '</strong><br>';
$html = $html . 'Check that this certificate is real at ' . e($verifyLink);
$html = $html . '</div>';
$html = $html . '</div>';
$html = $html . '</body></html>';

// 4. dompdf settings. "new Options()" makes a settings object, and -> calls one of its methods.
// The three "false" settings close doors this page does not need, so that even if some text in
// the HTML were harmful, dompdf would not fetch web addresses, run JavaScript or run PHP.
// setChroot() lets dompdf read files only inside the eventdesk folder.
$options = new Options();
$options->setIsRemoteEnabled(false);        // do not download pictures or fonts from the internet
$options->setIsJavascriptEnabled(false);    // do not run JavaScript inside the PDF
$options->setIsPhpEnabled(false);           // do not run PHP written inside the HTML
$options->setChroot(__DIR__);               // local files only from this folder
$options->setDefaultFont('DejaVu Sans');    // a font that comes with dompdf and has many characters

// 5. Make the PDF: load the HTML, choose A4 landscape (wider than tall), and lay it out
$dompdf = new Dompdf($options);
$dompdf->loadHtml($html);
$dompdf->setPaper('A4', 'landscape');
$dompdf->render();

// 6. Send it to the browser as a download. 'Attachment' => true means "save as a file";
// false would open it inside the browser instead. The file name uses only the code.
$fileName = 'eventdesk-certificate-' . $certificate['verification_code'] . '.pdf';
$dompdf->stream($fileName, array('Attachment' => true));
exit;
