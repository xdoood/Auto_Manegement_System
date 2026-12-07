<?php
// dashboard/manager.php — Manager dashboard: operations only, no financials.
require '../includes/config.php';
require_area('operations');
// Personal dashboard: only the Manager role.
require_role('manager');

$user = current_user();

$jobOrders     = read_json('job_orders.json');
$purchase      = read_json('purchase_orders.json');
$inventory     = active_items(read_json('inventory.json'));
$requisitions  = read_json('purchase_requisitions.json');
$approvals     = read_json('approvals.json');

$statusCounts = count_by($jobOrders, 'status');
$poStatuses   = count_by($purchase, 'status');
$prStatuses   = count_by($requisitions, 'status');

$myPendingApprovals = 0;
foreach ($approvals as $approval) {
    if (($approval['status'] ?? '') === 'Pending'
        && (int)($approval['requester_id'] ?? 0) === (int)$user['id']) {
        $myPendingApprovals++;
    }
}

$pageTitle = 'Manager Dashboard';
require '../includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-end mb-3">
    <div>
        <h3 class="mb-1">Manager Dashboard</h3>
        <p class="text-soft mb-0">Daily workshop operations for <?= e($user['name']) ?>.</p>
    </div>
    <div class="d-flex flex-wrap gap-2 align-items-center">
        <span class="pill pill-neutral">operational view</span>
        <a class="btn btn-outline-brand btn-sm" href="<?= e(url('job-orders/index.php')) ?>">Job Orders</a>
        <a class="btn btn-outline-brand btn-sm" href="<?= e(url('purchase-orders/index.php')) ?>">Purchase Orders</a>
        <a class="btn btn-outline-brand btn-sm" href="<?= e(url('approvals/index.php')) ?>">Approvals</a>
    </div>
</div>

<div class="row g-3 mb-3">
    <div class="col-6 col-lg-3">
        <div class="card card-hover h-100">
            <div class="card-body stat">
                <span class="stat-label">Job Orders</span>
                <span class="stat-value"><?= e(count($jobOrders)) ?></span>
                <span class="stat-hint">all time</span>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="card card-hover h-100">
            <div class="card-body stat">
                <span class="stat-label">In Progress</span>
                <span class="stat-value"><?= e($statusCounts['In Progress'] ?? 0) ?></span>
                <span class="stat-hint">on the floor now</span>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="card card-hover h-100">
            <div class="card-body stat">
                <span class="stat-label">Purchase Flow</span>
                <span class="stat-value"><?= e(($prStatuses['Pending'] ?? 0) + ($poStatuses['Pending'] ?? 0)) ?></span>
                <span class="stat-hint">
                    <?= e($prStatuses['Pending'] ?? 0) ?> PR pending ·
                    <?= e($poStatuses['Pending'] ?? 0) ?> PO pending
                </span>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="card card-hover h-100">
            <div class="card-body stat">
                <span class="stat-label">Low Stock Items</span>
                <span class="stat-value"><?= e(count_low_stock($inventory)) ?></span>
                <span class="stat-hint">of <?= e(count($inventory)) ?> items</span>
            </div>
        </div>
    </div>
</div>

<div class="row g-3">
    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-body">
                <h6 class="section-title">Job Orders by Status</h6>

                <?php if (!$statusCounts): ?>
                    <p class="text-soft mb-0">No job orders recorded yet.</p>
                <?php else: ?>
                    <table class="table mb-0">
                        <tbody>
                            <?php foreach ($statusCounts as $status => $count): ?>
                                <tr>
                                    <td>
                                        <span class="pill <?= e(pill_class($status)) ?>"><?= e($status) ?></span>
                                    </td>
                                    <td class="text-end"><?= e($count) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-body">
                <h6 class="section-title">Inventory Overview</h6>

                <table class="table mb-0">
                    <thead>
                        <tr>
                            <th>Item</th>
                            <th class="text-end">Qty</th>
                            <th class="text-end">Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($inventory as $item): ?>
                            <?php $status = stock_status($item); ?>
                            <tr>
                                <td><?= e($item['name']) ?></td>
                                <td class="text-end"><?= e($item['quantity']) ?></td>
                                <td class="text-end">
                                    <span class="pill <?= e(pill_class($status)) ?>">
                                        <?= e(stock_label($status)) ?>
                                    </span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<div class="card mt-3">
    <div class="card-body">
        <h6 class="section-title">Pending Tasks</h6>
        <ul class="mb-0 small text-soft">
            <li><?= e($statusCounts['Waiting for Engineer Review'] ?? 0) ?> technical reports awaiting Engineer review</li>
            <li><?= e($prStatuses['Pending'] ?? 0) ?> purchase requisitions awaiting approval</li>
            <li><?= e($poStatuses['Pending'] ?? 0) ?> purchase orders not yet issued</li>
            <li><?= e($myPendingApprovals) ?> of your approval requests are waiting for the Owner</li>
            <li><?= e(count_low_stock($inventory)) ?> inventory items at or below minimum stock</li>
        </ul>
        <p class="stat-hint mt-3 mb-0">
            Financial figures are not shown here — they are restricted to the Owner.
        </p>
    </div>
</div>

<?php require '../includes/footer.php'; ?>
