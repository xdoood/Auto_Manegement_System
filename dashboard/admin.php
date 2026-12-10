<?php
// dashboard/admin.php — Admin dashboard: user management only.
require '../includes/config.php';
require_area('users');

$user = current_user();

$users = get_users();
$byRole = count_by($users, 'role');

$activeUsers = 0;
foreach ($users as $row) {
    if (($row['status'] ?? 'active') === 'active') {
        $activeUsers++;
    }
}

// Ordered list for the table.
$roleOrder = all_roles();
usort($users, function ($a, $b) use ($roleOrder) {
    $ra = array_search($a['role'], $roleOrder, true);
    $rb = array_search($b['role'], $roleOrder, true);
    return $ra <=> $rb;
});

$pageTitle = 'Admin Dashboard';
require '../includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-end mb-3">
    <div>
        <h3 class="mb-1">Admin Dashboard</h3>
        <p class="text-soft mb-0">System and user management.</p>
    </div>
    <span class="pill pill-neutral"><?= e(count($users)) ?> accounts</span>
</div>

<div class="row g-3 mb-3">
    <div class="col-6 col-lg-3">
        <div class="card card-hover h-100">
            <div class="card-body stat">
                <span class="stat-label">Total Users</span>
                <span class="stat-value"><?= e(count($users)) ?></span>
                <span class="stat-hint">all roles</span>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="card card-hover h-100">
            <div class="card-body stat">
                <span class="stat-label">Active Accounts</span>
                <span class="stat-value"><?= e($activeUsers) ?></span>
                <span class="stat-hint">able to log in</span>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="card card-hover h-100">
            <div class="card-body stat">
                <span class="stat-label">Customers</span>
                <span class="stat-value"><?= e($byRole['customer'] ?? 0) ?></span>
                <span class="stat-hint">registered publicly</span>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="card card-hover h-100">
            <div class="card-body stat">
                <span class="stat-label">Staff</span>
                <span class="stat-value"><?= e(count($users) - (int)($byRole['customer'] ?? 0)) ?></span>
                <span class="stat-hint">created by admin</span>
            </div>
        </div>
    </div>
</div>

<div class="card mb-3">
    <div class="card-body">
        <h6 class="section-title">Users by Role</h6>
        <div class="row g-2">
            <?php foreach (all_roles() as $role): ?>
                <div class="col-6 col-md-4 col-lg-2">
                    <div class="border rounded-3 p-2 text-center" style="border-color: var(--line) !important;">
                        <div class="stat-value" style="font-size: 1.25rem;"><?= e($byRole[$role] ?? 0) ?></div>
                        <div class="stat-label"><?= e(role_label($role)) ?></div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</div>

<div class="card">
    <div class="card-body">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
            <h6 class="section-title mb-0">User List</h6>
            <div class="d-flex flex-wrap align-items-center gap-2">
                <input type="search" class="form-control form-control-sm" style="max-width: 220px;"
                       placeholder="Filter users..."
                       data-filter-input="#userTable" aria-label="Filter users">
                <a class="btn btn-brand btn-sm" href="<?= e(url('users/create.php')) ?>">Add User</a>
            </div>
        </div>

        <div class="table-responsive">
            <table class="table mb-0" id="userTable">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Name</th>
                        <th>Username</th>
                        <th>Email</th>
                        <th>Role</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($users as $row): ?>
                        <tr>
                            <td><?= e($row['id']) ?></td>
                            <td><?= e($row['name']) ?></td>
                            <td><?= e($row['username']) ?></td>
                            <td class="text-soft"><?= e($row['email'] ?? '-') ?></td>
                            <td><?= e(role_label($row['role'])) ?></td>
                            <td>
                                <span class="pill <?= e(pill_class($row['status'] ?? 'active')) ?>">
                                    <?= e($row['status'] ?? 'active') ?>
                                </span>
                            </td>
                            <td>
                                <a class="btn btn-outline-brand btn-sm"
                                   href="<?= e(url('users/edit.php?id=' . $row['id'])) ?>">Edit</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <p class="text-soft small d-none mt-3 mb-0" data-filter-empty>No matching users.</p>
    </div>
</div>

<?php require '../includes/footer.php'; ?>
