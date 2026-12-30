<?php
// event-complete.php: mark a published event as completed (the second half of FR-06).
// POST only, owner only, and only after the event's last session has ended.
// A completed event is what allows certificates to be generated (FR-18), so an event must not be
// completed while it still has sessions to come.

require_once __DIR__ . '/includes/init.php';
require_once __DIR__ . '/includes/activity.php';   // log_activity()
require_role('organiser');

// Completing changes the database, so only a form sent with POST may do it (as in event-publish.php)
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('organiser-events.php');
}

$currentUser = current_user();
$eventId = (int) post_value('event_id');

// PHP's clock (Sri Lankan time, set in init.php), not MySQL's NOW(), as in register.php and index.php
$now = date('Y-m-d H:i:s');

// One query with every rule, like event-publish.php:
// this organiser's own event, published, with at least one session, and no session ending after now.
// If any rule fails, no row matches, rowCount() is 0 and nothing changes.
$pdo = db();
$statement = $pdo->prepare("UPDATE events
                            SET status = 'completed'
                            WHERE event_id = :event_id
                              AND organiser_id = :organiser_id
                              AND status = 'published'
                              AND EXISTS (SELECT 1 FROM sessions
                                          WHERE sessions.event_id = events.event_id)
                              AND NOT EXISTS (SELECT 1 FROM sessions
                                              WHERE sessions.event_id = events.event_id
                                                AND sessions.end_time > :now)");
$statement->execute(array(
    'event_id' => $eventId,
    'organiser_id' => $currentUser['id'],
    'now' => $now,
));

if ($statement->rowCount() === 1) {
    // Write it down in the activity log, with the event's title
    $statement = $pdo->prepare('SELECT title FROM events WHERE event_id = :event_id');
    $statement->execute(array('event_id' => $eventId));
    $title = $statement->fetchColumn();
    log_activity($pdo, $currentUser['id'], 'Event completed', '"' . $title . '"');

    redirect('report.php?event_id=' . $eventId . '&completed=1');
} else {
    redirect('organiser-events.php?not_completed=1');
}
