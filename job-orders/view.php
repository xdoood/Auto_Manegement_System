<?php
// job-orders/view.php — one job order with its workflow and technical report.
require '../includes/config.php';
require_area('job_orders');

$user = current_user();

$id = $_GET['id'] ?? '';
$id = is_string($id) && ctype_digit($id) ? (int)$id : 0;

$order = find_by_id(read_json('job_orders.json'), $id);

if (!$order) {
    http_response_code(404);
    exit('Job order not found.');
}

// A technical employee may only open their own assigned work.
$isMyJob = (int)($order['technician_id'] ?? 0) === (int)$user['id'];
if ($user['role'] === 'technical' && !$isMyJob) {
    http_response_code(404);
    exit('Job order not found.');
}

$usersById = index_by_id(read_json('users.json'));
$carsById  = index_by_id(read_json('cars.json'));

$customer   = $usersById[(int)($order['customer_id'] ?? 0)] ?? null;
$car        = $carsById[(int)($order['car_id'] ?? 0)] ?? null;
$technician = $usersById[(int)($order['technician_id'] ?? 0)] ?? null;

// Latest report for this job order (there is at most one at a time).
$report = null;
foreach (read_json('reports.json') as $row) {
    if ((int)($row['job_order_id'] ?? 0) === $id) {
        $report = $row;
    }
}

$status       = $order['status'] ?? 'Open';
$canManage    = can('job_orders_manage');
$statuses     = job_statuses();
$currentStep  = array_search($status, $statuses, true);

// Active technical employees for the assignment form.
$technicians = [];
foreach ($usersById as $row) {
    if (($row['role'] ?? '') === 'technical' && ($row['status'] ?? 'active') === 'active') {
        $technicians[] = $row;
    }
}

$pageTitle = 'Job Order #' . $id;
require '../includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-end mb-3">
    <div>
        <h3 class="mb-1">Job Order #<?= e($order['id']) ?></h3>
        <p class="text-soft mb-0">Opened <?= e($order['date']) ?></p>
    </div>
    <div class="d-flex gap-2">
        <span class="pill <?= e(pill_class($status)) ?>"><?= e($status) ?></span>
        <a class="btn btn-outline-brand btn-sm" href="<?= e(url('job-orders/index.php')) ?>">Back</a>
    </div>
</div>

<div class="card mb-3">
    <div class="card-body">
        <h6 class="section-title">Workflow</h6>

        <div class="d-flex flex-wrap align-items-center gap-2">
            <?php foreach ($statuses as $index => $step): ?>
                <?php
                if ($currentStep === false) {
                    $stepClass = 'pill-neutral';
                } elseif ($index < $currentStep) {
                    $stepClass = 'pill-ok';
                } elseif ($index === $currentStep) {
                    $stepClass = 'pill-info';
                } else {
                    $stepClass = 'pill-neutral';
                }
                ?>
                <span class="pill <?= e($stepClass) ?>"><?= e($step) ?></span>
                <?php if ($index < count($statuses) - 1): ?>
                    <span class="text-soft small">→</span>
                <?php endif; ?>
            <?php endforeach; ?>
        </div>
    </div>
</div>

<div class="row g-3 mb-3">
    <div class="col-lg-7">
        <div class="card h-100">
            <div class="card-body">
                <h6 class="section-title">Customer &amp; Vehicle</h6>

                <table class="table mb-0">
                    <tbody>
                        <tr>
                            <td class="text-soft">Customer</td>
                            <td class="text-end"><?= e($customer['name'] ?? 'Unknown') ?></td>
                        </tr>
                        <tr>
                            <td class="text-soft">Phone</td>
                            <td class="text-end"><?= e($customer['phone'] ?? '-') ?></td>
                        </tr>
                        <tr>
                            <td class="text-soft">Vehicle</td>
                            <td class="text-end"><?= e(car_label($car)) ?></td>
                        </tr>
                        <tr>
                            <td class="text-soft">Year / Plate</td>
                            <td class="text-end">
                                <?= e($car['year'] ?? '-') ?> · <?= e($car['plate_number'] ?? '-') ?>
                            </td>
                        </tr>
                        <tr>
                            <td class="text-soft">Technician</td>
                            <td class="text-end"><?= e($technician['name'] ?? 'Unassigned') ?></td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="col-lg-5">
        <div class="card h-100">
            <div class="card-body">
                <h6 class="section-title">Customer Complaint</h6>
                <p class="mb-0"><?= nl2br(e($order['complaint'] ?? '')) ?></p>
            </div>
        </div>
    </div>
</div>

<?php if ($canManage && ($status === 'Open' || $status === 'Assigned')): ?>
    <div class="card mb-3">
        <div class="card-body">
            <h6 class="section-title">Assign Technician</h6>

            <form method="post" action="<?= e(url('job-orders/assign.php')) ?>" class="row g-2 align-items-end">
                <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="id" value="<?= e($order['id']) ?>">

                <div class="col-md-6">
                    <label class="form-label">Technical Employee</label>
                    <select name="technician_id" class="form-select form-select-sm">
                        <option value="">Choose...</option>
                        <?php foreach ($technicians as $row): ?>
                            <option value="<?= e($row['id']) ?>"
                                <?= (int)($order['technician_id'] ?? 0) === (int)$row['id'] ? 'selected' : '' ?>>
                                <?= e($row['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-md-4">
                    <button class="btn btn-brand btn-sm">
                        <?= $status === 'Assigned' ? 'Reassign' : 'Assign' ?>
                    </button>
                </div>
            </form>

            <p class="stat-hint mt-2 mb-0">
                The job order becomes "Assigned" and appears on that technician's dashboard.
            </p>
        </div>
    </div>
<?php endif; ?>

<?php if ($isMyJob && $status === 'Assigned'): ?>
    <div class="card mb-3">
        <div class="card-body d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div>
                <h6 class="section-title mb-1">Ready to begin</h6>
                <p class="text-soft mb-0">Start the inspection to move this job to "In Progress".</p>
            </div>

            <form method="post" action="<?= e(url('job-orders/report.php')) ?>">
                <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="id" value="<?= e($order['id']) ?>">
                <input type="hidden" name="action" value="start">
                <button class="btn btn-brand">Start Work</button>
            </form>
        </div>
    </div>
<?php endif; ?>

<?php if ($isMyJob && $status === 'In Progress'): ?>
    <div class="card mb-3">
        <div class="card-body d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div>
                <h6 class="section-title mb-1">Inspection</h6>
                <p class="text-soft mb-0">Record what you found and what has to be repaired.</p>
            </div>

            <a class="btn btn-brand" href="<?= e(url('job-orders/report.php?id=' . (int)$order['id'])) ?>">
                <?= $report ? 'Edit Technical Report' : 'Write Technical Report' ?>
            </a>
        </div>
    </div>
<?php endif; ?>

<?php if ($canManage && $status === 'Waiting for Engineer Review'): ?>
    <div class="card mb-3">
        <div class="card-body d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div>
                <h6 class="section-title mb-1">Engineer review</h6>
                <p class="text-soft mb-0">The technical report is waiting for a decision.</p>
            </div>

            <?php if ($report): ?>
                <a class="btn btn-brand" href="<?= e(url('job-orders/review.php?id=' . (int)$order['id'])) ?>">
                    Review Report
                </a>
            <?php else: ?>
                <span class="pill pill-bad">report missing</span>
            <?php endif; ?>
        </div>
    </div>
<?php endif; ?>

<div class="card">
    <div class="card-body">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
            <h6 class="section-title mb-0">Technical Report</h6>
            <?php if ($report && !empty($report['review_status'])): ?>
                <span class="pill <?= e(pill_class($report['review_status'])) ?>">
                    <?= e($report['review_status']) ?>
                </span>
            <?php endif; ?>
        </div>

        <?php if (!$report): ?>
            <p class="text-soft mb-0">No technical report has been written for this job order yet.</p>
        <?php else: ?>
            <div class="row g-3">
                <div class="col-md-6">
                    <div class="stat-label mb-1">Examination Results</div>
                    <p class="mb-0"><?= nl2br(e($report['examination_results'] ?? '')) ?></p>
                </div>
                <div class="col-md-6">
                    <div class="stat-label mb-1">Problems Found</div>
                    <p class="mb-0"><?= nl2br(e($report['problems'] ?? '')) ?></p>
                </div>
                <div class="col-md-6">
                    <div class="stat-label mb-1">Repairs Needed</div>
                    <p class="mb-0"><?= nl2br(e($report['repairs'] ?? '')) ?></p>
                </div>
                <div class="col-md-6">
                    <div class="stat-label mb-1">Spare Parts</div>

                    <?php $parts = $report['spare_parts'] ?? []; ?>
                    <?php if (!$parts): ?>
                        <p class="text-soft mb-0">No spare parts recorded.</p>
                    <?php else: ?>
                        <ul class="mb-0 ps-3">
                            <?php foreach ($parts as $part): ?>
                                <li>
                                    <?= e($part['name'] ?? 'Part') ?>
                                    <span class="text-soft">× <?= e($part['quantity'] ?? 1) ?></span>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </div>

                <?php if (!empty($report['notes'])): ?>
                    <div class="col-12">
                        <div class="stat-label mb-1">Notes</div>
                        <p class="mb-0"><?= nl2br(e($report['notes'])) ?></p>
                    </div>
                <?php endif; ?>

                <?php if (!empty($report['review_notes'])): ?>
                    <div class="col-12">
                        <div class="alert alert-warning py-2 mb-0">
                            <strong>Engineer note:</strong>
                            <?= nl2br(e($report['review_notes'])) ?>
                        </div>
                    </div>
                <?php endif; ?>

                <div class="col-12">
                    <p class="stat-hint mb-0">
                        Written by <?= e($technician['name'] ?? 'technical employee') ?>
                        on <?= e($report['date'] ?? '-') ?>.
                    </p>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php require '../includes/footer.php'; ?>
