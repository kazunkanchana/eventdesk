<?php
// admin-user.php: everything about one account on one page (FR-27). It only reads.
//   admin-user.php?id=2
// A participant's page lists their registrations, an organiser's page lists their events.

require_once __DIR__ . '/includes/init.php';
require_role('admin');

$pdo = db();

$userId = 0;
if (isset($_GET['id'])) {
    $userId = (int) $_GET['id'];
}

$statement = $pdo->prepare('SELECT user_id, full_name, email, role, account_status, email_verified_at, created_at
                            FROM users
                            WHERE user_id = :user_id');
$statement->execute(array('user_id' => $userId));
$person = $statement->fetch();

if ($person === false) {
    show_not_found('User not found.');
}

// The events this person registered for, newest first. The list stays empty for an organiser.
$statement = $pdo->prepare('SELECT e.event_id, e.title, r.status, r.registered_at, r.cancelled_at, c.verification_code,
                                   (SELECT COUNT(*) FROM sessions s WHERE s.event_id = e.event_id) AS session_count,
                                   (SELECT COUNT(*) FROM attendance a WHERE a.registration_id = r.registration_id) AS attended
                            FROM registrations r
                            JOIN events e ON e.event_id = r.event_id
                            LEFT JOIN certificates c ON c.registration_id = r.registration_id
                            WHERE r.user_id = :user_id
                            ORDER BY r.registered_at DESC');
$statement->execute(array('user_id' => $userId));
$registrations = $statement->fetchAll();

// The events this person organises. The list stays empty for a participant.
$statement = $pdo->prepare("SELECT e.event_id, e.title, e.status, e.capacity,
                                   (SELECT MIN(s.start_time) FROM sessions s WHERE s.event_id = e.event_id) AS first_session,
                                   (SELECT COUNT(*) FROM registrations r
                                     WHERE r.event_id = e.event_id AND r.status = 'registered') AS registered_count
                            FROM events e
                            WHERE e.organiser_id = :user_id
                            ORDER BY e.created_at DESC");
$statement->execute(array('user_id' => $userId));
$events = $statement->fetchAll();

// The last 10 emails to this person, to answer "I did not get an email"
$statement = $pdo->prepare('SELECT email_type, status, sent_at
                            FROM email_log
                            WHERE user_id = :user_id
                            ORDER BY email_id DESC
                            LIMIT 10');
$statement->execute(array('user_id' => $userId));
$emails = $statement->fetchAll();

$pageTitle = $person['full_name'];
require __DIR__ . '/includes/header.php';
?>

<h1 class="h3 mb-3">
  <?php echo e($person['full_name']); ?>
  <span class="badge <?php echo account_status_badge($person['account_status']); ?> align-middle fs-6"><?php echo e(ucfirst($person['account_status'])); ?></span>
</h1>

<div class="card mb-4">
  <div class="card-body">
    <div class="row g-2">
      <div class="col-md-6"><strong>Email:</strong> <?php echo e($person['email']); ?></div>
      <div class="col-md-6"><strong>Role:</strong> <?php echo e(ucfirst($person['role'])); ?></div>
      <div class="col-md-6"><strong>Joined:</strong> <?php echo e(format_datetime($person['created_at'])); ?></div>
      <div class="col-md-6"><strong>Email confirmed:</strong> <?php echo e(format_datetime($person['email_verified_at'])); ?></div>
    </div>
  </div>
</div>

<?php if ($person['role'] === 'participant') { ?>
  <h2 class="h5">Registrations (<?php echo e(count($registrations)); ?>)</h2>
  <?php if (count($registrations) === 0) { ?>
    <p class="text-muted">This person has not registered for any event.</p>
  <?php } else { ?>
    <div class="table-responsive mb-4">
      <table class="table table-stack align-middle bg-white">
        <thead class="table-light">
          <tr>
            <th>Event</th>
            <th>Registered on</th>
            <th>Status</th>
            <th>Sessions attended</th>
            <th>Certificate</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($registrations as $row) { ?>
            <tr>
              <td><a href="report.php?event_id=<?php echo e($row['event_id']); ?>"><?php echo e($row['title']); ?></a></td>
              <td><?php echo e(format_datetime($row['registered_at'])); ?></td>
              <td>
                <?php echo e(ucfirst($row['status'])); ?>
                <?php if ($row['status'] === 'cancelled') { ?>
                  <div class="small text-muted"><?php echo e(format_datetime($row['cancelled_at'])); ?></div>
                <?php } ?>
              </td>
              <td><?php echo e($row['attended']); ?> of <?php echo e($row['session_count']); ?></td>
              <td>
                <?php if ($row['verification_code'] !== null) { ?>
                  <a href="verify.php?code=<?php echo e($row['verification_code']); ?>"><?php echo e($row['verification_code']); ?></a>
                <?php } else { echo '-'; } ?>
              </td>
            </tr>
          <?php } ?>
        </tbody>
      </table>
    </div>
  <?php } ?>
<?php } ?>

<?php if ($person['role'] === 'organiser') { ?>
  <h2 class="h5">Events (<?php echo e(count($events)); ?>)</h2>
  <?php if (count($events) === 0) { ?>
    <p class="text-muted">This organiser has not created any events.</p>
  <?php } else { ?>
    <div class="table-responsive mb-4">
      <table class="table table-stack align-middle bg-white">
        <thead class="table-light">
          <tr>
            <th>Event</th>
            <th>First session</th>
            <th class="text-center">Registered</th>
            <th>Status</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($events as $event) { ?>
            <tr>
              <td><a href="report.php?event_id=<?php echo e($event['event_id']); ?>"><?php echo e($event['title']); ?></a></td>
              <td><?php echo e(format_datetime($event['first_session'])); ?></td>
              <td class="text-center"><?php echo e($event['registered_count']); ?> / <?php echo e($event['capacity']); ?></td>
              <td><span class="badge <?php echo event_status_badge($event['status']); ?>"><?php echo e(ucfirst($event['status'])); ?></span></td>
            </tr>
          <?php } ?>
        </tbody>
      </table>
    </div>
  <?php } ?>
<?php } ?>

<h2 class="h5">Last emails</h2>
<?php if (count($emails) === 0) { ?>
  <p class="text-muted">No emails have been sent to this person.</p>
<?php } else { ?>
  <ul class="list-unstyled small">
    <?php foreach ($emails as $email) { ?>
      <li><?php echo e(format_datetime($email['sent_at'])); ?>: <?php echo e(email_type_label($email['email_type'])); ?> (<?php echo e($email['status']); ?>)</li>
    <?php } ?>
  </ul>
<?php } ?>

<a href="admin-users.php" class="btn btn-link px-0 mt-3">&larr; Back to Users</a>

<?php require __DIR__ . '/includes/footer.php'; ?>
