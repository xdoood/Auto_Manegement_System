<?php
// purchase-orders/movements.php — the stock ledger and its reconciliation.
// Every quantity change is recorded here. Owner can repair pending movements.
require '../includes/config.php';
require_area('stock_ledger');

$repairMessage = '';
$repairErrors  = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && post_string('action') === 'repair') {
    require_area('stock_repair');
    csrf_check();

    $result = with_stock_lock(function () {
        return reconcile_locked();
    });

    if ($result['ok']) {
        $repairMessage = 'Stock is reconciled. '
                       . (int)$result['applied'] . ' pending movement(s) were applied.';
    } else {
        $repairErrors = $result['errors'];
    }
}

$movements = read_json('stock_movements.json');
$inventory = read_json('inventory.json');
$users     = read_json('users.json');

$usersById = index_by_id($users);
$totals    = ledger_totals($movements);
$pending   = pending_movement_count($movements);

// ---- Filter ------------------------------------------------------------
$itemFilter = $_GET['item'] ?? '';
$itemFilter = is_string($itemFilter) && ctype_digit($itemFilter) ? (int)$itemFilter : 0;

$typeFilter = $_GET['type'] ?? '';
$typeFilter = is_string($typeFilter) ? $typeFilter : '';

$filtered = [];
foreach ($movements as $movement) {
    if ($itemFilter > 0 && (int)($movement['item_id'] ?? 0) !== $itemFilter) {
        continue;
    }
    if ($typeFilter !== '' && ($movement['type'] ?? '') !== $typeFilter) {
        continue;
    }
    $filtered[] = $movement;
}
usort($filtered, function ($a, $b) {
    return (int)($b['id'] ?? 0) <=> (int)($a['id'] ?? 0);
});

// ---- Per-item reconciliation ------------------------------------------
$mismatches = [];
foreach ($inventory as $item) {
    $id      = (int)$item['id'];
    $stock   = (int)$item['quantity'];
    $ledger  = (int)($totals[$id] ?? 0);

    if ($stock !== $ledger) {
        $mismatches[] = ['item' => $item, 'stock' => $stock, 'ledger' => $ledger];
    }
}

$pageTitle = 'Stock Ledger';
require '../includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-end mb-3">
    <div>
        <h3 class="mb-1">Stock Ledger</h3>
        <p class="text-soft mb-0">Every change to inventory quantity, newest first.</p>
    </div>
    <div class="d-flex gap-2">
        <?php if (can('stock_repair')): ?>
            <form method="post" data-confirm="Apply pending stock movements now?">
                <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="action" value="repair">
                <button class="btn btn-outline-brand btn-sm">Repair Stock</button>
            </form>
        <?php endif; ?>
        <a class="btn btn-outline-brand btn-sm" href="<?= e(url('purchase-orders/index.php')) ?>">Back</a>
    </div>
</div>

<?php if ($repairMessage !== ''): ?>
    <div class="alert alert-success"><?= e($repairMessage) ?></div>
<?php endif; ?>

<?php if ($repairErrors): ?>
    <div class="alert alert-danger">
        <strong>Stock repair stopped. Nothing was changed:</strong>
        <ul class="mb-0">
            <?php foreach ($repairErrors as $error): ?>
                <li><?= e($error) ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<?php if ($pending > 0): ?>
    <div class="alert alert-warning">
        <?= e($pending) ?> movement(s) are waiting to be applied.
        The next stock operation applies them automatically.
    </div>
<?php endif; ?>

<?php if ($mismatches): ?>
    <div class="alert alert-danger">
        <strong>Ledger does not match the inventory for <?= e(count($mismatches)) ?> item(s):</strong>
        <ul class="mb-0">
            <?php foreach ($mismatches as $row): ?>
                <li>
                    <?= e($row['item']['name']) ?>:
                    stock <?= e($row['stock']) ?>, ledger <?= e($row['ledger']) ?>
                </li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<div class="row g-3 mb-3">
    <div class="col-6 col-lg-3">
        <div class="card card-hover h-100">
            <div class="card-body stat">
                <span class="stat-label">Movements</span>
                <span class="stat-value"><?= e(count($movements)) ?></span>
                <span class="stat-hint">all time</span>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="card card-hover h-100">
            <div class="card-body stat">
                <span class="stat-label">Pending</span>
                <span class="stat-value"><?= e($pending) ?></span>
                <span class="stat-hint">not yet applied</span>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="card card-hover h-100">
            <div class="card-body stat">
                <span class="stat-label">Items</span>
                <span class="stat-value"><?= e(count($inventory)) ?></span>
                <span class="stat-hint">in the catalogue</span>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="card card-hover h-100">
            <div class="card-body stat">
                <span class="stat-label">Ledger Check</span>
                <span class="stat-value"><?= $mismatches ? 'FAILED' : 'OK' ?></span>
                <span class="stat-hint">stock = sum of movements</span>
            </div>
        </div>
    </div>
</div>

<div class="card mb-3">
    <div class="card-body">
        <form method="get" class="row g-2 align-items-end">
            <div class="col-md-5">
                <label class="form-label">Item</label>
                <select name="item" class="form-select form-select-sm">
                    <option value="">All items</option>
                    <?php foreach ($inventory as $item): ?>
                        <option value="<?= e($item['id']) ?>" <?= $itemFilter === (int)$item['id'] ? 'selected' : '' ?>>
                            <?= e($item['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-4">
                <label class="form-label">Type</label>
                <select name="type" class="form-select form-select-sm">
                    <option value="">All types</option>
                    <?php foreach (['opening', 'issue', 'adjustment', 'write_off'] as $type): ?>
                        <option value="<?= e($type) ?>" <?= $typeFilter === $type ? 'selected' : '' ?>>
                            <?= e(ucwords(str_replace('_', ' ', $type))) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3 d-flex gap-2">
                <button class="btn btn-brand btn-sm">Filter</button>
                <a class="btn btn-outline-brand btn-sm" href="<?= e(url('purchase-orders/movements.php')) ?>">Reset</a>
            </div>
        </form>
    </div>
</div>

<div class="card mb-3">
    <div class="card-body">
        <h6 class="section-title">Movement History</h6>

        <?php if (!$filtered): ?>
            <p class="text-soft mb-0">No movements match your filter.</p>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table mb-0">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Date</th>
                            <th>Type</th>
                            <th>Item</th>
                            <th class="text-end">Change</th>
                            <th class="text-end">Before</th>
                            <th class="text-end">After</th>
                            <th>Reference</th>
                            <th>By</th>
                            <th class="text-end">Applied</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($filtered as $movement): ?>
                            <tr>
                                <td class="text-soft"><?= e($movement['id']) ?></td>
                                <td class="text-soft"><?= e($movement['date'] ?? '-') ?></td>
                                <td><?= e(ucwords(str_replace('_', ' ', $movement['type'] ?? ''))) ?></td>
                                <td><?= e($movement['item_name'] ?? 'Item') ?></td>
                                <td class="text-end"><?= e($movement['quantity']) ?></td>
                                <td class="text-end text-soft"><?= e($movement['quantity_before'] ?? '-') ?></td>
                                <td class="text-end"><?= e($movement['quantity_after'] ?? '-') ?></td>
                                <td class="text-soft">
                                    <?php
                                    $refType = $movement['reference_type'] ?? '';
                                    $refId   = $movement['reference_id'] ?? '';
                                    ?>
                                    <?= e($refType) ?><?= $refId !== '' ? ' #' . e($refId) : '' ?>
                                </td>
                                <td class="text-soft">
                                    <?= e($usersById[(int)($movement['user_id'] ?? 0)]['name'] ?? 'system') ?>
                                </td>
                                <td class="text-end">
                                    <?php if (!empty($movement['applied'])): ?>
                                        <span class="pill pill-ok">yes</span>
                                    <?php else: ?>
                                        <span class="pill pill-warn">pending</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>

        <p class="stat-hint mt-3 mb-0">
            Showing <?= e(count($filtered)) ?> of <?= e(count($movements)) ?> movements.
        </p>
    </div>
</div>

<div class="card">
    <div class="card-body">
        <h6 class="section-title">Stock Check</h6>

        <div class="table-responsive">
            <table class="table mb-0">
                <thead>
                    <tr>
                        <th>Item</th>
                        <th class="text-end">Status</th>
                        <th class="text-end">Stock</th>
                        <th class="text-end">Ledger Total</th>
                        <th class="text-end">Result</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($inventory as $item): ?>
                        <?php
                        $id     = (int)$item['id'];
                        $stock  = (int)$item['quantity'];
                        $ledger = (int)($totals[$id] ?? 0);
                        ?>
                        <tr>
                            <td><?= e($item['name']) ?></td>
                            <td class="text-end">
                                <span class="pill <?= e(pill_class($item['status'] ?? 'active')) ?>">
                                    <?= e(ucfirst($item['status'] ?? 'active')) ?>
                                </span>
                            </td>
                            <td class="text-end"><?= e($stock) ?></td>
                            <td class="text-end"><?= e($ledger) ?></td>
                            <td class="text-end">
                                <?php if ($stock === $ledger): ?>
                                    <span class="pill pill-ok">match</span>
                                <?php else: ?>
                                    <span class="pill pill-bad">mismatch</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php require '../includes/footer.php'; ?>
