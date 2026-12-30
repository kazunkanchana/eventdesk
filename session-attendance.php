<?php
// session-attendance.php: who has been checked in to one session, with an Undo button (FR-33).
//   GET   session-attendance.php?session_id=3 shows the list
//   POST  removes one check-in that was a mistake

require_once __DIR__ . '/includes/init.php';
require_once __DIR__ . '/includes/activity.php';   // log_activity()
require_once __DIR__ . '/includes/paging.php';
require_one_of_roles(array('organiser', 'admin'));

$currentUser = current_user();
$pdo = db();

$sessionId = 0;
if (isset($_GET['session_id'])) {
    $sessionId = (int) $_GET['session_id'];
}

// An organiser sees only their own events. The admin sees every event, but can change nothing here.
$ownerRule = '';
$params = array('session_id' => $sessionId);
if ($currentUser['role'] !== 'admin') {
    $ownerRule = ' AND e.organiser_id = :organiser_id';
    $params['organiser_id'] = $currentUser['id'];
}

// The session, with its event
$statement = $pdo->prepare('SELECT s.session_id, s.title, s.start_time, e.event_id, e.title AS event_title, e.status
                            FROM sessions s
                            JOIN events e ON e.event_id = s.event_id
                            WHERE s.session_id = :session_id' . $ownerRule);
$statement->execute($params);
$session = $statement->fetch();

if ($session === false) {
    show_not_found('Session not found.');
}

// Only the organiser can undo a check-in. After the event is completed its certificates depend on this
// list, so then it can no longer change.
$canUndo = false;
if ($currentUser['role'] === 'organiser' && ($session['status'] === 'published' || $session['status'] === 'pending')) {
    $canUndo = true;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $attendanceId = (int) post_value('attendance_id');

    if ($canUndo === false) {
        redirect('session-attendance.php?session_id=' . $sessionId . '&not_undone=1');
    }

    // Read the name first, for the log. session_id in the WHERE keeps it to this organiser's session,
    // even if someone changes the hidden field.
    $statement = $pdo->prepare('SELECT u.full_name
                                FROM attendance a
                                JOIN registrations r ON r.registration_id = a.registration_id
                                JOIN users u ON u.user_id = r.user_id
                                WHERE a.attendance_id = :attendance_id AND a.session_id = :session_id');
    $statement->execute(array('attendance_id' => $attendanceId, 'session_id' => $sessionId));
    $person = $statement->fetch();

    if ($person === false) {
        redirect('session-attendance.php?session_id=' . $sessionId . '&not_undone=1');
    }

    $pdo->beginTransaction();
    $statement = $pdo->prepare('DELETE FROM attendance
                                WHERE attendance_id = :attendance_id AND session_id = :session_id');
    $statement->execute(array('attendance_id' => $attendanceId, 'session_id' => $sessionId));
    log_activity($pdo, $currentUser['id'], 'Check-in removed',
        $person['full_name'] . ', session "' . $session['title'] . '" of "' . $session['event_title'] . '"');
    $pdo->commit();

    redirect('session-attendance.php?session_id=' . $sessionId . '&undone=1');
}

$message = '';
$messageType = 'success';
if (isset($_GET['undone'])) {
    $message = 'The check-in has been removed.';
}
if (isset($_GET['not_undone'])) {
    $message = 'That check-in could not be removed.';
    $messageType = 'warning';
}

$statement = $pdo->prepare('SELECT COUNT(*) FROM attendance WHERE session_id = :session_id');
$statement->execute(array('session_id' => $sessionId));
$total = (int) $statement->fetchColumn();
$perPage = 50;
$pages = page_count($total, $perPage);
$page = current_page($pages);
$offset = ($page - 1) * $perPage;

// c is the users table a second time, for the organiser who did the check-in.
// LEFT JOIN, because older check-ins have no name written down.
$statement = $pdo->prepare('SELECT a.attendance_id, a.method, a.checked_in_at, u.full_name, u.email,
                                   c.full_name AS checked_in_by_name
                            FROM attendance a
                            JOIN registrations r ON r.registration_id = a.registration_id
                            JOIN users u ON u.user_id = r.user_id
                            LEFT JOIN users c ON c.user_id = a.checked_in_by
                            WHERE a.session_id = :session_id
                            ORDER BY a.checked_in_at DESC, a.attendance_id DESC
                            LIMIT ' . $perPage . ' OFFSET ' . $offset);
$statement->execute(array('session_id' => $sessionId));
$rows = $statement->fetchAll();

$pageTitle = 'Session attendance';
require __DIR__ . '/includes/header.php';
?>

<h1 class="h3 mb-1"><?php echo e($session['title']); ?></h1>
<p class="text-muted"><?php echo e($session['event_title']); ?>, <?php echo e(format_datetime($session['start_time'])); ?>.
  Checked in: <?php echo e($total); ?></p>

<?php if ($message !== '') { ?>
  <div class="alert alert-<?php echo $messageType; ?>"><?php echo e($message); ?></div>
<?php } ?>

<?php if ($total === 0) { ?>
  <div class="alert alert-info">Nobody has been checked in to this session yet.</div>
<?php } else { ?>
  <div class="table-responsive">
    <table class="table table-stack align-middle bg-white">
      <thead class="table-light">
        <tr>
          <th>Name</th>
          <th>Checked in at</th>
          <th>How</th>
          <th>By</th>
          <?php if ($canUndo === true) { ?><th class="text-end">Action</th><?php } ?>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($rows as $row) { ?>
          <?php
          $method = 'QR code';
          if ($row['method'] === 'manual') {
              $method = 'By hand';
          }
          $checkedInBy = '-';
          if ($row['checked_in_by_name'] !== null) {
              $checkedInBy = $row['checked_in_by_name'];
          }
          ?>
          <tr>
            <td><?php echo e($row['full_name']); ?><div class="small text-muted"><?php echo e($row['email']); ?></div></td>
            <td><?php echo e(format_datetime($row['checked_in_at'])); ?></td>
            <td><?php echo e($method); ?></td>
            <td><?php echo e($checkedInBy); ?></td>
            <?php if ($canUndo === true) { ?>
              <td class="text-end">
                <form method="post" action="session-attendance.php?session_id=<?php echo e($sessionId); ?>"
                      onsubmit="return confirm('Remove this check-in? Do this only if it was a mistake.');">
                  <?php echo csrf_field(); ?>
                  <input type="hidden" name="attendance_id" value="<?php echo e($row['attendance_id']); ?>">
                  <button type="submit" class="btn btn-sm btn-outline-danger">Undo</button>
                </form>
              </td>
            <?php } ?>
          </tr>
        <?php } ?>
      </tbody>
    </table>
  </div>
  <?php show_page_links('session-attendance.php', array('session_id' => $sessionId), $page, $pages); ?>
<?php } ?>

<a href="report.php?event_id=<?php echo e($session['event_id']); ?>" class="btn btn-link px-0 mt-3">&larr; Back to the event</a>

<?php require __DIR__ . '/includes/footer.php'; ?>
