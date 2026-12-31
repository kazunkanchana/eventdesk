<?php
// event-publish.php: submit a draft event for approval (FR-06, FR-28).
// POST only, owner only, and only when the event has at least one session.
// The event becomes pending. The admin then publishes it or sends it back (admin-event-review.php).

require_once __DIR__ . '/includes/init.php';
require_once __DIR__ . '/includes/activity.php';   // queue_email_to_admins()
require_role('organiser');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('organiser-events.php');
}

$currentUser = current_user();
$eventId = (int) post_value('event_id');

// One query with every rule: this organiser's own draft, it has at least one session, and people still
// have time to register. An event that was approved before (it has a change_note) may be submitted again
// after its deadline, because people are already registered for it.
// An old review note is emptied, because the event is being submitted again.
$now = date('Y-m-d H:i:s');
$pdo = db();
$statement = $pdo->prepare("UPDATE events
                            SET status = 'pending', review_note = NULL
                            WHERE event_id = :event_id
                              AND organiser_id = :organiser_id
                              AND status = 'draft'
                              AND (registration_deadline > :now OR change_note IS NOT NULL)
                              AND EXISTS (SELECT 1 FROM sessions WHERE sessions.event_id = events.event_id)");
$statement->execute(array('event_id' => $eventId, 'organiser_id' => $currentUser['id'], 'now' => $now));

if ($statement->rowCount() === 1) {
    // Tell the admins that an event is waiting for a decision
    $statement = $pdo->prepare('SELECT title FROM events WHERE event_id = :event_id');
    $statement->execute(array('event_id' => $eventId));
    $title = $statement->fetchColumn();

    $lines = array($currentUser['name'] . ' has submitted "' . $title . '". Please check it.');
    queue_email_to_admins($pdo, 'event_waiting', 'Waiting for approval: ' . $title,
        $lines, 'Review the event', 'admin-event-review.php?id=' . $eventId);

    redirect('organiser-events.php?submitted=1');
} else {
    redirect('organiser-events.php?not_submitted=1');
}
