<?php
// job-orders/index.php — job order list.
// Technical employees only see the work assigned to them.
require '../includes/config.php';
require_area('job_orders');

$user = current_user();

$orders = read_json('job_orders.json');
$users  = read_json('users.json');
$cars   = read_json('cars.json');

$usersById = index_by_id($users);
$carsById  = index_by_id($cars);

// ---- Only the records this user may see --------------------------------
$visible = [];
foreach ($orders as $order) {
    if ($user['role'] === 'technical'
        && (int)($order['technician_id'] ?? 0) !== (int)$user['id']) {
        continue;
    }
    $visible[] = $order;
}

// ---- Filters -----------------------------------------------------------
$search = $_GET['q'] ?? '';
$search = is_string($search) ? trim($search) : '';

$statusFilter = $_GET['status'] ?? '';
$statusFilter = is_string($statusFilter) ? $statusFilter : '';
if (!in_array($statusFilter, job_statuses(), true)) {
    $statusFilter = '';
}

$filtered = [];
foreach ($visible as $order) {
    $customer = $usersById[(int)($order['customer_id'] ?? 0)] ?? [];
    $car      = $carsById[(int)($order['car_id'] ?? 0)] ?? [];

    $haystack = mb_strtolower(
        ($order['complaint'] ?? '') . ' '
        . ($customer['name'] ?? '') . ' '
        . car_label($car)
    );

    if ($search !== '' && mb_strpos($haystack, mb_strtolower($search)) === false) {
        continue;
    }

    if ($statusFilter !== '' && ($order['status'] ?? '') !== $statusFilter) {
        continue;
    }

    $filtered[] = $order;
}

// Newest first.
usort($filtered, function ($a, $b) {
    $byDate = strcmp((string)($b['date'] ?? ''), (string)($a['date'] ?? ''));
    return $byDate !== 0 ? $byDate : ((int)$b['id'] <=> (int)$a['id']);
});

$counts = count_by($visible, 'status');

$pageTitle = 'Job Orders';
require '../includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-end mb-3">
    <div>
        <h3 class="mb-1">Job Orders</h3>
        <p class="text-soft mb-0">
            <?= $user['role'] === 'technical'
                ? 'Work assigned to you.'
                : 'Every repair job in the workshop.' ?>
        </p>
    </div>

    <?php if (can('job_orders_manage')): ?>
        <a class="btn btn-brand btn-sm" href="<?= e(url('job-orders/create.php')) ?>">New Job Order</a>
    <?php endif; ?>
</div>

<div class="row g-3 mb-3">
    <div class="col-6 col-lg-3">
        <div class="card card-hover h-100">
            <div class="card-body stat">
                <span class="stat-label">Open</span>
                <span class="stat-value"><?= e($counts['Open'] ?? 0) ?></span>
                <span class="stat-hint"><?= e($counts['Assigned'] ?? 0) ?> assigned</span>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="card card-hover h-100">
            <div class="card-body stat">
                <span class="stat-label">In Progress</span>
                <span class="stat-value"><?= e($counts['In Progress'] ?? 0) ?></span>
                <span class="stat-hint">on the floor now</span>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="card card-hover h-100">
            <div class="card-body stat">
                <span class="stat-label">Awaiting Review</span>
                <span class="stat-value"><?= e($counts['Waiting for Engineer Review'] ?? 0) ?></span>
                <span class="stat-hint">technical reports</span>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="card card-hover h-100">
            <div class="card-body stat">
                <span class="stat-label">Completed</span>
                <span class="stat-value"><?= e($counts['Completed'] ?? 0) ?></span>
                <span class="stat-hint">closed jobs</span>
            </div>
        </div>
    </div>
</div>

<div class="card">
    <div class="card-body">
        <form method="get" class="row g-2 align-items-end mb-3">
            <div class="col-md-6">
                <label class="form-label">Search</label>
                <input type="search" name="q" class="form-control form-control-sm"
                       value="<?= e($search) ?>" placeholder="Customer, vehicle or complaint">
            </div>
            <div class="col-md-3">
                <label class="form-label">Status</label>
                <select name="status" class="form-select form-select-sm">
                    <option value="">All statuses</option>
                    <?php foreach (job_statuses() as $status): ?>
                        <option value="<?= e($status) ?>" <?= $statusFilter === $status ? 'selected' : '' ?>>
                            <?= e($status) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3 d-flex gap-2">
                <button class="btn btn-brand btn-sm">Filter</button>
                <a class="btn btn-outline-brand btn-sm"
                   href="<?= e(url('job-orders/index.php')) ?>">Reset</a>
            </div>
        </form>

        <div class="table-responsive">
            <table class="table mb-0">
                <thead>
                    <tr>
                        <th>JO</th>
                        <th>Date</th>
                        <th>Customer</th>
                        <th>Vehicle</th>
                        <th>Complaint</th>
                        <th>Technician</th>
                        <th class="text-end">Status</th>
                        <th class="text-end">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!$filtered): ?>
                        <tr>
                            <td colspan="8" class="text-center text-soft py-4">
                                No job orders match your filter.
                            </td>
                        </tr>
                    <?php endif; ?>

                    <?php foreach ($filtered as $order): ?>
                        <?php
                        $customer = $usersById[(int)($order['customer_id'] ?? 0)] ?? null;
                        $car      = $carsById[(int)($order['car_id'] ?? 0)] ?? null;
                        $tech     = $usersById[(int)($order['technician_id'] ?? 0)] ?? null;
                        ?>
                        <tr>
                            <td>#<?= e($order['id']) ?></td>
                            <td class="text-soft text-nowrap"><?= e($order['date']) ?></td>
                            <td><?= e($customer['name'] ?? 'Unknown') ?></td>
                            <td class="text-soft"><?= e(car_label($car)) ?></td>
                            <td><?= e(shorten($order['complaint'] ?? '', 48)) ?></td>
                            <td class="text-soft"><?= e($tech['name'] ?? 'Unassigned') ?></td>
                            <td class="text-end">
                                <span class="pill <?= e(pill_class($order['status'] ?? '')) ?>">
                                    <?= e($order['status'] ?? 'Unknown') ?>
                                </span>
                            </td>
                            <td class="text-end">
                                <a class="btn btn-outline-brand btn-sm"
                                   href="<?= e(url('job-orders/view.php?id=' . (int)$order['id'])) ?>">View</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <p class="stat-hint mt-3 mb-0">
            Showing <?= e(count($filtered)) ?> of <?= e(count($visible)) ?> job orders.
        </p>
    </div>
</div>

<?php require '../includes/footer.php'; ?>
