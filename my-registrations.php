<?php
require_once __DIR__ . '/includes/init.php';
require_role('participant');   // only participants may open this page

$currentUser = current_user();
$pageTitle = 'My registrations';
require __DIR__ . '/includes/header.php';
?>

<h1 class="h3">My registrations</h1>
<p>Welcome, <?php echo e($currentUser['name']); ?>. Your registrations will be shown here.</p>

<?php require __DIR__ . '/includes/footer.php'; ?>