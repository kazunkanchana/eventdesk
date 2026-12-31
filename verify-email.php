<?php
// verify-email.php: confirms a new account's email address from the link in the verification email (FR-01).

require_once __DIR__ . '/includes/init.php';
require_once __DIR__ . '/includes/email-sender.php';   // send_or_queue_email()

// 1. Read the code from the link (verify-email.php?token=...)
//    is_string() refuses tricks such as ?token[]=x, which would send a list instead of text
$token = '';
if (isset($_GET['token']) && is_string($_GET['token'])) {
    $token = $_GET['token'];
}

$pdo = db();
$result = 'invalid';   // becomes 'verified' or 'expired' below

if ($token !== '') {
    // 2. Find the account that is still waiting for this code.
    //    MySQL works out still_valid itself: 1 if the link was sent less than 24 hours ago, otherwise 0.
    $statement = $pdo->prepare('SELECT user_id, full_name, account_status,
                                       (verification_sent_at > NOW() - INTERVAL 24 HOUR) AS still_valid
                                FROM users
                                WHERE verification_token = :token AND email_verified_at IS NULL');
    $statement->execute(array('token' => $token));
    $account = $statement->fetch();

    if ($account !== false) {
        $stillValid = (int) $account['still_valid'];

        if ($stillValid === 1) {
            // 3. Confirm the address and delete the code, so this link cannot be used again
            $statement = $pdo->prepare('UPDATE users
                                        SET email_verified_at = NOW(), verification_token = NULL
                                        WHERE user_id = :user_id');
            $statement->execute(array('user_id' => $account['user_id']));
            $result = 'verified';

            // A new organiser still has to be approved by the admin (FR-27)
            if ($account['account_status'] === 'pending') {
                $result = 'waiting';

                // Tell every admin that somebody is waiting for a decision
                $statement = $pdo->query("SELECT user_id FROM users WHERE role = 'admin' AND account_status = 'active'");
                $admins = $statement->fetchAll();
                $lines = array('A new organiser is waiting for approval: ' . $account['full_name'] . '. The email address is confirmed.');
                foreach ($admins as $admin) {
                    send_or_queue_email($pdo, $admin['user_id'], 'organiser_waiting', 'A new organiser is waiting for approval',
                        $lines, 'Open the admin panel', 'admin.php');
                }
            }
        } else {
            $result = 'expired';
        }
    }
}

$pageTitle = 'Confirm your email address';
require __DIR__ . '/includes/header.php';
?>

<div class="row justify-content-center">
  <div class="col-md-7 col-lg-5">
    <div class="card shadow-sm">
      <div class="card-body p-4">
        <h1 class="h4 mb-3">Confirm your email address</h1>

        <?php if ($result === 'verified') { ?>
          <div class="alert alert-success">Your email address is confirmed. You can now log in.</div>
          <a href="login.php" class="btn btn-primary">Log in</a>
        <?php } elseif ($result === 'waiting') { ?>
          <div class="alert alert-success">Your email address is confirmed. The event host will now check your
            organiser account, and we will email you when it has been approved.</div>
          <a href="index.php" class="btn btn-outline-primary">Browse events</a>
        <?php } elseif ($result === 'expired') { ?>
          <div class="alert alert-warning">This link has expired, because it is more than 24 hours old.
            Please ask for a new link.</div>
          <a href="resend-verification.php" class="btn btn-outline-primary">Send me a new link</a>
        <?php } else { ?>
          <div class="alert alert-danger">This link is not valid, or it has already been used.</div>
          <a href="login.php" class="btn btn-outline-primary">Go to log in</a>
        <?php } ?>
      </div>
    </div>
  </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>