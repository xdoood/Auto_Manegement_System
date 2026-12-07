<?php
// includes/auth.php
// Login state, role checks and record ownership checks.
// Every protected page uses these instead of checking $_SESSION by hand.

// Returns the logged-in user array, or null.
function current_user()
{
    return $_SESSION['user'] ?? null;
}

// True when nobody is logged in.
function is_guest()
{
    return current_user() === null;
}

// Page requires login, otherwise send to the login page.
function require_login()
{
    if (is_guest()) {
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

// ---- Permission areas --------------------------------------------------
// One place that decides which role may use which part of the system.
// Add a new area here when a module is added, then guard the page with
// require_area('that_area'). Nobody can bypass it from the browser.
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
        'stock_repair'    => ['owner'],
        'reports'         => ['owner', 'manager', 'engineer', 'technical'],
        'reports_write'   => ['technical'],
        'my_cars'         => ['customer'],
        // Phase 8: vehicle service history and maintenance reminders.
        'service_history'       => ['owner', 'manager', 'engineer'],
        'service_interval_edit' => ['owner', 'manager', 'engineer'],
    ];
}

// Human readable name for an area (used in menus and the dashboard).
function area_label($area)
{
    $labels = [
        'users'           => 'User Management',
        'financials'      => 'Financial Reports',
        'approvals'       => 'Owner Approvals',
        'operations'      => 'Workshop Operations',
        'inventory'       => 'Inventory',
        'inventory_edit'  => 'Inventory Changes',
        'job_orders'      => 'Job Orders',
        'job_orders_manage' => 'Job Order Control',
        'purchase_orders' => 'Purchase Orders',
        'requisition_approve' => 'Requisition Approval',
        'approvals_view'  => 'Approval Requests',
        'approvals_request' => 'Approval Requests',
        'stock_ledger'    => 'Stock Ledger',
        'stock_repair'    => 'Stock Repair',
        'reports'         => 'Technical Reports',
        'reports_write'   => 'Technical Report Writing',
        'my_cars'         => 'My Cars',
        'service_history'       => 'Vehicles',
        'service_interval_edit' => 'Service Interval',
    ];

    return $labels[$area] ?? ucfirst((string)$area);
}

// Every area this role may use.
function role_areas($role)
{
    $allowed = [];

    foreach (area_roles() as $area => $roles) {
        if (in_array($role, $roles, true)) {
            $allowed[] = $area;
        }
    }

    return $allowed;
}

// May the logged-in user use this area?
function can($area)
{
    $user = current_user();

    if (!$user) {
        return false;
    }

    $map = area_roles();
    if (!isset($map[$area])) {
        return false;
    }

    return in_array($user['role'], $map[$area], true);
}

// Page or action requires this area. Stops with 403 when not allowed.
function require_area($area)
{
    require_login();

    if (!can($area)) {
        http_response_code(403);
        exit('Access denied. You do not have permission to view this page.');
    }
}

// ---- Record ownership --------------------------------------------------
// A car record belongs to the customer stored in its "owner_id" field.
// The session id is the only trusted value, never an id from the URL.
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
function require_car_owner($car)
{
    require_login();

    if (!$car || !owns_car($car)) {
        http_response_code(404);
        exit('Car not found.');
    }
}
