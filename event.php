<?php
// event.php: public details of one published event, with its sessions (FR-07).
// The Register button posts the event id to register.php (FR-08).
// The organiser of the event and the admin can also open it before it is published, to see how it will look.

require_once __DIR__ . '/includes/init.php';

$pdo = db();

$eventId = 0;
if (isset($_GET['id'])) {
    $eventId = (int) $_GET['id'];
}

$statement = $pdo->prepare("SELECT e.event_id, e.organiser_id, e.title, e.description, e.venue, e.capacity,
                                   e.registration_deadline, e.min_attendance_pct, e.status, e.cancel_reason,
                                   o.account_status AS organiser_status,
                                   (SELECT COUNT(*) FROM registrations r
                                     WHERE r.event_id = e.event_id AND r.status = 'registered') AS registered_count
                            FROM events e
                            JOIN users o ON o.user_id = e.organiser_id
                            WHERE e.event_id = :event_id");
$statement->execute(array('event_id' => $eventId));
$event = $statement->fetch();

if ($event === false) {
    show_not_found('Event not found.');
}

// Is this the organiser of this event, or the admin?
$currentUser = current_user();
$canManage = false;
if ($currentUser !== null && session_user_is_valid() === true) {
    if ($currentUser['role'] === 'admin') {
        $canManage = true;
    }
    if ($currentUser['role'] === 'organiser' && (int) $event['organiser_id'] === (int) $currentUser['id']) {
        $canManage = true;
    }
}

// Published, completed and cancelled events are public. For everyone else, drafts and events waiting for
// approval are "not found". A cancelled event is still shown, because the cancellation email links to it.
$isPublic = true;
if ($event['status'] === 'draft' || $event['status'] === 'pending') {
    $isPublic = false;
}
if ($isPublic === false && $canManage === false) {
    show_not_found('Event not found.');
}

$statement = $pdo->prepare('SELECT title, start_time, end_time
                            FROM sessions
                            WHERE event_id = :event_id
                            ORDER BY start_time');
$statement->execute(array('event_id' => $eventId));
$sessions = $statement->fetchAll();

// Places left and how full the event is (for the progress bar)
$placesLeft = $event['capacity'] - $event['registered_count'];
if ($placesLeft < 0) {
    $placesLeft = 0;
}
$percentFull = $event['registered_count'] / $event['capacity'] * 100;
$percentFull = round($percentFull);   // a whole number for the progress bar

// The certificate rule in plain words: how many sessions the percentage means for this event
$sessionCount = count($sessions);
// ceil() rounds up, because a part of a session cannot be attended: 75% of 3 sessions is 2.25, so 3 are needed
$sessionsNeeded = ceil($sessionCount * $event['min_attendance_pct'] / 100);
$sessionsNeeded = (int) $sessionsNeeded;   // ceil() gives 3.0, (int) makes it 3

// Registration is closed once the deadline has passed
$deadline = new DateTime($event['registration_deadline']);
$now = new DateTime();   // the current date and time
$deadlinePassed = false;
if ($deadline <= $now) {
    $deadlinePassed = true;
}

// Is the logged-in participant already registered for this event?
// If yes, we show "You are registered" and a link to their QR code instead of the Register button.
$myRegistrationId = 0;
if ($currentUser !== null && $currentUser['role'] === 'participant') {
    $statement = $pdo->prepare("SELECT registration_id FROM registrations
                                WHERE event_id = :event_id AND user_id = :user_id AND status = 'registered'");
    $statement->execute(array('event_id' => $eventId, 'user_id' => $currentUser['id']));
    $found = $statement->fetch();

    if ($found !== false) {
        $myRegistrationId = (int) $found['registration_id'];
    }
}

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
    <!-- The banner is drawn with CSS only (see .event-banner in style.css) -->
    <div class="event-banner mb-3">
      <h1 class="h3 mb-2"><?php echo e($event['title']); ?></h1>
      <p class="mb-0">
        <?php if ($sessionCount > 0) { ?>
          <?php echo e(format_datetime($sessions[0]['start_time'])); ?>,
        <?php } ?>
        <?php echo e($event['venue']); ?>
      </p>
    </div>

    <?php if ($isPublic === false) { ?>
      <div class="alert alert-info">This event is not public yet (<?php echo e($event['status']); ?>).
        Only its organiser and the admin can open this page.</div>
    <?php } ?>

    <?php if ($event['status'] === 'cancelled') { ?>
      <div class="alert alert-danger">
        <strong>This event has been cancelled.</strong><br>
        <?php echo nl2br(e($event['cancel_reason'])); ?>
      </div>
    <?php } ?>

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
              <?php
              // Turn the database dates into a day (5 Dec 2026) and clock times (09:00)
              $startTimestamp = strtotime($sessionRow['start_time']);
              $endTimestamp = strtotime($sessionRow['end_time']);
              $sessionDay = date('j M Y', $startTimestamp);
              $startClock = date('H:i', $startTimestamp);
              $endClock = date('H:i', $endTimestamp);
              ?>
              <tr>
                <td><?php echo $number; ?></td>
                <td><?php echo e($sessionRow['title']); ?></td>
                <td><?php echo e($sessionDay); ?></td>
                <td>
                  <?php echo e($startClock); ?>
                  to
                  <?php echo e($endClock); ?>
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
          <?php if ($sessionCount === 1) { ?>
            Certificate rule: attend the event.
          <?php } else { ?>
            Certificate rule: attend at least <?php echo e($event['min_attendance_pct']); ?>% of sessions.
          <?php } ?>
          <?php if ($sessionCount > 1) { ?>
            For this <?php echo e($sessionCount); ?>-session event that means
            <?php echo e($sessionsNeeded); ?> of <?php echo e($sessionCount); ?> sessions.
          <?php } ?>
        </div>

        <?php if ($canManage) { ?>
          <!-- The organiser of this event and the admin get a way to the people instead of the Register button -->
          <a href="report.php?event_id=<?php echo e($event['event_id']); ?>" class="btn btn-primary w-100">
            See who registered (<?php echo e($event['registered_count']); ?>)</a>
        <?php } elseif ($event['status'] === 'cancelled') { ?>
          <button type="button" class="btn btn-secondary w-100" disabled>Event cancelled</button>
        <?php } elseif ($event['status'] === 'completed') { ?>
          <button type="button" class="btn btn-secondary w-100" disabled>Event completed</button>
        <?php } elseif ($myRegistrationId > 0) { ?>
          <div class="alert alert-success mb-2">You are registered for this event.</div>
          <a href="my-registrations.php?show=<?php echo e($myRegistrationId); ?>" class="btn btn-outline-primary w-100">View my QR code</a>
        <?php } elseif ($event['organiser_status'] !== 'active') { ?>
          <!-- The admin has suspended the organiser, so nobody new can register for their events -->
          <button type="button" class="btn btn-secondary w-100" disabled>Registration is paused</button>
        <?php } elseif ($deadlinePassed) { ?>
          <button type="button" class="btn btn-secondary w-100" disabled>Registration closed</button>
        <?php } elseif ($placesLeft <= 0) { ?>
          <button type="button" class="btn btn-secondary w-100" disabled>Event full</button>
        <?php } elseif ($currentUser === null) { ?>
          <a href="login.php?event=<?php echo e($event['event_id']); ?>" class="btn btn-primary w-100">Log in to register</a>
          <p class="small text-muted mt-2 mb-0">No account yet? <a href="signup.php">Sign up</a></p>
        <?php } elseif ($currentUser['role'] !== 'participant') { ?>
          <button type="button" class="btn btn-secondary w-100" disabled>Only participants can register</button>
        <?php } else { ?>
          <form method="post" action="register.php">
            <?php echo csrf_field(); ?>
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
