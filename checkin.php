<?php
// checkin.php: the organiser's check-in screen for one event, designed for a phone (FR-14).
// PHP builds the page once. After that, the JavaScript in assets/js/checkin.js runs the camera
// and sends each QR code it reads to checkin-scan.php (the check-in API) without reloading the page.

require_once __DIR__ . '/includes/init.php';
require_once __DIR__ . '/includes/attendance.php';   // check_in_problem()
require_role('organiser');

$currentUser = current_user();
$pdo = db();

$eventId = 0;
if (isset($_GET['event_id'])) {
    $eventId = (int) $_GET['event_id'];
}

// Load the event, but only if it belongs to this organiser
$statement = $pdo->prepare("SELECT e.event_id, e.title, e.status,
                                   (SELECT COUNT(*) FROM registrations r
                                     WHERE r.event_id = e.event_id AND r.status = 'registered') AS registered_count
                            FROM events e
                            WHERE e.event_id = :event_id AND e.organiser_id = :organiser_id");
$statement->execute(array('event_id' => $eventId, 'organiser_id' => $currentUser['id']));
$event = $statement->fetch();

if ($event === false) {
    show_not_found('Event not found. Open check-in from the My events page.');
}

// The sessions of this event, each with how many people are already checked in to it.
// The count is a subquery on the attendance table, like registered_count above.
$statement = $pdo->prepare('SELECT s.session_id, s.title, s.start_time, s.end_time,
                                   (SELECT COUNT(*) FROM attendance a
                                     WHERE a.session_id = s.session_id) AS checked_in_count
                            FROM sessions s
                            WHERE s.event_id = :event_id
                            ORDER BY s.start_time');
$statement->execute(array('event_id' => $eventId));
$sessions = $statement->fetchAll();

// Check-in is open only on the day of a session. Choose today's session when the page opens (the first
// one that has not ended yet), so the organiser does not have to look for it.
$now = date('Y-m-d H:i:s');
$selectedSession = null;
$openToday = false;
foreach ($sessions as $sessionRow) {
    if ($selectedSession === null) {
        $selectedSession = $sessionRow;   // the first session, in case none of them is today
    }
    $problem = check_in_problem($sessionRow['start_time'], $sessionRow['end_time'], $now);
    if ($problem === '') {
        $openToday = true;
        $selectedSession = $sessionRow;
        if ($sessionRow['end_time'] >= $now) {
            break;   // this one is running or still to come today
        }
    }
}

// Everyone registered for this event, for the manual check-in list (FR-16): people who forgot or
// cannot show their QR code. Cancelled registrations are left out, because the API would refuse them.
$statement = $pdo->prepare("SELECT u.full_name, u.email, r.qr_token
                            FROM registrations r
                            JOIN users u ON u.user_id = r.user_id
                            WHERE r.event_id = :event_id AND r.status = 'registered'
                            ORDER BY u.full_name");
$statement->execute(array('event_id' => $eventId));
$participants = $statement->fetchAll();

$pageTitle = 'Check-in';
require __DIR__ . '/includes/header.php';
?>

<div class="row justify-content-center">
  <div class="col-12 col-sm-9 col-md-6 col-lg-4">

    <h1 class="h3 mb-1">Check-in</h1>
    <p class="text-muted small mb-3"><?php echo e($event['title']); ?></p>

    <?php if ($event['status'] !== 'published' && $event['status'] !== 'pending') { ?>

      <div class="alert alert-warning">Check-in is only open for a published event.</div>

    <?php } elseif (count($sessions) === 0) { ?>

      <div class="alert alert-warning">This event has no sessions yet. Add sessions before checking people in.</div>

    <?php } else { ?>

      <?php if ($openToday === false) { ?>
        <div class="alert alert-info small">No session of this event is today. Check-in opens on the day of each session.</div>
      <?php } ?>

      <!-- Session picker (real sessions of this event). The JavaScript reads the chosen value
           and sends it to the API with every scan, so the person is checked in to this session.
           data-checked-in carries each session's count to the JavaScript (read there as dataset.checkedIn). -->
      <label for="session_id" class="form-label fw-semibold">Session</label>
      <select id="session_id" class="form-select mb-3">
        <?php $number = 1; ?>
        <?php foreach ($sessions as $sessionRow) { ?>
          <option value="<?php echo e($sessionRow['session_id']); ?>"
                  data-checked-in="<?php echo e($sessionRow['checked_in_count']); ?>"
                  <?php if ($sessionRow['session_id'] === $selectedSession['session_id']) { echo 'selected'; } ?>>
            <?php echo $number; ?>. <?php echo e($sessionRow['title']); ?>
            (<?php echo e(format_datetime($sessionRow['start_time'])); ?>)
          </option>
          <?php $number = $number + 1; ?>
        <?php } ?>
      </select>

      <!-- Camera area: html5-qrcode draws the camera view inside this div -->
      <div id="reader" class="mb-3"></div>

      <!-- Result of the last scan. checkin.js replaces the text and the colour after each answer.
           aria-live="polite" makes screen readers read out the new result when it changes. -->
      <div id="scan-result" class="alert alert-secondary mb-3" aria-live="polite">
        <div class="h5 mb-1">Ready to scan</div>
        <div>Choose the session, start the camera and point it at a participant's QR code.</div>
      </div>

      <!-- Live count. PHP fills in the first session's number; checkin.js changes it when another
           session is chosen and adds one after each successful scan, without reloading the page. -->
      <p class="fw-semibold">
        <span id="checked-in-count"><?php echo e($selectedSession['checked_in_count']); ?></span>
        of <?php echo e($event['registered_count']); ?> checked in for this session.
        <a id="attendance-link" class="small fw-normal"
           href="session-attendance.php?session_id=<?php echo e($selectedSession['session_id']); ?>">See the list or undo a mistake</a>
      </p>

      <!-- Manual check-in (FR-16): type part of a name or email, then press Check in next to the person.
           The list is filtered in the browser as you type, so there is no Find button and no page reload. -->
      <h2 class="h6">Manual check-in</h2>
      <label for="manual-search" class="visually-hidden">Search name or email</label>
      <input type="search" id="manual-search" class="form-control mb-2"
             placeholder="Search name or email" autocomplete="off">

      <!-- Every registered person is in this list, hidden (d-none) until the search matches them.
           data-search holds the name and email in small letters, so the search ignores capital letters.
           The button carries the person's QR token, and checkin.js sends it to the same API as the camera,
           with method=manual. The organiser can only open this page for an event they own (checked at the
           top), and could check these people in anyway, so the tokens give them nothing new. -->
      <ul id="manual-list" class="list-group mb-2">
        <?php foreach ($participants as $person) { ?>
          <?php $searchText = mb_strtolower($person['full_name'] . ' ' . $person['email'], 'UTF-8'); ?>
          <li class="list-group-item d-flex justify-content-between align-items-center gap-2 d-none"
              data-search="<?php echo e($searchText); ?>">
            <span>
              <?php echo e($person['full_name']); ?><br>
              <span class="small text-muted"><?php echo e($person['email']); ?></span>
            </span>
            <button type="button" class="btn btn-sm btn-outline-success"
                    data-token="<?php echo e($person['qr_token']); ?>">Check in</button>
          </li>
        <?php } ?>
      </ul>
      <p id="manual-hint" class="small text-muted mb-3">Type at least two letters to search.</p>

      <!-- The scripts are inside the else block on purpose: they are only sent when the page also has
           the #reader div and the session picker. An event with no sessions gets neither. -->

      <!-- html5-qrcode 2.3.9 reads QR codes from the camera. It is kept in the project, like Bootstrap,
           so check-in also works in a hall without internet. -->
      <script src="assets/vendor/html5-qrcode.min.js"></script>

      <!-- Our own code for this page -->
      <script src="assets/js/checkin.js"></script>

    <?php } ?>

    <a href="organiser-events.php" class="btn btn-link px-0 mt-3">&larr; Back to My events</a>
  </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
