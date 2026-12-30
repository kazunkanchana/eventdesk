<?php
// admin-events.php: every organiser's events in one list, with a search and a status filter (FR-28).

require_once __DIR__ . '/includes/init.php';
require_once __DIR__ . '/includes/paging.php';
require_once __DIR__ . '/includes/sorting.php';      // current_sort(), show_sort_link()
require_role('admin');

$pdo = db();

$statusFilter = '';
if (isset($_GET['status']) && is_string($_GET['status'])) {
    $statusFilter = $_GET['status'];
}

$search = '';
if (isset($_GET['q']) && is_string($_GET['q'])) {
    $search = trim($_GET['q']);
}

$sql = "SELECT e.event_id, e.title, e.capacity, e.status, e.organiser_id, u.full_name,
               (SELECT MIN(s.start_time) FROM sessions s WHERE s.event_id = e.event_id) AS first_session,
               (SELECT COUNT(*) FROM registrations r
                 WHERE r.event_id = e.event_id AND r.status = 'registered') AS registered_count,
               (SELECT COUNT(DISTINCT a.registration_id) FROM attendance a
                 JOIN sessions s ON s.session_id = a.session_id
                 WHERE s.event_id = e.event_id) AS attended_count,
               (SELECT COUNT(*) FROM certificates c
                 JOIN registrations r ON r.registration_id = c.registration_id
                 WHERE r.event_id = e.event_id) AS certificate_count
        FROM events e
        JOIN users u ON u.user_id = e.organiser_id";

// "1 = 1" is always true. It lets every condition below start with AND.
$where = ' WHERE 1 = 1';
$params = array();
if ($statusFilter !== '') {
    $where = $where . ' AND e.status = :status';
    $params['status'] = $statusFilter;
}
if ($search !== '') {
    $where = $where . ' AND (e.title LIKE :search_title OR u.full_name LIKE :search_name)';
    $params['search_title'] = '%' . $search . '%';
    $params['search_name'] = '%' . $search . '%';
}

$statement = $pdo->prepare('SELECT COUNT(*) FROM events e JOIN users u ON u.user_id = e.organiser_id' . $where);
$statement->execute($params);
$total = (int) $statement->fetchColumn();
$perPage = 50;
$pages = page_count($total, $perPage);
$page = current_page($pages);
$offset = ($page - 1) * $perPage;

// The headings people can click to sort this list. Without a click, the newest event comes first.
$sort = current_sort(array(
    'created' => 'e.created_at',
    'title' => 'e.title',
    'organiser' => 'u.full_name',
    'first' => 'first_session',
    'registered' => 'registered_count',
    'status' => 'e.status',
), 'created', 'desc');
$sql = $sql . $where . ' ORDER BY ' . $sort['sql'] . ', e.event_id DESC LIMIT ' . $perPage . ' OFFSET ' . $offset;

$statement = $pdo->prepare($sql);
$statement->execute($params);
$events = $statement->fetchAll();

$statusOptions = array('draft', 'pending', 'published', 'completed', 'cancelled');

$pageTitle = 'All events';
require __DIR__ . '/includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-3">
  <h1 class="h3 mb-0">All events</h1>
  <form method="get" action="admin-events.php" class="d-flex gap-2">
    <input type="search" name="q" class="form-control" placeholder="Search event or organiser" aria-label="Search event or organiser"
           value="<?php echo e($search); ?>">
    <select name="status" class="form-select w-auto" aria-label="Status">
      <option value="">All statuses</option>
      <?php foreach ($statusOptions as $option) { ?>
        <option value="<?php echo e($option); ?>" <?php if ($option === $statusFilter) { echo 'selected'; } ?>><?php echo e(ucfirst($option)); ?></option>
      <?php } ?>
    </select>
    <button type="submit" class="btn btn-outline-primary">Show</button>
  </form>
</div>

<?php if (count($events) === 0) { ?>
  <div class="alert alert-info">No events match.</div>
<?php } else { ?>
  <div class="table-responsive">
    <table class="table table-stack table-hover align-middle bg-white">
      <thead class="table-light">
        <tr>
          <?php $listParams = array('q' => $search, 'status' => $statusFilter); ?>
          <th><?php show_sort_link('admin-events.php', $listParams, $sort, 'title', 'Event'); ?></th>
          <th><?php show_sort_link('admin-events.php', $listParams, $sort, 'organiser', 'Organiser'); ?></th>
          <th><?php show_sort_link('admin-events.php', $listParams, $sort, 'first', 'First session'); ?></th>
          <th class="text-center"><?php show_sort_link('admin-events.php', $listParams, $sort, 'registered', 'Registered'); ?></th>
          <th class="text-center">Attended</th>
          <th class="text-center">Certificates</th>
          <th><?php show_sort_link('admin-events.php', $listParams, $sort, 'status', 'Status'); ?></th>
          <th class="text-end">Action</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($events as $event) { ?>
          <tr>
            <td><a href="report.php?event_id=<?php echo e($event['event_id']); ?>"><?php echo e($event['title']); ?></a></td>
            <td><a href="admin-user.php?id=<?php echo e($event['organiser_id']); ?>"><?php echo e($event['full_name']); ?></a></td>
            <td><?php echo e(format_datetime($event['first_session'])); ?></td>
            <td class="text-center">
              <a href="report.php?event_id=<?php echo e($event['event_id']); ?>#participants" title="See who registered">
                <?php echo e($event['registered_count']); ?> / <?php echo e($event['capacity']); ?></a>
            </td>
            <td class="text-center"><?php echo e($event['attended_count']); ?></td>
            <td class="text-center"><?php echo e($event['certificate_count']); ?></td>
            <td><span class="badge <?php echo event_status_badge($event['status']); ?>"><?php echo e(ucfirst($event['status'])); ?></span></td>
            <td class="text-end">
              <?php if ($event['status'] === 'pending') { ?>
                <a href="admin-event-review.php?id=<?php echo e($event['event_id']); ?>" class="btn btn-sm btn-primary">Review</a>
              <?php } else { ?>
                <a href="report.php?event_id=<?php echo e($event['event_id']); ?>" class="btn btn-sm btn-outline-primary">View</a>
              <?php } ?>
            </td>
          </tr>
        <?php } ?>
      </tbody>
    </table>
  </div>
  <?php show_page_links('admin-events.php', array('status' => $statusFilter, 'q' => $search, 'sort' => $sort['name'], 'dir' => $sort['direction']), $page, $pages); ?>
<?php } ?>

<?php require __DIR__ . '/includes/footer.php'; ?>
