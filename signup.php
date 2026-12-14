<?php
// signup.php: create a new account (FR-01).
// Participants sign up freely. Organisers must also enter the organiser code from the event host.

require_once __DIR__ . '/includes/init.php';
require_once __DIR__ . '/includes/mailer.php';

// Someone who is already logged in does not need a new account
if (current_user() !== null) {
    redirect('index.php');
}

// Starting values, so the form can be shown empty the first time
$fullName = '';
$email = '';
$role = 'participant';
$errors = array();   // one message per field, for example $errors['email']

// Everything inside this if only runs when the form has been submitted
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // 1. Read what was typed. trim() removes spaces at the start and end.
    //    Passwords are not trimmed, because a space can be part of a password.
    $fullName = post_value('full_name');
    $fullName = trim($fullName);
    $email = post_value('email');
    $email = trim($email);
    $password = post_value('password');
    $confirmPassword = post_value('confirm_password');
    $role = post_value('role');
    $organiserCode = post_value('organiser_code');

    // 2. Check each field on the server
    if ($fullName === '') {
        $errors['full_name'] = 'Please enter your full name.';
    } elseif (mb_strlen($fullName) > 100) {
        $errors['full_name'] = 'Your name can be at most 100 characters.';
    }

    if ($email === '') {
        $errors['email'] = 'Please enter your email address.';
    } elseif (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
        $errors['email'] = 'Please enter a valid email address, for example name@example.com.';
    } elseif (strlen($email) > 255) {
        $errors['email'] = 'Your email address is too long.';
    }

    if (strlen($password) < 8) {
        $errors['password'] = 'Your password must be at least 8 characters.';
    }

    if ($confirmPassword !== $password) {
        $errors['confirm_password'] = 'The two passwords do not match.';
    }

    // Never trust the role sent by the browser. It must be exactly one of the two allowed values.
    if ($role !== 'participant' && $role !== 'organiser') {
        $errors['role'] = 'Please choose participant or organiser.';
        $role = 'participant';
    }

    // 3. Organisers must give the correct organiser code
    if ($role === 'organiser') {
        $config = require __DIR__ . '/config/config.php';

        if ($organiserCode === '') {
            $errors['organiser_code'] = 'Please enter the organiser code from the event host.';
        } elseif (password_verify($organiserCode, $config['organiser_code_hash']) === false) {
            $errors['organiser_code'] = 'The organiser code is not correct.';
        }
    }

    // 4. If there are no errors, save the new user
    if (count($errors) === 0) {
        $passwordHash = password_hash($password, PASSWORD_DEFAULT);

        $pdo = db();
        $sql = 'INSERT INTO users (full_name, email, password_hash, role)
                VALUES (:full_name, :email, :password_hash, :role)';

        try {
            $statement = $pdo->prepare($sql);
            $statement->execute(array(
                'full_name' => $fullName,
                'email' => $email,
                'password_hash' => $passwordHash,
                'role' => $role,
            ));

            // The id MySQL gave the new account
            $userId = $pdo->lastInsertId();
            $userId = (int) $userId;

            // Email a link that confirms the address. Until it is used, the account cannot log in.
            $emailSent = send_verification_email($pdo, $userId);
            if ($emailSent === true) {
                redirect('login.php?check_email=1');
            }
            redirect('login.php?check_email=1&email_failed=1');


        } catch (PDOException $exception) {
            // SQLSTATE 23000 means a database rule was broken.
            // In this table that can only be the UNIQUE rule on email.
            if ($exception->getCode() === '23000') {
                $errors['email'] = 'An account with this email already exists. Try logging in instead.';
            } else {
                throw $exception;   // any other database problem: let PHP show the error
            }
        }
    }
}
?>


<?php
$pageTitle = 'Sign up';
require __DIR__ . '/includes/header.php';
?>

<div class="row justify-content-center">
  <div class="col-md-7 col-lg-5">
    <div class="card shadow-sm">
      <div class="card-body p-4">
        <h1 class="h4 mb-3">Create an account</h1>

        <form method="post" action="signup.php" novalidate>

          <!-- Full name -->
          <div class="mb-3">
            <label for="full_name" class="form-label">Full name</label>
            <input type="text" id="full_name" name="full_name" maxlength="100"
                   class="form-control <?php if (isset($errors['full_name'])) { echo 'is-invalid'; } ?>"
                   value="<?php echo e($fullName); ?>">
            <?php if (isset($errors['full_name'])) { ?>
              <div class="invalid-feedback"><?php echo e($errors['full_name']); ?></div>
            <?php } ?>
          </div>

          <!-- Email -->
          <div class="mb-3">
            <label for="email" class="form-label">Email address</label>
            <input type="email" id="email" name="email" maxlength="255"
                   class="form-control <?php if (isset($errors['email'])) { echo 'is-invalid'; } ?>"
                   value="<?php echo e($email); ?>">
            <?php if (isset($errors['email'])) { ?>
              <div class="invalid-feedback"><?php echo e($errors['email']); ?></div>
            <?php } ?>
          </div>

          <!-- Password (never filled back in, for safety) -->
          <div class="mb-3">
            <label for="password" class="form-label">Password</label>
            <input type="password" id="password" name="password" autocomplete="new-password"
                   class="form-control <?php if (isset($errors['password'])) { echo 'is-invalid'; } ?>">
            <div class="form-text">At least 8 characters.</div>
            <?php if (isset($errors['password'])) { ?>
              <div class="invalid-feedback"><?php echo e($errors['password']); ?></div>
            <?php } ?>
          </div>

          <!-- Confirm password -->
          <div class="mb-3">
            <label for="confirm_password" class="form-label">Confirm password</label>
            <input type="password" id="confirm_password" name="confirm_password" autocomplete="new-password"
                   class="form-control <?php if (isset($errors['confirm_password'])) { echo 'is-invalid'; } ?>">
            <?php if (isset($errors['confirm_password'])) { ?>
              <div class="invalid-feedback"><?php echo e($errors['confirm_password']); ?></div>
            <?php } ?>
          </div>

          <!-- Role -->
          <div class="mb-3">
            <span class="form-label d-block">I am signing up as</span>
            <div class="form-check form-check-inline">
              <input class="form-check-input" type="radio" name="role" id="role_participant" value="participant"
                     <?php if ($role === 'participant') { echo 'checked'; } ?>>
              <label class="form-check-label" for="role_participant">Participant</label>
            </div>
            <div class="form-check form-check-inline">
              <input class="form-check-input" type="radio" name="role" id="role_organiser" value="organiser"
                     <?php if ($role === 'organiser') { echo 'checked'; } ?>>
              <label class="form-check-label" for="role_organiser">Organiser</label>
            </div>
            <?php if (isset($errors['role'])) { ?>
              <div class="text-danger small"><?php echo e($errors['role']); ?></div>
            <?php } ?>
          </div>

          <!-- Organiser code (shown only for organisers; never filled back in) -->
          <div class="mb-3" id="organiser_code_box">
            <label for="organiser_code" class="form-label">Organiser code</label>
            <input type="password" id="organiser_code" name="organiser_code" autocomplete="off"
                   class="form-control <?php if (isset($errors['organiser_code'])) { echo 'is-invalid'; } ?>">
            <div class="form-text">Given to you by the event host.</div>
            <?php if (isset($errors['organiser_code'])) { ?>
              <div class="invalid-feedback"><?php echo e($errors['organiser_code']); ?></div>
            <?php } ?>
          </div>

          <button type="submit" class="btn btn-primary w-100">Sign up</button>
        </form>

        <p class="text-center small mt-3 mb-0">
          Already have an account? <a href="login.php">Log in</a>
        </p>
      </div>
    </div>
  </div>
</div>

<script>
// Show the organiser code box only when "Organiser" is chosen.
// This is only for convenience: the server checks the code whatever the browser does.
function updateCodeBox() {
    const organiserRadio = document.getElementById('role_organiser');
    const codeBox = document.getElementById('organiser_code_box');

    if (organiserRadio.checked) {
        codeBox.style.display = 'block';
    } else {
        codeBox.style.display = 'none';
    }
}

document.getElementById('role_participant').addEventListener('change', updateCodeBox);
document.getElementById('role_organiser').addEventListener('change', updateCodeBox);
updateCodeBox();   // set the right state when the page first loads
</script>

<?php require __DIR__ . '/includes/footer.php'; ?>