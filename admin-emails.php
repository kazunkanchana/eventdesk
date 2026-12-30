<?php
// admin-emails.php: the emails that are waiting and the emails that went out (FR-32).
//   GET   shows both lists
//   POST  puts the emails that failed 3 times back in the queue

require_once __DIR__ . '/includes/init.php';
require_once __DIR__ . '/includes/paging.php';
require_once __DIR__ . '/includes/activity.php';   // log_activity()
require_role('admin');

$currentUser = current_user();
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $statement = $pdo->prepare('UPDATE email_queue SET attempts = 0 WHERE attempts >= 3');
    $statement->execute();
    $count = $statement->rowCount();
    if ($count > 0) {
        log_activity($pdo, $currentUser['id'], 'Emails sent again', $count . ' failed email(s) put back in the queue');
    }
    redirect('admin-emails.php');   // the page itself then starts sending them (see footer.php)
}

// The oldest 50 waiting emails, those that failed 3 times first
$statement = $pdo->query('SELECT q.subject, q.attempts, q.created_at, u.full_name, u.email
                          FROM email_queue q
                          JOIN users u ON u.user_id = q.user_id
                          ORDER BY q.attempts DESC, q.queue_id
                          LIMIT 50');
$waiting = $statement->fetchAll();

$statement = $pdo->query('SELECT COUNT(*) FROM email_queue WHERE attempts >= 3');
$stoppedCount = (int) $statement->fetchColumn();

$statement = $pdo->query('SELECT COUNT(*) FROM email_log');
$total = (int) $statement->fetchColumn();
$perPage = 50;
$pages = page_count($total, $perPage);
$page = current_page($pages);
$offset = ($page - 1) * $perPage;

$statement = $pdo->query('SELECT l.email_type, l.status, l.sent_at, u.user_id, u.full_name, u.email
                          FROM email_log l
                          JOIN users u ON u.user_id = l.user_id
                          ORDER BY l.email_id DESC
                          LIMIT ' . $perPage . ' OFFSET ' . $offset);
$sentEmails = $statement->fetchAll();

$pageTitle = 'Emails';
require __DIR__ . '/includes/header.php';
?>

<h1 class="h3 mb-3">Emails</h1>

<div class="d-flex justify-content-between align-items-center mb-2">
  <h2 class="h5 mb-0">Waiting</h2>
  <?php if ($stoppedCount > 0) { ?>
    <form method="post" action="admin-emails.php">
      <?php echo csrf_field(); ?>
      <button type="submit" class="btn btn-sm btn-primary">Send again (<?php echo e($stoppedCount); ?>)</button>
    </form>
  <?php } ?>
</div>
<?php if (count($waiting) === 0) { ?>
  <p class="text-muted">No emails are waiting.</p>
<?php } else { ?>
  <div class="table-responsive mb-4">
    <table class="table table-stack align-middle bg-white">
      <thead class="table-light">
        <tr>
          <th>To</th>
          <th>Subject</th>
          <th>Waiting since</th>
          <th>State</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($waiting as $email) { ?>
          <tr>
            <td><?php echo e($email['full_name']); ?><div class="small text-muted"><?php echo e($email['email']); ?></div></td>
            <td><?php echo e($email['subject']); ?></td>
            <td><?php echo e(format_datetime($email['created_at'])); ?></td>
            <td>
              <?php if ((int) $email['attempts'] >= 3) { ?>
                <span class="badge bg-danger">Failed 3 times</span>
              <?php } else { ?>
                <span class="badge bg-secondary">In the queue</span>
              <?php } ?>
            </td>
          </tr>
        <?php } ?>
      </tbody>
    </table>
  </div>
<?php } ?>

<h2 class="h5 mt-4">Sent</h2>
<?php if ($total === 0) { ?>
  <p class="text-muted">No emails have been sent yet.</p>
<?php } else { ?>
  <div class="table-responsive">
    <table class="table table-stack align-middle bg-white">
      <thead class="table-light">
        <tr>
          <th>When</th>
          <th>To</th>
          <th>Email</th>
          <th>Result</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($sentEmails as $email) { ?>
          <tr>
            <td><?php echo e(format_datetime($email['sent_at'])); ?></td>
            <td><a href="admin-user.php?id=<?php echo e($email['user_id']); ?>"><?php echo e($email['full_name']); ?></a>
              <div class="small text-muted"><?php echo e($email['email']); ?></div></td>
            <td><?php echo e(email_type_label($email['email_type'])); ?></td>
            <td>
              <?php if ($email['status'] === 'sent') { ?>
                <span class="badge bg-success">Sent</span>
              <?php } else { ?>
                <span class="badge bg-danger">Failed</span>
              <?php } ?>
            </td>
          </tr>
        <?php } ?>
      </tbody>
    </table>
  </div>
  <?php show_page_links('admin-emails.php', array(), $page, $pages); ?>
<?php } ?>

<a href="admin.php" class="btn btn-link px-0 mt-3">&larr; Back to the admin panel</a>

<?php require __DIR__ . '/includes/footer.php'; ?>
