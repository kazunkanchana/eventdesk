<?php
// event-publish.php: publish a draft event (FR-06).
// POST only, owner only, and only when the event has at least one session.

require_once __DIR__ . '/includes/init.php';
require_role('organiser');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('organiser-events.php');
}

$currentUser = current_user();
$eventId = (int) post_value('event_id');

// One query with every rule: this organiser's own draft, and it has at least one session
$pdo = db();
$statement = $pdo->prepare("UPDATE events
                            SET status = 'published'
                            WHERE event_id = :event_id
                              AND organiser_id = :organiser_id
                              AND status = 'draft'
                              AND EXISTS (SELECT 1 FROM sessions WHERE sessions.event_id = events.event_id)");
$statement->execute(array('event_id' => $eventId, 'organiser_id' => $currentUser['id']));

if ($statement->rowCount() === 1) {
    redirect('organiser-events.php?published=1');
} else {
    redirect('organiser-events.php?not_published=1');
}
