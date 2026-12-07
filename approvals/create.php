<?php
// approvals/create.php — a manager asks the owner to change a stock quantity.
// Nothing changes until the owner approves the request.
require '../includes/config.php';
require_area('approvals_request');

$user = current_user();

$inventory = read_json('inventory.json');
$active    = active_items($inventory);
$itemsById = index_by_id($inventory);

$errors = [];
$form = [
    'item_id'     => '',
    'quantity'    => '',
    'description' => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    $form = [
        'item_id'     => post_string('item_id'),
        'quantity'    => post_string('quantity'),
        'description' => trim(post_string('description')),
    ];

    $item = ctype_digit($form['item_id']) ? ($itemsById[(int)$form['item_id']] ?? null) : null;

    if (!$item || ($item['status'] ?? 'active') === 'archived') {
        $errors['item_id'] = 'Choose an active inventory item.';
    }

    if ($form['quantity'] === '' || !ctype_digit($form['quantity'])) {
        $errors['quantity'] = 'Enter the target quantity as a whole number.';
    } elseif ((int)$form['quantity'] > 100000) {
        $errors['quantity'] = 'Quantity looks too large.';
    }

    if (mb_strlen($form['description']) < 10) {
        $errors['description'] = 'Describe why the stock must change (at least 10 characters).';
    } elseif (mb_strlen($form['description']) > 1000) {
        $errors['description'] = 'Description must not be more than 1000 characters.';
    }

    if (!$errors) {
        $newId = 0;
        $now   = date('Y-m-d H:i:s');

        $result = update_json('approvals.json', function (&$approvals) use (
            $user, $item, $form, $now, &$newId
        ) {
            $newId = next_id($approvals);

            $approvals[] = [
                'id'                => $newId,
                'requester_id'      => (int)$user['id'],
                'action_type'       => 'stock_adjustment',
                'related_type'      => 'inventory_item',
                'related_id'        => (int)$item['id'],
                'description'       => $form['description'],
                'payload'           => [
                    'quantity'            => (int)$form['quantity'],
                    'quantity_at_request' => (int)$item['quantity'],
                ],
                'status'            => 'Pending',
                'created_at'        => $now,
                'decided_by'        => null,
                'decided_at'        => null,
                'decision_note'     => '',
                'executed_at'       => null,
                'quantity_before'   => null,
                'quantity_after'    => null,
            ];

            return true;
        });

        if ($result['ok'] && $newId > 0) {
            set_flash('Approval request #' . $newId . ' was sent to the owner.');
            redirect('approvals/index.php');
        }

        $errors['general'] = 'The request could not be saved. Please try again.';
    }
}

$pageTitle = 'New Approval Request';
require '../includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-end mb-3">
    <div>
        <h3 class="mb-1">New Approval Request</h3>
        <p class="text-soft mb-0">Ask the owner to change a stock quantity.</p>
    </div>
    <a class="btn btn-outline-brand btn-sm" href="<?= e(url('approvals/index.php')) ?>">Back</a>
</div>

<div class="card">
    <div class="card-body">
        <?php if (!empty($errors['general'])): ?>
            <div class="alert alert-danger py-2"><?= e($errors['general']) ?></div>
        <?php endif; ?>

        <form method="post" novalidate>
            <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">

            <div class="row g-3">
                <div class="col-md-7">
                    <label class="form-label">Inventory Item</label>
                    <select name="item_id" class="form-select">
                        <option value="">Choose an item...</option>
                        <?php foreach ($active as $item): ?>
                            <option value="<?= e($item['id']) ?>"
                                <?= (string)$form['item_id'] === (string)$item['id'] ? 'selected' : '' ?>>
                                <?= e($item['name']) ?> (current: <?= e($item['quantity']) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <?php if (isset($errors['item_id'])): ?>
                        <div class="text-danger small mt-1"><?= e($errors['item_id']) ?></div>
                    <?php endif; ?>
                </div>

                <div class="col-md-5">
                    <label class="form-label">Target Quantity</label>
                    <input type="number" name="quantity" class="form-control" min="0"
                           value="<?= e($form['quantity']) ?>">
                    <?php if (isset($errors['quantity'])): ?>
                        <div class="text-danger small mt-1"><?= e($errors['quantity']) ?></div>
                    <?php endif; ?>
                </div>

                <div class="col-12">
                    <label class="form-label">Description</label>
                    <textarea name="description" rows="3" class="form-control"
                              placeholder="For example: physical count shows 6 filters, not 8."><?= e($form['description']) ?></textarea>
                    <?php if (isset($errors['description'])): ?>
                        <div class="text-danger small mt-1"><?= e($errors['description']) ?></div>
                    <?php endif; ?>
                </div>
            </div>

            <p class="stat-hint mt-3">
                The change is calculated from the stock at the moment the owner approves,
                not from the quantity shown now.
            </p>

            <button class="btn btn-brand">Send Request</button>
        </form>
    </div>
</div>

<?php require '../includes/footer.php'; ?>
