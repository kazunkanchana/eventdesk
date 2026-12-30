<?php
// event-form.php: create a new event, or edit an existing one (CRUD 1: Create and Update).
// A new event also gets its date and time here. They are saved as its first session (FR-05), so the
// organiser of a one-day event has nothing more to add.
// In edit mode the page also lists the event's sessions (CRUD 2: Read) and lets the organiser submit it for approval (FR-06, FR-28).

require_once __DIR__ . '/includes/init.php';
require_once __DIR__ . '/includes/events.php';   // event_changes(), record_event_change()
require_role('organiser');

$currentUser = current_user();

// The attendance rule choices (FR-04). A dropdown keeps the value to a few sensible options.
// They are text, so the check below can compare them exactly.
$attendanceOptions = array('50', '60', '70', '75', '80', '90', '100');

// Starting values for an empty form
$title = '';
$description = '';
$venue = '';
$capacity = '';
$deadline = '';        // the format a datetime-local box uses, for example 2026-12-01T17:00
$attendancePct = '75';
$startTime = '';       // only used for a new event
$endTime = '';
$errors = array();

// One database connection for the whole page
$pdo = db();

// Edit mode: event-form.php?id=3 edits event 3. Without an id, the page creates a new event.
$eventId = 0;
if (isset($_GET['id'])) {
    $eventId = (int) $_GET['id'];   // (int) turns the text into a whole number; anything odd becomes 0
}

if ($eventId > 0) {
    // Load the event, but only if it belongs to this organiser
    $statement = $pdo->prepare('SELECT * FROM events
                                WHERE event_id = :event_id AND organiser_id = :organiser_id');
    $statement->execute(array('event_id' => $eventId, 'organiser_id' => $currentUser['id']));
    $event = $statement->fetch();

    if ($event === false) {
        // Not found, or it belongs to someone else: the same message for both
        http_response_code(404);
        $pageTitle = 'Event not found';
        require __DIR__ . '/includes/header.php';
        echo '<div class="alert alert-warning">Event not found.</div>';
        require __DIR__ . '/includes/footer.php';
        exit;
    }

    // The certificates of a completed event depend on its sessions and its attendance rule,
    // and a cancelled event is finished
    if ($event['status'] === 'completed' || $event['status'] === 'cancelled') {
        redirect('organiser-events.php?locked=1');
    }

    // On the first visit, fill the form with the saved values.
    // (After a submit, the form keeps what the organiser typed instead.)
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        $title = $event['title'];
        $description = $event['description'];
        $venue = $event['venue'];
        $capacity = (string) $event['capacity'];
        $timestamp = strtotime($event['registration_deadline']);   // database text -> seconds since 1970
        $deadline = date('Y-m-d\TH:i', $timestamp);               // seconds -> the datetime-local format
        $attendancePct = (string) $event['min_attendance_pct'];
    }
}

// In edit mode, load this event's sessions for the Sessions card (CRUD 2: Read).
// The event's owner has already been checked above.
$sessions = array();
if ($eventId > 0) {
    $statement = $pdo->prepare('SELECT session_id, title, start_time, end_time
                                FROM sessions
                                WHERE event_id = :event_id
                                ORDER BY start_time');
    $statement->execute(array('event_id' => $eventId));
    $sessions = $statement->fetchAll();
}

// Messages sent back after saving a new event, and from the session pages
$sessionMessage = '';
$sessionMessageType = 'success';
if (isset($_GET['created'])) {
    $sessionMessage = 'The event has been saved as a draft. If it runs over several days, add a session for each day. Then submit it for approval.';
}
if (isset($_GET['session_saved'])) {
    $sessionMessage = 'The session has been saved.';
}
if (isset($_GET['session_deleted'])) {
    $sessionMessage = 'The session has been deleted.';
}
if (isset($_GET['session_not_deleted'])) {
    $sessionMessage = 'That session could not be deleted because attendance has already been recorded for it.';
    $sessionMessageType = 'warning';
}

if (isset($_GET['last_session'])) {
    $sessionMessage = 'This is the only session, so it cannot be deleted. Add another session first, or edit this one.';
    $sessionMessageType = 'warning';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // 1. Read the form. post_value() reads one field; trim() removes spaces at the start and end.
    $title = post_value('title');
    $title = trim($title);
    $description = post_value('description');
    $description = trim($description);
    $venue = post_value('venue');
    $venue = trim($venue);
    $capacity = post_value('capacity');
    $capacity = trim($capacity);
    $deadline = post_value('registration_deadline');
    $deadline = trim($deadline);
    $attendancePct = post_value('min_attendance_pct');

    // 2. Check every field on the server (FR-04)
    if ($title === '') {
        $errors['title'] = 'Please enter a title.';
    } elseif (mb_strlen($title) > 150) {
        $errors['title'] = 'The title can be at most 150 characters.';
    }

    if (mb_strlen($description) > 2000) {
        $errors['description'] = 'The description can be at most 2,000 characters.';
    }

    if ($venue === '') {
        $errors['venue'] = 'Please enter the venue.';
    } elseif (mb_strlen($venue) > 150) {
        $errors['venue'] = 'The venue can be at most 150 characters.';
    }

    // Capacity must be a whole number from 1 to 10,000.
    // filter_var() gives back the number, or false if the text is not a whole number in that range.
    $capacityRules = array(
        'options' => array('min_range' => 1, 'max_range' => 10000)
    );
    $capacityNumber = filter_var($capacity, FILTER_VALIDATE_INT, $capacityRules);
    if ($capacityNumber === false) {
        $errors['capacity'] = 'Capacity must be a whole number between 1 and 10,000.';
    }

    // The deadline must be a real date and time, and in the future
    // parse_datetime_local() (in helpers.php) gives back a DateTime, or false if the date is not real
    $deadlineDate = parse_datetime_local($deadline);
    $now = new DateTime();   // the current date and time

    // A deadline that has passed is fine if the organiser did not touch it. Otherwise nobody could
    // correct the venue of an event after its registration has closed.
    $deadlineIsUnchanged = false;
    if ($eventId > 0 && $deadlineDate !== false) {
        if ($deadlineDate->format('Y-m-d H:i:s') === $event['registration_deadline']) {
            $deadlineIsUnchanged = true;
        }
    }

    if ($deadline === '') {
        $errors['registration_deadline'] = 'Please choose the registration deadline.';
    } elseif ($deadlineDate === false) {
        $errors['registration_deadline'] = 'Please choose a valid date and time.';
    } elseif ($deadlineDate <= $now && $deadlineIsUnchanged === false) {
        $errors['registration_deadline'] = 'The registration deadline must be in the future.';
    }

    // Registration has to close before the first session starts. $sessions was loaded above, earliest first.
    if (isset($errors['registration_deadline']) === false && count($sessions) > 0) {
        $problem = deadline_problem($deadlineDate->format('Y-m-d H:i:s'), $sessions[0]['start_time']);
        if ($problem !== '') {
            $errors['registration_deadline'] = $problem;
        }
    }

    // A new event also needs its date and time. Later they are changed in the Sessions list, like any session.
    if ($eventId === 0) {
        $startTime = post_value('start_time');
        $startTime = trim($startTime);
        $endTime = post_value('end_time');
        $endTime = trim($endTime);
        $startDate = parse_datetime_local($startTime);
        $endDate = parse_datetime_local($endTime);

        if ($startTime === '') {
            $errors['start_time'] = 'Please choose when the event starts.';
        } elseif ($startDate === false) {
            $errors['start_time'] = 'Please choose a valid date and time.';
        } elseif ($startDate <= $now) {
            $errors['start_time'] = 'The event must start in the future.';
        } elseif ($deadlineDate !== false && $startDate <= $deadlineDate) {   // compare only when the deadline was valid
            $errors['start_time'] = 'The event must start after registration closes.';
        }

        if ($endTime === '') {
            $errors['end_time'] = 'Please choose when the event ends.';
        } elseif ($endDate === false) {
            $errors['end_time'] = 'Please choose a valid date and time.';
        } elseif ($startDate !== false && $endDate <= $startDate) {
            $errors['end_time'] = 'The event must end after it starts.';
        }
    }

    // The capacity cannot go below the number of people who already have a place
    if ($eventId > 0 && $capacityNumber !== false) {
        $statement = $pdo->prepare("SELECT COUNT(*) FROM registrations
                                    WHERE event_id = :event_id AND status = 'registered'");
        $statement->execute(array('event_id' => $eventId));
        $registeredCount = (int) $statement->fetchColumn();
        if ($capacityNumber < $registeredCount) {
            $errors['capacity'] = $registeredCount . ' people are already registered, so the capacity cannot be lower than that.';
        }
    }

    // The attendance rule must be exactly one of the dropdown choices
    // in_array() with true at the end compares exactly, so '75' matches but 75.0 or ' 75' do not
    if (in_array($attendancePct, $attendanceOptions, true) === false) {
        $errors['min_attendance_pct'] = 'Please choose the minimum attendance from the list.';
        $attendancePct = '75';
    }

    // 3. No errors: save the event
    if (count($errors) === 0) {

        // The database stores dates as 2026-12-01 17:00:00
        $deadlineText = $deadlineDate->format('Y-m-d H:i:s');

        if ($eventId > 0) {
            // Edit: update the existing event. organiser_id is in the WHERE again,
            // so even a tampered request can only ever change the owner's own row.
            $sql = 'UPDATE events
                    SET title = :title, description = :description, venue = :venue,
                        capacity = :capacity, registration_deadline = :deadline,
                        min_attendance_pct = :attendance
                    WHERE event_id = :event_id AND organiser_id = :organiser_id';

            // The new values and the change note belong together, so they are saved in one transaction.
            // If anything fails before commit(), MySQL undoes all of it.
            $pdo->beginTransaction();
            $statement = $pdo->prepare($sql);
            $statement->execute(array(
                'title' => $title,
                'description' => $description,
                'venue' => $venue,
                'capacity' => $capacityNumber,
                'deadline' => $deadlineText,
                'attendance' => $attendancePct,
                'event_id' => $eventId,
                'organiser_id' => $currentUser['id'],
            ));

            // An approved event goes back to the admin, but only if something is really different (FR-29)
            $newValues = array(
                'title' => $title,
                'description' => $description,
                'venue' => $venue,
                'capacity' => $capacityNumber,
                'registration_deadline' => $deadlineText,
                'min_attendance_pct' => $attendancePct,
            );
            $changes = event_changes($event, $newValues);   // $event still holds the old values
            foreach ($changes as $change) {
                record_event_change($pdo, $eventId, $change);
            }
            $pdo->commit();

            if ($event['status'] === 'published' && count($changes) > 0) {
                redirect('organiser-events.php?resubmitted=1');
            }
            redirect('organiser-events.php?updated=1');

        } else {
            // New: insert a new event. New events always start as drafts (FR-06).
            $sql = 'INSERT INTO events (organiser_id, title, description, venue, capacity,
                                        registration_deadline, min_attendance_pct)
                    VALUES (:organiser_id, :title, :description, :venue, :capacity,
                            :deadline, :attendance)';

            // The event and its first session are saved together. If the second INSERT fails, MySQL
            // undoes the first one too, so there is never an event without its date.
            $pdo->beginTransaction();
            $statement = $pdo->prepare($sql);
            $statement->execute(array(
                'organiser_id' => $currentUser['id'],   // from the session, never from the form
                'title' => $title,
                'description' => $description,
                'venue' => $venue,
                'capacity' => $capacityNumber,
                'deadline' => $deadlineText,
                'attendance' => $attendancePct,
            ));

            $newEventId = (int) $pdo->lastInsertId();   // the id MySQL gave to the event we just saved

            $statement = $pdo->prepare('INSERT INTO sessions (event_id, title, start_time, end_time)
                                        VALUES (:event_id, :title, :start_time, :end_time)');
            $statement->execute(array(
                'event_id' => $newEventId,
                'title' => 'Session 1',
                'start_time' => $startDate->format('Y-m-d H:i:s'),
                'end_time' => $endDate->format('Y-m-d H:i:s'),
            ));
            $pdo->commit();

            // Open the saved event, where more sessions can be added and the Submit button is
            redirect('event-form.php?id=' . $newEventId . '&created=1#sessions');
        }
    }
}
?>


<?php
$pageTitle = 'New event';
if ($eventId > 0) {
    $pageTitle = 'Edit event';
}
require __DIR__ . '/includes/header.php';
?>

<div class="row justify-content-center">
  <div class="col-lg-8">
    <h1 class="h3 mb-3"><?php echo e($pageTitle); ?></h1>

    <?php if ($eventId > 0 && $event['status'] === 'published') { ?>
      <div class="alert alert-warning">
        This event is published. If you change the event or its sessions, it goes back to the admin and
        leaves the Events page until it is approved again. People who are already registered keep their place.
      </div>
    <?php } ?>
    <?php if ($eventId > 0 && $event['status'] === 'pending') { ?>
      <div class="alert alert-info">This event is waiting for the admin's approval.</div>
    <?php } ?>
    <?php if ($eventId > 0 && $event['status'] === 'draft' && $event['review_note'] !== null) { ?>
      <div class="alert alert-warning">
        The admin sent this event back: <?php echo e($event['review_note']); ?><br>
        Please make the change and submit it again.
      </div>
    <?php } ?>

    <div class="card shadow-sm mb-4">
      <div class="card-body p-4">
        <form method="post" action="event-form.php<?php if ($eventId > 0) { echo '?id=' . e($eventId); } ?>" novalidate>
          <?php echo csrf_field(); ?>

          <!-- Title -->
          <div class="mb-3">
            <label for="title" class="form-label">Title</label>
            <input type="text" id="title" name="title" maxlength="150"
                   class="form-control <?php if (isset($errors['title'])) { echo 'is-invalid'; } ?>"
                   value="<?php echo e($title); ?>">
            <?php if (isset($errors['title'])) { ?>
              <div class="invalid-feedback"><?php echo e($errors['title']); ?></div>
            <?php } ?>
          </div>

          <!-- Description (optional) -->
          <div class="mb-3">
            <label for="description" class="form-label">Description <span class="text-muted">(optional)</span></label>
            <textarea id="description" name="description" rows="3" maxlength="2000"
                      class="form-control <?php if (isset($errors['description'])) { echo 'is-invalid'; } ?>"><?php echo e($description); ?></textarea>
            <?php if (isset($errors['description'])) { ?>
              <div class="invalid-feedback"><?php echo e($errors['description']); ?></div>
            <?php } ?>
          </div>

          <!-- Venue -->
          <div class="mb-3">
            <label for="venue" class="form-label">Venue</label>
            <input type="text" id="venue" name="venue" maxlength="150"
                   class="form-control <?php if (isset($errors['venue'])) { echo 'is-invalid'; } ?>"
                   value="<?php echo e($venue); ?>">
            <?php if (isset($errors['venue'])) { ?>
              <div class="invalid-feedback"><?php echo e($errors['venue']); ?></div>
            <?php } ?>
          </div>

          <?php if ($eventId === 0) { ?>
            <!-- Date and time of a new event. They become its first session. -->
            <div class="row">
              <div class="col-md-6 mb-3">
                <label for="start_time" class="form-label">Starts</label>
                <input type="datetime-local" id="start_time" name="start_time"
                       class="form-control <?php if (isset($errors['start_time'])) { echo 'is-invalid'; } ?>"
                       value="<?php echo e($startTime); ?>">
                <?php if (isset($errors['start_time'])) { ?>
                  <div class="invalid-feedback"><?php echo e($errors['start_time']); ?></div>
                <?php } ?>
              </div>
              <div class="col-md-6 mb-3">
                <label for="end_time" class="form-label">Ends</label>
                <input type="datetime-local" id="end_time" name="end_time"
                       class="form-control <?php if (isset($errors['end_time'])) { echo 'is-invalid'; } ?>"
                       value="<?php echo e($endTime); ?>">
                <?php if (isset($errors['end_time'])) { ?>
                  <div class="invalid-feedback"><?php echo e($errors['end_time']); ?></div>
                <?php } ?>
              </div>
              <p class="form-text mt-0 mb-3">For an event over several days, enter the first day here. You can add the other days after saving.</p>
            </div>
          <?php } ?>

          <div class="row">
            <!-- Capacity -->
            <div class="col-md-3 mb-3">
              <label for="capacity" class="form-label">Capacity</label>
              <input type="number" id="capacity" name="capacity" min="1" max="10000"
                     class="form-control <?php if (isset($errors['capacity'])) { echo 'is-invalid'; } ?>"
                     value="<?php echo e($capacity); ?>">
              <?php if (isset($errors['capacity'])) { ?>
                <div class="invalid-feedback"><?php echo e($errors['capacity']); ?></div>
              <?php } ?>
            </div>

            <!-- Registration deadline -->
            <div class="col-md-5 mb-3">
              <label for="registration_deadline" class="form-label">Registration deadline</label>
              <input type="datetime-local" id="registration_deadline" name="registration_deadline"
                     class="form-control <?php if (isset($errors['registration_deadline'])) { echo 'is-invalid'; } ?>"
                     value="<?php echo e($deadline); ?>">
              <?php if (isset($errors['registration_deadline'])) { ?>
                <div class="invalid-feedback"><?php echo e($errors['registration_deadline']); ?></div>
              <?php } ?>
            </div>

            <!-- Minimum attendance (dropdown) -->
            <div class="col-md-4 mb-3">
              <label for="min_attendance_pct" class="form-label">Minimum attendance</label>
              <select id="min_attendance_pct" name="min_attendance_pct"
                      class="form-select <?php if (isset($errors['min_attendance_pct'])) { echo 'is-invalid'; } ?>">
                <?php foreach ($attendanceOptions as $option) { ?>
                  <option value="<?php echo e($option); ?>" <?php if ($option === $attendancePct) { echo 'selected'; } ?>>
                    <?php echo e($option); ?>% of sessions
                  </option>
                <?php } ?>
              </select>
              <?php if (isset($errors['min_attendance_pct'])) { ?>
                <div class="invalid-feedback"><?php echo e($errors['min_attendance_pct']); ?></div>
              <?php } ?>
              <!-- With one session, every percentage rounds up to 1 of 1 (see meets_attendance_rule() in attendance.php) -->
              <div class="form-text">For a one-day event, this means the person must attend.</div>
            </div>
          </div>

          <div class="d-flex gap-2">
            <button type="submit" class="btn btn-primary">
                <?php if ($eventId > 0) { echo 'Save changes'; } else { echo 'Save as draft'; } ?>
            </button>
            <a href="organiser-events.php" class="btn btn-outline-secondary">Cancel</a>
          </div>
        </form>
      </div>
    </div>

    <?php if ($eventId > 0) { ?>
    <!-- Sessions (CRUD 2). Shown once the event has been saved. -->
    <div class="card shadow-sm" id="sessions">
      <div class="card-body p-4">
        <div class="d-flex justify-content-between align-items-center mb-3">
          <h2 class="h5 mb-0">Sessions</h2>
          <a href="session-form.php?event_id=<?php echo e($eventId); ?>" class="btn btn-sm btn-primary">Add session</a>
        </div>

        <?php if ($sessionMessage !== '') { ?>
          <div class="alert alert-<?php echo $sessionMessageType; ?>"><?php echo e($sessionMessage); ?></div>
        <?php } ?>

        <?php if (count($sessions) === 0) { ?>
          <p class="text-muted mb-0">No sessions yet. An event needs at least one session before it can be submitted.</p>
        <?php } else { ?>
          <table class="table table-stack align-middle mb-0">
            <thead class="table-light">
              <tr>
                <th>Session</th>
                <th>Starts</th>
                <th>Ends</th>
                <th class="text-end">Actions</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($sessions as $sessionRow) { ?>
                <tr>
                  <td><?php echo e($sessionRow['title']); ?></td>
                  <td><?php echo e(format_datetime($sessionRow['start_time'])); ?></td>
                  <td><?php echo e(format_datetime($sessionRow['end_time'])); ?></td>
                  <td class="text-end">
                    <a href="session-form.php?id=<?php echo e($sessionRow['session_id']); ?>" class="btn btn-sm btn-outline-primary">Edit</a>
                    <form method="post" action="session-delete.php" class="d-inline"
                          onsubmit="return confirm('Delete this session?');">
                      <?php echo csrf_field(); ?>
                      <input type="hidden" name="session_id" value="<?php echo e($sessionRow['session_id']); ?>">
                      <button type="submit" class="btn btn-sm btn-outline-danger">Delete</button>
                    </form>
                  </td>
                </tr>
              <?php } ?>
            </tbody>
          </table>
        <?php } ?>

        <!-- Submit for approval (FR-28): only for a draft that has at least one session -->
        <?php if ($event['status'] === 'draft' && count($sessions) > 0) { ?>
          <form method="post" action="event-publish.php" class="mt-3"
                onsubmit="return confirm('Submit this event? The admin will check it before participants can see it.');">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="event_id" value="<?php echo e($eventId); ?>">
            <button type="submit" class="btn btn-success">Submit for approval</button>
          </form>
        <?php } ?>
      </div>
    </div>
    <?php } ?>
  </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>