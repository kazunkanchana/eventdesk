<?php
// header.php: the top of every page (HTML head and menu bar).
// The page sets $pageTitle before including this file.

if (!isset($pageTitle)) {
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
</head>
<body class="bg-light">

<nav class="navbar navbar-expand-lg bg-primary mb-4" data-bs-theme="dark">
  <div class="container">
    <a class="navbar-brand fw-semibold" href="index.php">EventDesk</a>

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

        <li class="nav-item"><a class="nav-link" href="verify.php">Verify certificate</a></li>
      </ul>

      <!-- Right side: who is logged in, or the login and sign-up links -->
      <ul class="navbar-nav">
        <?php if ($user !== null) { ?>
          <li class="nav-item">
            <span class="navbar-text me-3">
              <?php echo e($user['name']); ?> (<?php echo e($user['role']); ?>)
            </span>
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