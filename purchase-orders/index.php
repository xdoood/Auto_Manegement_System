<?php
// purchase-orders/index.php — parts requisitions (PR) and purchase orders (PO).
// A PR is the technician's parts request. A PO is the internal issue document
// that actually takes stock out of the inventory.
require '../includes/config.php';
require_area('purchase_orders');

$requisitions = read_json('purchase_requisitions.json');
$orders       = read_json('purchase_orders.json');
$reports      = read_json('reports.json');
$jobOrders    = read_json('job_orders.json');
$users        = read_json('users.json');

$reportsById    = index_by_id($reports);
$jobOrdersById  = index_by_id($jobOrders);
$usersById      = index_by_id($users);

$prCounts = count_by($requisitions, 'status');
$poCounts = count_by($orders, 'status');

usort($requisitions, function ($a, $b) {
    return (int)($b['id'] ?? 0) <=> (int)($a['id'] ?? 0);
});
usort($orders, function ($a, $b) {
    return (int)($b['id'] ?? 0) <=> (int)($a['id'] ?? 0);
});

$pageTitle = 'Purchase Orders';
require '../includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-end mb-3">
    <div>
        <h3 class="mb-1">Purchase Orders</h3>
        <p class="text-soft mb-0">Spare-parts requests and the internal issue of stock.</p>
    </div>
    <div class="d-flex gap-2">
        <?php if (can('stock_ledger')): ?>
            <a class="btn btn-outline-brand btn-sm" href="<?= e(url('purchase-orders/movements.php')) ?>">
                Stock Ledger
            </a>
        <?php endif; ?>
    </div>
</div>

<div class="row g-3 mb-3">
    <div class="col-6 col-lg-3">
        <div class="card card-hover h-100">
            <div class="card-body stat">
                <span class="stat-label">Requisitions</span>
                <span class="stat-value"><?= e(count($requisitions)) ?></span>
                <span class="stat-hint"><?= e($prCounts['Pending'] ?? 0) ?> pending</span>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="card card-hover h-100">
            <div class="card-body stat">
                <span class="stat-label">Approved PRs</span>
                <span class="stat-value"><?= e($prCounts['Approved'] ?? 0) ?></span>
                <span class="stat-hint">ready for a PO</span>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="card card-hover h-100">
            <div class="card-body stat">
                <span class="stat-label">Open POs</span>
                <span class="stat-value">
                    <?= e(($poCounts['Pending'] ?? 0) + ($poCounts['Partially Issued'] ?? 0)) ?>
                </span>
                <span class="stat-hint"><?= e($poCounts['Pending'] ?? 0) ?> pending</span>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="card card-hover h-100">
            <div class="card-body stat">
                <span class="stat-label">Issued POs</span>
                <span class="stat-value"><?= e($poCounts['Issued'] ?? 0) ?></span>
                <span class="stat-hint">parts handed out</span>
            </div>
        </div>
    </div>
</div>

<div class="card mb-3">
    <div class="card-body">
        <h6 class="section-title">Purchase Requisitions</h6>

        <?php if (!$requisitions): ?>
            <p class="text-soft mb-0">No requisitions yet. A requisition is created when a technician submits a report with spare parts.</p>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table mb-0">
                    <thead>
                        <tr>
                            <th>PR</th>
                            <th>Job Order</th>
                            <th>Report</th>
                            <th>Requested By</th>
                            <th class="text-end">Lines</th>
                            <th class="text-end">Revision</th>
                            <th class="text-end">Status</th>
                            <th class="text-end">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($requisitions as $pr): ?>
                            <?php
                            $jo = $jobOrdersById[(int)($pr['job_order_id'] ?? 0)] ?? null;
                            $by = $usersById[(int)($pr['requested_by'] ?? 0)] ?? null;
                            ?>
                            <tr>
                                <td>#<?= e($pr['id']) ?></td>
                                <td class="text-soft">
                                    <?= $jo ? 'JO #' . e($jo['id']) : 'JO #' . e($pr['job_order_id'] ?? '-') ?>
                                </td>
                                <td class="text-soft">
                                    <?= isset($reportsById[(int)($pr['report_id'] ?? 0)]) ? 'Report #' . e($pr['report_id']) : 'missing' ?>
                                </td>
                                <td class="text-soft"><?= e($by['name'] ?? 'Unknown') ?></td>
                                <td class="text-end"><?= e(count($pr['items'] ?? [])) ?></td>
                                <td class="text-end"><?= e($pr['revision'] ?? 1) ?></td>
                                <td class="text-end">
                                    <span class="pill <?= e(pill_class($pr['status'] ?? '')) ?>">
                                        <?= e($pr['status'] ?? 'Unknown') ?>
                                    </span>
                                </td>
                                <td class="text-end">
                                    <a class="btn btn-outline-brand btn-sm"
                                       href="<?= e(url('purchase-orders/requisition-view.php?id=' . (int)$pr['id'])) ?>">Open</a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<div class="card">
    <div class="card-body">
        <h6 class="section-title">Purchase Orders</h6>

        <?php if (!$orders): ?>
            <p class="text-soft mb-0">No purchase orders yet.</p>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table mb-0">
                    <thead>
                        <tr>
                            <th>PO</th>
                            <th>Requisition</th>
                            <th>Job Order</th>
                            <th>Date</th>
                            <th class="text-end">Lines</th>
                            <th class="text-end">Status</th>
                            <th class="text-end">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($orders as $po): ?>
                            <tr>
                                <td>#<?= e($po['id']) ?></td>
                                <td class="text-soft">
                                    <?= !empty($po['requisition_id']) ? 'PR #' . e($po['requisition_id']) : 'legacy' ?>
                                </td>
                                <td class="text-soft">
                                    <?= !empty($po['job_order_id']) ? 'JO #' . e($po['job_order_id']) : '-' ?>
                                </td>
                                <td class="text-soft"><?= e($po['date'] ?? '-') ?></td>
                                <td class="text-end"><?= e(count($po['items'] ?? [])) ?></td>
                                <td class="text-end">
                                    <span class="pill <?= e(pill_class($po['status'] ?? '')) ?>">
                                        <?= e($po['status'] ?? 'Unknown') ?>
                                    </span>
                                    <?php if (!empty($po['legacy'])): ?>
                                        <span class="pill pill-neutral">legacy</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end">
                                    <a class="btn btn-outline-brand btn-sm"
                                       href="<?= e(url('purchase-orders/order-view.php?id=' . (int)$po['id'])) ?>">Open</a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php require '../includes/footer.php'; ?>
