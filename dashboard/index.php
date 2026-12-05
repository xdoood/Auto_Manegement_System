<?php
// dashboard/index.php — sends each role to its own dashboard later.
// For now it shows the role-specific summary cards.
require '../includes/config.php';
require_login();

$user = current_user();
$pageTitle = 'Dashboard';
require '../includes/header.php';
?>

<h3 class="mb-1"><?= e(role_label($user['role'])) ?> Dashboard</h3>
<p class="text-muted">Signed in as <strong><?= e($user['name']) ?></strong>.</p>

<?php
// Each role gets its own list of things it is allowed to do.
$roleTasks = [
    'owner' => [
        'View total sales, expenses and net profit',
        'Review daily, weekly, monthly and yearly performance',
        'Approve or reject Manager requests',
        'Monitor workshop operations and inventory',
    ],
    'manager' => [
        'Monitor Job Orders and Purchase Orders',
        'Follow daily workshop operations',
        'Review operational reports',
        'Submit requests that need Owner approval',
    ],
    'admin' => [
        'View all registered users',
        'Add, edit and delete users',
        'Change user roles',
        'Control account status',
    ],
    'engineer' => [
        'Create Job Orders and assign Technical Employees',
        'Review Technical Reports',
        'Accept or reject Purchase Requisitions',
        'Create Purchase Orders and issue spare parts',
    ],
    'technical' => [
        'View Job Orders assigned to you',
        'Start vehicle inspection',
        'Create a Technical Report',
        'Submit required spare parts for approval',
    ],
    'customer' => [
        'View your registered vehicles',
        'View your service history',
        'View your last visit',
        'Update your profile information',
    ],
];
?>

<div class="row g-3">
    <div class="col-md-7">
        <div class="card h-100">
            <div class="card-body">
                <h6 class="text-uppercase text-muted small mb-2">Your Permissions</h6>
                <ul class="mb-0">
                    <?php foreach ($roleTasks[$user['role']] ?? [] as $task): ?>
                        <li><?= e($task) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        </div>
    </div>

    <div class="col-md-5">
        <div class="card h-100">
            <div class="card-body">
                <h6 class="text-uppercase text-muted small mb-2">Status</h6>
                <p class="mb-1"><strong>Role:</strong> <?= e(role_label($user['role'])) ?></p>
                <p class="mb-0 text-muted small">
                    The modules for this role will be added in the next phases.
                </p>
            </div>
        </div>
    </div>
</div>

<?php require '../includes/footer.php'; ?>
