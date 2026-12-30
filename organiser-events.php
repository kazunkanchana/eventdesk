<?php
// organiser-events.php: the organiser's list of their own events (CRUD 1: Read).

require_once __DIR__ . '/includes/init.php';
require_once __DIR__ . '/includes/paging.php';   // page_count(), current_page(), show_page_links()
require_once __DIR__ . '/includes/sorting.php';      // current_sort(), show_sort_link()
require_role('organiser');   // only organisers may open this page

$currentUser = current_user();

// Messages sent back from other pages, for example organiser-events.php?updated=1
$message = '';
$messageType = 'success';   // the Bootstrap alert colour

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

// The events of this page, with their sessions, first session time and registrations (without those who
// cancelled). Complete, Cancel and Delete are on the event's own page, report.php.
// The headings people can click to sort this list. Without a click, the newest event comes first.
$sort = current_sort(array(
    'created' => 'e.created_at',
    'title' => 'e.title',
    'first' => 'first_session',
    'registered' => 'registered_count',
    'status' => 'e.status',
), 'created', 'desc');

$sql = "SELECT e.event_id, e.title, e.venue, e.capacity, e.status, e.review_note,
               COUNT(s.session_id) AS session_count,
               MIN(s.start_time) AS first_session,
               (SELECT COUNT(*) FROM registrations r
                 WHERE r.event_id = e.event_id AND r.status = 'registered') AS registered_count
        FROM events e
        LEFT JOIN sessions s ON s.event_id = e.event_id
        WHERE e.organiser_id = :organiser_id
        GROUP BY e.event_id
        ORDER BY " . $sort['sql'] . ', e.event_id DESC
        LIMIT ' . $perPage . ' OFFSET ' . $offset;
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

  <p class="text-muted">Open an event with View to see who registered, complete it, cancel it or issue certificates.</p>

  <div class="table-responsive">
    <table class="table table-stack table-hover align-middle bg-white">
      <thead class="table-light">
        <tr>
          <th><?php show_sort_link('organiser-events.php', array(), $sort, 'title', 'Title'); ?></th>
          <th>Venue</th>
          <th><?php show_sort_link('organiser-events.php', array(), $sort, 'first', 'First session'); ?></th>
          <th class="text-center">Sessions</th>
          <th class="text-center"><?php show_sort_link('organiser-events.php', array(), $sort, 'registered', 'Registered'); ?></th>
          <th><?php show_sort_link('organiser-events.php', array(), $sort, 'status', 'Status'); ?></th>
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
            <td class="text-end text-nowrap">
              <a href="report.php?event_id=<?php echo e($event['event_id']); ?>" class="btn btn-sm btn-primary">View</a>
              <?php if ($event['status'] !== 'completed' && $event['status'] !== 'cancelled') { ?>
                <a href="event-form.php?id=<?php echo e($event['event_id']); ?>" class="btn btn-sm btn-outline-primary">Edit</a>
              <?php } ?>
              <?php if ($event['status'] === 'published' || $event['status'] === 'pending') { ?>
                <a href="checkin.php?event_id=<?php echo e($event['event_id']); ?>" class="btn btn-sm btn-outline-secondary">Check-in</a>
              <?php } ?>
            </td>
          </tr>
        <?php } ?>
      </tbody>
    </table>
  </div>
  <?php show_page_links('organiser-events.php', array('sort' => $sort['name'], 'dir' => $sort['direction']), $page, $pages); ?>

<?php } ?>

<?php require __DIR__ . '/includes/footer.php'; ?>