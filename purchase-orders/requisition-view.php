<?php
// purchase-orders/requisition-view.php — one parts requisition (PR).
// Shows the request, how much was already issued, and the current stock.
require '../includes/config.php';
require_area('purchase_orders');

$id = $_GET['id'] ?? '';
$id = is_string($id) && ctype_digit($id) ? (int)$id : 0;

$requisitions = read_json('purchase_requisitions.json');
$requisition  = find_by_id($requisitions, $id);

if (!$requisition) {
    http_response_code(404);
    exit('Requisition not found.');
}

$reports       = read_json('reports.json');
$jobOrders     = read_json('job_orders.json');
$inventory     = read_json('inventory.json');
$movements     = read_json('stock_movements.json');
$purchaseOrders = read_json('purchase_orders.json');
$users         = read_json('users.json');

$report     = find_by_id($reports, (int)($requisition['report_id'] ?? 0));
$jobOrder   = find_by_id($jobOrders, (int)($requisition['job_order_id'] ?? 0));
$requester  = find_by_id($users, (int)($requisition['requested_by'] ?? 0));
$decider    = find_by_id($users, (int)($requisition['decided_by'] ?? 0));

$inventoryById = index_by_id($inventory);
$linkedOrders  = purchase_orders_for_requisition($purchaseOrders, $id);
$activeOrder   = active_purchase_order_for($purchaseOrders, $id);

$status       = $requisition['status'] ?? 'Pending';
$jobApproved  = ($jobOrder['status'] ?? '') === 'Approved';
$canDecide    = can('requisition_approve') && $status === 'Pending';

$pageTitle = 'Requisition #' . $id;
require '../includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-end mb-3">
    <div>
        <h3 class="mb-1">Requisition #<?= e($requisition['id']) ?></h3>
        <p class="text-soft mb-0">
            Job order #<?= e($requisition['job_order_id']) ?> ·
            Report #<?= e($requisition['report_id']) ?> ·
            Revision <?= e($requisition['revision'] ?? 1) ?>
        </p>
    </div>
    <div class="d-flex gap-2">
        <span class="pill <?= e(pill_class($status)) ?>"><?= e($status) ?></span>
        <a class="btn btn-outline-brand btn-sm" href="<?= e(url('purchase-orders/index.php')) ?>">Back</a>
    </div>
</div>

<div class="row g-3 mb-3">
    <div class="col-lg-7">
        <div class="card h-100">
            <div class="card-body">
                <h6 class="section-title">Request</h6>

                <table class="table mb-0">
                    <tbody>
                        <tr>
                            <td class="text-soft">Job Order</td>
                            <td class="text-end">
                                <a href="<?= e(url('job-orders/view.php?id=' . (int)$requisition['job_order_id'])) ?>">
                                    JO #<?= e($requisition['job_order_id']) ?>
                                </a>
                            </td>
                        </tr>
                        <tr>
                            <td class="text-soft">Job Status</td>
                            <td class="text-end">
                                <span class="pill <?= e(pill_class($jobOrder['status'] ?? '')) ?>">
                                    <?= e($jobOrder['status'] ?? 'Unknown') ?>
                                </span>
                            </td>
                        </tr>
                        <tr>
                            <td class="text-soft">Requested By</td>
                            <td class="text-end"><?= e($requester['name'] ?? 'Unknown') ?></td>
                        </tr>
                        <tr>
                            <td class="text-soft">Created</td>
                            <td class="text-end"><?= e($requisition['created_at'] ?? '-') ?></td>
                        </tr>
                        <tr>
                            <td class="text-soft">Last Decision</td>
                            <td class="text-end">
                                <?= e($decider['name'] ?? '-') ?>
                                <?php if (!empty($requisition['decided_at'])): ?>
                                    <span class="text-soft"><?= e($requisition['decided_at']) ?></span>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php if (!empty($requisition['decision_note'])): ?>
                            <tr>
                                <td class="text-soft">Decision Note</td>
                                <td class="text-end"><?= nl2br(e($requisition['decision_note'])) ?></td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="col-lg-5">
        <div class="card h-100">
            <div class="card-body">
                <h6 class="section-title">What happens next</h6>

                <?php if ($status === 'Pending'): ?>
                    <p class="text-soft mb-0">
                        <?php if ($jobApproved): ?>
                            The engineer can approve or reject this request.
                            Approval does not take stock; a purchase order does that.
                        <?php else: ?>
                            The job order must be approved before this request can be approved.
                        <?php endif; ?>
                    </p>
                <?php elseif ($status === 'Approved'): ?>
                    <p class="text-soft mb-0">
                        An engineer, manager or the owner can create a purchase order from
                        this request. Stock moves only when the order issues the parts.
                    </p>
                <?php elseif ($status === 'Converted'): ?>
                    <p class="text-soft mb-0">
                        A purchase order was created for this request. Open the order to
                        issue the parts and to see what is still outstanding.
                    </p>
                <?php elseif ($status === 'Rejected'): ?>
                    <p class="text-soft mb-0">
                        This request was rejected. The engineer can return the job order so
                        the technician can correct the report and resubmit.
                    </p>
                <?php else: ?>
                    <p class="text-soft mb-0">This request is cancelled and cannot be used.</p>
                <?php endif; ?>

                <?php if ($status === 'Approved' && !$activeOrder && can('purchase_orders')): ?>
                    <form method="post" action="<?= e(url('purchase-orders/order-create.php')) ?>" class="mt-3"
                          data-confirm="Create a purchase order from this requisition?">
                        <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                        <input type="hidden" name="id" value="<?= e($requisition['id']) ?>">
                        <button class="btn btn-brand btn-sm">Create Purchase Order</button>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<div class="card mb-3">
    <div class="card-body">
        <h6 class="section-title">Requested Parts</h6>

        <?php if (empty($requisition['items'])): ?>
            <p class="text-soft mb-0">This requisition has no lines.</p>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table mb-0">
                    <thead>
                        <tr>
                            <th>Part</th>
                            <th class="text-end">Requested</th>
                            <th class="text-end">Issued</th>
                            <th class="text-end">Remaining</th>
                            <th class="text-end">In Stock</th>
                            <th class="text-end">Stock State</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($requisition['items'] as $line): ?>
                            <?php
                            $itemId    = (int)($line['item_id'] ?? 0);
                            $requested = (int)($line['quantity'] ?? 0);
                            $issued    = issued_for_requisition($movements, $id, $itemId);
                            $remaining = max(0, $requested - $issued);
                            $item      = $inventoryById[$itemId] ?? null;
                            $stock     = $item ? (int)($item['quantity'] ?? 0) : 0;
                            $archived  = $item && ($item['status'] ?? 'active') === 'archived';
                            ?>
                            <tr>
                                <td>
                                    <?= e($line['name'] ?? 'Part') ?>
                                    <?php if ($archived): ?>
                                        <span class="pill pill-bad">archived</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end"><?= e($requested) ?></td>
                                <td class="text-end"><?= e($issued) ?></td>
                                <td class="text-end"><?= e($remaining) ?></td>
                                <td class="text-end"><?= e($stock) ?></td>
                                <td class="text-end">
                                    <?php if (!$item): ?>
                                        <span class="pill pill-bad">missing item</span>
                                    <?php elseif ($stock < $remaining): ?>
                                        <span class="pill pill-warn">
                                            <?= e(max(0, $remaining - $stock)) ?> short
                                        </span>
                                    <?php else: ?>
                                        <span class="pill pill-ok">enough</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php if ($canDecide): ?>
    <div class="card mb-3">
        <div class="card-body">
            <h6 class="section-title">Engineer Decision</h6>

            <?php if (!$jobApproved): ?>
                <div class="alert alert-warning py-2">
                    The job order is still "<?= e($jobOrder['status'] ?? 'Unknown') ?>".
                    Approve the technical report first.
                </div>
            <?php endif; ?>

            <form method="post" action="<?= e(url('purchase-orders/requisition-decide.php')) ?>" novalidate>
                <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="id" value="<?= e($requisition['id']) ?>">

                <label class="form-label">Decision Note</label>
                <textarea name="decision_note" rows="3" class="form-control"
                          placeholder="Required when rejecting the request."></textarea>

                <div class="d-flex flex-wrap gap-2 mt-3">
                    <button class="btn btn-brand" name="action" value="approve" <?= $jobApproved ? '' : 'disabled' ?>>
                        Approve Requisition
                    </button>
                    <button class="btn btn-outline-danger" name="action" value="reject">
                        Reject
                    </button>
                    <button class="btn btn-outline-brand" name="action" value="cancel"
                            data-confirm="Cancel this requisition?">
                        Cancel
                    </button>
                </div>
            </form>
        </div>
    </div>
<?php endif; ?>

<?php if ($linkedOrders): ?>
    <div class="card mb-3">
        <div class="card-body">
            <h6 class="section-title">Purchase Orders From This Request</h6>

            <div class="table-responsive">
                <table class="table mb-0">
                    <thead>
                        <tr>
                            <th>PO</th>
                            <th>Date</th>
                            <th class="text-end">Status</th>
                            <th class="text-end">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($linkedOrders as $po): ?>
                            <tr>
                                <td>#<?= e($po['id']) ?></td>
                                <td class="text-soft"><?= e($po['date'] ?? '-') ?></td>
                                <td class="text-end">
                                    <span class="pill <?= e(pill_class($po['status'] ?? '')) ?>">
                                        <?= e($po['status'] ?? '') ?>
                                    </span>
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
        </div>
    </div>
<?php endif; ?>

<?php if (!empty($requisition['history'])): ?>
    <div class="card">
        <div class="card-body">
            <h6 class="section-title">Previous Revisions</h6>

            <div class="table-responsive">
                <table class="table mb-0">
                    <thead>
                        <tr>
                            <th>Revision</th>
                            <th>Status</th>
                            <th>Decided</th>
                            <th>Note</th>
                            <th class="text-end">Parts</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($requisition['history'] as $old): ?>
                            <?php $oldDecider = find_by_id($users, (int)($old['decided_by'] ?? 0)); ?>
                            <tr>
                                <td>#<?= e($old['revision'] ?? '?') ?></td>
                                <td>
                                    <span class="pill <?= e(pill_class($old['status'] ?? '')) ?>">
                                        <?= e($old['status'] ?? '') ?>
                                    </span>
                                </td>
                                <td class="text-soft">
                                    <?= e($oldDecider['name'] ?? '-') ?>
                                    <?php if (!empty($old['decided_at'])): ?>
                                        <div class="stat-hint"><?= e($old['decided_at']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td><?= e(shorten($old['decision_note'] ?? '', 60)) ?></td>
                                <td class="text-end"><?= e(count($old['items'] ?? [])) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
<?php endif; ?>

<?php require '../includes/footer.php'; ?>
