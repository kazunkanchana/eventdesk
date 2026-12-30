<?php
// resend-verification.php: sends a new confirmation link to an account that is not confirmed yet (FR-01).

require_once __DIR__ . '/includes/init.php';
require_once __DIR__ . '/includes/mailer.php';

// Someone who is logged in has already confirmed their address, so this page is not for them
if (current_user() !== null) {
    redirect('index.php');
}

$email = '';
$error = '';
$sent = false;   // true once the form has been handled, so the page shows the message instead of the form

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = post_value('email');
    $email = trim($email);

    if ($email === '') {
        $error = 'Please enter your email address.';
    } else {
        // Look for an account with this address that is still waiting to be confirmed
        $pdo = db();
        $statement = $pdo->prepare('SELECT user_id FROM users
                                    WHERE email = :email AND email_verified_at IS NULL
                                    AND verification_sent_at < NOW() - INTERVAL 5 MINUTE');
        $statement->execute(array('email' => $email));
        $account = $statement->fetch();

        if ($account !== false) {
            $userId = (int) $account['user_id'];
            send_verification_email($pdo, $userId);   // a new code replaces the old one
        }

        // The same answer whether or not an account was found, so this page cannot be used
        // to find out which email addresses have EventDesk accounts
        $sent = true;
    }
}

$pageTitle = 'Send a new confirmation link';
require __DIR__ . '/includes/header.php';
?>

<div class="row justify-content-center">
  <div class="col-md-7 col-lg-5">
    <div class="card shadow-sm">
      <div class="card-body p-4">
        <h1 class="h4 mb-3">Send a new confirmation link</h1>

        <?php if ($sent === true) { ?>
          <div class="alert alert-info">If an account with that address is waiting for confirmation,
            we have sent a new link. Please check your email.</div>
          <a href="login.php" class="btn btn-outline-primary">Back to log in</a>
        <?php } else { ?>
          <p class="text-muted small">Type the email address you signed up with. We will send a new link,
            and any older link will stop working.</p>

          <?php if ($error !== '') { ?>
            <div class="alert alert-danger"><?php echo e($error); ?></div>
          <?php } ?>

          <form method="post" action="resend-verification.php" novalidate>
            <?php echo csrf_field(); ?>
            <div class="mb-3">
              <label for="email" class="form-label">Email address</label>
              <input type="email" id="email" name="email" class="form-control"
                     value="<?php echo e($email); ?>" autocomplete="email">
            </div>
            <button type="submit" class="btn btn-primary w-100">Send a new link</button>
          </form>
        <?php } ?>
      </div>
    </div>
  </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>