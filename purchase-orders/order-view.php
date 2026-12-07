<?php
// purchase-orders/order-view.php — one purchase order. Stock is issued here.
require '../includes/config.php';
require_area('purchase_orders');

$user = current_user();

$id = $_GET['id'] ?? '';
$id = is_string($id) && ctype_digit($id) ? (int)$id : 0;

$orders = read_json('purchase_orders.json');
$order  = find_by_id($orders, $id);

if (!$order) {
    http_response_code(404);
    exit('Purchase order not found.');
}

$requisition = null;
if (!empty($order['requisition_id'])) {
    $requisition = find_by_id(read_json('purchase_requisitions.json'), (int)$order['requisition_id']);
}

$inventory     = read_json('inventory.json');
$movements     = read_json('stock_movements.json');
$users         = read_json('users.json');
$jobOrders     = read_json('job_orders.json');

$inventoryById = index_by_id($inventory);
$usersById     = index_by_id($users);
$jobOrder      = find_by_id($jobOrders, (int)($order['job_order_id'] ?? 0));
$creator       = $usersById[(int)($order['created_by'] ?? 0)] ?? null;

$status = $order['status'] ?? 'Pending';
$legacy = !empty($order['legacy']) || empty($order['requisition_id']);

// Build the per-line view: what was approved, what was issued, what is left.
$lines = [];
foreach (($order['items'] ?? []) as $line) {
    $itemId     = (int)($line['item_id'] ?? 0);
    $requested  = (int)($line['quantity'] ?? 0);
    $prIssued   = $requisition ? issued_for_requisition($movements, (int)$requisition['id'], $itemId) : 0;
    $prLine     = $requisition ? requisition_item($requisition, $itemId) : null;
    $prApproved = $prLine ? (int)($prLine['quantity'] ?? 0) : 0;
    $prRemaining = max(0, $prApproved - $prIssued);
    $poIssued   = issued_for_purchase_order($movements, $id, $itemId);
    $poRemaining = max(0, $requested - $poIssued);

    $item = $inventoryById[$itemId] ?? null;
    $stock = $item ? (int)($item['quantity'] ?? 0) : 0;
    $archived = $item && ($item['status'] ?? 'active') === 'archived';

    $allowedByRequest = min($poRemaining, $prRemaining);
    $allowed = $archived ? 0 : min($allowedByRequest, $stock);
    $short = max(0, $allowedByRequest - $stock);

    $lines[] = [
        'name'        => $line['name'] ?? ($item['name'] ?? 'Part'),
        'item_id'     => $itemId,
        'requested'   => $requested,
        'pr_approved' => $prApproved,
        'pr_issued'   => $prIssued,
        'pr_remaining' => $prRemaining,
        'po_issued'   => $poIssued,
        'po_remaining' => $poRemaining,
        'stock'       => $stock,
        'allowed'     => $allowed,
        'short'       => $short,
        'missing'     => !$item,
        'archived'    => $archived,
    ];
}

$open          = in_array($status, ['Pending', 'Partially Issued'], true);
$canIssue      = $open && !$legacy && can('purchase_orders');
$canCancel     = false;

// The status stored on the order may be behind the ledger if an earlier
// status write failed. Only show Re-sync when the two disagree.
$ledgerStatus = $legacy ? $status : purchase_order_status_from_ledger($order, $movements, $id);
$canResync    = !$legacy
                && $open
                && in_array($user['role'], ['owner', 'engineer'], true)
                && $status !== 'Cancelled'
                && $ledgerStatus !== $status;

if ($open && !$legacy) {
    if ($user['role'] === 'owner') {
        $canCancel = true;
    } elseif ($user['role'] === 'manager' && $status === 'Pending') {
        $canCancel = true;
    }
}

$orderMovements = [];
foreach ($movements as $movement) {
    if ((int)($movement['purchase_order_id'] ?? 0) === $id) {
        $orderMovements[] = $movement;
    }
}
usort($orderMovements, function ($a, $b) {
    return (int)($b['id'] ?? 0) <=> (int)($a['id'] ?? 0);
});

$pageTitle = 'Purchase Order #' . $id;
require '../includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-end mb-3">
    <div>
        <h3 class="mb-1">Purchase Order #<?= e($order['id']) ?></h3>
        <p class="text-soft mb-0">
            <?php if ($requisition): ?>
                Requisition #<?= e($requisition['id']) ?> · Revision <?= e($requisition['revision'] ?? 1) ?> ·
            <?php endif; ?>
            <?= e($order['date'] ?? '-') ?>
        </p>
    </div>
    <div class="d-flex gap-2">
        <span class="pill <?= e(pill_class($status)) ?>"><?= e($status) ?></span>
        <?php if ($legacy): ?>
            <span class="pill pill-neutral">legacy</span>
        <?php endif; ?>
        <a class="btn btn-outline-brand btn-sm" href="<?= e(url('purchase-orders/index.php')) ?>">Back</a>
    </div>
</div>

<?php if ($legacy): ?>
    <div class="alert alert-secondary">
        This purchase order predates the requisition workflow. It is kept as history and is read-only.
        Its parts were already reflected in the opening stock balance.
    </div>
<?php endif; ?>

<div class="row g-3 mb-3">
    <div class="col-lg-7">
        <div class="card h-100">
            <div class="card-body">
                <h6 class="section-title">Order</h6>

                <table class="table mb-0">
                    <tbody>
                        <tr>
                            <td class="text-soft">Job Order</td>
                            <td class="text-end">
                                <?php if ($jobOrder): ?>
                                    <a href="<?= e(url('job-orders/view.php?id=' . (int)$jobOrder['id'])) ?>">
                                        JO #<?= e($jobOrder['id']) ?>
                                    </a>
                                <?php else: ?>
                                    JO #<?= e($order['job_order_id'] ?? '-') ?>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <tr>
                            <td class="text-soft">Requisition</td>
                            <td class="text-end">
                                <?php if ($requisition): ?>
                                    <a href="<?= e(url('purchase-orders/requisition-view.php?id=' . (int)$requisition['id'])) ?>">
                                        PR #<?= e($requisition['id']) ?>
                                    </a>
                                <?php else: ?>
                                    -
                                <?php endif; ?>
                            </td>
                        </tr>
                        <tr>
                            <td class="text-soft">Created By</td>
                            <td class="text-end"><?= e($creator['name'] ?? 'Unknown') ?></td>
                        </tr>
                        <tr>
                            <td class="text-soft">Created At</td>
                            <td class="text-end"><?= e($order['created_at'] ?? '-') ?></td>
                        </tr>
                        <?php if (($order['status'] ?? '') === 'Cancelled'): ?>
                            <tr>
                                <td class="text-soft">Cancelled</td>
                                <td class="text-end"><?= e($order['cancelled_at'] ?? '-') ?></td>
                            </tr>
                            <tr>
                                <td class="text-soft">Cancel Reason</td>
                                <td class="text-end"><?= nl2br(e($order['cancel_reason'] ?? '')) ?></td>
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
                <h6 class="section-title">Progress</h6>

                <?php
                $totalAsked = 0;
                $totalIssued = 0;
                foreach ($lines as $line) {
                    $totalAsked  += $line['requested'];
                    $totalIssued += $line['po_issued'];
                }
                ?>
                <p class="mb-1">
                    <span class="stat-value" style="font-size: 1.4rem;"><?= e($totalIssued) ?></span>
                    <span class="text-soft">of <?= e($totalAsked) ?> parts issued</span>
                </p>

                <?php if ($status === 'Issued'): ?>
                    <p class="text-soft mb-0">This order is fully issued.</p>
                <?php elseif ($status === 'Cancelled'): ?>
                    <p class="text-soft mb-0">This order was cancelled. Issued parts stay issued.</p>
                <?php elseif ($status === 'Partially Issued'): ?>
                    <p class="text-soft mb-0">
                        Some parts are still outstanding. Issue the rest when stock is available.
                    </p>
                <?php else: ?>
                    <p class="text-soft mb-0">No parts have been issued yet.</p>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php if ($canResync): ?>
    <div class="alert alert-warning">
        <strong>Order status is out of step with the stock ledger.</strong>
        The stored status is "<?= e($status) ?>" but the issued quantities say "<?= e($ledgerStatus) ?>".
        This happens when a status save failed after the parts were issued.
        Run the re-sync to update the status. It cannot change stock.
    </div>

    <div class="card mb-3">
        <div class="card-body">
            <h6 class="section-title">Re-sync Order Status</h6>
            <form method="post" action="<?= e(url('purchase-orders/order-resync.php')) ?>"
                  data-confirm="Recalculate this order status from the stock ledger?">
                <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="id" value="<?= e($order['id']) ?>">
                <button class="btn btn-brand btn-sm">Re-sync Order Status</button>
            </form>
        </div>
    </div>
<?php endif; ?>

<?php if ($canIssue): ?>
    <div class="card mb-3">
        <div class="card-body">
            <h6 class="section-title">Issue Stock</h6>
            <p class="text-soft small">
                Enter the quantity actually handed out. You cannot issue more than the
                approved request, more than this order still needs, or more than the current stock.
            </p>

            <form method="post" action="<?= e(url('purchase-orders/order-issue.php')) ?>" novalidate>
                <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="id" value="<?= e($order['id']) ?>">

                <div class="table-responsive">
                    <table class="table mb-0">
                        <thead>
                            <tr>
                                <th>Part</th>
                                <th class="text-end">Ordered</th>
                                <th class="text-end">Issued</th>
                                <th class="text-end">Remaining</th>
                                <th class="text-end">In Stock</th>
                                <th style="width: 140px;">Issue Now</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($lines as $line): ?>
                                <tr>
                                    <td>
                                        <?= e($line['name']) ?>
                                        <?php if ($line['missing']): ?>
                                            <span class="pill pill-bad">missing</span>
                                        <?php elseif ($line['archived']): ?>
                                            <span class="pill pill-bad">archived</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-end"><?= e($line['requested']) ?></td>
                                    <td class="text-end"><?= e($line['po_issued']) ?></td>
                                    <td class="text-end">
                                        <?= e($line['po_remaining']) ?>
                                        <?php if ($line['short'] > 0): ?>
                                            <div class="stat-hint text-danger"><?= e($line['short']) ?> short</div>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-end"><?= e($line['stock']) ?></td>
                                    <td>
                                        <input type="hidden"
                                               name="issued_before[<?= e($line['item_id']) ?>]"
                                               value="<?= e($line['po_issued']) ?>">
                                        <input type="number"
                                               name="issue_qty[<?= e($line['item_id']) ?>]"
                                               class="form-control form-control-sm"
                                               min="0" max="<?= e($line['allowed']) ?>" value="0"
                                               <?= $line['allowed'] <= 0 ? 'disabled' : '' ?>>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <button class="btn btn-brand mt-3">Issue Parts</button>
            </form>
        </div>
    </div>
<?php endif; ?>

<?php if ($canCancel): ?>
    <div class="card mb-3">
        <div class="card-body">
            <h6 class="section-title">Cancel Order</h6>
            <p class="text-soft small">
                Cancelling does not put issued parts back into stock. The requisition
                reopens so a replacement order can be created for the outstanding quantity.
            </p>

            <form method="post" action="<?= e(url('purchase-orders/order-cancel.php')) ?>"
                  data-confirm="Cancel this purchase order?">
                <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="id" value="<?= e($order['id']) ?>">

                <label class="form-label">Reason</label>
                <textarea name="cancel_reason" rows="2" class="form-control"
                          placeholder="Why is this order being cancelled?"></textarea>

                <button class="btn btn-outline-danger btn-sm mt-2">Cancel Order</button>
            </form>
        </div>
    </div>
<?php endif; ?>

<div class="card">
    <div class="card-body">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
            <h6 class="section-title mb-0">Stock Movements for This Order</h6>
            <?php if (can('stock_ledger')): ?>
                <a class="btn btn-outline-brand btn-sm" href="<?= e(url('purchase-orders/movements.php')) ?>">
                    Full Ledger
                </a>
            <?php endif; ?>
        </div>

        <?php if (!$orderMovements): ?>
            <p class="text-soft mb-0">No stock has been issued through this order yet.</p>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table mb-0">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Date</th>
                            <th>Part</th>
                            <th class="text-end">Change</th>
                            <th class="text-end">Before</th>
                            <th class="text-end">After</th>
                            <th class="text-end">Issued By</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($orderMovements as $movement): ?>
                            <tr>
                                <td class="text-soft"><?= e($movement['id']) ?></td>
                                <td class="text-soft"><?= e($movement['date'] ?? '-') ?></td>
                                <td><?= e($movement['item_name'] ?? 'Part') ?></td>
                                <td class="text-end"><?= e($movement['quantity']) ?></td>
                                <td class="text-end text-soft"><?= e($movement['quantity_before']) ?></td>
                                <td class="text-end"><?= e($movement['quantity_after']) ?></td>
                                <td class="text-end text-soft">
                                    <?= e($usersById[(int)($movement['user_id'] ?? 0)]['name'] ?? '-') ?>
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
