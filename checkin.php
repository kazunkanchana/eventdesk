<?php
// checkin.php: the organiser's check-in screen for one event, designed for a phone (FR-14, FR-15).
// The session list is real. Camera scanning and manual check-in are built in the QR check-in stage,
// so the rest of the page shows the planned layout.

require_once __DIR__ . '/includes/init.php';
require_role('organiser');

$currentUser = current_user();
$pdo = db();

$eventId = 0;
if (isset($_GET['event_id'])) {
    $eventId = (int) $_GET['event_id'];
}

// Load the event, but only if it belongs to this organiser
$statement = $pdo->prepare("SELECT e.event_id, e.title,
                                   (SELECT COUNT(*) FROM registrations r
                                     WHERE r.event_id = e.event_id AND r.status = 'registered') AS registered_count
                            FROM events e
                            WHERE e.event_id = :event_id AND e.organiser_id = :organiser_id");
$statement->execute(array('event_id' => $eventId, 'organiser_id' => $currentUser['id']));
$event = $statement->fetch();

if ($event === false) {
    show_not_found('Event not found. Open check-in from the My events page.');
}

$statement = $pdo->prepare('SELECT session_id, title, start_time
                            FROM sessions
                            WHERE event_id = :event_id
                            ORDER BY start_time');
$statement->execute(array('event_id' => $eventId));
$sessions = $statement->fetchAll();

$pageTitle = 'Check-in';
require __DIR__ . '/includes/header.php';
?>

<div class="row justify-content-center">
  <div class="col-12 col-sm-9 col-md-6 col-lg-4">

    <h1 class="h3 mb-1">Check-in</h1>
    <p class="text-muted small mb-3"><?php echo e($event['title']); ?></p>

    <?php if (count($sessions) === 0) { ?>

      <div class="alert alert-warning">This event has no sessions yet. Add sessions before checking people in.</div>

    <?php } else { ?>

      <!-- Session picker (real sessions of this event) -->
      <label for="session_id" class="form-label fw-semibold">Session</label>
      <select id="session_id" class="form-select mb-3">
        <?php $number = 1; ?>
        <?php foreach ($sessions as $sessionRow) { ?>
          <option value="<?php echo e($sessionRow['session_id']); ?>">
            <?php echo $number; ?>. <?php echo e($sessionRow['title']); ?>
            (<?php echo e(format_datetime($sessionRow['start_time'])); ?>)
          </option>
          <?php $number = $number + 1; ?>
        <?php } ?>
      </select>

      <!-- Camera area (planned: html5-qrcode reads the QR code here) -->
      <div class="bg-dark text-white rounded d-flex flex-column align-items-center justify-content-center mb-3"
           style="height: 260px;">
        <div style="width: 150px; height: 150px; border: 3px dashed #ffffff;"></div>
        <div class="small mt-3">Camera view: point at the QR code</div>
      </div>

      <!-- Result of the last scan (sample) -->
      <div class="alert alert-success mb-2">
        <div class="h5 mb-1">Checked in</div>
        <div>Sample Participant &middot; 09:02</div>
      </div>
      <p class="small text-muted mb-3">Other results: "Already checked in at 08:55", "Not registered for this event",
        "Registration cancelled".</p>

      <p class="fw-semibold">0 of <?php echo e($event['registered_count']); ?> checked in for this session</p>

      <!-- Manual check-in (planned) -->
      <h2 class="h6">Manual check-in</h2>
      <div class="d-flex gap-2 mb-3">
        <input type="search" class="form-control" placeholder="Search name or email" disabled>
        <button type="button" class="btn btn-outline-secondary" disabled>Find</button>
      </div>

      <div class="alert alert-info small mb-0">
        Planned layout: camera scanning and manual check-in are built in the QR check-in stage.
      </div>

    <?php } ?>

    <a href="organiser-events.php" class="btn btn-link px-0 mt-3">&larr; Back to My events</a>
  </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
