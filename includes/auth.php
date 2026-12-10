<?php
// includes/auth.php
// Login state, role checks and record ownership checks.
// Every protected page uses these instead of checking $_SESSION by hand.

// Returns the logged-in user array, or null.
/**
 * Refresh the session account once per request and discard inactive accounts.
 *
 * @return array|null The session user, or null for a guest.
 */
function current_user()
{
    static $checked = false;
    if (!$checked && isset($_SESSION['user'])) {
        $checked = true;

        // Apply account changes to existing sessions on their next request.
        $account = db_get_user($_SESSION['user']['id']);
        // Clear the session for inactive or deleted accounts and refresh role data for active accounts.
        if (!$account || $account['status'] !== 'active') {
            unset($_SESSION['user']);
        } else {
            $_SESSION['user']['name'] = $account['name'];
            $_SESSION['user']['email'] = $account['email'];
            $_SESSION['user']['role'] = $account['role'];
        }
    }

    return $_SESSION['user'] ?? null;
}

// True when nobody is logged in.
/**
 * Check whether a session user is absent.
 *
 * @return bool Whether the visitor is a guest.
 */
function is_guest()
{
    return current_user() === null;
}

// Page requires login, otherwise send to the login page.
/**
 * Redirect guests to the login page.
 *
 * @return void
 */
function require_login()
{
    if (is_guest()) {
        redirect('login.php');
    }
}

// Page requires the user to have one of the given roles.
/**
 * Require one of the allowed roles or deny access.
 *
 * @param string|string[] $roles Allowed role keys.
 * @return void
 */
function require_role($roles)
{
    require_login();

    $user = current_user();
    // Check the refreshed session role against the allowed roles.
    if (!in_array($user['role'], (array)$roles, true)) {
        http_response_code(403);
        exit('Access denied. You do not have permission to view this page.');
    }
}

// ---- Permission areas --------------------------------------------------
// One place that decides which role may use which part of the system.
// Add a new area here when a module is added, then guard the page with
// require_area('that_area'). Nobody can bypass it from the browser.
/**
 * List the roles granted access to each application area.
 *
 * @return array Role lists keyed by area.
 */
function area_roles()
{
    return [
        // area            => roles that may use it
        'users'           => ['admin'],
        'financials'      => ['owner'],
        'approvals'       => ['owner'],
        'operations'      => ['owner', 'manager'],
        'inventory'       => ['owner', 'manager', 'engineer'],
        'inventory_edit'  => ['owner', 'manager'],
        'job_orders'      => ['owner', 'manager', 'engineer', 'technical'],
        'job_orders_manage' => ['owner', 'manager', 'engineer'],
        'purchase_orders' => ['owner', 'manager', 'engineer'],
        'requisition_approve' => ['engineer', 'owner'],
        'approvals_view'  => ['owner', 'manager'],
        'approvals_request' => ['manager'],
        'stock_ledger'    => ['owner', 'manager'],
        'reports'         => ['owner', 'manager', 'engineer', 'technical'],
        'reports_write'   => ['technical'],
        'my_cars'         => ['customer'],
        // Phase 8: vehicle service history and maintenance reminders.
        'service_history'       => ['owner', 'manager', 'engineer'],
        'service_interval_edit' => ['owner', 'manager', 'engineer'],
    ];
}

// May the logged-in user use this area?
/**
 * Check whether the current user can access an application area.
 *
 * @param string $area Area key.
 * @return bool Whether access is granted.
 */
function can($area)
{
    $user = current_user();

    if (!$user) {
        return false;
    }

    // Deny unknown application areas before checking their role list.
    $map = area_roles();
    if (!isset($map[$area])) {
        return false;
    }

    return in_array($user['role'], $map[$area], true);
}

// Page or action requires this area. Stops with 403 when not allowed.
/**
 * Require login and permission for an application area.
 *
 * @param string $area Area key.
 * @return void
 */
function require_area($area)
{
    require_login();

    // Use the central area-to-role map to enforce access after login.
    if (!can($area)) {
        http_response_code(403);
        exit('Access denied. You do not have permission to view this page.');
    }
}

// ---- Record ownership --------------------------------------------------
// A car record belongs to the customer stored in its "owner_id" field.
// The session id is the only trusted value, never an id from the URL.
/**
 * Check whether the current user may access a vehicle under the ownership rule.
 *
 * @param array|null $car Vehicle row.
 * @return bool Whether the user may access the vehicle.
 */
function owns_car($car)
{
    $user = current_user();

    if (!$user || !is_array($car)) {
        return false;
    }

    // Staff roles work with cars; only customers are limited by ownership.
    if ($user['role'] !== 'customer') {
        return true;
    }

    return (int)($car['owner_id'] ?? 0) === (int)$user['id'];
}

// Same check, but stops the request when the record is not owned.
// A 404 is used so the page does not reveal that another customer's car exists.
/**
 * Require login and deny access to a missing or inaccessible vehicle with a 404.
 *
 * @param array|null $car Vehicle row.
 * @return void
 */
function require_car_owner($car)
{
    require_login();

    // Use the same 404 response for missing vehicles and vehicles owned by someone else.
    if (!$car || !owns_car($car)) {
        http_response_code(404);
        exit('Car not found.');
    }
}
