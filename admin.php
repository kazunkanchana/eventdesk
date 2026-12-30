<?php
// admin.php: the admin's start page (FR-27, FR-28). It shows what is waiting for a decision.

require_once __DIR__ . '/includes/init.php';
require_role('admin');

$pdo = db();

// Messages sent back from admin-user-status.php and admin-event-review.php
$message = '';
$messageType = 'success';
if (isset($_GET['done'])) {
    $message = 'Your decision has been saved, and the organiser has been told by email.';
}
if (isset($_GET['email_failed'])) {
    $message = 'Your decision has been saved, but the email to the organiser could not be sent.';
    $messageType = 'warning';
}
if (isset($_GET['not_done'])) {
    $message = 'Nothing was changed. Someone may have decided this already.';
    $messageType = 'warning';
}

// The figures on this page, in one query with small queries inside it
$statement = $pdo->prepare("SELECT
    (SELECT COUNT(*) FROM users WHERE role = 'participant') AS participants,
    (SELECT COUNT(*) FROM users WHERE role = 'organiser' AND account_status = 'active') AS organisers,
    (SELECT COUNT(*) FROM events WHERE status = 'published') AS published_events,
    (SELECT COUNT(*) FROM registrations WHERE status = 'registered') AS registrations,
    (SELECT COUNT(*) FROM email_queue) AS waiting_emails");
$statement->execute();
$totals = $statement->fetch();

// New organisers who have confirmed their email address, the longest waiting first
$statement = $pdo->prepare("SELECT user_id, full_name, email, created_at
                            FROM users
                            WHERE role = 'organiser' AND account_status = 'pending'
                              AND email_verified_at IS NOT NULL
                            ORDER BY created_at");
$statement->execute();
$pendingOrganisers = $statement->fetchAll();

// Events that organisers have submitted
$statement = $pdo->prepare("SELECT e.event_id, e.title, e.venue, e.capacity, e.change_note, u.full_name,
                                   (SELECT COUNT(*) FROM sessions s WHERE s.event_id = e.event_id) AS session_count,
                                   (SELECT MIN(s.start_time) FROM sessions s WHERE s.event_id = e.event_id) AS first_session
                            FROM events e
                            JOIN users u ON u.user_id = e.organiser_id
                            WHERE e.status = 'pending'
                            ORDER BY first_session");
$statement->execute();
$pendingEvents = $statement->fetchAll();

$pageTitle = 'Admin panel';
require __DIR__ . '/includes/header.php';
?>

<h1 class="h3 mb-3">Admin panel</h1>

<?php if ($message !== '') { ?>
  <div class="alert alert-<?php echo $messageType; ?>"><?php echo e($message); ?></div>
<?php } ?>

<div class="row g-3 mb-4">
  <div class="col-6 col-md-3">
    <div class="card text-center h-100"><div class="card-body">
      <div class="text-muted small">Participants</div>
      <div class="h3 mb-0"><?php echo e($totals['participants']); ?></div>
    </div></div>
  </div>
  <div class="col-6 col-md-3">
    <div class="card text-center h-100"><div class="card-body">
      <div class="text-muted small">Active organisers</div>
      <div class="h3 mb-0"><?php echo e($totals['organisers']); ?></div>
    </div></div>
  </div>
  <div class="col-6 col-md-3">
    <div class="card text-center h-100"><div class="card-body">
      <div class="text-muted small">Published events</div>
      <div class="h3 mb-0"><?php echo e($totals['published_events']); ?></div>
    </div></div>
  </div>
  <div class="col-6 col-md-3">
    <div class="card text-center h-100"><div class="card-body">
      <div class="text-muted small">Registrations</div>
      <div class="h3 mb-0"><?php echo e($totals['registrations']); ?></div>
    </div></div>
  </div>
</div>

<?php if ((int) $totals['waiting_emails'] > 0) { ?>
  <p class="small text-muted">Emails waiting to be sent: <?php echo e($totals['waiting_emails']); ?>.
    The scheduled task sends them every 5 minutes.</p>
<?php } ?>

<!-- New organisers -->
<h2 class="h5">Organisers waiting for approval</h2>
<?php if (count($pendingOrganisers) === 0) { ?>
  <p class="text-muted">No organisers are waiting.</p>
<?php } else { ?>
  <div class="table-responsive mb-4">
    <table class="table align-middle bg-white">
      <thead class="table-light">
        <tr>
          <th>Name</th>
          <th>Email</th>
          <th>Signed up</th>
          <th class="text-end">Decision</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($pendingOrganisers as $person) { ?>
          <tr>
            <td><?php echo e($person['full_name']); ?></td>
            <td><?php echo e($person['email']); ?></td>
            <td><?php echo e(format_datetime($person['created_at'])); ?></td>
            <td class="text-end">
              <!-- One form with two buttons. Only the button that is pressed sends its value as "action". -->
              <form method="post" action="admin-user-status.php" class="d-inline">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="user_id" value="<?php echo e($person['user_id']); ?>">
                <button type="submit" name="action" value="approve" class="btn btn-sm btn-success">Approve</button>
                <button type="submit" name="action" value="reject" class="btn btn-sm btn-outline-danger"
                        onclick="return confirm('Reject this organiser?');">Reject</button>
              </form>
            </td>
          </tr>
        <?php } ?>
      </tbody>
    </table>
  </div>
<?php } ?>

<!-- Submitted events -->
<h2 class="h5 mt-4">Events waiting for approval</h2>
<?php if (count($pendingEvents) === 0) { ?>
  <p class="text-muted">No events are waiting.</p>
<?php } else { ?>
  <div class="table-responsive">
    <table class="table align-middle bg-white">
      <thead class="table-light">
        <tr>
          <th>Event</th>
          <th>Organiser</th>
          <th>First session</th>
          <th class="text-center">Sessions</th>
          <th class="text-end">Decision</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($pendingEvents as $event) { ?>
          <tr>
            <td>
              <?php echo e($event['title']); ?>
              <?php if ($event['change_note'] !== null) { ?>
                <span class="badge bg-info text-dark">Changed after approval</span>
              <?php } ?>
              <div class="small text-muted"><?php echo e($event['venue']); ?></div>
            </td>
            <td><?php echo e($event['full_name']); ?></td>
            <td><?php echo e(format_datetime($event['first_session'])); ?></td>
            <td class="text-center"><?php echo e($event['session_count']); ?></td>
            <td class="text-end">
              <a href="admin-event-review.php?id=<?php echo e($event['event_id']); ?>" class="btn btn-sm btn-primary">Review</a>
            </td>
          </tr>
        <?php } ?>
      </tbody>
    </table>
  </div>
<?php } ?>

<?php require __DIR__ . '/includes/footer.php'; ?>
