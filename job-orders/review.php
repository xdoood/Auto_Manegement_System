<?php
// job-orders/review.php — the engineer approves the technical report
// (job completed) or returns it to the technician for correction.
require '../includes/config.php';
require_area('job_orders_manage');

$user = current_user();

$id = $_POST['id'] ?? $_GET['id'] ?? '';
$id = is_string($id) && ctype_digit($id) ? (int)$id : 0;

$order = find_by_id(read_json('job_orders.json'), $id);

if (!$order) {
    http_response_code(404);
    exit('Job order not found.');
}

// Only a job waiting for review can be reviewed.
if (($order['status'] ?? '') !== 'Waiting for Engineer Review') {
    set_flash('This job order is not waiting for review.', 'warning');
    redirect('job-orders/view.php?id=' . $id);
}

$report = null;
foreach (read_json('reports.json') as $row) {
    if ((int)($row['job_order_id'] ?? 0) === $id) {
        $report = $row;
    }
}

if (!$report) {
    set_flash('There is no technical report to review for this job order.', 'danger');
    redirect('job-orders/view.php?id=' . $id);
}

$errors = [];
$notes  = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    $action = post_string('action');
    $notes  = post_string('review_notes');

    if (mb_strlen($notes) > 1000) {
        $errors['notes'] = 'The review note must not be more than 1000 characters.';
    }

    if ($action !== 'approve' && $action !== 'return') {
        $errors['general'] = 'Choose Approve or Return.';
    }

    // A return must explain what has to be corrected.
    if ($action === 'return' && mb_strlen(trim($notes)) < 5) {
        $errors['notes'] = 'Write a short note explaining what the technician must correct.';
    }

    if (!$errors) {
        $approve    = ($action === 'approve');
        $newStatus  = $approve ? 'Approved' : 'In Progress';
        $reviewWord = $approve ? 'Approved' : 'Returned for correction';

        $changed = false;

        $result = update_json('job_orders.json', function (&$orders) use ($id, $user, $newStatus, &$changed) {
            foreach ($orders as $index => $row) {
                if ((int)($row['id'] ?? 0) !== $id) {
                    continue;
                }

                if (($row['status'] ?? '') !== 'Waiting for Engineer Review') {
                    return false;
                }

                $orders[$index]['status']      = $newStatus;
                $orders[$index]['reviewed_by'] = (int)$user['id'];
                $orders[$index]['reviewed_at'] = date('Y-m-d H:i:s');

                if ($newStatus === 'Approved') {
                    // Approval only authorises the repair and the parts request.
                    // The job is completed later, as its own action.
                    $orders[$index]['approved_at'] = date('Y-m-d H:i:s');
                }

                $changed = true;
                return true;
            }

            return false;
        });

        if (!$result['ok'] || !$changed) {
            $errors['general'] = 'The review could not be saved. Please try again.';
        } else {
            // Record the decision on the report as well.
            update_json('reports.json', function (&$reports) use ($id, $user, $reviewWord, $notes) {
                foreach ($reports as $index => $row) {
                    if ((int)($row['job_order_id'] ?? 0) !== $id) {
                        continue;
                    }

                    $reports[$index]['review_status'] = $reviewWord;
                    $reports[$index]['review_notes']  = trim($notes);
                    $reports[$index]['reviewed_by']   = (int)$user['id'];
                    $reports[$index]['reviewed_at']   = date('Y-m-d H:i:s');

                    return true;
                }

                return false;
            });

            set_flash($approve
                ? 'Job order #' . $id . ' is approved. The parts requisition can now be reviewed.'
                : 'Job order #' . $id . ' was returned to the technician for correction.',
                $approve ? 'success' : 'warning');

            redirect('job-orders/view.php?id=' . $id);
        }
    }
}

$usersById  = index_by_id(read_json('users.json'));
$carsById   = index_by_id(read_json('cars.json'));

$customer   = $usersById[(int)($order['customer_id'] ?? 0)] ?? null;
$car        = $carsById[(int)($order['car_id'] ?? 0)] ?? null;
$technician = $usersById[(int)($order['technician_id'] ?? 0)] ?? null;

$pageTitle = 'Review Report — JO #' . $id;
require '../includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-end mb-3">
    <div>
        <h3 class="mb-1">Review Technical Report</h3>
        <p class="text-soft mb-0">
            Job order #<?= e($id) ?> · <?= e($customer['name'] ?? 'Unknown customer') ?> ·
            <?= e(car_label($car)) ?>
        </p>
    </div>
    <a class="btn btn-outline-brand btn-sm"
       href="<?= e(url('job-orders/view.php?id=' . $id)) ?>">Back to Job Order</a>
</div>

<div class="card mb-3">
    <div class="card-body">
        <h6 class="section-title">Report from <?= e($technician['name'] ?? 'technical employee') ?></h6>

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
                    <div class="stat-label mb-1">Technician Notes</div>
                    <p class="mb-0"><?= nl2br(e($report['notes'])) ?></p>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<div class="card">
    <div class="card-body">
        <?php if (!empty($errors['general'])): ?>
            <div class="alert alert-danger py-2"><?= e($errors['general']) ?></div>
        <?php endif; ?>

        <form method="post" novalidate>
            <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="id" value="<?= e($id) ?>">

            <label class="form-label">Review Note</label>
            <textarea name="review_notes" rows="3" class="form-control"
                      placeholder="Required when returning the report."><?= e($notes) ?></textarea>
            <?php if (isset($errors['notes'])): ?>
                <div class="text-danger small mt-1"><?= e($errors['notes']) ?></div>
            <?php endif; ?>

            <div class="d-flex flex-wrap gap-2 mt-3">
                <button class="btn btn-brand" name="action" value="approve">
                    Approve Report
                </button>
                <button class="btn btn-outline-danger" name="action" value="return">
                    Return for Correction
                </button>
            </div>

            <p class="stat-hint mt-3 mb-0">
                Approving moves the job to "Approved" and unlocks the parts requisition.
                It does not complete the job; completion is a separate action after the repair.
                Returning puts the job back "In Progress" so the technician can correct the report.
            </p>
        </form>
    </div>
</div>

<?php require '../includes/footer.php'; ?>
