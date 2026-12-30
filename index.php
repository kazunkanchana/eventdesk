<?php
// index.php: public list of events (FR-07). Anyone can browse and search. There are three views:
//   index.php               published events that are open for registration
//   index.php?view=closed   registration has closed, but the event is not over yet
//   index.php?view=past     events that have taken place

require_once __DIR__ . '/includes/init.php';
require_once __DIR__ . '/includes/paging.php';   // page_count(), current_page(), show_page_links()

$pdo = db();

// Optional search text from the address, for example index.php?q=workshop
$search = '';
if (isset($_GET['q']) && is_string($_GET['q'])) {
    $search = trim($_GET['q']);   // remove spaces at the start and end
}

// Which view: the text from the address is compared with the two known words, and never used in the SQL
$view = 'open';
if (isset($_GET['view']) && $_GET['view'] === 'closed') {
    $view = 'closed';
}
if (isset($_GET['view']) && $_GET['view'] === 'past') {
    $view = 'past';
}

// PHP's clock is used (Sri Lankan time, set in init.php), not MySQL's NOW(), as in register.php.
// The conditions are kept apart from the rest of the query, because the count below needs them too.
$now = date('Y-m-d H:i:s');
$params = array('now' => $now);

if ($view === 'open') {
    $heading = 'Upcoming events';
    $introText = 'Trainings and workshops that are open for registration.';
    $where = "e.status = 'published' AND e.registration_deadline > :now";
    $order = 'first_session';                 // soonest first
} elseif ($view === 'closed') {
    $heading = 'Registration closed';
    $introText = 'Events that are coming up or running now, but no longer take registrations.';
    $where = "e.status = 'published' AND e.registration_deadline <= :now
              AND EXISTS (SELECT 1 FROM sessions s WHERE s.event_id = e.event_id AND s.end_time > :now_2)";
    $params['now_2'] = $now;
    $order = 'first_session';
} else {
    $heading = 'Past events';
    $introText = 'Trainings and workshops that have already taken place.';
    $where = "(e.status = 'completed'
               OR (e.status = 'published'
                   AND NOT EXISTS (SELECT 1 FROM sessions s WHERE s.event_id = e.event_id AND s.end_time > :now)))";
    $order = 'first_session DESC';            // newest first
}

// Events of an organiser the admin has suspended are not shown
$where = $where . " AND o.account_status = 'active'";

// The search text goes in as a value of the prepared statement, never into the SQL itself
if ($search !== '') {
    // Add the search condition to the end of the SQL text (the . joins two pieces of text)
    $where = $where . ' AND (e.title LIKE :search_title OR e.venue LIKE :search_venue)';
    // % means "any characters", so the search text can appear anywhere in the title or venue
    $params['search_title'] = '%' . $search . '%';
    $params['search_venue'] = '%' . $search . '%';
}

// Count the events first, to know how many pages there are
$perPage = 12;
$statement = $pdo->prepare('SELECT COUNT(*) FROM events e JOIN users o ON o.user_id = e.organiser_id WHERE ' . $where);
$statement->execute($params);
$total = (int) $statement->fetchColumn();
$pages = page_count($total, $perPage);
$page = current_page($pages);
$offset = ($page - 1) * $perPage;   // how many events to skip. Both numbers are ours, not typed text.

// The events of this page, with their number of sessions, first session, registrations and people who came
$sql = "SELECT e.event_id, e.title, e.venue, e.capacity, e.registration_deadline,
               (SELECT COUNT(*) FROM sessions s WHERE s.event_id = e.event_id) AS session_count,
               (SELECT MIN(s.start_time) FROM sessions s WHERE s.event_id = e.event_id) AS first_session,
               (SELECT COUNT(*) FROM registrations r
                 WHERE r.event_id = e.event_id AND r.status = 'registered') AS registered_count,
               (SELECT COUNT(DISTINCT a.registration_id) FROM attendance a
                 JOIN sessions s ON s.session_id = a.session_id
                 WHERE s.event_id = e.event_id) AS attended_count
        FROM events e
        JOIN users o ON o.user_id = e.organiser_id
        WHERE " . $where . "
        ORDER BY " . $order . ", e.event_id
        LIMIT " . $perPage . " OFFSET " . $offset;
$statement = $pdo->prepare($sql);
$statement->execute($params);
$events = $statement->fetchAll();

$pageTitle = 'Events';
require __DIR__ . '/includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-4">
  <div>
    <h1 class="h3 mb-1"><?php echo e($heading); ?></h1>
    <p class="text-muted mb-0"><?php echo e($introText); ?></p>
  </div>
  <form method="get" action="index.php" class="d-flex gap-2" role="search">
    <input type="hidden" name="view" value="<?php echo e($view); ?>">
    <input type="search" name="q" class="form-control" placeholder="Search title or venue"
           value="<?php echo e($search); ?>">
    <button type="submit" class="btn btn-outline-primary">Search</button>
  </form>
</div>

<!-- The three views -->
<ul class="nav nav-tabs mb-4">
  <li class="nav-item">
    <a class="nav-link <?php if ($view === 'open') { echo 'active'; } ?>" href="index.php">Open for registration</a>
  </li>
  <li class="nav-item">
    <a class="nav-link <?php if ($view === 'closed') { echo 'active'; } ?>" href="index.php?view=closed">Registration closed</a>
  </li>
  <li class="nav-item">
    <a class="nav-link <?php if ($view === 'past') { echo 'active'; } ?>" href="index.php?view=past">Past events</a>
  </li>
</ul>

<?php if (count($events) === 0) { ?>

  <div class="alert alert-info">
    <?php if ($search !== '') { ?>
      No events match "<?php echo e($search); ?>". <a href="index.php?view=<?php echo e($view); ?>">Show all events</a>
    <?php } else { ?>
      There are no events here at the moment. Please check back later.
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
              <li><strong><?php if ($view === 'past') { echo 'Date'; } else { echo 'Starts'; } ?>:</strong> <?php echo e(format_datetime($event['first_session'])); ?></li>
              <li><strong>Sessions:</strong> <?php echo e($event['session_count']); ?></li>
              <?php if ($view === 'open') { ?>
                <li><strong>Register by:</strong> <?php echo e(format_datetime($event['registration_deadline'])); ?></li>
                <li><strong>Places left:</strong> <?php echo e($placesLeft); ?> of <?php echo e($event['capacity']); ?></li>
              <?php } elseif ($view === 'closed') { ?>
                <li><strong>Registered:</strong> <?php echo e($event['registered_count']); ?></li>
              <?php } else { ?>
                <li><strong>Took part:</strong> <?php echo e($event['attended_count']); ?></li>
              <?php } ?>
            </ul>
            <a href="event.php?id=<?php echo e($event['event_id']); ?>" class="btn btn-primary mt-auto">View details</a>
          </div>
        </div>
      </div>
    <?php } ?>
  </div>

  <?php show_page_links('index.php', array('view' => $view, 'q' => $search), $page, $pages); ?>

<?php } ?>

<?php require __DIR__ . '/includes/footer.php'; ?>
