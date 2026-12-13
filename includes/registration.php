<?php
// registration.php: the rules for registering for an event.
// It uses no database, so PHPUnit can test it on its own.

// registration_problem() gives back the reason someone cannot register,
// or '' (an empty string) if they can.
function registration_problem($event, $alreadyRegistered, $now)
{
    // Rule 1: only a published event takes registrations
    if ($event['status'] !== 'published') {
        return 'This event is not open for registration.';
    }
    
    // Rule 2: registration closes at the deadline
    $deadline = new DateTime($event['registration_deadline']);
    $current = new DateTime($now);
    if ($current >= $deadline) {
        return 'Registration for this event has closed.';
    }
    
    // Rule 3: someone already registered
    if ($alreadyRegistered === true) {
        return 'You are already registered for this event.';
    }

    // Rule 4: no places left.
    // PDO gives numbers back as text, so (int) turns them into whole numbers before comparing.
    $registeredCount = (int) $event['registered_count'];
    $capacity = (int) $event['capacity'];
    if ($registeredCount >= $capacity) {
        return 'This event is full.';
    }

    return '';
}