<?php
// auth.php: checks that protect pages (FR-03).
// Call one of these at the top of a page, before anything is shown.

// require_login() sends visitors who are not logged in to the login page
function require_login()
{
    if (current_user() === null) {
        redirect('login.php?need_login=1');
    }
}

// require_role() lets only users with the given role ('organiser' or 'participant') see the page
function require_role($role)
{
    require_login();   // first, they must be logged in at all

    $user = current_user();

    if ($user['role'] !== $role) {
        // Logged in, but the wrong role: show "access denied" and stop
        http_response_code(403);   // 403 is the HTTP code for "forbidden"
        $pageTitle = 'Access denied';
        require __DIR__ . '/header.php';
        echo '<div class="alert alert-danger">You do not have permission to open this page.</div>';
        require __DIR__ . '/footer.php';
        exit;
    }
}