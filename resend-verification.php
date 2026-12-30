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
$waitSeconds = 5 * 60;   // at most one link every 5 minutes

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

        // Remember the address and the time in the session, for the countdown. This happens for every
        // address, whether or not an account was found, so the page cannot be used to find out
        // which email addresses have EventDesk accounts. Asking again too early does not restart the clock.
        $secondsLeft = 0;
        if (isset($_SESSION['resend']) && $_SESSION['resend']['email'] === $email) {
            $secondsLeft = $_SESSION['resend']['time'] + $waitSeconds - time();
        }
        if ($secondsLeft <= 0) {
            $_SESSION['resend'] = array('email' => $email, 'time' => time());
        }

        redirect('resend-verification.php?sent=1');   // so a refresh does not send the form again
    }
}

// After the redirect: show the message and the countdown instead of the empty form
$sent = false;
$secondsLeft = 0;
if (isset($_GET['sent']) && isset($_SESSION['resend']) && $_SERVER['REQUEST_METHOD'] !== 'POST') {
    $sent = true;
    $email = $_SESSION['resend']['email'];
    $secondsLeft = $_SESSION['resend']['time'] + $waitSeconds - time();   // time() is the number of seconds since 1970
    if ($secondsLeft < 0) {
        $secondsLeft = 0;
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
          <div class="alert alert-info">If an account with the address <strong><?php echo e($email); ?></strong> is
            waiting for confirmation, a link has been sent. Please check your email.</div>

          <!-- countdown.js changes this text every second and switches the button on at the end.
               Without JavaScript the button simply works, and the server still applies the 5-minute rule. -->
          <p id="countdown" class="small text-muted" data-seconds="<?php echo e($secondsLeft); ?>">
            You can ask for another link 5 minutes after the last one.
          </p>
          <form method="post" action="resend-verification.php">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="email" value="<?php echo e($email); ?>">
            <button type="submit" id="send-again" class="btn btn-primary w-100">Send a new link</button>
          </form>
          <p class="text-center small mt-3 mb-0">
            <a href="resend-verification.php">Use a different address</a> |
            <a href="login.php">Back to log in</a>
          </p>
          <script src="assets/js/countdown.js"></script>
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