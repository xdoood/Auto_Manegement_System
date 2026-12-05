<?php
// includes/auth.php
// Login state and role checks. Every protected page uses these.

// Returns the logged-in user array, or null.
function current_user()
{
    return $_SESSION['user'] ?? null;
}

// Page requires login, otherwise send to the login page.
function require_login()
{
    if (!current_user()) {
        redirect('login.php');
    }
}

// Page requires the user to have one of the given roles.
function require_role($roles)
{
    require_login();

    $user = current_user();
    if (!in_array($user['role'], (array)$roles, true)) {
        http_response_code(403);
        exit('Access denied. You do not have permission to view this page.');
    }
}

// Is the logged-in user one of these roles? (for showing/hiding links)
function has_role($roles)
{
    $user = current_user();
    return $user && in_array($user['role'], (array)$roles, true);
}
