<?php
// session-form.php: add a session to an event, or edit a session (CRUD 2: Create and Update).
//   session-form.php?event_id=4   adds a new session to event 4
//   session-form.php?id=7         edits session 7

require_once __DIR__ . '/includes/init.php';
require_once __DIR__ . '/includes/events.php';   // record_event_change()
require_role('organiser');

$currentUser = current_user();
$pdo = db();

$sessionId = 0;
if (isset($_GET['id'])) {
    $sessionId = (int) $_GET['id'];
}

$eventId = 0;
if (isset($_GET['event_id'])) {
    $eventId = (int) $_GET['event_id'];
}

// Starting values for an empty form
$title = '';
$startTime = '';   // datetime-local format, for example 2026-12-05T09:00
$endTime = '';
$errors = array();

if ($sessionId > 0) {
    // Edit: load the session, but only if its event belongs to this organiser
    $statement = $pdo->prepare('SELECT s.session_id, s.event_id, s.title, s.start_time, s.end_time
                                FROM sessions s
                                JOIN events e ON e.event_id = s.event_id
                                WHERE s.session_id = :session_id AND e.organiser_id = :organiser_id');
    $statement->execute(array('session_id' => $sessionId, 'organiser_id' => $currentUser['id']));
    $existing = $statement->fetch();

    if ($existing === false) {
        show_not_found('Session not found.');
    }

    // In edit mode the event comes from the database, not from the address
    $eventId = (int) $existing['event_id'];

    // On the first visit, fill the form with the saved values
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        $title = $existing['title'];
        // strtotime() turns the database text into seconds since 1970,
        // then date() writes those seconds in the datetime-local format (2026-12-05T09:00)
        $timestamp = strtotime($existing['start_time']);
        $startTime = date('Y-m-d\TH:i', $timestamp);

        $timestamp = strtotime($existing['end_time']);
        $endTime = date('Y-m-d\TH:i', $timestamp);
    }
}

// Load the event (for its title and registration deadline), only if it belongs to this organiser
$statement = $pdo->prepare('SELECT event_id, title, registration_deadline, status
                            FROM events
                            WHERE event_id = :event_id AND organiser_id = :organiser_id');
$statement->execute(array('event_id' => $eventId, 'organiser_id' => $currentUser['id']));
$event = $statement->fetch();

if ($event === false) {
    show_not_found('Event not found.');
}

// The certificates of a completed event depend on its sessions, so they can no longer change
if ($event['status'] === 'completed' || $event['status'] === 'cancelled') {
    redirect('organiser-events.php?locked=1');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // 1. Read the form. post_value() reads one field; trim() removes spaces at the start and end.
    $title = post_value('title');
    $title = trim($title);
    $startTime = post_value('start_time');
    $startTime = trim($startTime);
    $endTime = post_value('end_time');
    $endTime = trim($endTime);

    // 2. Check every field (FR-05)
    if ($title === '') {
        $errors['title'] = 'Please enter a session title.';
    } elseif (mb_strlen($title) > 150) {
        $errors['title'] = 'The title can be at most 150 characters.';
    }

    $startDate = parse_datetime_local($startTime);
    $deadlineDate = new DateTime($event['registration_deadline']);

    if ($startTime === '') {
        $errors['start_time'] = 'Please choose when the session starts.';
    } elseif ($startDate === false) {
        $errors['start_time'] = 'Please choose a valid date and time.';
    } elseif ($startDate <= $deadlineDate) {
        $closesAt = format_datetime($event['registration_deadline']);
        $errors['start_time'] = 'The session must start after registration closes (' . $closesAt . ').';
    }

    $endDate = parse_datetime_local($endTime);

    if ($endTime === '') {
        $errors['end_time'] = 'Please choose when the session ends.';
    } elseif ($endDate === false) {
        $errors['end_time'] = 'Please choose a valid date and time.';
    } elseif ($startDate !== false && $endDate <= $startDate) {   // compare only when the start time was valid
        $errors['end_time'] = 'The session must end after it starts.';
    }

    // 2b. The new times must not overlap another session of this event
    if (count($errors) === 0) {

        // The database stores dates as 2026-12-05 09:00:00
        $startText = $startDate->format('Y-m-d H:i:s');
        $endText = $endDate->format('Y-m-d H:i:s');

        // Two sessions overlap when one starts before the other ends AND ends after the other starts.
        // session_id <> :session_id leaves out the session being edited (0 when adding a new one).
        $statement = $pdo->prepare('SELECT title
                                    FROM sessions
                                    WHERE event_id = :event_id
                                      AND session_id <> :session_id
                                      AND start_time < :new_end
                                      AND end_time > :new_start
                                    LIMIT 1');
        $statement->execute(array(
            'event_id' => $eventId,
            'session_id' => $sessionId,
            'new_start' => $startText,
            'new_end' => $endText,
        ));
        $clash = $statement->fetch();

        if ($clash !== false) {
            $errors['start_time'] = 'These times overlap the session "' . $clash['title'] . '".';
        }
    }

    // 3. No errors: save the session and its change note together, in one transaction
    if (count($errors) === 0) {
        $pdo->beginTransaction();

        if ($sessionId > 0) {
            // Edit an existing session of this event
            $statement = $pdo->prepare('UPDATE sessions
                                        SET title = :title, start_time = :start_time, end_time = :end_time
                                        WHERE session_id = :session_id AND event_id = :event_id');
            $statement->execute(array(
                'title' => $title,
                'start_time' => $startText,
                'end_time' => $endText,
                'session_id' => $sessionId,
                'event_id' => $eventId,
            ));
        } else {
            // Add a new session to this event
            $statement = $pdo->prepare('INSERT INTO sessions (event_id, title, start_time, end_time)
                                        VALUES (:event_id, :title, :start_time, :end_time)');
            $statement->execute(array(
                'event_id' => $eventId,
                'title' => $title,
                'start_time' => $startText,
                'end_time' => $endText,
            ));
        }

        // An approved event goes back to the admin when its sessions change (FR-29)
        $times = ' (' . format_datetime($startText) . ' to ' . format_datetime($endText) . ')';
        if ($sessionId === 0) {
            record_event_change($pdo, $eventId, 'New session: "' . $title . '"' . $times);
        } elseif ($existing['title'] !== $title || $existing['start_time'] !== $startText || $existing['end_time'] !== $endText) {
            record_event_change($pdo, $eventId, 'Session "' . $existing['title'] . '" is now "' . $title . '"' . $times);
        }

        $pdo->commit();

        // Back to the event editor, where the Sessions list shows the change
        redirect('event-form.php?id=' . $eventId . '&session_saved=1');
    }
}
?>

<?php
$pageTitle = 'Add session';
if ($sessionId > 0) {
    $pageTitle = 'Edit session';
}
require __DIR__ . '/includes/header.php';

// Keep the right id in the address when the form is submitted
$formAction = 'session-form.php?event_id=' . $eventId;
if ($sessionId > 0) {
    $formAction = 'session-form.php?id=' . $sessionId;
}
?>

<div class="row justify-content-center">
  <div class="col-lg-6">
    <h1 class="h3 mb-1"><?php echo e($pageTitle); ?></h1>
    <p class="text-muted mb-3">
      Event: <?php echo e($event['title']); ?><br>
      Registration closes <?php echo e(format_datetime($event['registration_deadline'])); ?>
    </p>

    <div class="card shadow-sm">
      <div class="card-body p-4">
        <form method="post" action="<?php echo e($formAction); ?>" novalidate>
          <?php echo csrf_field(); ?>

          <!-- Session title -->
          <div class="mb-3">
            <label for="title" class="form-label">Session title</label>
            <input type="text" id="title" name="title" maxlength="150"
                   class="form-control <?php if (isset($errors['title'])) { echo 'is-invalid'; } ?>"
                   value="<?php echo e($title); ?>">
            <?php if (isset($errors['title'])) { ?>
              <div class="invalid-feedback"><?php echo e($errors['title']); ?></div>
            <?php } ?>
          </div>

          <div class="row">
            <!-- Start -->
            <div class="col-md-6 mb-3">
              <label for="start_time" class="form-label">Starts</label>
              <input type="datetime-local" id="start_time" name="start_time"
                     class="form-control <?php if (isset($errors['start_time'])) { echo 'is-invalid'; } ?>"
                     value="<?php echo e($startTime); ?>">
              <?php if (isset($errors['start_time'])) { ?>
                <div class="invalid-feedback"><?php echo e($errors['start_time']); ?></div>
              <?php } ?>
            </div>

            <!-- End -->
            <div class="col-md-6 mb-3">
              <label for="end_time" class="form-label">Ends</label>
              <input type="datetime-local" id="end_time" name="end_time"
                     class="form-control <?php if (isset($errors['end_time'])) { echo 'is-invalid'; } ?>"
                     value="<?php echo e($endTime); ?>">
              <?php if (isset($errors['end_time'])) { ?>
                <div class="invalid-feedback"><?php echo e($errors['end_time']); ?></div>
              <?php } ?>
            </div>
          </div>

          <div class="d-flex gap-2">
            <button type="submit" class="btn btn-primary">Save session</button>
            <a href="event-form.php?id=<?php echo e($eventId); ?>" class="btn btn-outline-secondary">Cancel</a>
          </div>
        </form>
      </div>
    </div>
  </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
