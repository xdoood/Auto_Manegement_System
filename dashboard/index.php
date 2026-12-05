<?php
// dashboard/index.php — sends each role to its own dashboard.
// The role is read from the session, never from the URL.
require '../includes/config.php';
require_login();

$user = current_user();

$pages = [
    'owner'     => 'owner.php',
    'manager'   => 'manager.php',
    'admin'     => 'admin.php',
    'engineer'  => 'engineer.php',
    'technical' => 'technical.php',
    'customer'  => 'customer.php',
];

$target = $pages[$user['role']] ?? null;

if ($target) {
    redirect('dashboard/' . $target);
}

http_response_code(403);
exit('Access denied. You do not have permission to view this page.');
