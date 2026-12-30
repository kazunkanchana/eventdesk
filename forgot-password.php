<?php
// forgot-password.php: emails a link for choosing a new password (FR-25).
// It works like resend-verification.php.

require_once __DIR__ . '/includes/init.php';
require_once __DIR__ . '/includes/mailer.php';

// Someone who is logged in can change their password on the profile page
if (current_user() !== null) {
    redirect('profile.php');
}

$email = '';
$error = '';
$sent = false;   // true once the form has been handled

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = post_value('email');
    $email = trim($email);

    if ($email === '') {
        $error = 'Please enter your email address.';
    } else {
        // At most one link every 5 minutes, so nobody can fill another person's inbox
        $timestamp = strtotime('-5 minutes');
        $fiveMinutesAgo = date('Y-m-d H:i:s', $timestamp);

        // Only an active account with a confirmed email address gets a link
        $pdo = db();
        $statement = $pdo->prepare("SELECT user_id FROM users
                                    WHERE email = :email
                                      AND email_verified_at IS NOT NULL
                                      AND account_status = 'active'
                                      AND (reset_sent_at IS NULL OR reset_sent_at < :five_minutes_ago)");
        $statement->execute(array('email' => $email, 'five_minutes_ago' => $fiveMinutesAgo));
        $account = $statement->fetch();

        if ($account !== false) {
            $userId = (int) $account['user_id'];
            send_password_reset_email($pdo, $userId);   // a new link replaces the old one
        }

        // The same answer whether or not an account was found, so this page does not
        // tell anyone which email addresses have accounts
        $sent = true;
    }
}

$pageTitle = 'Forgot password';
require __DIR__ . '/includes/header.php';
?>

<div class="row justify-content-center">
  <div class="col-md-7 col-lg-5">
    <div class="card shadow-sm">
      <div class="card-body p-4">
        <h1 class="h4 mb-3">Forgot your password?</h1>

        <?php if ($sent === true) { ?>
          <div class="alert alert-info">If there is an account with that address, we have sent a link for
            choosing a new password. Please check your email.</div>
          <a href="login.php" class="btn btn-outline-primary">Back to log in</a>
        <?php } else { ?>
          <p class="text-muted small">Type the email address of your account. We will send you a link that works for 1 hour.</p>

          <?php if ($error !== '') { ?>
            <div class="alert alert-danger"><?php echo e($error); ?></div>
          <?php } ?>

          <form method="post" action="forgot-password.php" novalidate>
            <?php echo csrf_field(); ?>
            <div class="mb-3">
              <label for="email" class="form-label">Email address</label>
              <input type="email" id="email" name="email" class="form-control"
                     value="<?php echo e($email); ?>" autocomplete="email">
            </div>
            <button type="submit" class="btn btn-primary w-100">Send me a link</button>
          </form>
          <p class="text-center small mt-3 mb-0"><a href="login.php">Back to log in</a></p>
        <?php } ?>
      </div>
    </div>
  </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
