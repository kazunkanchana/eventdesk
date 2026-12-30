<?php
// report.php: everything about one event on one page (FR-21): its details, who registered, who cancelled,
// the attendance and the certificates. The organiser opens it from My events, the admin from All events.
// The figures are read from the database, so they show zero until participants register and check in. Certificates are generated from here
// once the event is completed (FR-18). The Export CSV button downloads the participant table
// as a file from report-csv.php (FR-22).

require_once __DIR__ . '/includes/init.php';
require_once __DIR__ . '/includes/attendance.php';   // the same attendance rule as the certificates
require_once __DIR__ . '/includes/paging.php';       // page_count(), current_page(), show_page_links()
require_once __DIR__ . '/includes/sorting.php';      // current_sort(), show_sort_link()
require_one_of_roles(array('organiser', 'admin'));

$currentUser = current_user();
$pdo = db();

$eventId = 0;
if (isset($_GET['event_id'])) {
    $eventId = (int) $_GET['event_id'];
}

// An organiser sees only their own events. The admin sees every event, but can change nothing here.
$ownerRule = '';
$params = array('event_id' => $eventId);
if ($currentUser['role'] !== 'admin') {
    $ownerRule = ' AND e.organiser_id = :organiser_id';
    $params['organiser_id'] = $currentUser['id'];
}

// The event, with its organiser and its registration and certificate counts
$statement = $pdo->prepare("SELECT e.event_id, e.title, e.description, e.venue, e.capacity, e.status,
                                   e.registration_deadline, e.min_attendance_pct, e.review_note, e.cancel_reason,
                                   o.full_name AS organiser_name, o.email AS organiser_email,
                                   (SELECT COUNT(*) FROM registrations r
                                     WHERE r.event_id = e.event_id AND r.status = 'registered') AS registered_count,
                                   (SELECT COUNT(*) FROM registrations r
                                     WHERE r.event_id = e.event_id AND r.status = 'cancelled') AS cancelled_count,
                                   (SELECT COUNT(*) FROM certificates c
                                     JOIN registrations r ON r.registration_id = c.registration_id
                                     WHERE r.event_id = e.event_id) AS certificate_count,
                                   (SELECT COUNT(*) FROM attendance a
                                     JOIN sessions s ON s.session_id = a.session_id
                                     WHERE s.event_id = e.event_id) AS checkin_count,
                                   (SELECT MAX(s.end_time) FROM sessions s WHERE s.event_id = e.event_id) AS last_end
                            FROM events e
                            JOIN users o ON o.user_id = e.organiser_id
                            WHERE e.event_id = :event_id" . $ownerRule);
$statement->execute($params);
$event = $statement->fetch();

if ($event === false) {
    show_not_found('Event not found.');
}

// Attendance per session.
// Bug fix (F2): only check-ins of people who are still registered are counted. Before, a check-in
// of someone who later cancelled was counted too, while registered_count leaves them out,
// so a session could show 3 / 2 and a rate above 100%. The JOIN reaches the registration's status.
$statement = $pdo->prepare("SELECT s.session_id, s.title, s.start_time, s.end_time,
                                   (SELECT COUNT(*) FROM attendance a
                                     JOIN registrations r ON r.registration_id = a.registration_id
                                     WHERE a.session_id = s.session_id AND r.status = 'registered') AS checked_in
                            FROM sessions s
                            WHERE s.event_id = :event_id
                            ORDER BY s.start_time");
$statement->execute(array('event_id' => $eventId));
$sessions = $statement->fetchAll();

// Which people to list: those who are registered, or those who cancelled (report.php?list=cancelled)
$list = 'registered';
if (isset($_GET['list']) && $_GET['list'] === 'cancelled') {
    $list = 'cancelled';
}

// The people, with how many sessions they attended and their certificate code.
// The list can be long, so it is searched by name or email and shown 50 people at a time.
$search = '';
if (isset($_GET['q']) && is_string($_GET['q'])) {
    $search = trim($_GET['q']);
}
$where = 'r.event_id = :event_id AND r.status = :list_status';
$params = array('event_id' => $eventId, 'list_status' => $list);
if ($search !== '') {
    $where = $where . ' AND (u.full_name LIKE :search_name OR u.email LIKE :search_email)';
    $params['search_name'] = '%' . $search . '%';
    $params['search_email'] = '%' . $search . '%';
}

// The headings people can click to sort this list
$sort = current_sort(array(
    'name' => 'u.full_name',
    'registered' => 'r.registered_at',
    'attended' => 'attended',
), 'name', 'asc');

$statement = $pdo->prepare('SELECT COUNT(*) FROM registrations r JOIN users u ON u.user_id = r.user_id WHERE ' . $where);
$statement->execute($params);
$total = (int) $statement->fetchColumn();
$perPage = 50;
$pages = page_count($total, $perPage);
$page = current_page($pages);
$offset = ($page - 1) * $perPage;

// LEFT JOIN keeps people with no certificate in the list; their verification_code is then NULL.
$statement = $pdo->prepare("SELECT u.user_id, u.full_name, u.email, r.registered_at, r.cancelled_at, c.verification_code,
                                   (SELECT COUNT(*) FROM attendance a WHERE a.registration_id = r.registration_id) AS attended
                            FROM registrations r
                            JOIN users u ON u.user_id = r.user_id
                            LEFT JOIN certificates c ON c.registration_id = r.registration_id
                            WHERE " . $where . "
                            ORDER BY " . $sort['sql'] . ", r.registration_id
                            LIMIT " . $perPage . " OFFSET " . $offset);
$statement->execute($params);
$participants = $statement->fetchAll();

// Messages sent back by certificates-generate.php
$message = '';
$messageType = 'success';
if (isset($_GET['issued'])) {
    $issuedCount = (int) $_GET['issued'];
    $notQualified = 0;
    if (isset($_GET['not_qualified'])) {
        $notQualified = (int) $_GET['not_qualified'];
    }

    if ($issuedCount === 1) {
        $message = '1 new certificate was generated.';
    } elseif ($issuedCount > 1) {
        $message = $issuedCount . ' new certificates were generated.';
    } elseif ((int) $event['certificate_count'] > 0) {
        $message = 'No new certificates were needed. Everyone who qualifies already has one.';
        $messageType = 'info';
    } else {
        $message = 'No participants met the attendance rule.';
        $messageType = 'warning';
    }

    if ($notQualified > 0 && (int) $event['certificate_count'] > 0) {
        $message = $message . ' Did not meet the attendance rule: ' . $notQualified . '.';
    }
}
if (isset($_GET['completed'])) {
    $message = 'The event is now completed. Check-in is closed.';
}
if (isset($_GET['not_generated'])) {
    $message = 'Certificates can only be generated for your own events after they are marked as completed.';
    $messageType = 'warning';
}

// Overall attendance rate = check-ins / (registered people x sessions)
$sessionCount = count($sessions);
$totalCheckIns = 0;
foreach ($sessions as $sessionRow) {
    $totalCheckIns = $totalCheckIns + $sessionRow['checked_in'];
}
$attendanceRate = '-';
if ($event['registered_count'] > 0 && $sessionCount > 0) {   // avoid dividing by zero
    $possibleCheckIns = $event['registered_count'] * $sessionCount;
    $rate = $totalCheckIns / $possibleCheckIns * 100;
    $rate = round($rate);
    $attendanceRate = $rate . '%';
}

// Where the Back link goes, and what this person may do from here
$backPage = 'organiser-events.php';
$backText = 'Back to My events';
$isOrganiser = true;
if ($currentUser['role'] === 'admin') {
    $backPage = 'admin-events.php';
    $backText = 'Back to All events';
    $isOrganiser = false;
}

// Which of the last three buttons the organiser gets. These rules are only for display. The real checks
// are in event-complete.php, event-cancel.php and event-delete.php, on the server.
$everRegistered = $event['registered_count'] + $event['cancelled_count'];
$canComplete = false;
$canCancel = false;
$canDelete = false;
if ($isOrganiser) {
    if ($event['status'] === 'published' && $event['last_end'] !== null && $event['last_end'] <= date('Y-m-d H:i:s')) {
        $canComplete = true;
    }
    // Cancel is for an event that people know about: it is published, it waits for approval, or it is a
    // draft again with people registered. Any other draft can simply be deleted.
    if ((int) $event['checkin_count'] === 0) {
        if ($event['status'] === 'published' || $event['status'] === 'pending') {
            $canCancel = true;
        } elseif ($event['status'] === 'draft' && $everRegistered > 0) {
            $canCancel = true;
        }
    }
    if ($event['status'] === 'draft' && $everRegistered === 0) {
        $canDelete = true;
    }
}

// What the organiser should do next, in one sentence
$nextStep = '';
if ($isOrganiser) {
    if ($event['status'] === 'draft') {
        $nextStep = 'Open Edit to check the event and submit it for approval.';
    } elseif ($event['status'] === 'pending') {
        $nextStep = 'The admin is checking this event. You will get an email with the decision.';
    } elseif ($canComplete) {
        $nextStep = 'The last session is over. Complete the event, and then generate the certificates.';
    } elseif ($event['status'] === 'published') {
        $nextStep = 'On the day of each session, open Check-in. You can complete the event when the last session is over.';
    } elseif ($event['status'] === 'completed' && (int) $event['certificate_count'] === 0) {
        $nextStep = 'Generate the certificates. Everyone who meets the attendance rule gets one.';
    }
}

$pageTitle = $event['title'];
require __DIR__ . '/includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
  <h1 class="h3 mb-0">
    <?php echo e($event['title']); ?>
    <span class="badge <?php echo event_status_badge($event['status']); ?> align-middle fs-6"><?php echo e(ucfirst($event['status'])); ?></span>
  </h1>
  <div class="d-flex flex-wrap gap-2">
    <a href="event.php?id=<?php echo e($event['event_id']); ?>" class="btn btn-outline-primary">Event page</a>
    <?php if ($isOrganiser && $event['status'] !== 'completed' && $event['status'] !== 'cancelled') { ?>
      <a href="event-form.php?id=<?php echo e($event['event_id']); ?>" class="btn btn-outline-primary">Edit</a>
    <?php } ?>
    <?php if ($isOrganiser && ($event['status'] === 'published' || $event['status'] === 'pending')) { ?>
      <a href="checkin.php?event_id=<?php echo e($event['event_id']); ?>" class="btn btn-outline-primary">Check-in</a>
    <?php } ?>
    <?php if ($isOrganiser === false) { ?>
      <!-- The admin approves, sends back or unpublishes an event on this page -->
      <a href="admin-event-review.php?id=<?php echo e($event['event_id']); ?>" class="btn btn-outline-primary">Review</a>
    <?php } ?>
    <!-- FR-22: a plain link, because downloading a file changes nothing in the database -->
    <a href="report-csv.php?event_id=<?php echo e($event['event_id']); ?>" class="btn btn-outline-secondary">Export CSV</a>
    <?php if ($isOrganiser && $event['status'] === 'completed') { ?>
      <!-- FR-18: a POST form, because generating certificates changes the database -->
      <form method="post" action="certificates-generate.php" class="d-inline">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="event_id" value="<?php echo e($event['event_id']); ?>">
        <button type="submit" class="btn btn-primary">Generate certificates</button>
      </form>
    <?php } ?>
    <?php if ($canComplete) { ?>
      <!-- Complete (FR-06): event-complete.php checks again that the last session has ended -->
      <form method="post" action="event-complete.php" class="d-inline"
            onsubmit="return confirm('Mark this event as completed? Check-in closes and certificates can then be generated.');">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="event_id" value="<?php echo e($event['event_id']); ?>">
        <button type="submit" class="btn btn-primary">Complete</button>
      </form>
    <?php } ?>
    <?php if ($canCancel) { ?>
      <a href="event-cancel.php?id=<?php echo e($event['event_id']); ?>" class="btn btn-outline-danger">Cancel event</a>
    <?php } ?>
    <?php if ($canDelete) { ?>
      <form method="post" action="event-delete.php" class="d-inline"
            onsubmit="return confirm('Delete this draft event and its sessions? This cannot be undone.');">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="event_id" value="<?php echo e($event['event_id']); ?>">
        <button type="submit" class="btn btn-outline-danger">Delete</button>
      </form>
    <?php } ?>
  </div>
</div>

<?php if ($message !== '') { ?>
  <div class="alert alert-<?php echo $messageType; ?>"><?php echo e($message); ?></div>
<?php } ?>

<?php if ($nextStep !== '') { ?>
  <div class="alert alert-info"><strong>Next step:</strong> <?php echo e($nextStep); ?></div>
<?php } ?>

<?php if ($event['status'] === 'cancelled') { ?>
  <div class="alert alert-danger"><strong>Cancelled.</strong> Reason: <?php echo e($event['cancel_reason']); ?></div>
<?php } elseif ($event['status'] === 'draft' && $event['review_note'] !== null) { ?>
  <div class="alert alert-warning"><strong>Sent back by the admin:</strong> <?php echo e($event['review_note']); ?></div>
<?php } ?>

<!-- The event's details -->
<div class="card mb-4">
  <div class="card-body">
    <div class="row g-2">
      <div class="col-md-6"><strong>Venue:</strong> <?php echo e($event['venue']); ?></div>
      <div class="col-md-6"><strong>Register by:</strong> <?php echo e(format_datetime($event['registration_deadline'])); ?></div>
      <div class="col-md-6"><strong>Organiser:</strong> <?php echo e($event['organiser_name']); ?> (<?php echo e($event['organiser_email']); ?>)</div>
      <div class="col-md-6"><strong>Minimum attendance:</strong> <?php echo e($event['min_attendance_pct']); ?>% of sessions</div>
      <?php if ($event['description'] !== null && $event['description'] !== '') { ?>
        <div class="col-12"><strong>Description:</strong> <?php echo nl2br(e($event['description'])); ?></div>
      <?php } ?>
    </div>
  </div>
</div>

<!-- Summary figures -->
<div class="row g-3 mb-4">
  <div class="col-6 col-md-3">
    <div class="card text-center h-100"><div class="card-body">
      <div class="text-muted small">Registered</div>
      <div class="h3 mb-0"><?php echo e($event['registered_count']); ?> <span class="fs-6 text-muted">of <?php echo e($event['capacity']); ?></span></div>
    </div></div>
  </div>
  <div class="col-6 col-md-3">
    <div class="card text-center h-100"><div class="card-body">
      <div class="text-muted small">Cancelled</div>
      <div class="h3 mb-0"><?php echo e($event['cancelled_count']); ?></div>
    </div></div>
  </div>
  <div class="col-6 col-md-3">
    <div class="card text-center h-100"><div class="card-body">
      <div class="text-muted small">Attendance rate</div>
      <div class="h3 mb-0"><?php echo e($attendanceRate); ?></div>
    </div></div>
  </div>
  <div class="col-6 col-md-3">
    <div class="card text-center h-100"><div class="card-body">
      <div class="text-muted small">Certificates issued</div>
      <div class="h3 mb-0"><?php echo e($event['certificate_count']); ?></div>
    </div></div>
  </div>
</div>

<!-- Attendance per session -->
<h2 class="h5">Attendance per session</h2>
<?php if ($sessionCount === 0) { ?>
  <p class="text-muted">This event has no sessions yet.</p>
<?php } else { ?>
  <div class="table-responsive mb-4">
    <table class="table table-stack table-bordered bg-white align-middle">
      <thead class="table-light">
        <tr>
          <th>Session</th>
          <th>Date</th>
          <th>Checked in</th>
          <th style="width: 40%;">Rate</th>
        </tr>
      </thead>
      <tbody>
        <?php $number = 1; ?>
        <?php foreach ($sessions as $sessionRow) { ?>
          <?php
          // This session's check-in rate. Nobody registered means no rate (and no dividing by zero).
          $rate = '-';
          $barWidth = 0;   // how long the bar in the chart is, from 0 to 100
          if ($event['registered_count'] > 0) {
              $rate = $sessionRow['checked_in'] / $event['registered_count'] * 100;
              $barWidth = round($rate);
              $rate = $barWidth . '%';
          }

          $timestamp = strtotime($sessionRow['start_time']);
          $sessionDay = date('j M Y', $timestamp);   // for example 5 Dec 2026
          $startClock = date('H:i', $timestamp);
          $endClock = date('H:i', strtotime($sessionRow['end_time']));
          ?>
          <tr>
            <td><?php echo $number; ?>. <?php echo e($sessionRow['title']); ?></td>
            <td><?php echo e($sessionDay); ?>, <?php echo e($startClock); ?> to <?php echo e($endClock); ?></td>
            <td>
              <a href="session-attendance.php?session_id=<?php echo e($sessionRow['session_id']); ?>" title="See who was checked in">
                <?php echo e($sessionRow['checked_in']); ?> / <?php echo e($event['registered_count']); ?></a>
            </td>
            <td>
              <!-- One bar per session makes the column a bar chart (FR-24). Bootstrap draws it with CSS. -->
              <div class="d-flex align-items-center gap-2">
                <div class="progress flex-grow-1" role="progressbar" aria-label="Attendance rate"
                     aria-valuenow="<?php echo e($barWidth); ?>" aria-valuemin="0" aria-valuemax="100">
                  <div class="progress-bar" style="width: <?php echo e($barWidth); ?>%"></div>
                </div>
                <span class="small"><?php echo e($rate); ?></span>
              </div>
            </td>
          </tr>
          <?php $number = $number + 1; ?>
        <?php } ?>
      </tbody>
    </table>
  </div>
<?php } ?>

<!-- Participants -->
<div id="participants" class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
  <h2 class="h5 mb-0">Participants</h2>
  <div class="btn-group btn-group-sm">
    <a href="report.php?event_id=<?php echo e($eventId); ?>#participants"
       class="btn btn-outline-primary <?php if ($list === 'registered') { echo 'active'; } ?>">Registered (<?php echo e($event['registered_count']); ?>)</a>
    <a href="report.php?event_id=<?php echo e($eventId); ?>&amp;list=cancelled#participants"
       class="btn btn-outline-primary <?php if ($list === 'cancelled') { echo 'active'; } ?>">Cancelled (<?php echo e($event['cancelled_count']); ?>)</a>
  </div>
  <form method="get" action="report.php" class="d-flex gap-2" role="search">
    <input type="hidden" name="event_id" value="<?php echo e($eventId); ?>">
    <input type="hidden" name="list" value="<?php echo e($list); ?>">
    <input type="hidden" name="sort" value="<?php echo e($sort['name']); ?>">
    <input type="hidden" name="dir" value="<?php echo e($sort['direction']); ?>">
    <input type="search" name="q" class="form-control form-control-sm" placeholder="Search name or email"
           aria-label="Search name or email" value="<?php echo e($search); ?>">
    <button type="submit" class="btn btn-sm btn-outline-primary">Search</button>
  </form>
</div>
<?php if (count($participants) === 0 && $search !== '') { ?>
  <div class="alert alert-info small">No participants match your search.</div>
<?php } elseif (count($participants) === 0 && $list === 'cancelled') { ?>
  <div class="alert alert-info small">Nobody has cancelled their registration.</div>
<?php } elseif (count($participants) === 0) { ?>
  <div class="alert alert-info small">
    No participants have registered yet.
  </div>
<?php } else { ?>
  <div class="table-responsive">
    <table class="table table-stack table-bordered bg-white align-middle">
      <thead class="table-light">
        <tr>
          <?php $listParams = array('event_id' => $eventId, 'list' => $list, 'q' => $search); ?>
          <th><?php show_sort_link('report.php', $listParams, $sort, 'name', 'Name'); ?></th>
          <th>Email</th>
          <th><?php show_sort_link('report.php', $listParams, $sort, 'registered', 'Registered on'); ?></th>
          <?php if ($list === 'cancelled') { ?>
            <th>Cancelled on</th>
          <?php } else { ?>
            <th><?php show_sort_link('report.php', $listParams, $sort, 'attended', 'Sessions attended'); ?></th>
            <th>Attendance %</th>
            <th>Certificate</th>
          <?php } ?>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($participants as $person) { ?>
          <?php
          // The same function the certificates use, so the report and the certificates always agree
          $percent = '-';
          $percentage = attendance_percentage($person['attended'], $sessionCount);
          if ($sessionCount > 0) {
              $percent = round($percentage) . '%';
          }

          // Issued (with its code), Not eligible (completed event, below the minimum), or Not issued yet
          $certificate = 'Not issued';
          if ($person['verification_code'] !== null) {
              $certificate = 'Issued (' . $person['verification_code'] . ')';
          } elseif ($event['status'] === 'completed') {
              $qualifies = meets_attendance_rule($percentage, $event['min_attendance_pct']);
              if ($qualifies === false) {
                  $certificate = 'Not eligible';
              }
          }
          ?>
          <tr>
            <td>
              <?php if ($isOrganiser) { ?>
                <?php echo e($person['full_name']); ?>
              <?php } else { ?>
                <a href="admin-user.php?id=<?php echo e($person['user_id']); ?>"><?php echo e($person['full_name']); ?></a>
              <?php } ?>
            </td>
            <td><?php echo e($person['email']); ?></td>
            <td><?php echo e(format_datetime($person['registered_at'])); ?></td>
            <?php if ($list === 'cancelled') { ?>
              <td><?php echo e(format_datetime($person['cancelled_at'])); ?></td>
            <?php } else { ?>
              <td><?php echo e($person['attended']); ?> of <?php echo e($sessionCount); ?></td>
              <td><?php echo e($percent); ?></td>
              <td><?php echo e($certificate); ?></td>
            <?php } ?>
          </tr>
        <?php } ?>
      </tbody>
    </table>
  </div>
  <?php show_page_links('report.php', array('event_id' => $eventId, 'list' => $list, 'q' => $search, 'sort' => $sort['name'], 'dir' => $sort['direction']), $page, $pages); ?>
<?php } ?>

<a href="<?php echo e($backPage); ?>" class="btn btn-link px-0 mt-3">&larr; <?php echo e($backText); ?></a>

<?php require __DIR__ . '/includes/footer.php'; ?>
