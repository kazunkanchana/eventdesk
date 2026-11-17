<?php
require_once __DIR__ . '/includes/init.php';
require_role('organiser');   // only organisers may open this page

$currentUser = current_user();
$pageTitle = 'My events';
require __DIR__ . '/includes/header.php';
?>

<h1 class="h3">My events</h1>
<p>Welcome, <?php echo e($currentUser['name']); ?>. Your events will be listed here in Step 6.</p>

<?php require __DIR__ . '/includes/footer.php'; ?>