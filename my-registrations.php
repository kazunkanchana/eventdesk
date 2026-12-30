<?php
// my-registrations.php: a participant's registrations and the QR code for check-in (FR-12).

use Endroid\QrCode\QrCode;
use Endroid\QrCode\Writer\PngWriter;

require_once __DIR__ . '/includes/init.php';
require_once __DIR__ . '/vendor/autoload.php';   // Composer's loader, for the QR code library
require_role('participant');                      // only participants may open this page

$currentUser = current_user();
$pdo = db();

// Every registration of this participant, with the event title, first session,
// number of sessions, how many of them they have attended, and the certificate code if one was issued
// (LEFT JOIN: a registration with no certificate still appears, with verification_code NULL)
$statement = $pdo->prepare("SELECT r.registration_id, r.qr_token, r.status, e.event_id, e.title,
                                   e.registration_deadline, e.status AS event_status,
                                   (SELECT MIN(s.start_time) FROM sessions s WHERE s.event_id = e.event_id) AS first_session,
                                   (SELECT COUNT(*) FROM sessions s WHERE s.event_id = e.event_id) AS session_count,
                                   (SELECT COUNT(*) FROM attendance a WHERE a.registration_id = r.registration_id) AS attended,
                                   c.verification_code
                            FROM registrations r
                            JOIN events e ON e.event_id = r.event_id
                            LEFT JOIN certificates c ON c.registration_id = r.registration_id
                            WHERE r.user_id = :user_id
                            ORDER BY first_session");
$statement->execute(array('user_id' => $currentUser['id']));
$registrations = $statement->fetchAll();

// Which registration's QR code to show: the one clicked (my-registrations.php?show=1),
// otherwise the first active registration in the list
$showId = 0;
if (isset($_GET['show'])) {
    $showId = (int) $_GET['show'];
}

$selected = null;
foreach ($registrations as $row) {
    if ($row['status'] !== 'registered') {
        continue;   // a cancelled registration has no QR code, so skip to the next row
    }
    if ($row['event_status'] === 'completed' || $row['event_status'] === 'cancelled') {
        continue;   // the event is over or will not take place, so nobody needs the code any more
    }

    if ($selected === null) {
        $selected = $row;   // remember the first active one, in case nothing was clicked
    }

    $rowId = (int) $row['registration_id'];
    if ($rowId === $showId) {
        $selected = $row;   // this is the one that was clicked
    }
}

// Draw the QR code for the chosen registration. It holds only the random token.
$qrImage = '';
if ($selected !== null) {
    $qrCode = new QrCode($selected['qr_token']);
    $writer = new PngWriter();
    $result = $writer->write($qrCode);
    $qrImage = $result->getDataUri();
}

// register.php sends people here with ?registered=8, and adds &email_failed=1 if the email could not be sent
$message = '';
$messageType = 'success';
if (isset($_GET['registered'])) {
    $message = 'You are registered. A confirmation email with your QR code has been sent.';
}
if (isset($_GET['email_failed'])) {
    $message = 'You are registered, but the confirmation email could not be sent. Your QR code is below.';
    $messageType = 'warning';
}

// registration-cancel.php sends people back with one of these two
if (isset($_GET['cancelled'])) {
    $message = 'Your registration has been cancelled and your QR code no longer works. You can register again before the deadline if places are left.';
}
if (isset($_GET['not_cancelled'])) {
    $message = 'That registration could not be cancelled. You can only cancel before the registration deadline and before you have been checked in.';
    $messageType = 'warning';
}

// The current time as text, to compare with each event's registration deadline in the table below
$now = date('Y-m-d H:i:s');

$pageTitle = 'My registrations';
require __DIR__ . '/includes/header.php';
?>

<?php if ($message !== '') { ?>
  <div class="alert alert-<?php echo $messageType; ?>"><?php echo e($message); ?></div>
<?php } ?>

<h1 class="h3 mb-3">My registrations</h1>

<div class="row g-4">

  <!-- Left: registrations table -->
  <div class="col-lg-7">
    <div class="table-responsive">
      <table class="table table-stack table-bordered bg-white align-middle small">
        <thead class="table-light">
          <tr>
            <th>Event</th>
            <th>Dates</th>
            <th>Status</th>
            <th>Attended</th>
            <th>Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php if (count($registrations) === 0) { ?>
            <tr>
              <td colspan="5" class="text-muted">You have not registered for any events yet.
                <a href="index.php">Browse events</a></td>
            </tr>
          <?php } ?>

          <?php foreach ($registrations as $row) { ?>
            <?php
            // Badge colour and label for the status
            $badgeClass = 'bg-primary';
            if ($row['status'] === 'cancelled') {
                $badgeClass = 'bg-secondary';
            }
            $statusLabel = ucfirst($row['status']);   // registered -> Registered

            // Show the Cancel button only when registration-cancel.php would accept it.
            // This is only for display. The real check is in registration-cancel.php, on the server.
            // Dates written as 2026-12-28 17:00:00 can be compared as text, because the largest unit comes first.
            $canCancel = false;
            if ($row['status'] === 'registered'
                && $row['event_status'] !== 'completed'
                && $row['event_status'] !== 'cancelled'
                && $row['registration_deadline'] > $now
                && (int) $row['attended'] === 0) {
                $canCancel = true;
            }
            ?>
            <tr>
              <td>
                <?php if ($row['event_status'] === 'pending' || $row['event_status'] === 'draft') { ?>
                  <?php echo e($row['title']); ?>
                  <div class="text-muted">The organiser is updating this event. Your place is kept.</div>
                <?php } else { ?>
                  <a href="event.php?id=<?php echo e($row['event_id']); ?>"><?php echo e($row['title']); ?></a>
                <?php } ?>
                <?php if ($row['event_status'] === 'cancelled') { ?>
                  <div class="text-danger">This event has been cancelled.</div>
                <?php } ?>
              </td>
              <td><?php echo e(format_datetime($row['first_session'])); ?></td>
              <td><span class="badge <?php echo $badgeClass; ?>"><?php echo e($statusLabel); ?></span></td>
              <td><?php echo e($row['attended']); ?> of <?php echo e($row['session_count']); ?></td>
              <td>
                <?php if ($row['verification_code'] !== null) { ?>
                  <!-- A certificate was issued (FR-18). The code links to the public check (FR-20),
                       and Download PDF makes the certificate as a file (FR-19, certificate-pdf.php). -->
                  Certificate
                  <a href="verify.php?code=<?php echo e($row['verification_code']); ?>"><?php echo e($row['verification_code']); ?></a>
                  <a href="certificate-pdf.php?registration_id=<?php echo e($row['registration_id']); ?>"
                     class="btn btn-sm btn-outline-primary ms-2">Download PDF</a>
                <?php } elseif ($row['event_status'] === 'completed') { ?>
                  <span class="text-muted">Event completed</span>
                <?php } elseif ($row['status'] === 'registered' && $row['event_status'] !== 'cancelled') { ?>
                  <a href="my-registrations.php?show=<?php echo e($row['registration_id']); ?>">Show QR</a>
                  <?php if ($canCancel === true) { ?>
                    <!-- Cancel (FR-10): a POST form, because cancelling changes the database -->
                    <form method="post" action="registration-cancel.php" class="d-inline"
                          onsubmit="return confirm('Cancel this registration? Your QR code will stop working.');">
                      <?php echo csrf_field(); ?>
                      <input type="hidden" name="registration_id" value="<?php echo e($row['registration_id']); ?>">
                      <button type="submit" class="btn btn-sm btn-outline-danger ms-2">Cancel</button>
                    </form>
                  <?php } ?>
                <?php } else { ?>
                  <span class="text-muted">-</span>
                <?php } ?>
              </td>
            </tr>
          <?php } ?>
        </tbody>
      </table>
    </div>
  </div>

  <!-- Right: QR code card. order-first puts it above the table on a phone, because it is what
       people need at the door. order-lg-last puts it back on the right on a laptop. -->
  <div class="col-lg-5 order-first order-lg-last">
    <?php if ($selected !== null) { ?>
      <div class="card shadow-sm text-center">
        <div class="card-body">
          <h2 class="h5">Your check-in QR code</h2>
          <p class="text-muted small"><?php echo e($selected['title']); ?></p>

          <img src="<?php echo $qrImage; ?>" alt="Check-in QR code" width="220" height="220" class="border p-2 mb-3">

          <p class="small text-muted">Show this code at the desk for every session.
            It holds only a random code, not your personal details.</p>
          <a href="<?php echo $qrImage; ?>" download="eventdesk-qr-code.png" class="btn btn-outline-primary">Download QR code</a>
        </div>
      </div>
    <?php } ?>
  </div>

</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
