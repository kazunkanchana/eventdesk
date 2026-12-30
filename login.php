<?php
// login.php: log in with email and password (FR-02).

require_once __DIR__ . '/includes/init.php';
require_once __DIR__ . '/includes/accounts.php';   // account_status_problem(), login_is_blocked()

// Someone who is already logged in does not need to log in again
if (current_user() !== null) {
    redirect('index.php');
}

$email = '';
$error = '';
$showResendLink = false;   // true when the password was right but the email address is not confirmed yet
$message = '';

// Messages sent from other pages in the address, for example login.php?signed_up=1
if (isset($_GET['signed_up'])) {
    $message = 'Your account has been created. Please log in.';
}
if (isset($_GET['logged_out'])) {
    $message = 'You have been logged out.';
}
if (isset($_GET['need_login'])) {
    $message = 'Please log in to open that page.';
}
if (isset($_GET['check_email'])) {
    $message = 'Your account has been created. We have sent a link to your email address. Please click it to confirm your address, then log in.';
}
if (isset($_GET['email_failed'])) {
    $message = 'Your account has been created, but the confirmation email could not be sent. Please use "Send a new link" below the form.';
}

if (isset($_GET['password_reset'])) {
    $message = 'Your new password has been saved. Please log in with it.';
}
if (isset($_GET['session_ended'])) {
    $error = 'Your session has ended, because your account or password has changed. Please log in again.';
}

if (isset($_GET['timed_out'])) {
    $error = 'You were logged out because nothing happened for 30 minutes. Please log in again.';
}

// Someone who pressed "Log in to register" on an event page goes back to that event after logging in.
// Only the event's number travels in the address, never a whole address, so nobody can make a login
// link that sends people to another website.
$returnEventId = 0;
if (isset($_GET['event'])) {
    $returnEventId = (int) $_GET['event'];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $error = '';
    $returnEventId = (int) post_value('return_event_id');


    // Read the form. post_value() reads one field; trim() removes spaces at the start and end.
    // The password is not trimmed, because a space can be part of a password.
    $email = post_value('email');
    $email = trim($email);
    $password = post_value('password');

    if ($email === '' || $password === '') {
        $error = 'Please enter your email and password.';
    } else {
        $pdo = db();
        $now = date('Y-m-d H:i:s');
        $timestamp = strtotime('-15 minutes');
        $fifteenMinutesAgo = date('Y-m-d H:i:s', $timestamp);

        // Rows older than 15 minutes no longer count, so clear them out
        $statement = $pdo->prepare('DELETE FROM login_attempts WHERE attempted_at <= :limit_time');
        $statement->execute(array('limit_time' => $fifteenMinutesAgo));

        // How many wrong passwords were there with this email address in the last 15 minutes?
        // Without this limit, a program could try thousands of passwords (a brute force attack).
        $statement = $pdo->prepare('SELECT COUNT(*) FROM login_attempts WHERE email = :email');
        $statement->execute(array('email' => $email));
        $failedCount = (int) $statement->fetchColumn();
        $isBlocked = login_is_blocked($failedCount);

        // Find the account with this email (a prepared statement, as in sign-up)
        $statement = $pdo->prepare('SELECT user_id, full_name, password_hash, role, email_verified_at,
                                           account_status, password_version
                                    FROM users
                                    WHERE email = :email');
        $statement->execute(array('email' => $email));
        $account = $statement->fetch();   // the row as an array, or false if no account has this email

        // Check the password only if an account was found and the login is not blocked.
        // password_verify() compares the typed password with the saved hash.
        $passwordIsCorrect = false;
        if ($account !== false && $isBlocked === false) {
            $passwordIsCorrect = password_verify($password, $account['password_hash']);
        }

        // May this account be used? '' means yes. The answer is only shown after the right password,
        // so a stranger cannot find out the state of someone else's account.
        $statusProblem = '';
        if ($account !== false) {
            $statusProblem = account_status_problem($account['account_status']);
        }

        if ($isBlocked === true) {
            // The same message for every address, whether or not it has an account
            $error = 'Too many wrong passwords for this email address. Please wait 15 minutes, or use "Forgot your password?".';

        } elseif ($passwordIsCorrect === true && $account['email_verified_at'] === null) {
            // Right password, but the email address has not been confirmed yet
            $error = 'Please confirm your email address first, using the link in the email we sent you.';
            $showResendLink = true;

        } elseif ($passwordIsCorrect === true && $statusProblem !== '') {
            // Right password, but the organiser is not approved yet, or the account is switched off
            $error = $statusProblem;

        } elseif ($passwordIsCorrect === true) {

            // Correct: the earlier wrong passwords no longer matter
            $statement = $pdo->prepare('DELETE FROM login_attempts WHERE email = :email');
            $statement->execute(array('email' => $email));

            // Give the visitor a brand new session ID, then remember who they are
            session_regenerate_id(true);

            $_SESSION['user'] = array(
                'id' => $account['user_id'],
                'name' => $account['full_name'],
                'role' => $account['role'],
                'password_version' => (int) $account['password_version'],   // checked on every page by auth.php
            );

            $_SESSION['last_activity'] = time();   // the 30 minutes in init.php start now

            // Send each role to its own starting page
            if ($returnEventId > 0) {
                redirect('event.php?id=' . $returnEventId);
            } elseif ($account['role'] === 'organiser') {
                redirect('organiser-events.php');
            } elseif ($account['role'] === 'admin') {
                redirect('admin.php');
            } else {
                redirect('index.php');
            }

        } else {
            // Remember this wrong password. An address with no account is counted too.
            $statement = $pdo->prepare('INSERT INTO login_attempts (email, attempted_at) VALUES (:email, :attempted_at)');
            $statement->execute(array('email' => $email, 'attempted_at' => $now));

            // The same message for a wrong email and a wrong password, so nobody can find out who has an account
            $error = 'The email or password is not correct.';
        }
    }
}
?>

<?php
$pageTitle = 'Log in';
require __DIR__ . '/includes/header.php';
?>

<div class="row justify-content-center">
  <div class="col-md-7 col-lg-5">
    <div class="card shadow-sm">
      <div class="card-body p-4">
        <h1 class="h4 mb-3">Log in</h1>

        <?php if ($message !== '') { ?>
          <div class="alert alert-success"><?php echo e($message); ?></div>
        <?php } ?>

        <?php if ($error !== '') { ?>
          <div class="alert alert-danger"><?php echo e($error); ?></div>
          <?php if ($showResendLink === true) { ?>
            <p class="small"><a href="resend-verification.php">Send me a new confirmation link</a></p>
          <?php } ?>
        <?php } ?>

        <form method="post" action="login.php" novalidate>
          <?php echo csrf_field(); ?>
          <input type="hidden" name="return_event_id" value="<?php echo e($returnEventId); ?>">
          <div class="mb-3">
            <label for="email" class="form-label">Email address</label>
            <input type="email" id="email" name="email" class="form-control"
                   value="<?php echo e($email); ?>" autocomplete="email">
          </div>

          <div class="mb-3">
            <label for="password" class="form-label">Password</label>
            <input type="password" id="password" name="password" class="form-control"
                   autocomplete="current-password">
            <div class="form-text"><a href="forgot-password.php">Forgot your password?</a></div>
          </div>

          <button type="submit" class="btn btn-primary w-100">Log in</button>
        </form>

        <p class="text-center small mt-3 mb-0">
          No account yet? <a href="signup.php">Sign up</a>
        </p>
        <p class="small text-center mb-0">Did not get the confirmation email?
          <a href="resend-verification.php">Send a new link</a></p>
      </div>
    </div>
  </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>