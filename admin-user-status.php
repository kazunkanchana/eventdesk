<?php
// admin-user-status.php: change the status of one account (FR-27). POST only, admin only.
// The buttons on admin.php and admin-users.php send the user_id and one of four actions.
// The person gets an email about each of the four.

require_once __DIR__ . '/includes/init.php';
require_once __DIR__ . '/includes/activity.php';   // log_activity(), queue_email()
require_role('admin');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('admin.php');
}

$userId = (int) post_value('user_id');
$action = post_value('action');
$pdo = db();

// The buttons are on two pages. Go back to the page where the button was pressed.
$returnPage = 'admin.php';
if (post_value('return_to') === 'users') {
    $returnPage = 'admin-users.php';
}

// Each action is one UPDATE that also checks the account's present status, so an account can only
// move in the allowed directions. role <> 'admin' means no admin can be switched off here,
// so the admins can never lock themselves out.
if ($action === 'approve') {
    $sql = "UPDATE users SET account_status = 'active'
            WHERE user_id = :user_id AND role = 'organiser' AND account_status = 'pending'
              AND email_verified_at IS NOT NULL";
} elseif ($action === 'reject') {
    $sql = "UPDATE users SET account_status = 'rejected'
            WHERE user_id = :user_id AND role = 'organiser' AND account_status = 'pending'";
} elseif ($action === 'suspend') {
    $sql = "UPDATE users SET account_status = 'suspended'
            WHERE user_id = :user_id AND role <> 'admin' AND account_status = 'active'";
} elseif ($action === 'reactivate') {
    $sql = "UPDATE users SET account_status = 'active'
            WHERE user_id = :user_id AND role <> 'admin' AND account_status IN ('suspended', 'rejected')";
} else {
    redirect('admin.php?not_done=1');   // not one of our buttons
}

// The new status, the log line and the email are saved together or not at all
$pdo->beginTransaction();
$statement = $pdo->prepare($sql);
$statement->execute(array('user_id' => $userId));

if ($statement->rowCount() !== 1) {   // 0 if one of the rules stopped it
    $pdo->rollBack();
    redirect($returnPage . '?not_done=1');
}

$statement = $pdo->prepare('SELECT full_name, email, role, email_verified_at FROM users WHERE user_id = :user_id');
$statement->execute(array('user_id' => $userId));
$person = $statement->fetch();

// Write down who did it
$currentUser = current_user();
log_activity($pdo, $currentUser['id'], 'Account: ' . $action, $person['full_name'] . ' (' . $person['email'] . ')');

// Tell the person what was decided
if ($action === 'approve') {
    $emailType = 'organiser_approved';
    $subject = 'Your EventDesk organiser account is approved';
    $lines = array('Your organiser account has been approved. You can now log in and create events.');
    $linkText = 'Log in to EventDesk';
    $linkPage = 'login.php';
} elseif ($action === 'reject') {
    $emailType = 'organiser_rejected';
    $subject = 'Your EventDesk organiser account';
    $lines = array('Your organiser account was not approved. If you think this is a mistake, please contact the event host.');
    $linkText = 'Open EventDesk';
    $linkPage = 'index.php';
} elseif ($action === 'suspend') {
    $emailType = 'account_suspended';
    $subject = 'Your EventDesk account is suspended';
    $lines = array('Your account has been suspended, so you cannot log in at the moment. If you think this is a mistake, please contact the event host.');
    if ($person['role'] === 'organiser') {
        $lines[] = 'While it is suspended, your events are not shown on the Events page and nobody new can register for them.';
    }
    $linkText = 'Open EventDesk';
    $linkPage = 'index.php';
} else {
    $emailType = 'account_reactivated';
    $subject = 'Your EventDesk account is active again';
    $lines = array('Your account is active again. You can log in with the same email address and password as before.');
    if ($person['email_verified_at'] === null) {
        $lines[] = 'Your email address is not confirmed yet. When you log in, you can ask for a new confirmation link.';
    }
    $linkText = 'Log in to EventDesk';
    $linkPage = 'login.php';
}
queue_email($pdo, $userId, $emailType, $subject, $lines, $linkText, $linkPage);

$pdo->commit();
redirect($returnPage . '?done=1');
