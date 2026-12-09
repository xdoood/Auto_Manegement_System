<?php
// inventory/edit.php — edit an existing inventory item.
require '../includes/config.php';
require_area('inventory_edit');

$user      = current_user();
$isManager = ($user['role'] === 'manager');

$items = get_inventory();

// The id comes from the URL, so it is validated before anything is loaded.
$id = $_GET['id'] ?? '';
$id = is_string($id) && ctype_digit($id) ? (int)$id : 0;

$item = find_by_id($items, $id);

if (!$item) {
    http_response_code(404);
    exit('Item not found.');
}

if (($item['status'] ?? 'active') === 'archived') {
    set_flash('Archived items are read-only. Restore the item before editing it.', 'warning');
    redirect('inventory/index.php');
}

$errors = [];
$form = [
    'name'        => $item['name'],
    'description' => $item['description'] ?? '',
    'quantity'    => $item['quantity'],
    'unit_price'  => $item['unit_price'],
    'min_stock'   => $item['min_stock'],
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    [$clean, $errors] = validate_item([
        'name'        => post_string('name'),
        'description' => post_string('description'),
        'quantity'    => post_string('quantity'),
        'unit_price'  => post_string('unit_price'),
        'min_stock'   => post_string('min_stock'),
    ]);

    $form = [
        'name'        => post_string('name'),
        'description' => post_string('description'),
        'quantity'    => post_string('quantity'),
        'unit_price'  => post_string('unit_price'),
        'min_stock'   => post_string('min_stock'),
    ];

    if (!$errors) {
        $original = post_string('original_quantity');

        $pdo = db();
        $pdo->beginTransaction();
        try {
            $fresh = db_one('SELECT * FROM inventory WHERE id = ? FOR UPDATE', [$id]);

            if (!$fresh) {
                throw new RuntimeException('This item no longer exists.');
            }

            if (($fresh['status'] ?? 'active') === 'archived') {
                throw new RuntimeException('Archived items cannot be edited.');
            }

            $currentQuantity = (int)$fresh['quantity'];

            // Managers keep the stock count unchanged; they request a change.
            if ($isManager && (int)$clean['quantity'] !== $currentQuantity) {
                throw new RuntimeException('Managers cannot change stock directly. Submit an approval request instead.');
            }

            // Owners may change stock, but only from the quantity they saw.
            if (!$isManager) {
                if (!ctype_digit($original) || (int)$original !== $currentQuantity) {
                    throw new RuntimeException('Stock changed while the form was open. Reload the item and try again.');
                }

                $delta = (int)$clean['quantity'] - $currentQuantity;

                if ($delta !== 0) {
                    $key = 'adjust:inventory:' . $id . ':' . date('YmdHis');
                    db_run('INSERT INTO stock_movements (`key`, type, item_id, item_name, quantity, quantity_before, quantity_after, reference_type, reference_id, user_id, `date`, created_at, note) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)', [
                        $key, 'adjustment', $id, $fresh['name'], $delta, $currentQuantity,
                        $currentQuantity + $delta, 'inventory_item', $id, (int)$user['id'], date('Y-m-d'),
                        date('Y-m-d H:i:s'), 'Manual stock correction'
                    ]);
                    db_run('UPDATE inventory SET quantity = ? WHERE id = ?', [$currentQuantity + $delta, $id]);
                }
            }

            $sql = 'UPDATE inventory SET name = ?, description = ?, unit_price = ?, min_stock = ? WHERE id = ?';
            $params = [$clean['name'], $clean['description'], $clean['unit_price'], $clean['min_stock'], $id];
            db_run($sql,$params);

            $pdo->commit();
            $result = ['ok' => true, 'error' => ''];
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $result = ['ok' => false, 'error' => $e->getMessage()];
        }

        if ($result['ok']) {
            set_flash('Item "' . $clean['name'] . '" has been updated.');
            redirect('inventory/index.php');
        }

        $errors['general'] = $result['error'] ?? 'The item could not be saved. Please try again.';
    }
}

$pageTitle = 'Edit Inventory Item';
require '../includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-end mb-3">
    <div>
        <h3 class="mb-1">Edit Item #<?= e($item['id']) ?></h3>
        <p class="text-soft mb-0">Update stock details.</p>
    </div>
    <a class="btn btn-outline-brand btn-sm" href="<?= e(url('inventory/index.php')) ?>">Back to Inventory</a>
</div>

<div class="card">
    <div class="card-body">
        <?php if (!empty($errors['general'])): ?>
            <div class="alert alert-danger py-2"><?= e($errors['general']) ?></div>
        <?php endif; ?>

        <form method="post" novalidate>
            <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="original_quantity" value="<?= e($item['quantity']) ?>">

            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label">Item Name</label>
                    <input type="text" name="name" class="form-control" value="<?= e($form['name']) ?>">
                    <?php if (isset($errors['name'])): ?>
                        <div class="text-danger small mt-1"><?= e($errors['name']) ?></div>
                    <?php endif; ?>
                </div>

                <div class="col-md-6">
                    <label class="form-label">Description</label>
                    <input type="text" name="description" class="form-control"
                           value="<?= e($form['description']) ?>">
                    <?php if (isset($errors['description'])): ?>
                        <div class="text-danger small mt-1"><?= e($errors['description']) ?></div>
                    <?php endif; ?>
                </div>

                <div class="col-md-4">
                    <label class="form-label">Quantity</label>
                    <input type="number" name="quantity" class="form-control" min="0"
                           value="<?= e($form['quantity']) ?>"
                           <?= $isManager ? 'readonly' : '' ?>>
                    <?php if (isset($errors['quantity'])): ?>
                        <div class="text-danger small mt-1"><?= e($errors['quantity']) ?></div>
                    <?php endif; ?>
                    <?php if ($isManager): ?>
                        <div class="stat-hint mt-1">
                            Stock changes need owner approval.
                            <a href="<?= e(url('approvals/create.php')) ?>">Request a change</a>.
                        </div>
                    <?php endif; ?>
                </div>

                <div class="col-md-4">
                    <label class="form-label">Unit Price</label>
                    <input type="number" name="unit_price" class="form-control" min="0" step="0.01"
                           value="<?= e($form['unit_price']) ?>">
                    <?php if (isset($errors['unit_price'])): ?>
                        <div class="text-danger small mt-1"><?= e($errors['unit_price']) ?></div>
                    <?php endif; ?>
                </div>

                <div class="col-md-4">
                    <label class="form-label">Minimum Stock Level</label>
                    <input type="number" name="min_stock" class="form-control" min="0"
                           value="<?= e($form['min_stock']) ?>">
                    <?php if (isset($errors['min_stock'])): ?>
                        <div class="text-danger small mt-1"><?= e($errors['min_stock']) ?></div>
                    <?php endif; ?>
                </div>
            </div>

            <button class="btn btn-brand mt-3">Save Changes</button>
        </form>
    </div>
</div>

<?php require '../includes/footer.php'; ?>
