<?php
// inventory/index.php — Inventory list with search and status filter.
// Archived items are hidden by default but keep their id and history.
require '../includes/config.php';
require_area('inventory');

$user = current_user();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = post_string('action');

    if ($action === 'archive' || $action === 'restore') {
        require_area('inventory_edit');
        if ($action === 'restore') {
            require_role('owner');
        }
        csrf_check();

        $id = post_string('id');
        $id = ctype_digit($id) ? (int)$id : 0;

        if ($action === 'archive') {
            $result = db_archive_inventory_item($id, $user);
            $success = 'Item was archived. Its history is kept.';
            $failure = 'The item could not be archived.';
        } else {
            $result = db_restore_inventory_item($id);
            $success = 'Item restored. Add stock with an owner adjustment if needed.';
            $failure = 'The item could not be restored.';
        }

        if ($result['ok']) {
            set_flash($success);
        } else {
            set_flash($result['error'] ?? $failure, 'warning');
        }

        redirect('inventory/index.php');
    }
}

$items = get_inventory();

$search = $_GET['q'] ?? '';
$search = is_string($search) ? trim($search) : '';

$statusFilter = $_GET['status'] ?? '';
$statusFilter = is_string($statusFilter) ? $statusFilter : '';

$activeItems   = active_items($items);
$archivedCount = count($items) - count($activeItems);

// ---- Filter ------------------------------------------------------------
$filtered = [];
foreach ($items as $item) {
    $isArchived = ($item['status'] ?? 'active') === 'archived';

    if ($statusFilter === 'archived') {
        if (!$isArchived) {
            continue;
        }
    } else {
        if ($isArchived) {
            continue;
        }
        if ($statusFilter !== '' && stock_status($item) !== $statusFilter) {
            continue;
        }
    }

    if ($search !== '' && stripos($item['name'] . ' ' . ($item['description'] ?? ''), $search) === false) {
        continue;
    }

    $filtered[] = $item;
}

// ---- Summary (active items only) --------------------------------------
$available  = 0;
$low        = 0;
$out        = 0;
$stockValue = 0.0;

foreach ($activeItems as $item) {
    $status = stock_status($item);

    if ($status === 'ok') {
        $available++;
    } elseif ($status === 'low') {
        $low++;
    } else {
        $out++;
    }

    $stockValue += (float)$item['quantity'] * (float)$item['unit_price'];
}

$pageTitle = 'Inventory';
require '../includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-end mb-3">
    <div>
        <h3 class="mb-1">Inventory</h3>
        <p class="text-soft mb-0">Spare parts and workshop stock.</p>
    </div>

    <div class="d-flex flex-wrap gap-2">
        <?php if (can('stock_ledger')): ?>
            <a class="btn btn-outline-brand btn-sm" href="<?= e(url('purchase-orders/movements.php')) ?>">
                Stock Ledger
            </a>
        <?php endif; ?>
        <?php if (can('inventory_edit')): ?>
            <a class="btn btn-brand btn-sm" href="<?= e(url('inventory/create.php')) ?>">Add Item</a>
        <?php endif; ?>
    </div>
</div>

<div class="row g-3 mb-3">
    <div class="col-6 col-lg-3">
        <div class="card card-hover h-100">
            <div class="card-body stat">
                <span class="stat-label">Active Items</span>
                <span class="stat-value"><?= e(count($activeItems)) ?></span>
                <span class="stat-hint"><?= e($archivedCount) ?> archived</span>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="card card-hover h-100">
            <div class="card-body stat">
                <span class="stat-label">Available</span>
                <span class="stat-value"><?= e($available) ?></span>
                <span class="stat-hint">above minimum</span>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="card card-hover h-100">
            <div class="card-body stat">
                <span class="stat-label">Need Attention</span>
                <span class="stat-value"><?= e($low + $out) ?></span>
                <span class="stat-hint"><?= e($low) ?> low · <?= e($out) ?> out</span>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="card card-hover h-100">
            <div class="card-body stat">
                <span class="stat-label">Stock Value</span>
                <span class="stat-value" style="font-size: 1.25rem;"><?= e(money($stockValue)) ?></span>
                <span class="stat-hint">quantity × unit price</span>
            </div>
        </div>
    </div>
</div>

<div class="card">
    <div class="card-body">
        <form method="get" class="row g-2 align-items-end mb-3">
            <div class="col-md-6">
                <label class="form-label">Search</label>
                <input type="search" name="q" class="form-control form-control-sm"
                       value="<?= e($search) ?>" placeholder="Item name or description">
            </div>
            <div class="col-md-3">
                <label class="form-label">Status</label>
                <select name="status" class="form-select form-select-sm">
                    <option value="">Active items</option>
                    <option value="ok"        <?= $statusFilter === 'ok'        ? 'selected' : '' ?>>Available</option>
                    <option value="low"       <?= $statusFilter === 'low'       ? 'selected' : '' ?>>Low Stock</option>
                    <option value="out"       <?= $statusFilter === 'out'       ? 'selected' : '' ?>>Out of Stock</option>
                    <option value="archived"  <?= $statusFilter === 'archived'  ? 'selected' : '' ?>>Archived</option>
                </select>
            </div>
            <div class="col-md-3 d-flex gap-2">
                <button class="btn btn-brand btn-sm">Filter</button>
                <a class="btn btn-outline-brand btn-sm" href="<?= e(url('inventory/index.php')) ?>">Reset</a>
            </div>
        </form>

        <div class="table-responsive">
            <table class="table mb-0">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Item</th>
                        <th class="text-end">Qty</th>
                        <th class="text-end">Min</th>
                        <th class="text-end">Unit Price</th>
                        <th class="text-end">Status</th>
                        <?php if (can('inventory_edit')): ?>
                            <th class="text-end">Actions</th>
                        <?php endif; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!$filtered): ?>
                        <tr>
                            <td colspan="<?= can('inventory_edit') ? 7 : 6 ?>" class="text-center text-soft py-4">
                                No items match your filter.
                            </td>
                        </tr>
                    <?php endif; ?>

                    <?php foreach ($filtered as $item): ?>
                        <?php
                        $status     = stock_status($item);
                        $isArchived = ($item['status'] ?? 'active') === 'archived';
                        ?>
                        <tr>
                            <td class="text-soft"><?= e($item['id']) ?></td>
                            <td>
                                <div><?= e($item['name']) ?></div>
                                <?php if (!empty($item['description'])): ?>
                                    <div class="stat-hint"><?= e($item['description']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td class="text-end"><?= e($item['quantity']) ?></td>
                            <td class="text-end text-soft"><?= e($item['min_stock']) ?></td>
                            <td class="text-end"><?= e(money($item['unit_price'])) ?></td>
                            <td class="text-end">
                                <span class="pill <?= e(pill_class($status)) ?>">
                                    <?= e(stock_label($status)) ?>
                                </span>
                            </td>
                            <?php if (can('inventory_edit')): ?>
                                <td class="text-end text-nowrap">
                                    <?php if ($isArchived): ?>
                                        <?php if ($user['role'] === 'owner'): ?>
                                            <form method="post" action="<?= e(url('inventory/index.php')) ?>"
                                                  class="d-inline" data-confirm="Restore this item to the active catalogue?">
                                                <input type="hidden" name="action" value="restore">
                                                <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                                                <input type="hidden" name="id" value="<?= e($item['id']) ?>">
                                                <button class="btn btn-outline-brand btn-sm">Restore</button>
                                            </form>
                                        <?php else: ?>
                                            <span class="text-soft small">read-only</span>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <a class="btn btn-outline-brand btn-sm"
                                           href="<?= e(url('inventory/edit.php?id=' . (int)$item['id'])) ?>">Edit</a>

                                        <form method="post" action="<?= e(url('inventory/index.php')) ?>"
                                              class="d-inline" data-confirm="Archive this item? Remaining stock is written off and the item is hidden from the active catalogue.">
                                            <input type="hidden" name="action" value="archive">
                                            <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                                            <input type="hidden" name="id" value="<?= e($item['id']) ?>">
                                            <button class="btn btn-outline-danger btn-sm">Archive</button>
                                        </form>
                                    <?php endif; ?>
                                </td>
                            <?php endif; ?>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <p class="stat-hint mt-3 mb-0">
            Showing <?= e(count($filtered)) ?> of <?= e(count($items)) ?> items.
            Archived items keep their id and movement history and cannot be issued.
        </p>
    </div>
</div>

<?php require '../includes/footer.php'; ?>
