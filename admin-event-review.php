<?php
// admin-event-review.php: the admin reads one event and decides (FR-28).
//   GET   shows the event as the organiser wrote it
//   POST  publishes it, sends it back to the organiser with a reason, or unpublishes it

require_once __DIR__ . '/includes/init.php';
require_once __DIR__ . '/includes/mailer.php';
require_once __DIR__ . '/includes/activity.php';   // log_activity(), queue_email_to_registered()
require_once __DIR__ . '/includes/events.php';     // participant_changes()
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

// How many registrations and check-ins the event has. An event can be unpublished until the first
// person has been checked in. After that it has started, and its attendance must stay as it is.
$statement = $pdo->prepare("SELECT
    (SELECT COUNT(*) FROM registrations WHERE event_id = :event_id_1 AND status = 'registered') AS registered_count,
    (SELECT COUNT(*) FROM attendance a
      JOIN sessions s ON s.session_id = a.session_id
      WHERE s.event_id = :event_id_2) AS checkin_count");
$statement->execute(array('event_id_1' => $eventId, 'event_id_2' => $eventId));
$counts = $statement->fetch();
$registeredCount = (int) $counts['registered_count'];
$checkinCount = (int) $counts['checkin_count'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = post_value('action');
    $reviewNote = post_value('review_note');
    $reviewNote = trim($reviewNote);

    if ($action !== 'approve' && $action !== 'reject' && $action !== 'unpublish') {
        redirect('admin.php?not_done=1');   // not one of our buttons
    }

    // An event is never sent back or unpublished without a reason, because the organiser has to know what to change
    if ($action !== 'approve' && $reviewNote === '') {
        $errors['review_note'] = 'Please write what the organiser should change.';
    } elseif (mb_strlen($reviewNote) > 500) {
        $errors['review_note'] = 'The reason can be at most 500 characters.';
    }

    // A new event whose deadline has passed would be published but nobody could register for it.
    // An event that was approved before (it has a change_note) is fine: people are already registered.
    $deadlinePassed = false;
    if ($event['registration_deadline'] <= date('Y-m-d H:i:s')) {
        $deadlinePassed = true;
    }
    if ($action === 'approve' && $deadlinePassed === true && $event['change_note'] === null) {
        $errors['review_note'] = 'The registration deadline has passed. Send the event back, so the organiser can choose a new one.';
    }

    // Unpublish: a published event becomes a draft again. Registrations are kept, so when the event is
    // approved again everyone still has their place and their QR code.
    if ($action === 'unpublish' && count($errors) === 0) {
        $now = date('Y-m-d H:i:s');

        // The new status, the emails to participants and the log line are saved together or not at all
        $pdo->beginTransaction();

        // change_note gets a line too, so the next review shows why the event was taken down
        $statement = $pdo->prepare("UPDATE events
                                    SET status = 'draft', review_note = :review_note,
                                        change_note = CONCAT_WS('\n', change_note, :new_line),
                                        reviewed_by = :reviewed_by, reviewed_at = :reviewed_at
                                    WHERE event_id = :event_id
                                      AND status = 'published'
                                      AND NOT EXISTS (SELECT 1 FROM attendance a
                                                      JOIN sessions s ON s.session_id = a.session_id
                                                      WHERE s.event_id = events.event_id)");
        $statement->execute(array(
            'review_note' => $reviewNote,
            'new_line' => 'Unpublished by the admin: ' . $reviewNote,
            'reviewed_by' => $currentUser['id'],
            'reviewed_at' => $now,
            'event_id' => $eventId,
        ));

        if ($statement->rowCount() !== 1) {
            $pdo->rollBack();
            redirect('admin.php?not_done=1');
        }

        // Participants hear that the event is on hold. The admin's reason is for the organiser only.
        $lines = array(
            '"' . $event['title'] . '" is on hold while the organiser makes a change.',
            'You do not need to do anything. Your place is kept, and we will email you when the event is confirmed again.',
        );
        queue_email_to_registered($pdo, $eventId, 'event_on_hold', 'On hold: ' . $event['title'],
            $lines, 'Open My registrations', 'my-registrations.php');
        log_activity($pdo, $currentUser['id'], 'Event unpublished', '"' . $event['title'] . '". Reason: ' . $reviewNote);
        $pdo->commit();

        $lines = array(
            'Your event "' . $event['title'] . '" has been taken off the Events page by the admin.',
            'Reason: ' . $reviewNote,
            'People who are already registered keep their place. Please make the change and submit the event again.',
        );
        $emailSent = send_account_email($pdo, $event['organiser_id'], 'event_unpublished', 'Your event was unpublished: ' . $event['title'],
            $lines, 'Edit the event', 'event-form.php?id=' . $eventId);

        if ($emailSent === true) {
            redirect('admin.php?done=1');
        }
        redirect('admin.php?email_failed=1');
    }

    if (count($errors) === 0) {
        $newStatus = 'draft';       // sent back
        $savedNote = $reviewNote;
        $changeNote = $event['change_note'];   // kept, so the next review still shows it
        if ($action === 'approve') {
            $newStatus = 'published';
            $savedNote = null;
            $changeNote = null;
        }
        $now = date('Y-m-d H:i:s');

        // The decision, the emails to participants and the log line are saved together or not at all
        $pdo->beginTransaction();

        // An approval empties change_note, because the admin has now seen those changes.
        // status = 'pending' in the WHERE means a decision can only be made once, and EXISTS checks
        // the sessions again, because the organiser could have deleted them after submitting
        $statement = $pdo->prepare("UPDATE events
                                    SET status = :new_status, review_note = :review_note,
                                        change_note = :change_note,
                                        reviewed_by = :reviewed_by, reviewed_at = :reviewed_at
                                    WHERE event_id = :event_id
                                      AND status = 'pending'
                                      AND EXISTS (SELECT 1 FROM sessions WHERE sessions.event_id = events.event_id)");
        $statement->execute(array(
            'new_status' => $newStatus,
            'review_note' => $savedNote,
            'change_note' => $changeNote,
            'reviewed_by' => $currentUser['id'],
            'reviewed_at' => $now,
            'event_id' => $eventId,
        ));

        if ($statement->rowCount() !== 1) {
            $pdo->rollBack();
            redirect('admin.php?not_done=1');
        }

        // When a changed event is approved again, tell everyone who is registered what is different
        if ($action === 'approve' && $event['change_note'] !== null) {
            $changes = participant_changes($event['change_note']);
            $wasOnHold = str_contains($event['change_note'], 'Unpublished by the admin');

            if (count($changes) > 0 || $wasOnHold === true) {
                $lines = array('"' . $event['title'] . '" is confirmed. Your place and your QR code stay the same.');
                if (count($changes) > 0) {
                    $lines[] = 'These details have changed:';
                    $lines = array_merge($lines, $changes);   // puts the second list behind the first
                }
                queue_email_to_registered($pdo, $eventId, 'event_updated', 'Updated: ' . $event['title'],
                    $lines, 'Open the event', 'event.php?id=' . $eventId);
            }
        }

        $logAction = 'Event approved';
        $logDetails = '"' . $event['title'] . '"';
        if ($action === 'reject') {
            $logAction = 'Event sent back';
            $logDetails = $logDetails . '. Reason: ' . $reviewNote;
        }
        log_activity($pdo, $currentUser['id'], $logAction, $logDetails);
        $pdo->commit();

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

    <?php if ($event['change_note'] !== null && $event['status'] !== 'published') { ?>
      <div class="alert alert-info">
        <strong>Changed after it was approved:</strong><br>
        <?php echo nl2br(e($event['change_note'])); ?>
      </div>
    <?php } ?>

    <div class="card shadow-sm mb-4">
      <div class="card-body p-4">
        <p class="mb-2"><strong>Organiser:</strong> <?php echo e($event['full_name']); ?> (<?php echo e($event['email']); ?>)</p>
        <p class="mb-2"><strong>Venue:</strong> <?php echo e($event['venue']); ?></p>
        <p class="mb-2"><strong>Registered:</strong> <?php echo e($registeredCount); ?> of <?php echo e($event['capacity']); ?>
          (<a href="report.php?event_id=<?php echo e($eventId); ?>">see who registered</a>)</p>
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
        <table class="table table-stack align-middle bg-white">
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

    <?php if ($event['status'] === 'published' && $checkinCount > 0) { ?>
      <p class="text-muted">This event has started, because people have been checked in. It can no longer be unpublished.</p>
    <?php } elseif ($event['status'] === 'published') { ?>
      <div class="card shadow-sm">
        <div class="card-body p-4">
          <h2 class="h5">Unpublish this event</h2>
          <p class="text-muted small">The event leaves the Events page and goes back to the organiser as a draft.
            People who are already registered keep their place.</p>
          <form method="post" action="admin-event-review.php?id=<?php echo e($eventId); ?>" novalidate>
            <?php echo csrf_field(); ?>
            <div class="mb-3">
              <label for="review_note" class="form-label">Reason</label>
              <textarea id="review_note" name="review_note" rows="2" maxlength="500"
                        class="form-control <?php if (isset($errors['review_note'])) { echo 'is-invalid'; } ?>"><?php echo e($reviewNote); ?></textarea>
              <?php if (isset($errors['review_note'])) { ?>
                <div class="invalid-feedback"><?php echo e($errors['review_note']); ?></div>
              <?php } ?>
            </div>
            <button type="submit" name="action" value="unpublish" class="btn btn-outline-danger">Unpublish</button>
          </form>
        </div>
      </div>
    <?php } ?>

    <a href="admin.php" class="btn btn-link px-0 mt-3">&larr; Back to the admin panel</a>
  </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
