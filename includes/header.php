<?php
// header.php: the top of every page (HTML head and menu bar).
// The page sets $pageTitle before including this file.

if (isset($pageTitle) === false) {
    $pageTitle = 'EventDesk';   // default title if the page did not set one
}

$user = current_user();   // null when nobody is logged in
?>

<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?php echo e($pageTitle); ?> | EventDesk</title>
  <?php if (isset($pageBase)) { ?>
    <!-- Only 404.php sets this: relative links start from this folder -->
    <base href="<?php echo e($pageBase); ?>">
  <?php } ?>

  <!-- Bootstrap 5.3.9, kept in the project so EventDesk also works without internet -->
  <link href="assets/vendor/bootstrap.min.css" rel="stylesheet">

  <!-- Our own styles. They load after Bootstrap so they can change its colours. -->
  <link href="assets/css/style.css" rel="stylesheet">

  <!-- Tab icon. Without these lines the browser shows the XAMPP icon from the htdocs folder. -->
  <link rel="icon" href="assets/img/favicon.svg" type="image/svg+xml">
  <link rel="icon" href="assets/img/favicon-32.png" sizes="32x32" type="image/png">
  <link rel="apple-touch-icon" href="assets/img/apple-touch-icon.png">
</head>
<body class="bg-light">

<nav class="navbar navbar-expand-lg site-nav mb-4" data-bs-theme="dark">
  <div class="container">
    <a class="navbar-brand" href="index.php">
      <img src="assets/img/favicon.svg" alt="">
      EventDesk
    </a>

    <!-- On small screens the links fold into this menu button -->
    <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#mainNav"
            aria-controls="mainNav" aria-expanded="false" aria-label="Toggle navigation">
      <span class="navbar-toggler-icon"></span>
    </button>

    <div class="collapse navbar-collapse" id="mainNav">

      <!-- Left side: links that depend on the role -->
      <ul class="navbar-nav me-auto">
        <?php menu_link('index.php', 'Events'); ?>

        <?php if ($user !== null && $user['role'] === 'participant') { ?>
          <?php menu_link('my-registrations.php', 'My registrations'); ?>
        <?php } ?>

        <?php if ($user !== null && $user['role'] === 'organiser') { ?>
          <?php menu_link('organiser-events.php', 'My events'); ?>
          <?php menu_link('event-form.php', 'New event'); ?>
        <?php } ?>

        <?php if ($user !== null && $user['role'] === 'admin') { ?>
          <?php menu_link('admin.php', 'Admin panel'); ?>
          <?php menu_link('admin-users.php', 'Users'); ?>
          <?php menu_link('admin-events.php', 'All events'); ?>
          <?php menu_link('admin-log.php', 'Activity'); ?>
        <?php } ?>

        <?php menu_link('verify.php', 'Verify certificate'); ?>
      </ul>

      <!-- Right side: who is logged in, or the login and sign-up links -->
      <ul class="navbar-nav align-items-lg-center">
        <?php if ($user !== null) { ?>
          <li class="nav-item">
            <a class="nav-link user-pill me-2" href="profile.php" title="My profile">
              <?php echo e($user['name']); ?> (<?php echo e($user['role']); ?>)
            </a>
          </li>
          <?php menu_link('logout.php', 'Log out'); ?>
        <?php } else { ?>
          <?php menu_link('login.php', 'Log in'); ?>
          <?php menu_link('signup.php', 'Sign up'); ?>
        <?php } ?>
      </ul>

    </div>
  </div>
</nav>

<main class="container">