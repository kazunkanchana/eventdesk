<?php
// profile.php: the logged-in user's own account (FR-26). Every role can open it.
// It has two forms. The hidden field "action" says which one was sent.

require_once __DIR__ . '/includes/init.php';
require_once __DIR__ . '/includes/accounts.php';       // password_problem()
require_once __DIR__ . '/includes/email-sender.php';   // send_or_queue_email()
require_login();

$currentUser = current_user();
$pdo = db();
$errors = array();

// The account always comes from the session's user id, never from the address or the form,
// so nobody can open or change another person's profile
$statement = $pdo->prepare('SELECT full_name, email, role, password_hash, password_version, created_at
                            FROM users
                            WHERE user_id = :user_id');
$statement->execute(array('user_id' => $currentUser['id']));
$account = $statement->fetch();

$fullName = $account['full_name'];

// A certificate prints the name from this account. Once one has been issued, the name is locked,
// or a certificate earned by one person could be turned into a certificate for somebody else.
$statement = $pdo->prepare('SELECT COUNT(*)
                            FROM certificates c
                            JOIN registrations r ON r.registration_id = c.registration_id
                            WHERE r.user_id = :user_id');
$statement->execute(array('user_id' => $currentUser['id']));
$certificateCount = (int) $statement->fetchColumn();

$nameIsLocked = false;
if ($certificateCount > 0) {
    $nameIsLocked = true;
}

$message = '';
if (isset($_GET['saved'])) {
    $message = 'Your name has been updated.';
}
if (isset($_GET['password_changed'])) {
    $message = 'Your password has been changed.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = post_value('action');

    // Form 1: change the name
    if ($action === 'details' && $nameIsLocked === false) {
        $fullName = post_value('full_name');
        $fullName = trim($fullName);

        if ($fullName === '') {
            $errors['full_name'] = 'Please enter your full name.';
        } elseif (mb_strlen($fullName) > 100) {
            $errors['full_name'] = 'Your name can be at most 100 characters.';
        }

        if (count($errors) === 0) {
            $statement = $pdo->prepare('UPDATE users SET full_name = :full_name WHERE user_id = :user_id');
            $statement->execute(array('full_name' => $fullName, 'user_id' => $currentUser['id']));
            redirect('profile.php?saved=1');   // require_login() on the next page updates the name in the menu
        }
    }

    // Form 2: change the password
    if ($action === 'password') {
        $currentPassword = post_value('current_password');
        $newPassword = post_value('new_password');
        $confirmPassword = post_value('confirm_password');

        // The current password is asked again, so someone who finds an open computer
        // cannot lock the owner out of the account
        if (password_verify($currentPassword, $account['password_hash']) === false) {
            $errors['current_password'] = 'Your current password is not correct.';
        }

        $problem = password_problem($newPassword);
        if ($problem !== '') {
            $errors['new_password'] = $problem;
        } elseif ($newPassword === $currentPassword) {
            $errors['new_password'] = 'Please choose a password that is different from the current one.';
        }

        if ($confirmPassword !== $newPassword) {
            $errors['confirm_password'] = 'The two passwords do not match.';
        }

        if (count($errors) === 0) {
            $passwordHash = password_hash($newPassword, PASSWORD_DEFAULT);

            // Any reset link that is still open stops working too
            $statement = $pdo->prepare('UPDATE users
                                        SET password_hash = :password_hash, password_version = password_version + 1,
                                            reset_token_hash = NULL
                                        WHERE user_id = :user_id');
            $statement->execute(array(
                'password_hash' => $passwordHash,
                'user_id' => $currentUser['id'],
            ));

            // This session stays logged in, with a new session ID. Every other session of this
            // account still has the old number, so auth.php logs it out.
            session_regenerate_id(true);
            $_SESSION['user']['password_version'] = (int) $account['password_version'] + 1;

            // Tell the owner, so they notice it if somebody else did this
            $lines = array('The password of your EventDesk account has been changed. If you did not do this, please choose a new password straight away.');
            send_or_queue_email($pdo, $currentUser['id'], 'password_changed', 'Your EventDesk password was changed',
                $lines, 'Choose a new password', 'forgot-password.php');

            redirect('profile.php?password_changed=1');
        }
    }
}

$pageTitle = 'My profile';
require __DIR__ . '/includes/header.php';
?>

<div class="row justify-content-center">
  <div class="col-lg-9">
    <h1 class="h3 mb-3">My profile</h1>

    <?php if ($message !== '') { ?>
      <div class="alert alert-success"><?php echo e($message); ?></div>
    <?php } ?>

    <div class="row g-4">

      <!-- Left: details -->
      <div class="col-md-6">
        <div class="card shadow-sm h-100">
          <div class="card-body p-4">
            <h2 class="h5 mb-3">My details</h2>
            <form method="post" action="profile.php" novalidate>
              <?php echo csrf_field(); ?>
              <input type="hidden" name="action" value="details">

              <div class="mb-3">
                <label for="full_name" class="form-label">Full name</label>
                <input type="text" id="full_name" name="full_name" maxlength="100"
                       class="form-control <?php if (isset($errors['full_name'])) { echo 'is-invalid'; } ?>"
                       value="<?php echo e($fullName); ?>" <?php if ($nameIsLocked === true) { echo 'disabled'; } ?>>
                <?php if ($nameIsLocked === true) { ?>
                  <div class="form-text">Your name is on a certificate, so it can no longer be changed.</div>
                <?php } else { ?>
                  <div class="form-text">This name is printed on your certificates.</div>
                <?php } ?>
                <?php if (isset($errors['full_name'])) { ?>
                  <div class="invalid-feedback"><?php echo e($errors['full_name']); ?></div>
                <?php } ?>
              </div>

              <div class="mb-3">
                <label for="email" class="form-label">Email address</label>
                <input type="email" id="email" class="form-control" value="<?php echo e($account['email']); ?>" disabled>
                <div class="form-text">You log in with this address, so it cannot be changed here.</div>
              </div>

              <p class="small text-muted">
                Role: <?php echo e(ucfirst($account['role'])); ?><br>
                Member since: <?php echo e(format_datetime($account['created_at'])); ?>
              </p>

              <?php if ($nameIsLocked === false) { ?>
                <button type="submit" class="btn btn-primary">Save details</button>
              <?php } ?>
            </form>
          </div>
        </div>
      </div>

      <!-- Right: password -->
      <div class="col-md-6">
        <div class="card shadow-sm h-100">
          <div class="card-body p-4">
            <h2 class="h5 mb-3">Change password</h2>
            <form method="post" action="profile.php" novalidate>
              <?php echo csrf_field(); ?>
              <input type="hidden" name="action" value="password">

              <div class="mb-3">
                <label for="current_password" class="form-label">Current password</label>
                <input type="password" id="current_password" name="current_password" autocomplete="current-password"
                       class="form-control <?php if (isset($errors['current_password'])) { echo 'is-invalid'; } ?>">
                <?php if (isset($errors['current_password'])) { ?>
                  <div class="invalid-feedback"><?php echo e($errors['current_password']); ?></div>
                <?php } ?>
              </div>

              <div class="mb-3">
                <label for="new_password" class="form-label">New password</label>
                <input type="password" id="new_password" name="new_password" autocomplete="new-password"
                       class="form-control <?php if (isset($errors['new_password'])) { echo 'is-invalid'; } ?>">
                <div class="form-text">At least 8 characters.</div>
                <?php if (isset($errors['new_password'])) { ?>
                  <div class="invalid-feedback"><?php echo e($errors['new_password']); ?></div>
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

              <button type="submit" class="btn btn-primary">Change password</button>
            </form>
          </div>
        </div>
      </div>

    </div>
  </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
