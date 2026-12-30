<?php
// admin-user-status.php: change the status of one account (FR-27). POST only, admin only.
// The buttons on admin.php and admin-users.php send the user_id and one of four actions.

require_once __DIR__ . '/includes/init.php';
require_once __DIR__ . '/includes/mailer.php';
require_once __DIR__ . '/includes/activity.php';   // log_activity()
require_role('admin');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('admin.php');
}

$userId = (int) post_value('user_id');
$action = post_value('action');
$pdo = db();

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

$statement = $pdo->prepare($sql);
$statement->execute(array('user_id' => $userId));
$changed = $statement->rowCount();   // 1 if the status was changed, 0 if a rule stopped it

// Write down who did it
if ($changed === 1) {
    $statement = $pdo->prepare('SELECT full_name, email FROM users WHERE user_id = :user_id');
    $statement->execute(array('user_id' => $userId));
    $person = $statement->fetch();

    $currentUser = current_user();
    log_activity($pdo, $currentUser['id'], 'Account: ' . $action, $person['full_name'] . ' (' . $person['email'] . ')');
}

// Suspend and reactivate are on the users page, so go back there. They send no email.
if ($action === 'suspend' || $action === 'reactivate') {
    if ($changed === 1) {
        redirect('admin-users.php?done=1');
    }
    redirect('admin-users.php?not_done=1');
}

if ($changed !== 1) {
    redirect('admin.php?not_done=1');
}

// Tell the organiser what was decided
if ($action === 'approve') {
    $lines = array('Your organiser account has been approved. You can now log in and create events.');
    $emailSent = send_account_email($pdo, $userId, 'organiser_approved', 'Your EventDesk organiser account is approved',
        $lines, 'Log in to EventDesk', 'login.php');
} else {
    $lines = array('Your organiser account was not approved. If you think this is a mistake, please contact the event host.');
    $emailSent = send_account_email($pdo, $userId, 'organiser_rejected', 'Your EventDesk organiser account',
        $lines, 'Open EventDesk', 'index.php');
}

if ($emailSent === true) {
    redirect('admin.php?done=1');
}
redirect('admin.php?email_failed=1');
