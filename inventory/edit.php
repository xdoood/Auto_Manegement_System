<?php
// inventory/edit.php — edit an existing inventory item.
require '../includes/config.php';
require_area('inventory_edit');

$items = read_json('inventory.json');

// The id comes from the URL, so it is validated before anything is loaded.
$id = $_GET['id'] ?? '';
$id = is_string($id) && ctype_digit($id) ? (int)$id : 0;

$item = find_by_id($items, $id);

if (!$item) {
    http_response_code(404);
    exit('Item not found.');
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
        $found = false;

        $result = update_json('inventory.json', function (&$rows) use ($id, $clean, &$found) {
            foreach ($rows as $index => $row) {
                if ((int)$row['id'] === $id) {
                    $rows[$index]['name']        = $clean['name'];
                    $rows[$index]['description'] = $clean['description'];
                    $rows[$index]['quantity']    = $clean['quantity'];
                    $rows[$index]['unit_price']  = $clean['unit_price'];
                    $rows[$index]['min_stock']   = $clean['min_stock'];
                    $found = true;
                    return true;
                }
            }
            return false;
        });

        if ($result['ok'] && $found) {
            set_flash('Item "' . $clean['name'] . '" has been updated.');
            redirect('inventory/index.php');
        }

        if (!$result['ok']) {
            $errors['general'] = 'The item could not be saved. Please try again.';
        } elseif (!$found) {
            $errors['general'] = 'This item no longer exists.';
        }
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
                           value="<?= e($form['quantity']) ?>">
                    <?php if (isset($errors['quantity'])): ?>
                        <div class="text-danger small mt-1"><?= e($errors['quantity']) ?></div>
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
