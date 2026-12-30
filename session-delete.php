<?php
// session-delete.php: delete one session (CRUD 2: Delete). POST only, owner only.

require_once __DIR__ . '/includes/init.php';
require_role('organiser');

// Deleting only ever happens from the form button (POST), never from a link
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('organiser-events.php');
}

$currentUser = current_user();
$sessionId = (int) post_value('session_id');
$pdo = db();

// Find the session's event, but only if this organiser owns it
$statement = $pdo->prepare('SELECT s.event_id, e.status
                            FROM sessions s
                            JOIN events e ON e.event_id = s.event_id
                            WHERE s.session_id = :session_id AND e.organiser_id = :organiser_id');
$statement->execute(array('session_id' => $sessionId, 'organiser_id' => $currentUser['id']));
$found = $statement->fetch();

if ($found === false) {
    show_not_found('Session not found.');
}

$eventId = (int) $found['event_id'];

// The certificates of a completed event depend on its sessions, so they can no longer change
if ($found['status'] === 'completed') {
    redirect('organiser-events.php?locked=1');
}

try {
    $statement = $pdo->prepare('DELETE FROM sessions WHERE session_id = :session_id');
    $statement->execute(array('session_id' => $sessionId));
    redirect('event-form.php?id=' . $eventId . '&session_deleted=1');

} catch (PDOException $exception) {
    // SQLSTATE 23000: a database rule blocked the delete.
    // For sessions, that means attendance has already been recorded (the attendance foreign key).
    if ($exception->getCode() === '23000') {
        redirect('event-form.php?id=' . $eventId . '&session_not_deleted=1');
    }
    throw $exception;
}
