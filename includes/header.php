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
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.9/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-yEPZ7jP9S0QKiUQ0m3jjsO4ProIW7wvR9gXkI7JOGa2XVsw53Yke2bsdkBbjmmiX" crossorigin="anonymous">

  <!-- Inter font from Google Fonts. If it does not load, style.css falls back to the system font. -->
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400..700&display=swap" rel="stylesheet">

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
        <li class="nav-item"><a class="nav-link" href="index.php">Events</a></li>

        <?php if ($user !== null && $user['role'] === 'participant') { ?>
          <li class="nav-item"><a class="nav-link" href="my-registrations.php">My registrations</a></li>
        <?php } ?>

        <?php if ($user !== null && $user['role'] === 'organiser') { ?>
          <li class="nav-item"><a class="nav-link" href="organiser-events.php">My events</a></li>
          <li class="nav-item"><a class="nav-link" href="event-form.php">New event</a></li>
        <?php } ?>

        <?php if ($user !== null && $user['role'] === 'admin') { ?>
          <li class="nav-item"><a class="nav-link" href="admin.php">Admin panel</a></li>
          <li class="nav-item"><a class="nav-link" href="admin-users.php">Users</a></li>
          <li class="nav-item"><a class="nav-link" href="admin-events.php">All events</a></li>
        <?php } ?>

        <li class="nav-item"><a class="nav-link" href="verify.php">Verify certificate</a></li>
      </ul>

      <!-- Right side: who is logged in, or the login and sign-up links -->
      <ul class="navbar-nav align-items-lg-center">
        <?php if ($user !== null) { ?>
          <li class="nav-item">
            <a class="nav-link user-pill me-2" href="profile.php" title="My profile">
              <?php echo e($user['name']); ?> (<?php echo e($user['role']); ?>)
            </a>
          </li>
          <li class="nav-item"><a class="nav-link" href="logout.php">Log out</a></li>
        <?php } else { ?>
          <li class="nav-item"><a class="nav-link" href="login.php">Log in</a></li>
          <li class="nav-item"><a class="nav-link" href="signup.php">Sign up</a></li>
        <?php } ?>
      </ul>

    </div>
  </div>
</nav>

<main class="container">