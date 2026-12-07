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

// The parts requisition belongs to the report, and POs belong to the PR.
$requisitions  = read_json('purchase_requisitions.json');
$requisition   = $report ? find_requisition_by_report($requisitions, (int)$report['id']) : null;
$purchaseOrders = read_json('purchase_orders.json');
$linkedOrders  = $requisition ? purchase_orders_for_requisition($purchaseOrders, (int)$requisition['id']) : [];
$movements     = read_json('stock_movements.json');

$reopenError = '';

// ---- Return an approved job for report revision -----------------------
// Only a manager/owner/engineer may reopen, and only before any part was
// issued. This lets the technician correct the report and the PR.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && post_string('action') === 'reopen') {
    csrf_check();

    if (!can('job_orders_manage')) {
        http_response_code(403);
        exit('Access denied. You do not have permission to reopen this job order.');
    }

    $reason = trim(post_string('reopen_reason'));

    if (($order['status'] ?? '') !== 'Approved') {
        $reopenError = 'Only an approved job order can be returned for revision.';
    } elseif (mb_strlen($reason) < 5) {
        $reopenError = 'Write a short reason so the technician knows what to correct.';
    } elseif (mb_strlen($reason) > 1000) {
        $reopenError = 'The reason must not be more than 1000 characters.';
    }

    if ($reopenError === '' && $requisition) {
        if (issued_for_requisition($movements, (int)$requisition['id']) > 0) {
            $reopenError = 'Parts have already been issued for this job, so the report can no longer be revised.';
        } elseif (active_purchase_order_for($purchaseOrders, (int)$requisition['id'])) {
            $reopenError = 'Cancel or finish the open purchase order before returning the report.';
        }
    }

    if ($reopenError === '') {
        $reopened = false;

        $result = update_json('job_orders.json', function (&$orders) use ($id, $user, $reason, &$reopened) {
            foreach ($orders as $index => $row) {
                if ((int)($row['id'] ?? 0) !== $id) {
                    continue;
                }
                if (($row['status'] ?? '') !== 'Approved') {
                    return false;
                }

                $orders[$index]['status']        = 'In Progress';
                $orders[$index]['reopened_at']   = date('Y-m-d H:i:s');
                $orders[$index]['reopened_by']   = (int)$user['id'];
                $orders[$index]['reopen_reason'] = $reason;
                $reopened = true;
                return true;
            }
            return false;
        });

        if (!$result['ok'] || !$reopened) {
            $reopenError = 'The job order could not be reopened. Please try again.';
        } else {
            // Mark the report as returned for revision.
            if ($report) {
                update_json('reports.json', function (&$reports) use ($id, $reason) {
                    foreach ($reports as $index => $row) {
                        if ((int)($row['job_order_id'] ?? 0) !== $id) {
                            continue;
                        }
                        $reports[$index]['review_status'] = 'Returned for revision';
                        $reports[$index]['review_notes']  = $reason;
                        return true;
                    }
                    return false;
                });
            }

            // Move the PR back to Pending and keep the old decision in history.
            if ($requisition) {
                update_json('purchase_requisitions.json', function (&$rows) use ($requisition) {
                    foreach ($rows as $index => $row) {
                        if ((int)($row['id'] ?? 0) !== (int)$requisition['id']) {
                            continue;
                        }

                        $history = $row['history'] ?? [];
                        if (!empty($row['decided_by']) || !empty($row['decided_at'])
                            || in_array($row['status'] ?? '', ['Rejected', 'Approved', 'Cancelled'], true)) {
                            $history[] = [
                                'revision'          => (int)($row['revision'] ?? 1),
                                'status'            => $row['status'] ?? '',
                                'items'             => $row['items'] ?? [],
                                'decided_by'        => $row['decided_by'] ?? null,
                                'decided_at'        => $row['decided_at'] ?? null,
                                'decision_note'     => $row['decision_note'] ?? '',
                                'purchase_order_id' => $row['purchase_order_id'] ?? null,
                            ];
                        }

                        $rows[$index]['status']            = 'Pending';
                        $rows[$index]['decided_by']        = null;
                        $rows[$index]['decided_at']        = null;
                        $rows[$index]['decision_note']     = '';
                        $rows[$index]['purchase_order_id'] = null;
                        $rows[$index]['history']           = $history;
                        $rows[$index]['updated_at']        = date('Y-m-d H:i:s');
                        return true;
                    }
                    return false;
                });
            }

            set_flash('Job order #' . $id . ' was returned to the technician for revision.');
            redirect('job-orders/view.php?id=' . $id);
        }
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

<?php if ($reopenError !== ''): ?>
    <div class="alert alert-danger"><?= e($reopenError) ?></div>
<?php endif; ?>

<?php if ($requisition): ?>
    <?php
    $prIssued = issued_for_requisition($movements, (int)$requisition['id']);
    $prTotal  = 0;
    foreach (($requisition['items'] ?? []) as $line) {
        $prTotal += (int)($line['quantity'] ?? 0);
    }
    ?>
    <div class="card mb-3">
        <div class="card-body">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                <h6 class="section-title mb-0">Parts Requisition #<?= e($requisition['id']) ?></h6>
                <span class="pill <?= e(pill_class($requisition['status'] ?? '')) ?>">
                    <?= e($requisition['status'] ?? 'Unknown') ?>
                </span>
            </div>

            <table class="table mb-0">
                <thead>
                    <tr>
                        <th>Part</th>
                        <th class="text-end">Requested</th>
                        <th class="text-end">Issued</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach (($requisition['items'] ?? []) as $line): ?>
                        <?php $issued = issued_for_requisition($movements, (int)$requisition['id'], (int)($line['item_id'] ?? 0)); ?>
                        <tr>
                            <td><?= e($line['name'] ?? 'Part') ?></td>
                            <td class="text-end"><?= e($line['quantity'] ?? 0) ?></td>
                            <td class="text-end"><?= e($issued) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>

            <?php if ($linkedOrders): ?>
                <div class="mt-3">
                    <div class="stat-label mb-1">Purchase Orders</div>
                    <ul class="mb-0 ps-3">
                        <?php foreach ($linkedOrders as $link): ?>
                            <li>
                                <?php if (can('purchase_orders')): ?>
                                    <a href="<?= e(url('purchase-orders/order-view.php?id=' . (int)$link['id'])) ?>">
                                        PO #<?= e($link['id']) ?>
                                    </a>
                                <?php else: ?>
                                    PO #<?= e($link['id']) ?>
                                <?php endif; ?>
                                <span class="pill <?= e(pill_class($link['status'] ?? '')) ?>">
                                    <?= e($link['status'] ?? '') ?>
                                </span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <div class="d-flex flex-wrap gap-2 mt-3">
                <?php if (can('purchase_orders')): ?>
                    <a class="btn btn-outline-brand btn-sm"
                       href="<?= e(url('purchase-orders/requisition-view.php?id=' . (int)$requisition['id'])) ?>">
                        Open Requisition
                    </a>
                <?php endif; ?>
            </div>

            <p class="stat-hint mt-3 mb-0">
                Revision <?= e($requisition['revision'] ?? 1) ?> ·
                <?= e($prIssued) ?> of <?= e($prTotal) ?> parts issued.
                Stock is only reduced when a purchase order issues the parts.
            </p>
        </div>
    </div>
<?php elseif ($report && !empty($report['spare_parts'])): ?>
    <div class="card mb-3">
        <div class="card-body">
            <h6 class="section-title">Parts Requisition</h6>
            <p class="text-soft mb-0">
                This report lists spare parts, but no requisition was created.
                Submit the report again to create it.
            </p>
        </div>
    </div>
<?php endif; ?>

<?php if ($canManage && $status === 'Approved'): ?>
    <?php
    $partsPending = false;
    if ($requisition) {
        foreach (($requisition['items'] ?? []) as $line) {
            $issued = issued_for_requisition($movements, (int)$requisition['id'], (int)($line['item_id'] ?? 0));
            if ($issued < (int)($line['quantity'] ?? 0)) {
                $partsPending = true;
            }
        }
    }
    ?>
    <div class="card mb-3">
        <div class="card-body">
            <h6 class="section-title">Close Out the Job</h6>

            <?php if ($partsPending): ?>
                <div class="alert alert-warning py-2">
                    Some requested parts have not been issued yet. You can still complete the job
                    if the repair is finished, but the parts record will stay open.
                </div>
            <?php endif; ?>

            <form method="post" action="<?= e(url('job-orders/complete.php')) ?>" class="mb-4"
                  data-confirm="Mark this job order as completed?">
                <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="id" value="<?= e($order['id']) ?>">
                <button class="btn btn-brand">Mark Completed</button>
            </form>

            <hr>

            <h6 class="section-title">Return for Revision</h6>
            <p class="text-soft small">
                Use this when the report or the parts request must change and no part has been issued.
            </p>

            <form method="post" novalidate>
                <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="action" value="reopen">
                <label class="form-label">Reason</label>
                <textarea name="reopen_reason" rows="2" class="form-control"
                          placeholder="What must the technician correct?"></textarea>
                <button class="btn btn-outline-danger btn-sm mt-2">Return for Revision</button>
            </form>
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
