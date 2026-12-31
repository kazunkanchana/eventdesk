<?php
// events.php: the rules for changing an event after the admin has approved it (FR-29).
// deadline_problem() uses format_datetime(), so helpers.php must be loaded first.

require_once __DIR__ . '/activity.php';   // queue_email_to_admins()

// event_changes() compares an event from the database with the new values from the form.
// It gives back a list of sentences, one for each field that is different, or an empty list.
// It uses no database, so PHPUnit can test it.
function event_changes($event, $newValues)
{
    // The columns to compare, with the name the admin will read
    $labels = array(
        'title' => 'Title',
        'venue' => 'Venue',
        'capacity' => 'Capacity',
        'registration_deadline' => 'Registration deadline',
        'min_attendance_pct' => 'Minimum attendance',
    );

    $changes = array();
    foreach ($labels as $column => $label) {
        // MySQL may give a number and the form gives text, so turn both into text before comparing
        $old = (string) $event[$column];
        $new = (string) $newValues[$column];

        if ($old !== $new) {
            $changes[] = $label . ': "' . $old . '" is now "' . $new . '"';
        }
    }

    // The description can be long, so only say that it changed
    $oldDescription = (string) $event['description'];
    $newDescription = (string) $newValues['description'];
    if ($oldDescription !== $newDescription) {
        $changes[] = 'The description was changed';
    }

    return $changes;
}

// record_event_change() writes down one change, and sends a published event back to the admin.
// - A published event becomes pending. It leaves the Events page until the admin approves it again.
//   People who are already registered keep their place and their QR code.
// - An event that has a change_note already (it was approved before) gets one more line.
// - A new event that was never approved matches neither, so nothing happens to it.
function record_event_change($pdo, $eventId, $change)
{
    // The admins get one email when a published event comes back to them. For the next changes
    // the event is already pending, so they are not told again.
    $statement = $pdo->prepare('SELECT title, status FROM events WHERE event_id = :event_id');
    $statement->execute(array('event_id' => $eventId));
    $event = $statement->fetch();
    if ($event !== false && $event['status'] === 'published') {
        $lines = array('"' . $event['title'] . '" was changed after it was approved. Please check it again.');
        queue_email_to_admins($pdo, 'event_waiting', 'Changed, waiting for approval: ' . $event['title'],
            $lines, 'Review the event', 'admin-event-review.php?id=' . $eventId);
    }

    $statement = $pdo->prepare("UPDATE events
                                SET change_note = CONCAT_WS('\n', change_note, :new_line),
                                    status = IF(status = 'published', 'pending', status)
                                WHERE event_id = :event_id
                                  AND (status = 'published' OR change_note IS NOT NULL)");
    $statement->execute(array('new_line' => $change, 'event_id' => $eventId));
}

// deadline_problem() gives back the reason a registration deadline does not fit the event's sessions,
// or '' if it does. $firstSession is null when the event has no sessions yet.
function deadline_problem($deadline, $firstSession)
{
    if ($firstSession === null) {
        return '';
    }

    $deadlineDate = new DateTime($deadline);
    $sessionDate = new DateTime($firstSession);
    if ($deadlineDate >= $sessionDate) {
        return 'Registration must close before the first session starts (' . format_datetime($firstSession) . ').';
    }
    return '';
}

// participant_changes() picks the lines of a change note that matter to the people who are registered.
// They need to know about a new venue or time. The capacity and the admin's own notes are not for them.
function participant_changes($changeNote)
{
    if ($changeNote === null) {
        return array();
    }

    $starts = array('Title:', 'Venue:', 'Minimum attendance:', 'New session:', 'Session ', 'The description');
    $result = array();

    $lines = explode("\n", $changeNote);   // the opposite of implode(): one text becomes a list of lines
    foreach ($lines as $line) {
        foreach ($starts as $start) {
            if (str_starts_with($line, $start)) {
                $result[] = $line;
                break;   // this line is in, go to the next line
            }
        }
    }
    return $result;
}
