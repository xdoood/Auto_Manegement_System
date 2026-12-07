<?php
// inventory/create.php — add a new inventory item.
require '../includes/config.php';
require_area('inventory_edit');

$user      = current_user();
$isManager = ($user['role'] === 'manager');

$errors = [];
$form = [
    'name'        => '',
    'description' => '',
    'quantity'    => $isManager ? '0' : '',
    'unit_price'  => '',
    'min_stock'   => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    [$item, $errors] = validate_item([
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
        // A manager may add a part to the catalogue, but stock is added only
        // through an owner-approved adjustment. The server enforces this.
        $openingQuantity = $isManager ? 0 : (int)$item['quantity'];

        $result = with_stock_lock(function () use ($item, $user, $openingQuantity) {
            $newId = 0;

            $created = update_json('inventory.json', function (&$items) use ($item, &$newId) {
                $newId = next_id($items);

                $items[] = [
                    'id'               => $newId,
                    'name'             => $item['name'],
                    'description'      => $item['description'],
                    'quantity'         => 0,
                    'unit_price'       => $item['unit_price'],
                    'min_stock'        => $item['min_stock'],
                    'status'           => 'active',
                    'last_movement_id' => 0,
                ];

                return true;
            });

            if (!$created['ok'] || $newId <= 0) {
                return ['ok' => false, 'error' => 'The item could not be saved. Please try again.'];
            }

            if ($openingQuantity > 0) {
                $stock = apply_stock_changes_locked([[
                    'key'            => 'opening:' . $newId,
                    'type'           => 'opening',
                    'item_id'        => $newId,
                    'quantity'       => $openingQuantity,
                    'reference_type' => 'inventory_item',
                    'reference_id'   => $newId,
                    'user_id'        => (int)$user['id'],
                    'note'           => 'Opening stock when the item was created',
                ]]);

                if (!$stock['ok']) {
                    return [
                        'ok'    => false,
                        'error' => 'The item was saved with zero stock, but the opening stock could not be recorded: '
                                 . implode(' ', $stock['errors']),
                    ];
                }
            }

            return ['ok' => true, 'id' => $newId];
        });

        if ($result['ok']) {
            set_flash('Item "' . $item['name'] . '" has been added.');
            redirect('inventory/index.php');
        }

        $errors['general'] = $result['error'] ?? 'The item could not be saved. Please try again.';
    }
}

$pageTitle = 'Add Inventory Item';
require '../includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-end mb-3">
    <div>
        <h3 class="mb-1">Add Inventory Item</h3>
        <p class="text-soft mb-0">New spare part in the catalogue.</p>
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
                            Managers add items with 0 stock. Use an approval request to add stock.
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

            <button class="btn btn-brand mt-3">Add Item</button>
        </form>
    </div>
</div>

<?php require '../includes/footer.php'; ?>
