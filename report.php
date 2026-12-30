<?php
// report.php: event report for the organiser (FR-21). The figures are read from the database,
// so they show zero until participants register and check in. Certificates are generated from here
// once the event is completed (FR-18). The Export CSV button downloads the participant table
// as a file from report-csv.php (FR-22).

require_once __DIR__ . '/includes/init.php';
require_once __DIR__ . '/includes/attendance.php';   // the same attendance rule as the certificates
require_once __DIR__ . '/includes/paging.php';       // page_count(), current_page(), show_page_links()
require_role('organiser');

$currentUser = current_user();
$pdo = db();

$eventId = 0;
if (isset($_GET['event_id'])) {
    $eventId = (int) $_GET['event_id'];
}

// The event, with its registration and certificate counts, only if it belongs to this organiser
$statement = $pdo->prepare("SELECT e.event_id, e.title, e.status, e.min_attendance_pct,
                                   (SELECT COUNT(*) FROM registrations r
                                     WHERE r.event_id = e.event_id AND r.status = 'registered') AS registered_count,
                                   (SELECT COUNT(*) FROM registrations r
                                     WHERE r.event_id = e.event_id AND r.status = 'cancelled') AS cancelled_count,
                                   (SELECT COUNT(*) FROM certificates c
                                     JOIN registrations r ON r.registration_id = c.registration_id
                                     WHERE r.event_id = e.event_id) AS certificate_count
                            FROM events e
                            WHERE e.event_id = :event_id AND e.organiser_id = :organiser_id");
$statement->execute(array('event_id' => $eventId, 'organiser_id' => $currentUser['id']));
$event = $statement->fetch();

if ($event === false) {
    show_not_found('Event not found. Open the report from the My events page.');
}

// Attendance per session.
// Bug fix (F2): only check-ins of people who are still registered are counted. Before, a check-in
// of someone who later cancelled was counted too, while registered_count leaves them out,
// so a session could show 3 / 2 and a rate above 100%. The JOIN reaches the registration's status.
$statement = $pdo->prepare("SELECT s.session_id, s.title, s.start_time,
                                   (SELECT COUNT(*) FROM attendance a
                                     JOIN registrations r ON r.registration_id = a.registration_id
                                     WHERE a.session_id = s.session_id AND r.status = 'registered') AS checked_in
                            FROM sessions s
                            WHERE s.event_id = :event_id
                            ORDER BY s.start_time");
$statement->execute(array('event_id' => $eventId));
$sessions = $statement->fetchAll();

// Participants who are registered, with how many sessions they attended and their certificate code.
// The list can be long, so it is searched by name or email and shown 50 people at a time.
$search = '';
if (isset($_GET['q']) && is_string($_GET['q'])) {
    $search = trim($_GET['q']);
}
$where = "r.event_id = :event_id AND r.status = 'registered'";
$params = array('event_id' => $eventId);
if ($search !== '') {
    $where = $where . ' AND (u.full_name LIKE :search_name OR u.email LIKE :search_email)';
    $params['search_name'] = '%' . $search . '%';
    $params['search_email'] = '%' . $search . '%';
}

$statement = $pdo->prepare('SELECT COUNT(*) FROM registrations r JOIN users u ON u.user_id = r.user_id WHERE ' . $where);
$statement->execute($params);
$total = (int) $statement->fetchColumn();
$perPage = 50;
$pages = page_count($total, $perPage);
$page = current_page($pages);
$offset = ($page - 1) * $perPage;

// LEFT JOIN keeps people with no certificate in the list; their verification_code is then NULL.
$statement = $pdo->prepare("SELECT u.full_name, u.email, c.verification_code,
                                   (SELECT COUNT(*) FROM attendance a WHERE a.registration_id = r.registration_id) AS attended
                            FROM registrations r
                            JOIN users u ON u.user_id = r.user_id
                            LEFT JOIN certificates c ON c.registration_id = r.registration_id
                            WHERE " . $where . "
                            ORDER BY u.full_name, r.registration_id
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

$pageTitle = 'Report';
require __DIR__ . '/includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
  <h1 class="h3 mb-0">
    Report: <?php echo e($event['title']); ?>
    <span class="badge <?php echo event_status_badge($event['status']); ?> align-middle fs-6"><?php echo e(ucfirst($event['status'])); ?></span>
  </h1>
  <div class="d-flex gap-2">
    <!-- FR-22: a plain link, because downloading a file changes nothing in the database -->
    <a href="report-csv.php?event_id=<?php echo e($event['event_id']); ?>" class="btn btn-outline-secondary">Export CSV</a>
    <?php if ($event['status'] === 'completed') { ?>
      <!-- FR-18: a POST form, because generating certificates changes the database -->
      <form method="post" action="certificates-generate.php" class="d-inline">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="event_id" value="<?php echo e($event['event_id']); ?>">
        <button type="submit" class="btn btn-primary">Generate certificates</button>
      </form>
    <?php } else { ?>
      <button type="button" class="btn btn-primary" disabled title="Mark the event as completed first">Generate certificates</button>
    <?php } ?>
  </div>
</div>

<?php if ($message !== '') { ?>
  <div class="alert alert-<?php echo $messageType; ?>"><?php echo e($message); ?></div>
<?php } ?>

<!-- Summary figures -->
<div class="row g-3 mb-4">
  <div class="col-6 col-md-3">
    <div class="card text-center h-100"><div class="card-body">
      <div class="text-muted small">Registered</div>
      <div class="h3 mb-0"><?php echo e($event['registered_count']); ?></div>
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
    <table class="table table-bordered bg-white align-middle">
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
          $sessionDay = date('j M', $timestamp);   // for example 5 Dec
          ?>
          <tr>
            <td><?php echo $number; ?>. <?php echo e($sessionRow['title']); ?></td>
            <td><?php echo e($sessionDay); ?></td>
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
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
  <h2 class="h5 mb-0">Participants</h2>
  <form method="get" action="report.php" class="d-flex gap-2" role="search">
    <input type="hidden" name="event_id" value="<?php echo e($eventId); ?>">
    <input type="search" name="q" class="form-control form-control-sm" placeholder="Search name or email"
           aria-label="Search name or email" value="<?php echo e($search); ?>">
    <button type="submit" class="btn btn-sm btn-outline-primary">Search</button>
  </form>
</div>
<?php if (count($participants) === 0 && $search !== '') { ?>
  <div class="alert alert-info small">No participants match your search.</div>
<?php } elseif (count($participants) === 0) { ?>
  <div class="alert alert-info small">
    No participants have registered yet.
  </div>
<?php } else { ?>
  <div class="table-responsive">
    <table class="table table-bordered bg-white align-middle">
      <thead class="table-light">
        <tr>
          <th>Name</th>
          <th>Email</th>
          <th>Sessions attended</th>
          <th>Attendance %</th>
          <th>Certificate</th>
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
            <td><?php echo e($person['full_name']); ?></td>
            <td><?php echo e($person['email']); ?></td>
            <td><?php echo e($person['attended']); ?> of <?php echo e($sessionCount); ?></td>
            <td><?php echo e($percent); ?></td>
            <td><?php echo e($certificate); ?></td>
          </tr>
        <?php } ?>
      </tbody>
    </table>
  </div>
  <?php show_page_links('report.php', array('event_id' => $eventId, 'q' => $search), $page, $pages); ?>
<?php } ?>

<a href="organiser-events.php" class="btn btn-link px-0 mt-3">&larr; Back to My events</a>

<?php require __DIR__ . '/includes/footer.php'; ?>
