<?php
require_once __DIR__ . '/includes/init.php';   // session, database connection, helpers
$pageTitle = 'Events';                          // header.php puts this in the <title>
require __DIR__ . '/includes/header.php';
?>
<h1 class="h3">Upcoming events</h1>
<p class="text-muted">The list of published events will appear here in Step 9.</p>
<?php require __DIR__ . '/includes/footer.php'; ?>