<?php
// admin-events.php: every organiser's events in one list, with a status filter (FR-28).

require_once __DIR__ . '/includes/init.php';
require_role('admin');

$pdo = db();

$statusFilter = '';
if (isset($_GET['status']) && is_string($_GET['status'])) {
    $statusFilter = $_GET['status'];
}

$sql = "SELECT e.event_id, e.title, e.capacity, e.status, u.full_name,
               (SELECT MIN(s.start_time) FROM sessions s WHERE s.event_id = e.event_id) AS first_session,
               (SELECT COUNT(*) FROM registrations r
                 WHERE r.event_id = e.event_id AND r.status = 'registered') AS registered_count
        FROM events e
        JOIN users u ON u.user_id = e.organiser_id";
$params = array();

if ($statusFilter !== '') {
    $sql = $sql . ' WHERE e.status = :status';
    $params['status'] = $statusFilter;
}
$sql = $sql . ' ORDER BY e.created_at DESC, e.event_id DESC';

$statement = $pdo->prepare($sql);
$statement->execute($params);
$events = $statement->fetchAll();

$statusOptions = array('draft', 'pending', 'published', 'completed');

$pageTitle = 'All events';
require __DIR__ . '/includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-3">
  <h1 class="h3 mb-0">All events</h1>
  <form method="get" action="admin-events.php" class="d-flex gap-2">
    <select name="status" class="form-select" aria-label="Status">
      <option value="">All statuses</option>
      <?php foreach ($statusOptions as $option) { ?>
        <option value="<?php echo e($option); ?>" <?php if ($option === $statusFilter) { echo 'selected'; } ?>><?php echo e(ucfirst($option)); ?></option>
      <?php } ?>
    </select>
    <button type="submit" class="btn btn-outline-primary">Show</button>
  </form>
</div>

<?php if (count($events) === 0) { ?>
  <div class="alert alert-info">No events with this status.</div>
<?php } else { ?>
  <div class="table-responsive">
    <table class="table table-hover align-middle bg-white">
      <thead class="table-light">
        <tr>
          <th>Event</th>
          <th>Organiser</th>
          <th>First session</th>
          <th class="text-center">Registered</th>
          <th>Status</th>
          <th class="text-end">Action</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($events as $event) { ?>
          <tr>
            <td><?php echo e($event['title']); ?></td>
            <td><?php echo e($event['full_name']); ?></td>
            <td><?php echo e(format_datetime($event['first_session'])); ?></td>
            <td class="text-center"><?php echo e($event['registered_count']); ?> / <?php echo e($event['capacity']); ?></td>
            <td><span class="badge <?php echo event_status_badge($event['status']); ?>"><?php echo e(ucfirst($event['status'])); ?></span></td>
            <td class="text-end">
              <a href="admin-event-review.php?id=<?php echo e($event['event_id']); ?>" class="btn btn-sm btn-outline-primary">
                <?php if ($event['status'] === 'pending') { echo 'Review'; } else { echo 'View'; } ?>
              </a>
            </td>
          </tr>
        <?php } ?>
      </tbody>
    </table>
  </div>
<?php } ?>

<?php require __DIR__ . '/includes/footer.php'; ?>
