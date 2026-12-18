<?php
// index.php: public list of published events (FR-07). Anyone can browse and search.

require_once __DIR__ . '/includes/init.php';

$pdo = db();

// Optional search text from the address, for example index.php?q=workshop
$search = '';
if (isset($_GET['q']) && is_string($_GET['q'])) {
    $search = trim($_GET['q']);   // remove spaces at the start and end
}

// Published events with their number of sessions, first session and registrations so far
$sql = "SELECT e.event_id, e.title, e.venue, e.capacity, e.registration_deadline,
               (SELECT COUNT(*) FROM sessions s WHERE s.event_id = e.event_id) AS session_count,
               (SELECT MIN(s.start_time) FROM sessions s WHERE s.event_id = e.event_id) AS first_session,
               (SELECT COUNT(*) FROM registrations r
                 WHERE r.event_id = e.event_id AND r.status = 'registered') AS registered_count
        FROM events e
        WHERE e.status = 'published'";
$params = array();

// Only list events that are still open for registration, as the page heading says.
// PHP's clock is used (Sri Lankan time, set in init.php), not MySQL's NOW(), as in register.php.
$now = date('Y-m-d H:i:s');
$sql = $sql . ' AND e.registration_deadline > :now';
$params['now'] = $now;

// The search text goes in as a value of the prepared statement, never into the SQL itself
if ($search !== '') {
    // Add the search condition to the end of the SQL text (the . joins two pieces of text)
    $sql = $sql . ' AND (e.title LIKE :search_title OR e.venue LIKE :search_venue)';
    // % means "any characters", so the search text can appear anywhere in the title or venue
    $params['search_title'] = '%' . $search . '%';
    $params['search_venue'] = '%' . $search . '%';
}

// Soonest event first
$sql = $sql . ' ORDER BY first_session';

$statement = $pdo->prepare($sql);
$statement->execute($params);
$events = $statement->fetchAll();

$pageTitle = 'Events';
require __DIR__ . '/includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-4">
  <div>
    <h1 class="h3 mb-1">Upcoming events</h1>
    <p class="text-muted mb-0">Trainings and workshops that are open for registration.</p>
  </div>
  <form method="get" action="index.php" class="d-flex gap-2" role="search">
    <input type="search" name="q" class="form-control" placeholder="Search title or venue"
           value="<?php echo e($search); ?>">
    <button type="submit" class="btn btn-outline-primary">Search</button>
  </form>
</div>

<?php if (count($events) === 0) { ?>

  <div class="alert alert-info">
    <?php if ($search !== '') { ?>
      No published events match "<?php echo e($search); ?>". <a href="index.php">Show all events</a>
    <?php } else { ?>
      There are no published events at the moment. Please check back later.
    <?php } ?>
  </div>

<?php } else { ?>

  <div class="row g-3">
    <?php foreach ($events as $event) { ?>
      <?php
      // Places left = capacity minus people already registered
      $placesLeft = $event['capacity'] - $event['registered_count'];
      if ($placesLeft < 0) {
          $placesLeft = 0;
      }
      ?>
      <div class="col-md-6 col-lg-4">
        <div class="card h-100">
          <div class="card-body d-flex flex-column">
            <h2 class="h5 card-title"><?php echo e($event['title']); ?></h2>
            <p class="text-muted small mb-2"><?php echo e($event['venue']); ?></p>
            <ul class="list-unstyled small mb-3">
              <li><strong>Starts:</strong> <?php echo e(format_datetime($event['first_session'])); ?></li>
              <li><strong>Sessions:</strong> <?php echo e($event['session_count']); ?></li>
              <li><strong>Register by:</strong> <?php echo e(format_datetime($event['registration_deadline'])); ?></li>
              <li><strong>Places left:</strong> <?php echo e($placesLeft); ?> of <?php echo e($event['capacity']); ?></li>
            </ul>
            <a href="event.php?id=<?php echo e($event['event_id']); ?>" class="btn btn-primary mt-auto">View details</a>
          </div>
        </div>
      </div>
    <?php } ?>
  </div>

<?php } ?>

<?php require __DIR__ . '/includes/footer.php'; ?>
