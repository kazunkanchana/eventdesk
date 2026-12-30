<?php
// admin-event-review.php: the admin reads one event and decides (FR-28).
//   GET   shows the event as the organiser wrote it
//   POST  publishes it, or sends it back to the organiser with a reason

require_once __DIR__ . '/includes/init.php';
require_once __DIR__ . '/includes/mailer.php';
require_role('admin');

$currentUser = current_user();
$pdo = db();
$errors = array();
$reviewNote = '';

$eventId = 0;
if (isset($_GET['id'])) {
    $eventId = (int) $_GET['id'];
}

$statement = $pdo->prepare('SELECT e.*, u.full_name, u.email
                            FROM events e
                            JOIN users u ON u.user_id = e.organiser_id
                            WHERE e.event_id = :event_id');
$statement->execute(array('event_id' => $eventId));
$event = $statement->fetch();

if ($event === false) {
    show_not_found('Event not found.');
}

$statement = $pdo->prepare('SELECT title, start_time, end_time
                            FROM sessions
                            WHERE event_id = :event_id
                            ORDER BY start_time');
$statement->execute(array('event_id' => $eventId));
$sessions = $statement->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = post_value('action');
    $reviewNote = post_value('review_note');
    $reviewNote = trim($reviewNote);

    if ($action !== 'approve' && $action !== 'reject') {
        redirect('admin.php?not_done=1');   // not one of our buttons
    }

    // An event is never sent back without a reason, because the organiser has to know what to change
    if ($action === 'reject' && $reviewNote === '') {
        $errors['review_note'] = 'Please write what the organiser should change.';
    } elseif (mb_strlen($reviewNote) > 500) {
        $errors['review_note'] = 'The reason can be at most 500 characters.';
    }

    if (count($errors) === 0) {
        $newStatus = 'draft';       // sent back
        $savedNote = $reviewNote;
        if ($action === 'approve') {
            $newStatus = 'published';
            $savedNote = null;
        }
        $now = date('Y-m-d H:i:s');

        // status = 'pending' in the WHERE means a decision can only be made once, and EXISTS checks
        // the sessions again, because the organiser could have deleted them after submitting
        $statement = $pdo->prepare("UPDATE events
                                    SET status = :new_status, review_note = :review_note,
                                        reviewed_by = :reviewed_by, reviewed_at = :reviewed_at
                                    WHERE event_id = :event_id
                                      AND status = 'pending'
                                      AND EXISTS (SELECT 1 FROM sessions WHERE sessions.event_id = events.event_id)");
        $statement->execute(array(
            'new_status' => $newStatus,
            'review_note' => $savedNote,
            'reviewed_by' => $currentUser['id'],
            'reviewed_at' => $now,
            'event_id' => $eventId,
        ));

        if ($statement->rowCount() !== 1) {
            redirect('admin.php?not_done=1');
        }

        // Tell the organiser
        if ($action === 'approve') {
            $lines = array('Your event "' . $event['title'] . '" has been approved. Participants can now see it and register.');
            $emailSent = send_account_email($pdo, $event['organiser_id'], 'event_approved', 'Your event is published: ' . $event['title'],
                $lines, 'Open the event', 'event.php?id=' . $eventId);
        } else {
            $lines = array(
                'Your event "' . $event['title'] . '" needs a change before it can be published.',
                'Reason: ' . $reviewNote,
                'Please make the change and submit the event again.',
            );
            $emailSent = send_account_email($pdo, $event['organiser_id'], 'event_rejected', 'Your event needs a change: ' . $event['title'],
                $lines, 'Edit the event', 'event-form.php?id=' . $eventId);
        }

        if ($emailSent === true) {
            redirect('admin.php?done=1');
        }
        redirect('admin.php?email_failed=1');
    }
}

$pageTitle = 'Review event';
require __DIR__ . '/includes/header.php';
?>

<div class="row justify-content-center">
  <div class="col-lg-9">
    <h1 class="h3 mb-3">
      <?php echo e($event['title']); ?>
      <span class="badge <?php echo event_status_badge($event['status']); ?> align-middle fs-6"><?php echo e(ucfirst($event['status'])); ?></span>
    </h1>

    <div class="card shadow-sm mb-4">
      <div class="card-body p-4">
        <p class="mb-2"><strong>Organiser:</strong> <?php echo e($event['full_name']); ?> (<?php echo e($event['email']); ?>)</p>
        <p class="mb-2"><strong>Venue:</strong> <?php echo e($event['venue']); ?></p>
        <p class="mb-2"><strong>Capacity:</strong> <?php echo e($event['capacity']); ?></p>
        <p class="mb-2"><strong>Register by:</strong> <?php echo e(format_datetime($event['registration_deadline'])); ?></p>
        <p class="mb-2"><strong>Minimum attendance:</strong> <?php echo e($event['min_attendance_pct']); ?>% of sessions</p>
        <?php if ($event['description'] !== null && $event['description'] !== '') { ?>
          <p class="mb-0"><strong>Description:</strong><br><?php echo nl2br(e($event['description'])); ?></p>
        <?php } ?>
      </div>
    </div>

    <h2 class="h5">Sessions</h2>
    <?php if (count($sessions) === 0) { ?>
      <p class="text-muted">This event has no sessions.</p>
    <?php } else { ?>
      <div class="table-responsive mb-4">
        <table class="table align-middle bg-white">
          <thead class="table-light">
            <tr>
              <th>Session</th>
              <th>Starts</th>
              <th>Ends</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($sessions as $sessionRow) { ?>
              <tr>
                <td><?php echo e($sessionRow['title']); ?></td>
                <td><?php echo e(format_datetime($sessionRow['start_time'])); ?></td>
                <td><?php echo e(format_datetime($sessionRow['end_time'])); ?></td>
              </tr>
            <?php } ?>
          </tbody>
        </table>
      </div>
    <?php } ?>

    <?php if ($event['status'] === 'pending') { ?>
      <div class="card shadow-sm">
        <div class="card-body p-4">
          <h2 class="h5">Your decision</h2>
          <form method="post" action="admin-event-review.php?id=<?php echo e($eventId); ?>" novalidate>
            <?php echo csrf_field(); ?>
            <div class="mb-3">
              <label for="review_note" class="form-label">Reason <span class="text-muted">(needed when you send the event back)</span></label>
              <textarea id="review_note" name="review_note" rows="2" maxlength="500"
                        class="form-control <?php if (isset($errors['review_note'])) { echo 'is-invalid'; } ?>"><?php echo e($reviewNote); ?></textarea>
              <?php if (isset($errors['review_note'])) { ?>
                <div class="invalid-feedback"><?php echo e($errors['review_note']); ?></div>
              <?php } ?>
            </div>
            <button type="submit" name="action" value="approve" class="btn btn-success">Approve and publish</button>
            <button type="submit" name="action" value="reject" class="btn btn-outline-danger">Send back</button>
          </form>
        </div>
      </div>
    <?php } ?>

    <a href="admin.php" class="btn btn-link px-0 mt-3">&larr; Back to the admin panel</a>
  </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
