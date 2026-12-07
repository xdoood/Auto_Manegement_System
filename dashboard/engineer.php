<?php
// dashboard/engineer.php — Engineer dashboard: job orders, reports, POs.
require '../includes/config.php';
require_area('job_orders');
// Personal dashboard: only the Engineer role, not every role with job_orders.
require_role('engineer');

$user = current_user();

$jobOrders    = read_json('job_orders.json');
$purchase     = read_json('purchase_orders.json');
$reports      = read_json('reports.json');
$requisitions = read_json('purchase_requisitions.json');

$statusCounts = count_by($jobOrders, 'status');
$poStatuses   = count_by($purchase, 'status');
$prStatuses   = count_by($requisitions, 'status');

// Newest job orders first.
usort($jobOrders, function ($a, $b) {
    return strcmp($b['date'], $a['date']);
});

$pageTitle = 'Engineer Dashboard';
require '../includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-end mb-3">
    <div>
        <h3 class="mb-1">Engineer Dashboard</h3>
        <p class="text-soft mb-0">Job orders and approvals for <?= e($user['name']) ?>.</p>
    </div>
    <div class="d-flex flex-wrap gap-2 align-items-center">
        <span class="pill pill-neutral"><?= e(count($jobOrders)) ?> job orders</span>
        <a class="btn btn-outline-brand btn-sm" href="<?= e(url('purchase-orders/index.php')) ?>">Purchase Orders</a>
    </div>
</div>

<div class="row g-3 mb-3">
    <div class="col-6 col-lg-3">
        <div class="card card-hover h-100">
            <div class="card-body stat">
                <span class="stat-label">Open</span>
                <span class="stat-value"><?= e($statusCounts['Open'] ?? 0) ?></span>
                <span class="stat-hint">need assignment</span>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="card card-hover h-100">
            <div class="card-body stat">
                <span class="stat-label">In Progress</span>
                <span class="stat-value"><?= e($statusCounts['In Progress'] ?? 0) ?></span>
                <span class="stat-hint">being repaired</span>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="card card-hover h-100">
            <div class="card-body stat">
                <span class="stat-label">Awaiting Review</span>
                <span class="stat-value"><?= e($statusCounts['Waiting for Engineer Review'] ?? 0) ?></span>
                <span class="stat-hint">technical reports</span>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="card card-hover h-100">
            <div class="card-body stat">
                <span class="stat-label">Requisitions</span>
                <span class="stat-value"><?= e($prStatuses['Pending'] ?? 0) ?></span>
                <span class="stat-hint">
                    <?= e($statusCounts['Approved'] ?? 0) ?> approved jobs ·
                    <?= e($poStatuses['Pending'] ?? 0) ?> POs pending
                </span>
            </div>
        </div>
    </div>
</div>

<div class="card">
    <div class="card-body">
        <h6 class="section-title">Recent Job Orders</h6>

        <div class="table-responsive">
            <table class="table mb-0">
                <thead>
                    <tr>
                        <th>JO</th>
                        <th>Date</th>
                        <th>Complaint</th>
                        <th>Technician</th>
                        <th class="text-end">Status</th>
                        <th class="text-end">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($jobOrders as $jo): ?>
                        <tr>
                            <td>#<?= e($jo['id']) ?></td>
                            <td class="text-soft"><?= e($jo['date']) ?></td>
                            <td><?= e(shorten($jo['complaint'] ?? '', 48)) ?></td>
                            <td class="text-soft">
                                <?= $jo['technician_id'] ? 'ID ' . e($jo['technician_id']) : 'unassigned' ?>
                            </td>
                            <td class="text-end">
                                <span class="pill <?= e(pill_class($jo['status'])) ?>">
                                    <?= e($jo['status']) ?>
                                </span>
                            </td>
                            <td class="text-end">
                                <a class="btn btn-outline-brand btn-sm"
                                   href="<?= e(url('job-orders/view.php?id=' . (int)$jo['id'])) ?>">Open</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <p class="stat-hint mt-3 mb-0">
            Open a job order to assign a technician or review a submitted technical report.
        </p>
    </div>
</div>

<?php require '../includes/footer.php'; ?>
