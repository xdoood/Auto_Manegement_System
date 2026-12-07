<?php
// job-orders/report.php — the technical employee starts the work and writes
// the inspection report. Only the assigned technician may use this page.
require '../includes/config.php';
require_area('reports_write');

$user = current_user();

$id = $_POST['id'] ?? $_GET['id'] ?? '';
$id = is_string($id) && ctype_digit($id) ? (int)$id : 0;

$order = find_by_id(read_json('job_orders.json'), $id);

// A missing job order and somebody else's job order look the same on purpose.
if (!$order || (int)($order['technician_id'] ?? 0) !== (int)$user['id']) {
    http_response_code(404);
    exit('Job order not found.');
}

$status = $order['status'] ?? 'Open';

// ---- Start work: Assigned -> In Progress -------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && post_string('action') === 'start') {
    csrf_check();

    $moved = false;

    $result = update_json('job_orders.json', function (&$orders) use ($id, $user, &$moved) {
        foreach ($orders as $index => $row) {
            if ((int)($row['id'] ?? 0) !== $id) {
                continue;
            }

            if (($row['status'] ?? '') !== 'Assigned'
                || (int)($row['technician_id'] ?? 0) !== (int)$user['id']
            ) {
                return false;
            }

            $orders[$index]['status']     = 'In Progress';
            $orders[$index]['started_at'] = date('Y-m-d H:i:s');
            $moved = true;
            return true;
        }

        return false;
    });

    if ($result['ok'] && $moved) {
        set_flash('Work started on job order #' . $id . '.');
    } else {
        set_flash('The job order could not be started. It may have changed already.', 'warning');
    }

    redirect('job-orders/view.php?id=' . $id);
}

// ---- Load the report that already exists, if any -----------------------
$existing = null;
foreach (read_json('reports.json') as $row) {
    if ((int)($row['job_order_id'] ?? 0) === $id) {
        $existing = $row;
    }
}

// ---- Save the report: In Progress -> Waiting for Engineer Review -------
// A report can only be saved while the job is still In Progress. Posting to a
// job that already moved on is refused with a message instead of silently
// ignoring the request.
if (
    $_SERVER['REQUEST_METHOD'] === 'POST'
    && post_string('action') === 'save'
    && $status !== 'In Progress'
) {
    csrf_check();
    set_flash('This job order is no longer open for a report.', 'warning');
    redirect('job-orders/view.php?id=' . $id);
}

$inventory       = read_json('inventory.json');
$inventoryById   = index_by_id($inventory);

$form = [
    'examination_results' => $existing['examination_results'] ?? '',
    'problems'            => $existing['problems'] ?? '',
    'repairs'             => $existing['repairs'] ?? '',
    'notes'               => $existing['notes'] ?? '',
];
$partRows = [];
$errors   = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && post_string('action') === 'save') {
    csrf_check();

    $form = [
        'examination_results' => post_string('examination_results'),
        'problems'            => post_string('problems'),
        'repairs'             => post_string('repairs'),
        'notes'               => post_string('notes'),
    ];

    [$clean, $errors] = validate_report($form);

    // ---- Spare parts: up to five item + quantity rows -----------------
    $partItems = $_POST['part_item'] ?? [];
    $partQtys  = $_POST['part_qty'] ?? [];

    $spareParts = [];
    $seenItems  = [];

    if (!is_array($partItems) || !is_array($partQtys)) {
        $errors['parts'] = 'The spare parts could not be read. Please try again.';
    } elseif (count($partItems) > 5) {
        $errors['parts'] = 'At most 5 spare parts can be added to one report.';
    } else {
        foreach ($partItems as $index => $rawItem) {
            $rawQty = $partQtys[$index] ?? '';

            if (!is_string($rawItem) || !is_string($rawQty)) {
                continue;
            }

            $rawItem = trim($rawItem);
            $rawQty  = trim($rawQty);

            // Empty row: the technician did not use this line.
            if ($rawItem === '' && $rawQty === '') {
                continue;
            }

            if ($rawItem === '' || $rawQty === '') {
                $errors['parts'] = 'Choose an item and a quantity on every spare part row you fill in.';
                continue;
            }

            if (!ctype_digit($rawItem) || !ctype_digit($rawQty) || (int)$rawQty < 1) {
                $errors['parts'] = 'Spare part quantities must be whole numbers of 1 or more.';
                continue;
            }

            $item = $inventoryById[(int)$rawItem] ?? null;

            if (!$item) {
                $errors['parts'] = 'One of the selected spare parts no longer exists.';
                continue;
            }

            if (($item['status'] ?? 'active') === 'archived') {
                $errors['parts'] = 'One of the selected spare parts is archived and cannot be requested.';
                continue;
            }

            if (isset($seenItems[(int)$item['id']])) {
                $errors['parts'] = 'The same spare part is listed twice.';
                continue;
            }

            $seenItems[(int)$item['id']] = true;

            $spareParts[] = [
                'item_id'  => (int)$item['id'],
                'name'     => $item['name'],
                'quantity' => (int)$rawQty,
            ];
        }
    }

    if (!$errors) {
        // Read the job order again: it may have changed while the form was open.
        $fresh = find_by_id(read_json('job_orders.json'), $id);

        if (
            !$fresh
            || ($fresh['status'] ?? '') !== 'In Progress'
            || (int)($fresh['technician_id'] ?? 0) !== (int)$user['id']
        ) {
            $errors['general'] = 'This job order is no longer open for a report. Reload the page.';
        } else {
            // ---- Step 1: decide the report ID and its revision -----------
            // The parts request is saved before the report, so the report ID
            // has to be chosen here and reused when the technician resubmits
            // after a failure.
            $saved          = false;
            $reportId       = 0;
            $reportDate     = $existing['date'] ?? date('Y-m-d');
            $reportRevision = (int)($existing['revision'] ?? 1);
            $targetRevision = 1;

            if ($existing) {
                // A revision only counts when the content really changed.
                $changed = ($existing['examination_results'] ?? '') !== $clean['examination_results']
                    || ($existing['problems'] ?? '') !== $clean['problems']
                    || ($existing['repairs'] ?? '') !== $clean['repairs']
                    || ($existing['notes'] ?? '') !== $clean['notes']
                    || ($existing['spare_parts'] ?? []) != $spareParts;

                $targetRevision = $changed ? $reportRevision + 1 : $reportRevision;
                $reportId       = (int)($existing['id'] ?? 0);
            } else {
                // Reuse the report ID of a request left behind by an earlier
                // failed save, so a resubmit never creates a second request.
                foreach (read_json('purchase_requisitions.json') as $requisition) {
                    if ((int)($requisition['job_order_id'] ?? 0) === $id) {
                        $reportId = (int)($requisition['report_id'] ?? 0);
                        break;
                    }
                }
                if ($reportId < 1) {
                    $reportId = next_id(read_json('reports.json'));
                }
            }

            // ---- Step 2: parts requisition (PR) --------------------------
            // The report's spare-parts rows are the technician's request.
            // One PR per report; the same PR is revised when the report is
            // resubmitted after a return. Saving it first means a failure can
            // never leave a saved report without its parts request.
            $requisitionError = '';
            $requisitionId    = 0;
            $reportChanged    = $existing ? $changed : true;

            $prResult = update_json('purchase_requisitions.json', function (&$requisitions) use (
                $reportId,
                $id,
                $user,
                $spareParts,
                $targetRevision,
                $reportChanged,
                &$requisitionError,
                &$requisitionId
            ) {
                $now = date('Y-m-d H:i:s');

                foreach ($requisitions as $index => $requisition) {
                    if ((int)($requisition['report_id'] ?? 0) !== $reportId) {
                        continue;
                    }

                    $requisitionId = (int)($requisition['id'] ?? 0);

                    // Issued stock can never be taken back by a revision.
                    $movements = read_json('stock_movements.json');
                    if (issued_for_requisition($movements, $requisitionId) > 0) {
                        $requisitionError = 'Parts have already been issued for this request, so it cannot be revised.';
                        return false;
                    }

                    $purchaseOrders = read_json('purchase_orders.json');
                    if (active_purchase_order_for($purchaseOrders, $requisitionId)) {
                        $requisitionError = 'A purchase order already exists for this request, so it cannot be revised.';
                        return false;
                    }

                    // Nothing changed on the report and the request is still
                    // waiting, so it stays exactly as it is. This covers a
                    // resubmit after a failed save, and requests saved before
                    // the report revision was recorded on them.
                    if (
                        !$reportChanged
                        && ($requisition['status'] ?? '') === 'Pending'
                        && ($requisition['items'] ?? []) == $spareParts
                    ) {
                        return true;
                    }

                    // Already revised for exactly this report revision: a
                    // resubmit after a failed save must not bump it again.
                    if ((int)($requisition['source_report_revision'] ?? 0) === $targetRevision
                        && ($requisition['items'] ?? []) == $spareParts) {
                        return true;
                    }

                    // Keep the previous decision in history, but only once.
                    $history = $requisition['history'] ?? [];
                    $last    = $history ? $history[count($history) - 1] : null;

                    $alreadyLogged = $last
                        && (int)($last['revision'] ?? 0) === (int)($requisition['revision'] ?? 1)
                        && (string)($last['decided_at'] ?? '') === (string)($requisition['decided_at'] ?? '');

                    if (
                        !$alreadyLogged
                        && (!empty($requisition['decided_by'])
                            || !empty($requisition['decided_at'])
                            || in_array($requisition['status'] ?? '', ['Rejected', 'Approved', 'Cancelled'], true))
                    ) {
                        $history[] = [
                            'revision'          => (int)($requisition['revision'] ?? 1),
                            'status'            => $requisition['status'] ?? '',
                            'items'             => $requisition['items'] ?? [],
                            'decided_by'        => $requisition['decided_by'] ?? null,
                            'decided_at'        => $requisition['decided_at'] ?? null,
                            'decision_note'     => $requisition['decision_note'] ?? '',
                            'purchase_order_id' => $requisition['purchase_order_id'] ?? null,
                        ];
                    }

                    if (!$spareParts) {
                        $requisitions[$index]['items']                  = [];
                        $requisitions[$index]['status']                 = 'Cancelled';
                        $requisitions[$index]['decision_note']          = 'No parts requested on this report revision.';
                        $requisitions[$index]['source_report_revision'] = $targetRevision;
                        $requisitions[$index]['updated_at']             = $now;
                        return true;
                    }

                    $requisitions[$index]['job_order_id']           = $id;
                    $requisitions[$index]['requested_by']           = (int)$user['id'];
                    $requisitions[$index]['items']                  = $spareParts;
                    $requisitions[$index]['status']                 = 'Pending';
                    $requisitions[$index]['revision']               = (int)($requisition['revision'] ?? 1) + 1;
                    $requisitions[$index]['source_report_revision'] = $targetRevision;
                    $requisitions[$index]['decided_by']             = null;
                    $requisitions[$index]['decided_at']             = null;
                    $requisitions[$index]['decision_note']          = '';
                    $requisitions[$index]['purchase_order_id']      = null;
                    $requisitions[$index]['history']                = $history;
                    $requisitions[$index]['updated_at']             = $now;

                    return true;
                }

                // No PR yet. A report without parts creates none.
                if (!$spareParts) {
                    return false;
                }

                $newId = next_id($requisitions);

                $requisitions[] = [
                    'id'                     => $newId,
                    'job_order_id'           => $id,
                    'report_id'              => $reportId,
                    'requested_by'           => (int)$user['id'],
                    'items'                  => $spareParts,
                    'status'                 => 'Pending',
                    'revision'               => 1,
                    'source_report_revision' => $targetRevision,
                    'created_at'             => $now,
                    'updated_at'             => $now,
                    'decided_by'             => null,
                    'decided_at'             => null,
                    'decision_note'          => '',
                    'purchase_order_id'      => null,
                    'history'                => [],
                ];

                $requisitionId = $newId;
                return true;
            });

            if (!$prResult['ok']) {
                $errors['general'] = 'The parts request could not be saved, so the report was not saved. Please try again.';
            } elseif ($requisitionError !== '') {
                $errors['general'] = $requisitionError;
            } else {
                // ---- Step 3: save the report -----------------------------
                $result = update_json('reports.json', function (&$reports) use (
                    $id,
                    $user,
                    $clean,
                    $spareParts,
                    $reportDate,
                    $reportId,
                    $targetRevision,
                    &$saved
                ) {
                    foreach ($reports as $index => $row) {
                        if ((int)($row['job_order_id'] ?? 0) !== $id) {
                            continue;
                        }

                        // Reuse the same report record when it is corrected and resubmitted.
                        $reports[$index]['technician_id']       = (int)$user['id'];
                        $reports[$index]['examination_results'] = $clean['examination_results'];
                        $reports[$index]['problems']            = $clean['problems'];
                        $reports[$index]['repairs']             = $clean['repairs'];
                        $reports[$index]['spare_parts']         = $spareParts;
                        $reports[$index]['notes']               = $clean['notes'];
                        $reports[$index]['revision']            = $targetRevision;
                        $reports[$index]['updated_at']          = date('Y-m-d H:i:s');

                        // A resubmitted report is no longer approved or returned.
                        $reports[$index]['review_status'] = '';
                        $reports[$index]['review_notes']  = '';

                        $saved = true;
                        return true;
                    }

                    $reports[] = [
                        'id'                  => $reportId,
                        'job_order_id'        => $id,
                        'technician_id'       => (int)$user['id'],
                        'examination_results' => $clean['examination_results'],
                        'problems'            => $clean['problems'],
                        'repairs'             => $clean['repairs'],
                        'spare_parts'         => $spareParts,
                        'notes'               => $clean['notes'],
                        'date'                => $reportDate,
                        'revision'            => $targetRevision,
                        'created_at'          => date('Y-m-d H:i:s'),
                        'review_status'       => '',
                    ];

                    $saved = true;
                    return true;
                });

                if (!$result['ok'] || !$saved) {
                    $errors['general'] = 'The parts request was saved, but the report could not be saved. Please submit again to finish.';
                } else {
                    // ---- Step 4: the job can move to review --------------
                    $moved = false;

                    $statusResult = update_json('job_orders.json', function (&$orders) use ($id, $user, &$moved) {
                        foreach ($orders as $index => $row) {
                            if ((int)($row['id'] ?? 0) !== $id) {
                                continue;
                            }

                            if (($row['status'] ?? '') !== 'In Progress'
                                || (int)($row['technician_id'] ?? 0) !== (int)$user['id']
                            ) {
                                return false;
                            }

                            $orders[$index]['status']       = 'Waiting for Engineer Review';
                            $orders[$index]['submitted_at'] = date('Y-m-d H:i:s');
                            $moved = true;
                            return true;
                        }

                        return false;
                    });

                    if ($statusResult['ok'] && $moved) {
                        $message = 'Technical report #' . $reportId . ' has been submitted for engineer review.';

                        // A shortage is shown, but it does not block the request.
                        $freshInventory = index_by_id(read_json('inventory.json'));
                        $shortages = [];

                        foreach ($spareParts as $part) {
                            $stock = (int)($freshInventory[(int)$part['item_id']]['quantity'] ?? 0);
                            if ((int)$part['quantity'] > $stock) {
                                $shortages[] = $part['name'] . ' needs ' . (int)$part['quantity']
                                    . ', only ' . $stock . ' in stock';
                            }
                        }

                        if ($shortages) {
                            $message .= ' Stock warning: ' . implode('; ', $shortages) . '.';
                        }

                        set_flash($message, $shortages ? 'warning' : 'success');
                        redirect('job-orders/view.php?id=' . $id);
                    }

                    $errors['general'] = 'The report and parts request were saved, but the job order could not be moved to review. Please submit again to finish.';
                }
            }
        }
    }

    // Keep what was typed when validation fails.
    $partRows = [];
    if (is_array($partItems)) {
        foreach ($partItems as $index => $rawItem) {
            $rawQty = is_array($partQtys) ? ($partQtys[$index] ?? '') : '';

            $partRows[] = [
                'item_id'  => is_string($rawItem) ? trim($rawItem) : '',
                'quantity' => is_string($rawQty) ? trim($rawQty) : '',
            ];
        }
    }
}

// Build five rows for the form: posted rows first, then the saved report.
if (!$partRows) {
    foreach (($existing['spare_parts'] ?? []) as $part) {
        $partRows[] = [
            'item_id'  => (string)($part['item_id'] ?? ''),
            'quantity' => (string)($part['quantity'] ?? ''),
        ];
    }
}
while (count($partRows) < 5) {
    $partRows[] = ['item_id' => '', 'quantity' => ''];
}
$partRows = array_slice($partRows, 0, 5);

$pageTitle = 'Technical Report — JO #' . $id;
require '../includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-end mb-3">
    <div>
        <h3 class="mb-1">Technical Report</h3>
        <p class="text-soft mb-0">Job order #<?= e($id) ?></p>
    </div>
    <div class="d-flex gap-2">
        <span class="pill <?= e(pill_class($status)) ?>"><?= e($status) ?></span>
        <a class="btn btn-outline-brand btn-sm"
            href="<?= e(url('job-orders/view.php?id=' . $id)) ?>">Back to Job Order</a>
    </div>
</div>

<?php if ($status === 'Assigned'): ?>
    <div class="card">
        <div class="card-body d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div>
                <h6 class="section-title mb-1">Not started yet</h6>
                <p class="text-soft mb-0">Start the work before writing the report.</p>
            </div>

            <form method="post" action="<?= e(url('job-orders/report.php')) ?>">
                <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="id" value="<?= e($id) ?>">
                <input type="hidden" name="action" value="start">
                <button class="btn btn-brand">Start Work</button>
            </form>
        </div>
    </div>
<?php elseif ($status !== 'In Progress'): ?>
    <div class="card">
        <div class="card-body">
            <p class="text-soft mb-0">
                This job order is <strong><?= e($status) ?></strong>, so the report can no longer be edited.
                Open the job order to read it.
            </p>
        </div>
    </div>
<?php else: ?>
    <div class="card">
        <div class="card-body">
            <?php if (!empty($errors['general'])): ?>
                <div class="alert alert-danger py-2"><?= e($errors['general']) ?></div>
            <?php endif; ?>

            <?php if (!empty($existing['review_notes'])): ?>
                <div class="alert alert-warning py-2">
                    <strong>Engineer note:</strong>
                    <?= nl2br(e($existing['review_notes'])) ?>
                </div>
            <?php endif; ?>

            <form method="post" novalidate>
                <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="id" value="<?= e($id) ?>">
                <input type="hidden" name="action" value="save">

                <div class="row g-3">
                    <div class="col-12">
                        <label class="form-label">Examination Results</label>
                        <textarea name="examination_results" rows="3" class="form-control"
                            placeholder="What did you inspect and measure?"><?= e($form['examination_results']) ?></textarea>
                        <?php if (isset($errors['examination_results'])): ?>
                            <div class="text-danger small mt-1"><?= e($errors['examination_results']) ?></div>
                        <?php endif; ?>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label">Problems Found</label>
                        <textarea name="problems" rows="3" class="form-control"
                            placeholder="What is wrong with the vehicle?"><?= e($form['problems']) ?></textarea>
                        <?php if (isset($errors['problems'])): ?>
                            <div class="text-danger small mt-1"><?= e($errors['problems']) ?></div>
                        <?php endif; ?>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label">Repairs Needed</label>
                        <textarea name="repairs" rows="3" class="form-control"
                            placeholder="What has to be repaired or replaced?"><?= e($form['repairs']) ?></textarea>
                        <?php if (isset($errors['repairs'])): ?>
                            <div class="text-danger small mt-1"><?= e($errors['repairs']) ?></div>
                        <?php endif; ?>
                    </div>

                    <div class="col-12">
                        <label class="form-label">Spare Parts Used</label>

                        <?php if (isset($errors['parts'])): ?>
                            <div class="text-danger small mb-1"><?= e($errors['parts']) ?></div>
                        <?php endif; ?>

                        <div class="table-responsive">
                            <table class="table mb-0">
                                <thead>
                                    <tr>
                                        <th>Item</th>
                                        <th style="width: 120px;">Quantity</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($partRows as $index => $row): ?>
                                        <tr>
                                            <td>
                                                <select name="part_item[]" class="form-select form-select-sm">
                                                    <option value="">No item</option>
                                                    <?php foreach ($inventory as $item): ?>
                                                        <?php if (($item['status'] ?? 'active') === 'archived') {
                                                            continue;
                                                        } ?>
                                                        <option value="<?= e($item['id']) ?>"
                                                            <?= (string)$row['item_id'] === (string)$item['id'] ? 'selected' : '' ?>>
                                                            <?= e($item['name']) ?>
                                                            (stock: <?= e($item['quantity']) ?>)
                                                        </option>
                                                    <?php endforeach; ?>
                                                </select>
                                            </td>
                                            <td>
                                                <input type="number" name="part_qty[]" class="form-control form-control-sm"
                                                    min="1" value="<?= e($row['quantity']) ?>" placeholder="0">
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>

                        <p class="stat-hint mt-2 mb-0">
                            Leave a row empty when the part was not used.
                            Stock is reduced by the purchase order in the next phase, not here.
                        </p>
                    </div>

                    <div class="col-12">
                        <label class="form-label">Notes (optional)</label>
                        <textarea name="notes" rows="2" class="form-control"
                            placeholder="Anything else the engineer should know."><?= e($form['notes']) ?></textarea>
                        <?php if (isset($errors['notes'])): ?>
                            <div class="text-danger small mt-1"><?= e($errors['notes']) ?></div>
                        <?php endif; ?>
                    </div>
                </div>

                <button class="btn btn-brand mt-3">Submit for Engineer Review</button>
            </form>
        </div>
    </div>
<?php endif; ?>

<?php require '../includes/footer.php'; ?>