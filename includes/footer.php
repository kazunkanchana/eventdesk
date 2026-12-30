</main>

<?php
// Emails that wait in the queue are sent in the background while an organiser or admin has a page open
// (see emails.js). $errorPage is set by errors.php: after an error, do not ask the database for more.
$footerUser = current_user();
$waitingEmails = 0;
if ($footerUser !== null && $footerUser['role'] !== 'participant' && isset($errorPage) === false) {
    require_once __DIR__ . '/activity.php';   // count_waiting_emails()
    $waitingEmails = count_waiting_emails(db());
}
?>

<?php if ($waitingEmails > 0) { ?>
  <p id="email-status" class="container small text-muted mt-4 mb-0" role="status"
     data-token="<?php echo e(csrf_token()); ?>">Sending emails in the background. Still waiting: <?php echo e($waitingEmails); ?>.</p>
<?php } ?>

<footer class="site-footer text-center mt-5 py-3">
  EventDesk, MIT4301 Independent Study
</footer>

<script src="assets/vendor/bootstrap.bundle.min.js"></script>
<script src="assets/js/tables.js"></script>
<?php if ($waitingEmails > 0) { ?>
  <script src="assets/js/emails.js"></script>
<?php } ?>
</body>
</html>