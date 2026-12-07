<?php
// dashboard/technical.php — Technical Employee dashboard: only assigned work.
require '../includes/config.php';
require_area('reports');
// Personal dashboard: only the Technical Employee role.
require_role('technical');

$user = current_user();

// Only job orders assigned to this technician. The id comes from the session.
$myOrders = [];
foreach (read_json('job_orders.json') as $jo) {
    if ((int)($jo['technician_id'] ?? 0) === (int)$user['id']) {
        $myOrders[] = $jo;
    }
}

usort($myOrders, function ($a, $b) {
    return strcmp($b['date'], $a['date']);
});

$open       = 0;
$inProgress = 0;
$waiting    = 0;
$approved   = 0;
$completed  = 0;
foreach ($myOrders as $jo) {
    $status = $jo['status'] ?? '';

    if ($status === 'Open' || $status === 'Assigned') {
        $open++;
    } elseif ($status === 'In Progress') {
        $inProgress++;
    } elseif ($status === 'Waiting for Engineer Review') {
        $waiting++;
    } elseif ($status === 'Approved') {
        $approved++;
    } elseif ($status === 'Completed') {
        $completed++;
    }
}

$pageTitle = 'Technical Dashboard';
require '../includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-end mb-3">
    <div>
        <h3 class="mb-1">Technical Dashboard</h3>
        <p class="text-soft mb-0">Assigned work for <?= e($user['name']) ?>.</p>
    </div>
    <span class="pill pill-neutral"><?= e(count($myOrders)) ?> assigned</span>
</div>

<div class="row g-3 mb-3">
    <div class="col-6 col-lg-3">
        <div class="card card-hover h-100">
            <div class="card-body stat">
                <span class="stat-label">Waiting to Start</span>
                <span class="stat-value"><?= e($open) ?></span>
                <span class="stat-hint">open or assigned</span>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="card card-hover h-100">
            <div class="card-body stat">
                <span class="stat-label">In Progress</span>
                <span class="stat-value"><?= e($inProgress) ?></span>
                <span class="stat-hint">under inspection</span>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="card card-hover h-100">
            <div class="card-body stat">
                <span class="stat-label">Awaiting Review</span>
                <span class="stat-value"><?= e($waiting) ?></span>
                <span class="stat-hint">submitted reports</span>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="card card-hover h-100">
            <div class="card-body stat">
                <span class="stat-label">Approved / To Complete</span>
                <span class="stat-value"><?= e($approved) ?></span>
                <span class="stat-hint"><?= e($completed) ?> completed</span>
            </div>
        </div>
    </div>
</div>

<div class="card">
    <div class="card-body">
        <h6 class="section-title">My Assigned Job Orders</h6>

        <?php if (!$myOrders): ?>
            <p class="text-soft mb-0">You have no job orders assigned right now.</p>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table mb-0">
                    <thead>
                        <tr>
                            <th>JO</th>
                            <th>Date</th>
                            <th>Complaint</th>
                            <th class="text-end">Status</th>
                            <th class="text-end">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($myOrders as $jo): ?>
                            <tr>
                                <td>#<?= e($jo['id']) ?></td>
                                <td class="text-soft"><?= e($jo['date']) ?></td>
                                <td><?= e(shorten($jo['complaint'] ?? '', 60)) ?></td>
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
        <?php endif; ?>

        <p class="stat-hint mt-3 mb-0">
            Open a job order to start the inspection or write the technical report.
            You cannot start an inspection without an assigned job order.
        </p>
    </div>
</div>

<?php require '../includes/footer.php'; ?>
