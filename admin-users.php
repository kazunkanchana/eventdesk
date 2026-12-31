<?php
// admin-users.php: every account, with a search and the buttons that change an account (FR-27).
// A new organiser can be approved or rejected here too, not only on the admin panel.

require_once __DIR__ . '/includes/init.php';
require_once __DIR__ . '/includes/paging.php';
require_role('admin');

$pdo = db();

$message = '';
$messageType = 'success';
if (isset($_GET['done'])) {
    $message = 'The account has been updated, and an email is on its way to the person.';
}
if (isset($_GET['not_done'])) {
    $message = 'That account could not be changed.';
    $messageType = 'warning';
}

// The search box and the role list send their values in the address, as on index.php
$search = '';
if (isset($_GET['q']) && is_string($_GET['q'])) {
    $search = trim($_GET['q']);
}
$roleFilter = '';
if (isset($_GET['role']) && is_string($_GET['role'])) {
    $roleFilter = $_GET['role'];
}

// "1 = 1" is always true. It lets every condition below start with AND.
$where = '1 = 1';
$params = array();

if ($search !== '') {
    $where = $where . ' AND (full_name LIKE :search_name OR email LIKE :search_email)';
    $params['search_name'] = '%' . $search . '%';
    $params['search_email'] = '%' . $search . '%';
}
if ($roleFilter !== '') {
    $where = $where . ' AND role = :role';
    $params['role'] = $roleFilter;
}

// Count first, to know how many pages there are, then read one page
$statement = $pdo->prepare('SELECT COUNT(*) FROM users WHERE ' . $where);
$statement->execute($params);
$total = (int) $statement->fetchColumn();
$perPage = 50;
$pages = page_count($total, $perPage);
$page = current_page($pages);
$offset = ($page - 1) * $perPage;

$statement = $pdo->prepare('SELECT user_id, full_name, email, role, account_status, email_verified_at, created_at
                            FROM users
                            WHERE ' . $where . '
                            ORDER BY created_at DESC, user_id DESC
                            LIMIT ' . $perPage . ' OFFSET ' . $offset);
$statement->execute($params);
$users = $statement->fetchAll();

$roleOptions = array('participant', 'organiser', 'admin');

$pageTitle = 'Users';
require __DIR__ . '/includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-3">
  <h1 class="h3 mb-0">Users</h1>
  <form method="get" action="admin-users.php" class="d-flex gap-2" role="search">
    <input type="search" name="q" class="form-control" placeholder="Search name or email" aria-label="Search name or email"
           value="<?php echo e($search); ?>">
    <select name="role" class="form-select w-auto" aria-label="Role">
      <option value="">All roles</option>
      <?php foreach ($roleOptions as $option) { ?>
        <option value="<?php echo e($option); ?>" <?php if ($option === $roleFilter) { echo 'selected'; } ?>><?php echo e(ucfirst($option)); ?></option>
      <?php } ?>
    </select>
    <button type="submit" class="btn btn-outline-primary">Search</button>
  </form>
</div>

<?php if ($message !== '') { ?>
  <div class="alert alert-<?php echo $messageType; ?>"><?php echo e($message); ?></div>
<?php } ?>

<?php if (count($users) === 0) { ?>
  <div class="alert alert-info">No accounts match your search.</div>
<?php } else { ?>
  <div class="table-responsive">
    <table class="table table-stack table-hover align-middle bg-white">
      <thead class="table-light">
        <tr>
          <th>Name</th>
          <th>Email</th>
          <th>Role</th>
          <th>Status</th>
          <th>Joined</th>
          <th class="text-end">Action</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($users as $person) { ?>
          <tr>
            <td><a href="admin-user.php?id=<?php echo e($person['user_id']); ?>"><?php echo e($person['full_name']); ?></a></td>
            <td>
              <?php echo e($person['email']); ?>
              <?php if ($person['email_verified_at'] === null) { ?>
                <div class="small text-muted">Not confirmed yet</div>
              <?php } ?>
            </td>
            <td><?php echo e(ucfirst($person['role'])); ?></td>
            <td><span class="badge <?php echo account_status_badge($person['account_status']); ?>"><?php echo e(ucfirst($person['account_status'])); ?></span></td>
            <td><?php echo e(format_datetime($person['created_at'])); ?></td>
            <td class="text-end">
              <?php if ($person['role'] === 'admin') { ?>
                <span class="text-muted">-</span>
              <?php } elseif ($person['account_status'] === 'pending') { ?>
                <!-- Approve is only possible after the person has confirmed the email address -->
                <?php if ($person['email_verified_at'] === null) { ?>
                  <div class="small text-muted mb-1">Waiting for the person to confirm the email address</div>
                <?php } ?>
                <form method="post" action="admin-user-status.php" class="d-inline">
                  <?php echo csrf_field(); ?>
                  <input type="hidden" name="user_id" value="<?php echo e($person['user_id']); ?>">
                  <input type="hidden" name="return_to" value="users">
                  <?php if ($person['email_verified_at'] !== null) { ?>
                    <button type="submit" name="action" value="approve" class="btn btn-sm btn-success">Approve</button>
                  <?php } ?>
                  <button type="submit" name="action" value="reject" class="btn btn-sm btn-outline-danger"
                          onclick="return confirm('Reject this organiser?');">Reject</button>
                </form>
              <?php } elseif ($person['account_status'] === 'active') { ?>
                <form method="post" action="admin-user-status.php" class="d-inline"
                      onsubmit="return confirm('Suspend this account? The person is logged out and cannot log in.');">
                  <?php echo csrf_field(); ?>
                  <input type="hidden" name="user_id" value="<?php echo e($person['user_id']); ?>">
                  <input type="hidden" name="return_to" value="users">
                  <button type="submit" name="action" value="suspend" class="btn btn-sm btn-outline-danger">Suspend</button>
                </form>
              <?php } else { ?>
                <form method="post" action="admin-user-status.php" class="d-inline">
                  <?php echo csrf_field(); ?>
                  <input type="hidden" name="user_id" value="<?php echo e($person['user_id']); ?>">
                  <input type="hidden" name="return_to" value="users">
                  <button type="submit" name="action" value="reactivate" class="btn btn-sm btn-outline-success">Reactivate</button>
                </form>
              <?php } ?>
            </td>
          </tr>
        <?php } ?>
      </tbody>
    </table>
  </div>
  <?php show_page_links('admin-users.php', array('q' => $search, 'role' => $roleFilter), $page, $pages); ?>
<?php } ?>

<?php require __DIR__ . '/includes/footer.php'; ?>
