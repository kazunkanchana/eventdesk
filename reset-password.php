<?php
// reset-password.php: choose a new password from the link in the reset email (FR-25).
//   GET  reset-password.php?token=...   shows the form
//   POST                                saves the new password

require_once __DIR__ . '/includes/init.php';
require_once __DIR__ . '/includes/accounts.php';   // password_problem(), reset_link_is_fresh()
require_once __DIR__ . '/includes/email-sender.php';   // send_or_queue_email()

$pdo = db();
$now = date('Y-m-d H:i:s');
$errors = array();

// 1. Read the code. It comes from the link the first time, and from a hidden field after that.
$token = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = post_value('token');
} elseif (isset($_GET['token']) && is_string($_GET['token'])) {
    $token = $_GET['token'];
}

// 2. Find the account. The database holds the sha256 fingerprint, so make the same fingerprint and compare.
$tokenHash = hash('sha256', $token);
$statement = $pdo->prepare("SELECT user_id, email, reset_sent_at
                            FROM users
                            WHERE reset_token_hash = :token_hash AND account_status = 'active'");
$statement->execute(array('token_hash' => $tokenHash));
$account = $statement->fetch();

$linkIsValid = false;
if ($account !== false) {
    $linkIsValid = reset_link_is_fresh($account['reset_sent_at'], $now);
}

// 3. Save the new password
if ($linkIsValid === true && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $password = post_value('password');
    $confirmPassword = post_value('confirm_password');

    $problem = password_problem($password);
    if ($problem !== '') {
        $errors['password'] = $problem;
    }
    if ($confirmPassword !== $password) {
        $errors['confirm_password'] = 'The two passwords do not match.';
    }

    if (count($errors) === 0) {
        $passwordHash = password_hash($password, PASSWORD_DEFAULT);

        // Emptying reset_token_hash makes the link work only once.
        // The higher password_version logs out every session that was open (see auth.php).
        $statement = $pdo->prepare('UPDATE users
                                    SET password_hash = :password_hash, password_version = password_version + 1,
                                        reset_token_hash = NULL
                                    WHERE user_id = :user_id');
        $statement->execute(array(
            'password_hash' => $passwordHash,
            'user_id' => $account['user_id'],
        ));

        // The owner has proved who they are with the email link, so the login is open again
        $statement = $pdo->prepare('DELETE FROM login_attempts WHERE email = :email');
        $statement->execute(array('email' => $account['email']));

        // Tell the owner, so they notice it if somebody else did this
        $lines = array('The password of your EventDesk account has been changed. If you did not do this, please choose a new password straight away.');
        send_or_queue_email($pdo, $account['user_id'], 'password_changed', 'Your EventDesk password was changed',
            $lines, 'Choose a new password', 'forgot-password.php');

        unset($_SESSION['user']);   // in case someone was logged in in this browser
        redirect('login.php?password_reset=1');
    }
}

$pageTitle = 'Choose a new password';
require __DIR__ . '/includes/header.php';
?>

<div class="row justify-content-center">
  <div class="col-md-7 col-lg-5">
    <div class="card shadow-sm">
      <div class="card-body p-4">
        <h1 class="h4 mb-3">Choose a new password</h1>

        <?php if ($linkIsValid === false) { ?>
          <div class="alert alert-danger">This link is not valid. It has already been used, or it is more than 1 hour old.</div>
          <a href="forgot-password.php" class="btn btn-outline-primary">Send me a new link</a>
        <?php } else { ?>
          <p class="text-muted small">Account: <?php echo e($account['email']); ?></p>

          <form method="post" action="reset-password.php" novalidate>
            <?php echo csrf_field(); ?>
            <input type="hidden" name="token" value="<?php echo e($token); ?>">

            <div class="mb-3">
              <label for="password" class="form-label">New password</label>
              <input type="password" id="password" name="password" autocomplete="new-password"
                     class="form-control <?php if (isset($errors['password'])) { echo 'is-invalid'; } ?>">
              <div class="form-text">At least 8 characters.</div>
              <?php if (isset($errors['password'])) { ?>
                <div class="invalid-feedback"><?php echo e($errors['password']); ?></div>
              <?php } ?>
            </div>

            <div class="mb-3">
              <label for="confirm_password" class="form-label">Confirm new password</label>
              <input type="password" id="confirm_password" name="confirm_password" autocomplete="new-password"
                     class="form-control <?php if (isset($errors['confirm_password'])) { echo 'is-invalid'; } ?>">
              <?php if (isset($errors['confirm_password'])) { ?>
                <div class="invalid-feedback"><?php echo e($errors['confirm_password']); ?></div>
              <?php } ?>
            </div>

            <button type="submit" class="btn btn-primary w-100">Save new password</button>
          </form>
        <?php } ?>
      </div>
    </div>
  </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
