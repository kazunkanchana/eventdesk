<?php
// auth.php: checks that protect pages (FR-03).
// Call one of these at the top of a page, before anything is shown.

// session_user_is_valid() checks the logged-in user against the database on every protected page.
// The session only remembers who logged in. Without this check, someone the admin has suspended
// could carry on until they log out. It gives back true if the person may continue.
function session_user_is_valid()
{
    $user = current_user();
    if ($user === null) {
        return false;
    }

    $pdo = db();
    $statement = $pdo->prepare('SELECT full_name, role, account_status, password_version
                                FROM users
                                WHERE user_id = :user_id');
    $statement->execute(array('user_id' => $user['id']));
    $account = $statement->fetch();

    if ($account === false) {
        return false;   // the account no longer exists
    }
    if ($account['account_status'] !== 'active') {
        return false;   // suspended by the admin
    }

    // If the password was changed after this session started, the session is out of date.
    // So a password reset also logs out anyone else who was using the account.
    // password_version goes up by 1 with every change, so the two numbers are then different.
    $versionNow = (int) $account['password_version'];
    $versionAtLogin = 1;
    if (isset($user['password_version'])) {
        $versionAtLogin = $user['password_version'];
    }
    if ($versionNow !== $versionAtLogin) {
        return false;
    }

    // Keep the name and role in the session the same as in the database
    $_SESSION['user']['name'] = $account['full_name'];
    $_SESSION['user']['role'] = $account['role'];
    return true;
}

// require_login() sends visitors who are not logged in to the login page
function require_login()
{
    if (current_user() === null) {
        if (isset($_SESSION['timed_out'])) {
            unset($_SESSION['timed_out']);
            redirect('login.php?timed_out=1');
        }
        redirect('login.php?need_login=1');
    }

    if (session_user_is_valid() === false) {
        unset($_SESSION['user']);   // forget the login
        redirect('login.php?session_ended=1');
    }
}

// require_role() lets only users with the given role ('organiser', 'participant' or 'admin') see the page
function require_role($role)
{
    require_one_of_roles(array($role));
}

// require_one_of_roles() is for a page that more than one role may see, such as the event report:
//   require_one_of_roles(array('organiser', 'admin'));
function require_one_of_roles($roles)
{
    require_login();   // first, they must be logged in at all

    $user = current_user();

    if (in_array($user['role'], $roles, true) === false) {
        // Logged in, but the wrong role: show "access denied" and stop
        http_response_code(403);   // 403 is the HTTP code for "forbidden"
        $pageTitle = 'Access denied';
        require __DIR__ . '/header.php';
        echo '<div class="alert alert-danger">You do not have permission to open this page.</div>';
        require __DIR__ . '/footer.php';
        exit;
    }
}
