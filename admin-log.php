<?php
// admin-log.php: who did what and when, newest first (FR-34). It only reads. Nothing here can be changed.

require_once __DIR__ . '/includes/init.php';
require_once __DIR__ . '/includes/paging.php';
require_role('admin');

$pdo = db();

$statement = $pdo->query('SELECT COUNT(*) FROM activity_log');   // no typed text in the query, so no prepare()
$total = (int) $statement->fetchColumn();
$perPage = 50;
$pages = page_count($total, $perPage);
$page = current_page($pages);
$offset = ($page - 1) * $perPage;

$statement = $pdo->query('SELECT l.action, l.details, l.created_at, u.full_name, u.role
                          FROM activity_log l
                          JOIN users u ON u.user_id = l.user_id
                          ORDER BY l.log_id DESC
                          LIMIT ' . $perPage . ' OFFSET ' . $offset);
$rows = $statement->fetchAll();

$pageTitle = 'Activity';
require __DIR__ . '/includes/header.php';
?>

<h1 class="h3 mb-3">Activity</h1>

<?php if ($total === 0) { ?>
  <div class="alert alert-info">Nothing has been written down yet.</div>
<?php } else { ?>
  <div class="table-responsive">
    <table class="table table-stack align-middle bg-white">
      <thead class="table-light">
        <tr>
          <th>When</th>
          <th>Who</th>
          <th>What</th>
          <th>Details</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($rows as $row) { ?>
          <tr>
            <td class="text-nowrap"><?php echo e(format_datetime($row['created_at'])); ?></td>
            <td><?php echo e($row['full_name']); ?><div class="small text-muted"><?php echo e($row['role']); ?></div></td>
            <td><?php echo e($row['action']); ?></td>
            <td><?php echo e($row['details']); ?></td>
          </tr>
        <?php } ?>
      </tbody>
    </table>
  </div>
  <?php show_page_links('admin-log.php', array(), $page, $pages); ?>
<?php } ?>

<?php require __DIR__ . '/includes/footer.php'; ?>
