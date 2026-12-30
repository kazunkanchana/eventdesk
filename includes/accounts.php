<?php
// accounts.php: the rules for user accounts (FR-25 to FR-27).
// It uses no database, so PHPUnit can test it on its own, like registration.php.

// password_problem() gives back the reason a new password is not allowed, or '' if it is fine.
// Sign-up, the profile page and the reset page all use it, so the rule is the same everywhere.
function password_problem($password)
{
    if (strlen($password) < 8) {
        return 'Your password must be at least 8 characters.';
    }

    // password_hash() uses bcrypt, which ignores everything after 72 bytes
    if (strlen($password) > 72) {
        return 'Your password can be at most 72 characters.';
    }

    return '';
}

// account_status_problem() gives back the reason an account may not log in, or '' if it may.
// $accountStatus is the account_status column of the users table.
function account_status_problem($accountStatus)
{
    if ($accountStatus === 'active') {
        return '';
    }
    if ($accountStatus === 'pending') {
        return 'Your organiser account is waiting for approval. We will email you when it has been checked.';
    }
    if ($accountStatus === 'rejected') {
        return 'Your organiser account was not approved. Please contact the event host.';
    }

    // suspended, and any value we do not know: refuse, because that is the safe answer
    return 'This account is not active. Please contact the event host.';
}

// login_is_blocked() says whether there were too many wrong passwords.
// $failedCount is the number of failed logins with one email address in the last 15 minutes.
function login_is_blocked($failedCount)
{
    if ($failedCount >= 5) {
        return true;
    }
    return false;
}

// reset_link_is_fresh() says whether a password reset link is still inside its 1-hour limit.
// Both values are text such as 2026-12-30 14:00:00.
function reset_link_is_fresh($sentAt, $now)
{
    if ($sentAt === null) {
        return false;
    }

    $expires = new DateTime($sentAt);
    $expires->modify('+1 hour');      // the moment the link stops working
    $current = new DateTime($now);

    if ($current < $expires) {
        return true;
    }
    return false;
}
