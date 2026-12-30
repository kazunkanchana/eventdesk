<?php
// 404.php: the page Apache shows for an address that does not exist (see .htaccess).

require_once __DIR__ . '/includes/init.php';

// The wrong address can be inside a folder that does not exist, such as /eventdesk/a/b. The links in
// the menu are relative, so tell the browser to read them from the EventDesk folder.
$baseFolder = dirname($_SERVER['SCRIPT_NAME']);   // /eventdesk/404.php gives /eventdesk
$pageBase = rtrim($baseFolder, '/\\') . '/';

http_response_code(404);
$pageTitle = 'Page not found';
require __DIR__ . '/includes/header.php';
?>

<div class="text-center py-5">
  <h1 class="h3">Page not found</h1>
  <p class="text-muted">The address may be typed wrongly, or the page may have moved.</p>
  <a href="index.php" class="btn btn-primary">Go to the Events page</a>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
