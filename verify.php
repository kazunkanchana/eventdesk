<?php
// verify.php: public certificate verification (FR-20). Anyone can check a code without logging in.
// Only the details needed to trust the certificate are shown, never email addresses.

require_once __DIR__ . '/includes/init.php';
require_once __DIR__ . '/includes/attendance.php';   // is_code_format()

$pdo = db();

// The code typed in the box (sent in the address with GET, for example verify.php?code=K7Q2M9XH4TPA)
$code = '';
if (isset($_GET['code']) && is_string($_GET['code'])) {
    $code = trim($_GET['code']);     // remove spaces at the start and end
    $code = strtoupper($code);       // codes are stored in capitals, so k7q2 matches K7Q2
    $code = str_replace(array(' ', '-'), '', $code);   // K7Q2 M9XH 4TPA is fine too
}

$certificate = false;
$formatIsRight = is_code_format($code);
if ($formatIsRight === true) {
    $statement = $pdo->prepare('SELECT u.full_name, e.title, c.attendance_pct, c.issued_at,
                                       (SELECT MIN(s.start_time) FROM sessions s WHERE s.event_id = e.event_id) AS first_session,
                                       (SELECT MAX(s.end_time) FROM sessions s WHERE s.event_id = e.event_id) AS last_session
                                FROM certificates c
                                JOIN registrations r ON r.registration_id = c.registration_id
                                JOIN users u ON u.user_id = r.user_id
                                JOIN events e ON e.event_id = r.event_id
                                WHERE c.verification_code = :code');
    $statement->execute(array('code' => $code));
    $certificate = $statement->fetch();   // the row, or false if no certificate has this code
}

// Dates for the result box, worked out here so the HTML below stays simple
$firstDay = '';
$lastDay = '';
$issuedDay = '';
if ($certificate !== false) {
    $timestamp = strtotime($certificate['first_session']);   // text date -> seconds since 1970
    $firstDay = date('j M Y', $timestamp);                    // seconds -> 5 Dec 2026

    $timestamp = strtotime($certificate['last_session']);
    $lastDay = date('j M Y', $timestamp);

    $timestamp = strtotime($certificate['issued_at']);
    $issuedDay = date('j F Y', $timestamp);                   // F gives the full month name
}

$pageTitle = 'Verify a certificate';
require __DIR__ . '/includes/header.php';
?>

<div class="row justify-content-center">
  <div class="col-lg-7">
    <h1 class="h3">Verify a certificate</h1>
    <p class="text-muted">Enter the code printed at the bottom of the certificate.</p>

    <form method="get" action="verify.php" class="d-flex gap-2 mb-4">
      <input type="text" name="code" class="form-control text-uppercase" maxlength="20"
             placeholder="For example K7Q2M9XH4TPA" value="<?php echo e($code); ?>">
      <button type="submit" class="btn btn-primary">Verify</button>
    </form>

    <?php if ($code !== '' && $formatIsRight === false) { ?>

      <div class="alert alert-warning">A certificate code has 12 letters and numbers, and never 0, O, 1 or I.
        Please check the code and try again.</div>

    <?php } elseif ($code !== '' && $certificate === false) { ?>

      <div class="alert alert-danger">No certificate matches this code.</div>

    <?php } elseif ($certificate !== false) { ?>

      <div class="card shadow-sm">
        <div class="card-body">
          <h2 class="h5 text-success">This certificate is valid</h2>
          <table class="table table-bordered mb-0">
            <tbody>
              <tr><th style="width: 35%;">Issued to</th><td><?php echo e($certificate['full_name']); ?></td></tr>
              <tr><th>Event</th><td><?php echo e($certificate['title']); ?></td></tr>
              <tr>
                <th>Event dates</th>
                <td>
                  <?php echo e($firstDay); ?>
                  to
                  <?php echo e($lastDay); ?>
                </td>
              </tr>
              <tr><th>Attendance</th><td><?php echo e($certificate['attendance_pct']); ?>%</td></tr>
              <tr><th>Issued on</th><td><?php echo e($issuedDay); ?></td></tr>
            </tbody>
          </table>
        </div>
      </div>

    <?php } ?>

    <p class="small text-muted mt-3">This page never shows email addresses or other contact details.</p>
  </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
