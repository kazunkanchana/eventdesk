<?php
// session-delete.php: delete one session (CRUD 2: Delete). POST only, owner only.

require_once __DIR__ . '/includes/init.php';
require_once __DIR__ . '/includes/events.php';   // record_event_change()
require_role('organiser');

// Deleting only ever happens from the form button (POST), never from a link
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('organiser-events.php');
}

$currentUser = current_user();
$sessionId = (int) post_value('session_id');
$pdo = db();

// Find the session's event, but only if this organiser owns it
$statement = $pdo->prepare('SELECT s.event_id, s.title, e.status,
                                   (SELECT COUNT(*) FROM sessions x WHERE x.event_id = e.event_id) AS session_count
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
if ($found['status'] === 'completed' || $found['status'] === 'cancelled') {
    redirect('organiser-events.php?locked=1');
}

// Only a draft may be without sessions. An event that is published or waiting for approval
// always keeps at least one, or there would be nothing to attend.
$sessionCount = (int) $found['session_count'];
if ($found['status'] !== 'draft' && $sessionCount === 1) {
    redirect('event-form.php?id=' . $eventId . '&last_session=1');
}

try {
    $pdo->beginTransaction();   // the delete and its change note belong together
    $statement = $pdo->prepare('DELETE FROM sessions WHERE session_id = :session_id');
    $statement->execute(array('session_id' => $sessionId));

    // An approved event goes back to the admin when its sessions change (FR-29)
    record_event_change($pdo, $eventId, 'Session deleted: "' . $found['title'] . '"');
    $pdo->commit();
    redirect('event-form.php?id=' . $eventId . '&session_deleted=1');

} catch (PDOException $exception) {
    $pdo->rollBack();   // nothing was saved, so end the transaction

    // SQLSTATE 23000: a database rule blocked the delete.
    // For sessions, that means attendance has already been recorded (the attendance foreign key).
    if ($exception->getCode() === '23000') {
        redirect('event-form.php?id=' . $eventId . '&session_not_deleted=1');
    }
    throw $exception;
}
