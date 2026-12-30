<?php
// errors.php: what a visitor sees when something goes wrong in the code or the database (NFR-03).
// The details of an error, such as file names and SQL, help an attacker and mean nothing to a visitor.
// So they go to PHP's error log, and the visitor gets a short message.

// show_error_page() runs when an exception was thrown and no page caught it. init.php registers it.
function show_error_page($exception)
{
    // For the developer: the full details in the log (on XAMPP: C:\xampp\php\logs\php_error_log)
    error_log((string) $exception);

    // PHP keeps the page in a buffer before sending it. Throw away the half-finished page, if there is one.
    while (ob_get_level() > 0) {
        ob_end_clean();
    }

    if (headers_sent() === false) {
        http_response_code(500);   // 500 is the HTTP code for "something went wrong on the server"
    }

    // The check-in API always answers in JSON, so checkin.js can read the answer
    if (basename($_SERVER['SCRIPT_NAME']) === 'checkin-scan.php') {
        echo json_encode(array('status' => 'server_error', 'message' => 'Something went wrong. Please try again.'));
        exit;
    }

    $errorPage = true;   // footer.php reads this and leaves the database alone
    $message = 'Something went wrong on our side. Please try again in a few minutes.';

    // If the error came after the page had started, the menu is already there, so only add the message
    if (headers_sent() === false) {
        $pageTitle = 'Something went wrong';
        require __DIR__ . '/header.php';
    }
    echo '<div class="alert alert-danger">' . $message . '</div>';
    require __DIR__ . '/footer.php';
    exit;
}
