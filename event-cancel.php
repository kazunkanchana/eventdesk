<?php
// event-cancel.php: the organiser cancels their own event (FR-31).
//   GET   shows a page that asks for the reason
//   POST  cancels the event and puts an email in the queue for everyone registered
// An event is cancelled, not deleted, so the registrations and the reason stay in the database.

require_once __DIR__ . '/includes/init.php';
require_once __DIR__ . '/includes/activity.php';   // log_activity(), queue_email_to_registered()
require_role('organiser');

$currentUser = current_user();
$pdo = db();
$errors = array();
$reason = '';

$eventId = 0;
if (isset($_GET['id'])) {
    $eventId = (int) $_GET['id'];
}

// The event, only if it belongs to this organiser, with its registrations and check-ins
$statement = $pdo->prepare("SELECT e.event_id, e.title, e.status,
                                   (SELECT COUNT(*) FROM registrations r
                                     WHERE r.event_id = e.event_id AND r.status = 'registered') AS registered_count,
                                   (SELECT COUNT(*) FROM attendance a
                                     JOIN sessions s ON s.session_id = a.session_id
                                     WHERE s.event_id = e.event_id) AS checkin_count
                            FROM events e
                            WHERE e.event_id = :event_id AND e.organiser_id = :organiser_id");
$statement->execute(array('event_id' => $eventId, 'organiser_id' => $currentUser['id']));
$event = $statement->fetch();

if ($event === false) {
    show_not_found('Event not found. Open it from the My events page.');
}

// Completed and cancelled events are finished, and an event that has started must keep its attendance
$checkinCount = (int) $event['checkin_count'];
if ($event['status'] === 'completed' || $event['status'] === 'cancelled' || $checkinCount > 0) {
    redirect('organiser-events.php?not_cancelled=1');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $reason = post_value('cancel_reason');
    $reason = trim($reason);

    if ($reason === '') {
        $errors['cancel_reason'] = 'Please write why the event is cancelled. Everyone who registered will read it.';
    } elseif (mb_strlen($reason) > 500) {
        $errors['cancel_reason'] = 'The reason can be at most 500 characters.';
    }

    if (count($errors) === 0) {
        $now = date('Y-m-d H:i:s');

        // The new status, the emails and the log line belong together. In a transaction either all of
        // them are saved or none, so an event can never be cancelled without its emails.
        $pdo->beginTransaction();

        // The rules again, in the query itself, because something may have changed since the page was opened
        $statement = $pdo->prepare("UPDATE events
                                    SET status = 'cancelled', cancel_reason = :reason, cancelled_at = :cancelled_at
                                    WHERE event_id = :event_id
                                      AND organiser_id = :organiser_id
                                      AND status IN ('draft', 'pending', 'published')
                                      AND NOT EXISTS (SELECT 1 FROM attendance a
                                                      JOIN sessions s ON s.session_id = a.session_id
                                                      WHERE s.event_id = events.event_id)");
        $statement->execute(array(
            'reason' => $reason,
            'cancelled_at' => $now,
            'event_id' => $eventId,
            'organiser_id' => $currentUser['id'],
        ));

        if ($statement->rowCount() !== 1) {
            $pdo->rollBack();
            redirect('organiser-events.php?not_cancelled=1');
        }

        $lines = array(
            'We are sorry, "' . $event['title'] . '" has been cancelled. You do not need to do anything.',
            'Reason: ' . $reason,
        );
        $people = queue_email_to_registered($pdo, $eventId, 'event_cancelled', 'Cancelled: ' . $event['title'],
            $lines, 'Open the event', 'event.php?id=' . $eventId);

        log_activity($pdo, $currentUser['id'], 'Event cancelled', '"' . $event['title'] . '", ' . $people . ' registered. Reason: ' . $reason);

        $pdo->commit();
        redirect('organiser-events.php?cancelled=' . $people);
    }
}

$pageTitle = 'Cancel event';
require __DIR__ . '/includes/header.php';
?>

<div class="row justify-content-center">
  <div class="col-lg-7">
    <h1 class="h3 mb-3">Cancel "<?php echo e($event['title']); ?>"</h1>

    <div class="alert alert-warning">
      <?php if ((int) $event['registered_count'] === 0) { ?>
        Nobody has registered for this event.
      <?php } else { ?>
        <strong><?php echo e($event['registered_count']); ?></strong> registered so far. Each person will get an email with your reason.
      <?php } ?>
      A cancelled event cannot be opened again.
    </div>

    <div class="card shadow-sm">
      <div class="card-body p-4">
        <form method="post" action="event-cancel.php?id=<?php echo e($eventId); ?>" novalidate>
          <?php echo csrf_field(); ?>
          <div class="mb-3">
            <label for="cancel_reason" class="form-label">Reason</label>
            <textarea id="cancel_reason" name="cancel_reason" rows="3" maxlength="500"
                      class="form-control <?php if (isset($errors['cancel_reason'])) { echo 'is-invalid'; } ?>"><?php echo e($reason); ?></textarea>
            <?php if (isset($errors['cancel_reason'])) { ?>
              <div class="invalid-feedback"><?php echo e($errors['cancel_reason']); ?></div>
            <?php } ?>
          </div>
          <button type="submit" class="btn btn-danger">Cancel this event</button>
          <a href="organiser-events.php" class="btn btn-outline-secondary">Keep the event</a>
        </form>
      </div>
    </div>
  </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
