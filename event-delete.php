<?php
// event-delete.php: delete a draft event (CRUD 1: Delete).
// Only accepts POST, only the owner's own events, only drafts that nobody has registered for.
// The event's sessions are deleted too, by ON DELETE CASCADE in the database.

require_once __DIR__ . '/includes/init.php';
require_role('organiser');

// Deleting must never happen from a plain link (GET), only from the form button (POST)
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('organiser-events.php');
}

$currentUser = current_user();
$eventId = (int) post_value('event_id');

// All the rules are in one query: this event, owned by this organiser, still a draft, and with no
// registrations. An event the admin has unpublished is a draft again, but people may be registered for it.
$pdo = db();
$statement = $pdo->prepare("DELETE FROM events
                            WHERE event_id = :event_id
                              AND organiser_id = :organiser_id
                              AND status = 'draft'
                              AND NOT EXISTS (SELECT 1 FROM registrations
                                              WHERE registrations.event_id = events.event_id)");
$statement->execute(array('event_id' => $eventId, 'organiser_id' => $currentUser['id']));

// rowCount() says how many rows were deleted: 1 if it worked, 0 if it was not allowed or not found
if ($statement->rowCount() === 1) {
    redirect('organiser-events.php?deleted=1');
} else {
    redirect('organiser-events.php?not_deleted=1');
}