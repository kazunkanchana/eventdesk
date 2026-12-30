<?php
// organiser-events.php: the organiser's list of their own events (CRUD 1: Read).

require_once __DIR__ . '/includes/init.php';
require_once __DIR__ . '/includes/paging.php';   // page_count(), current_page(), show_page_links()
require_role('organiser');   // only organisers may open this page

$currentUser = current_user();

// Messages sent back from other pages, for example organiser-events.php?created=1
$message = '';
$messageType = 'success';   // the Bootstrap alert colour

if (isset($_GET['created'])) {
    $message = 'The event has been created as a draft.';
}
if (isset($_GET['updated'])) {
    $message = 'Your changes have been saved.';
}
if (isset($_GET['resubmitted'])) {
    $message = 'Your changes have been saved. The event has gone back to the admin, and it returns to the Events page when it is approved again.';
    $messageType = 'info';
}
if (isset($_GET['deleted'])) {
    $message = 'The draft event and its sessions have been deleted.';
}
if (isset($_GET['not_deleted'])) {
    $message = 'That event could not be deleted. Only your own draft events that nobody has registered for can be deleted.';
    $messageType = 'warning';
}
if (isset($_GET['submitted'])) {
    $message = 'The event has been sent to the admin. It appears on the Events page as soon as it is approved.';
}
if (isset($_GET['not_submitted'])) {
    $message = 'That event could not be submitted. Only your own draft events with at least one session and a registration deadline in the future can be submitted.';
    $messageType = 'warning';
}
if (isset($_GET['cancelled'])) {
    $people = (int) $_GET['cancelled'];
    $message = 'The event has been cancelled. Nobody was registered, so no emails are needed.';
    if ($people > 0) {
        $message = 'The event has been cancelled. People being told by email now: ' . $people . '.';
    }
}
if (isset($_GET['not_cancelled'])) {
    $message = 'That event could not be cancelled. An event can be cancelled until the first person has been checked in.';
    $messageType = 'warning';
}
if (isset($_GET['locked'])) {
    $message = 'A completed or cancelled event can no longer be changed.';
    $messageType = 'warning';
}
if (isset($_GET['completed'])) {
    $message = 'The event is now completed. Open it to generate the certificates.';
}
if (isset($_GET['not_completed'])) {
    $message = 'That event could not be completed. Only your own published events can be completed, after their last session has ended.';
    $messageType = 'warning';
}

// Count this organiser's events first, to know how many pages there are
$pdo = db();
$statement = $pdo->prepare('SELECT COUNT(*) FROM events WHERE organiser_id = :organiser_id');
$statement->execute(array('organiser_id' => $currentUser['id']));
$total = (int) $statement->fetchColumn();
$perPage = 50;
$pages = page_count($total, $perPage);
$page = current_page($pages);
$offset = ($page - 1) * $perPage;

// The events of this page, with their sessions, first session time, registrations and check-ins.
// registration_count has everyone who ever registered, registered_count leaves out those who cancelled.
$sql = "SELECT e.event_id, e.title, e.venue, e.capacity, e.status, e.review_note,
               COUNT(s.session_id) AS session_count,
               MIN(s.start_time) AS first_session,
               (SELECT COUNT(*) FROM registrations r WHERE r.event_id = e.event_id) AS registration_count,
               (SELECT COUNT(*) FROM registrations r
                 WHERE r.event_id = e.event_id AND r.status = 'registered') AS registered_count,
               (SELECT COUNT(*) FROM attendance a
                 JOIN sessions x ON x.session_id = a.session_id
                 WHERE x.event_id = e.event_id) AS checkin_count
        FROM events e
        LEFT JOIN sessions s ON s.event_id = e.event_id
        WHERE e.organiser_id = :organiser_id
        GROUP BY e.event_id
        ORDER BY e.created_at DESC, e.event_id DESC
        LIMIT " . $perPage . ' OFFSET ' . $offset;
$statement = $pdo->prepare($sql);
$statement->execute(array('organiser_id' => $currentUser['id']));
$events = $statement->fetchAll();   // every row, as a list of arrays

$pageTitle = 'My events';
require __DIR__ . '/includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-3">
  <h1 class="h3 mb-0">My events</h1>
  <a href="event-form.php" class="btn btn-primary">New event</a>
</div>

<?php if ($message !== '') { ?>
  <div class="alert alert-<?php echo $messageType; ?>"><?php echo e($message); ?></div>
<?php } ?>

<?php if (count($events) === 0) { ?>

  <div class="alert alert-info">
    You have not created any events yet. Click <strong>New event</strong> to start.
  </div>

<?php } else { ?>

  <div class="table-responsive">
    <table class="table table-hover align-middle bg-white">
      <thead class="table-light">
        <tr>
          <th>Title</th>
          <th>Venue</th>
          <th>First session</th>
          <th class="text-center">Sessions</th>
          <th class="text-center">Registered</th>
          <th>Status</th>
          <th class="text-end">Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($events as $event) { ?>
          <tr>
            <td>
              <a href="report.php?event_id=<?php echo e($event['event_id']); ?>"><?php echo e($event['title']); ?></a>
              <?php if ($event['status'] === 'draft' && $event['review_note'] !== null) { ?>
                <div class="small text-danger">Sent back: <?php echo e($event['review_note']); ?></div>
              <?php } ?>
            </td>
            <td><?php echo e($event['venue']); ?></td>
            <td><?php echo e(format_datetime($event['first_session'])); ?></td>
            <td class="text-center"><?php echo e($event['session_count']); ?></td>
            <td class="text-center">
              <a href="report.php?event_id=<?php echo e($event['event_id']); ?>#participants" title="See who registered">
                <?php echo e($event['registered_count']); ?> / <?php echo e($event['capacity']); ?></a>
            </td>
            <td><span class="badge <?php echo event_status_badge($event['status']); ?>"><?php echo e(ucfirst($event['status'])); ?></span></td>
            <td class="text-end">
              <a href="report.php?event_id=<?php echo e($event['event_id']); ?>" class="btn btn-sm btn-primary">View</a>
              <?php if ($event['status'] !== 'completed' && $event['status'] !== 'cancelled') { ?>
                <a href="event-form.php?id=<?php echo e($event['event_id']); ?>" class="btn btn-sm btn-outline-primary">Edit</a>
              <?php } ?>
              <?php if ($event['status'] === 'published' || $event['status'] === 'pending') { ?>
                <a href="checkin.php?event_id=<?php echo e($event['event_id']); ?>" class="btn btn-sm btn-outline-secondary">Check-in</a>
              <?php } ?>
                <?php if ($event['status'] === 'published') { ?>
                <!-- Complete (FR-06): event-complete.php checks again that the last session has ended -->
                <form method="post" action="event-complete.php" class="d-inline"
                        onsubmit="return confirm('Mark this event as completed? Check-in closes and certificates can then be generated.');">
                  <?php echo csrf_field(); ?>
                    <input type="hidden" name="event_id" value="<?php echo e($event['event_id']); ?>">
                    <button type="submit" class="btn btn-sm btn-outline-dark">Complete</button>
                </form>
                <?php } ?>
                <?php
                // Cancel is for an event that people know about: it is published, it waits for approval,
                // or it is a draft again with people registered. Any other draft can simply be deleted.
                $canCancel = false;
                if ((int) $event['checkin_count'] === 0) {
                    if ($event['status'] === 'published' || $event['status'] === 'pending') {
                        $canCancel = true;
                    } elseif ($event['status'] === 'draft' && (int) $event['registration_count'] > 0) {
                        $canCancel = true;
                    }
                }
                ?>
                <?php if ($canCancel === true) { ?>
                <a href="event-cancel.php?id=<?php echo e($event['event_id']); ?>" class="btn btn-sm btn-outline-danger">Cancel event</a>
                <?php } ?>
                <?php if ($event['status'] === 'draft' && (int) $event['registration_count'] === 0) { ?>
                <form method="post" action="event-delete.php" class="d-inline"
                        onsubmit="return confirm('Delete this draft event and its sessions? This cannot be undone.');">
                  <?php echo csrf_field(); ?>
                    <input type="hidden" name="event_id" value="<?php echo e($event['event_id']); ?>">
                    <button type="submit" class="btn btn-sm btn-outline-danger">Delete</button>
                </form>
                <?php } ?>
            </td>
          </tr>
        <?php } ?>
      </tbody>
    </table>
  </div>
  <?php show_page_links('organiser-events.php', array(), $page, $pages); ?>

<?php } ?>

<?php require __DIR__ . '/includes/footer.php'; ?>