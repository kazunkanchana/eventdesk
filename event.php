<?php
// event.php: public details of one published event, with its sessions (FR-07).
// The Register button posts the event id to register.php (FR-08).

require_once __DIR__ . '/includes/init.php';

$pdo = db();

$eventId = 0;
if (isset($_GET['id'])) {
    $eventId = (int) $_GET['id'];
}

// Only published or completed events are public. Drafts stay hidden ("not found").
$statement = $pdo->prepare("SELECT e.event_id, e.title, e.description, e.venue, e.capacity,
                                   e.registration_deadline, e.min_attendance_pct, e.status,
                                   (SELECT COUNT(*) FROM registrations r
                                     WHERE r.event_id = e.event_id AND r.status = 'registered') AS registered_count
                            FROM events e
                            WHERE e.event_id = :event_id AND e.status IN ('published', 'completed')");
$statement->execute(['event_id' => $eventId]);
$event = $statement->fetch();

if ($event === false) {
    show_not_found('Event not found.');
}

$statement = $pdo->prepare('SELECT title, start_time, end_time
                            FROM sessions
                            WHERE event_id = :event_id
                            ORDER BY start_time');
$statement->execute(['event_id' => $eventId]);
$sessions = $statement->fetchAll();

// Places left and how full the event is (for the progress bar)
$placesLeft = $event['capacity'] - $event['registered_count'];
if ($placesLeft < 0) {
    $placesLeft = 0;
}
$percentFull = round($event['registered_count'] / $event['capacity'] * 100);

// The certificate rule in plain words: how many sessions the percentage means for this event
$sessionCount = count($sessions);
$sessionsNeeded = (int) ceil($sessionCount * $event['min_attendance_pct'] / 100);

// Registration is closed once the deadline has passed
$deadlinePassed = (new DateTime($event['registration_deadline']) <= new DateTime());

$currentUser = current_user();
$pageTitle = $event['title'];
require __DIR__ . '/includes/header.php';
?>

<nav aria-label="breadcrumb">
  <ol class="breadcrumb small">
    <li class="breadcrumb-item"><a href="index.php">Events</a></li>
    <li class="breadcrumb-item active" aria-current="page"><?php echo e($event['title']); ?></li>
  </ol>
</nav>

<div class="row g-4">

  <!-- Left: description and sessions -->
  <div class="col-lg-8">
    <h1 class="h3 mb-3"><?php echo e($event['title']); ?></h1>

    <!-- Banner strip, drawn with CSS only (see .event-banner in style.css). A picture for each event is a planned improvement. -->
    <div class="event-banner mb-3"></div>

    <?php if ($event['description'] !== null && $event['description'] !== '') { ?>
      <p class="text-muted"><?php echo nl2br(e($event['description'])); ?></p>
    <?php } ?>

    <h2 class="h5 mt-4">Sessions</h2>
    <?php if ($sessionCount === 0) { ?>
      <p class="text-muted">Sessions will be announced soon.</p>
    <?php } else { ?>
      <div class="table-responsive">
        <table class="table table-bordered align-middle">
          <thead class="table-light">
            <tr>
              <th style="width: 3rem;">#</th>
              <th>Session</th>
              <th>Date</th>
              <th>Time</th>
            </tr>
          </thead>
          <tbody>
            <?php $number = 1; ?>
            <?php foreach ($sessions as $sessionRow) { ?>
              <tr>
                <td><?php echo $number; ?></td>
                <td><?php echo e($sessionRow['title']); ?></td>
                <td><?php echo e(date('j M Y', strtotime($sessionRow['start_time']))); ?></td>
                <td>
                  <?php echo e(date('H:i', strtotime($sessionRow['start_time']))); ?>
                  to
                  <?php echo e(date('H:i', strtotime($sessionRow['end_time']))); ?>
                </td>
              </tr>
              <?php $number = $number + 1; ?>
            <?php } ?>
          </tbody>
        </table>
      </div>
    <?php } ?>
  </div>

  <!-- Right: key facts and the Register button -->
  <div class="col-lg-4">
    <div class="card shadow-sm">
      <div class="card-body">
        <p class="mb-2"><strong>Venue:</strong> <?php echo e($event['venue']); ?></p>
        <p class="mb-2"><strong>Register by:</strong> <?php echo e(format_datetime($event['registration_deadline'])); ?></p>
        <p class="mb-2"><strong>Places left:</strong> <?php echo e($placesLeft); ?> of <?php echo e($event['capacity']); ?></p>

        <div class="progress mb-3" role="progressbar" aria-label="Places taken"
             aria-valuenow="<?php echo e($percentFull); ?>" aria-valuemin="0" aria-valuemax="100">
          <div class="progress-bar" style="width: <?php echo e($percentFull); ?>%"></div>
        </div>

        <div class="alert alert-warning small">
          Certificate rule: attend at least <?php echo e($event['min_attendance_pct']); ?>% of sessions.
          <?php if ($sessionCount > 0) { ?>
            For this <?php echo e($sessionCount); ?>-session event that means
            <?php echo e($sessionsNeeded); ?> of <?php echo e($sessionCount); ?> sessions.
          <?php } ?>
        </div>

        <?php if ($event['status'] === 'completed') { ?>
          <button type="button" class="btn btn-secondary w-100" disabled>Event completed</button>
        <?php } elseif ($deadlinePassed) { ?>
          <button type="button" class="btn btn-secondary w-100" disabled>Registration closed</button>
        <?php } elseif ($placesLeft <= 0) { ?>
          <button type="button" class="btn btn-secondary w-100" disabled>Event full</button>
        <?php } elseif ($currentUser === null) { ?>
          <a href="login.php" class="btn btn-primary w-100">Log in to register</a>
          <p class="small text-muted mt-2 mb-0">No account yet? <a href="signup.php">Sign up</a></p>
        <?php } elseif ($currentUser['role'] !== 'participant') { ?>
          <button type="button" class="btn btn-secondary w-100" disabled>Only participants can register</button>
        <?php } else { ?>
          <form method="post" action="register.php">
            <input type="hidden" name="event_id" value="<?php echo e($event['event_id']); ?>">
            <button type="submit" class="btn btn-primary w-100">Register for this event</button>
          </form>
          <p class="small text-muted mt-2 mb-0">You will get a confirmation email with your QR code.</p>
        <?php } ?>
      </div>
    </div>
  </div>

</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
