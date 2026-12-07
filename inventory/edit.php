<?php
// inventory/edit.php — edit an existing inventory item.
require '../includes/config.php';
require_area('inventory_edit');

$user      = current_user();
$isManager = ($user['role'] === 'manager');

$items = read_json('inventory.json');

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

        $result = with_stock_lock(function () use ($id, $clean, $user, $isManager, $original) {
            $fresh = find_by_id(read_json('inventory.json'), $id);

            if (!$fresh) {
                return ['ok' => false, 'error' => 'This item no longer exists.'];
            }

            if (($fresh['status'] ?? 'active') === 'archived') {
                return ['ok' => false, 'error' => 'Archived items cannot be edited.'];
            }

            $currentQuantity = (int)$fresh['quantity'];

            // Managers keep the stock count unchanged; they request a change.
            if ($isManager && (int)$clean['quantity'] !== $currentQuantity) {
                return [
                    'ok'    => false,
                    'error' => 'Managers cannot change stock directly. Submit an approval request instead.',
                ];
            }

            // Owners may change stock, but only from the quantity they saw.
            if (!$isManager) {
                if (!ctype_digit($original) || (int)$original !== $currentQuantity) {
                    return [
                        'ok'    => false,
                        'error' => 'Stock changed while the form was open. Reload the item and try again.',
                    ];
                }

                $delta = (int)$clean['quantity'] - $currentQuantity;

                if ($delta !== 0) {
                    $stock = apply_stock_changes_locked([[
                        'type'           => 'adjustment',
                        'item_id'        => $id,
                        'quantity'       => $delta,
                        'reference_type' => 'inventory_item',
                        'reference_id'   => $id,
                        'user_id'        => (int)$user['id'],
                        'note'           => 'Manual stock correction',
                    ]]);

                    if (!$stock['ok']) {
                        return ['ok' => false, 'error' => implode(' ', $stock['errors'])];
                    }
                }
            }

            $found = false;

            $update = update_json('inventory.json', function (&$rows) use ($id, $clean, $isManager, &$found) {
                foreach ($rows as $index => $row) {
                    if ((int)$row['id'] !== $id) {
                        continue;
                    }

                    if (($row['status'] ?? 'active') === 'archived') {
                        return false;
                    }

                    $rows[$index]['name']        = $clean['name'];
                    $rows[$index]['description'] = $clean['description'];
                    $rows[$index]['unit_price']  = $clean['unit_price'];
                    $rows[$index]['min_stock']   = $clean['min_stock'];

                    if (!$isManager) {
                        $rows[$index]['quantity'] = $clean['quantity'];
                    }

                    $found = true;
                    return true;
                }
                return false;
            });

            if (!$update['ok']) {
                return ['ok' => false, 'error' => 'The item could not be saved. Please try again.'];
            }

            if (!$found) {
                return ['ok' => false, 'error' => 'This item no longer exists.'];
            }

            return ['ok' => true, 'error' => ''];
        });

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
