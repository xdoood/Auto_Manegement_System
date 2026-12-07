<?php
// inventory/archive.php — retire an item without deleting it.
// The id and all movement history stay. Remaining stock is written off first.
require '../includes/config.php';
require_area('inventory_edit');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    set_flash('Use the Archive button to retire an item.', 'warning');
    redirect('inventory/index.php');
}

csrf_check();

$user = current_user();

$id = post_string('id');
$id = ctype_digit($id) ? (int)$id : 0;

$result = with_stock_lock(function () use ($id, $user) {
    $reconcile = reconcile_locked();
    if (!$reconcile['ok']) {
        return ['ok' => false, 'error' => 'Stock repair is required: ' . implode(' ', $reconcile['errors'])];
    }

    $inventory = read_json('inventory.json');
    $item      = find_by_id($inventory, $id);

    if (!$item) {
        return ['ok' => false, 'error' => 'Item not found.'];
    }

    if (($item['status'] ?? 'active') === 'archived') {
        return ['ok' => false, 'error' => 'This item is already archived.'];
    }

    $quantity = (int)$item['quantity'];

    if ($user['role'] === 'manager' && $quantity > 0) {
        return ['ok' => false, 'error' => 'A manager can only archive an item with zero stock.'];
    }

    $movements     = read_json('stock_movements.json');
    $requisitions  = read_json('purchase_requisitions.json');
    $purchaseOrders = read_json('purchase_orders.json');

    // Open requisitions still waiting for this part.
    foreach ($requisitions as $requisition) {
        if (!in_array($requisition['status'] ?? '', ['Pending', 'Approved'], true)) {
            continue;
        }

        $line = requisition_item($requisition, $id);
        if (!$line) {
            continue;
        }

        $approved  = (int)($line['quantity'] ?? 0);
        $issued    = issued_for_requisition($movements, (int)$requisition['id'], $id);

        if ($approved - $issued > 0) {
            return ['ok' => false, 'error' => 'This item is still needed by requisition #' . $requisition['id'] . '.'];
        }
    }

    // Open purchase orders still waiting to issue this part.
    foreach ($purchaseOrders as $order) {
        if (!in_array($order['status'] ?? '', ['Pending', 'Partially Issued'], true)) {
            continue;
        }

        foreach (($order['items'] ?? []) as $line) {
            if ((int)($line['item_id'] ?? 0) !== $id) {
                continue;
            }

            $ordered = (int)($line['quantity'] ?? 0);
            $issued  = issued_for_purchase_order($movements, (int)$order['id'], $id);

            if ($ordered - $issued > 0) {
                return ['ok' => false, 'error' => 'This item is still needed by purchase order #' . $order['id'] . '.'];
            }
        }
    }

    // A movement that is still pending means the stock is not settled.
    foreach ($movements as $movement) {
        if ((int)($movement['item_id'] ?? 0) === $id && empty($movement['applied'])) {
            return ['ok' => false, 'error' => 'This item has an unapplied stock movement. Repair stock first.'];
        }
    }

    // Write off whatever is left before archiving.
    if ($quantity > 0) {
        $stock = apply_stock_changes_locked([[
            'type'           => 'write_off',
            'item_id'        => $id,
            'quantity'       => -1 * $quantity,
            'reference_type' => 'inventory_item',
            'reference_id'   => $id,
            'user_id'        => (int)$user['id'],
            'note'           => 'Remaining stock written off when the item was archived',
        ]]);

        if (!$stock['ok']) {
            return ['ok' => false, 'error' => implode(' ', $stock['errors'])];
        }
    }

    $archived = false;

    $update = update_json('inventory.json', function (&$rows) use ($id, $user, &$archived) {
        foreach ($rows as $index => $row) {
            if ((int)($row['id'] ?? 0) !== $id) {
                continue;
            }
            if (($row['status'] ?? 'active') === 'archived') {
                return false;
            }

            $rows[$index]['status']      = 'archived';
            $rows[$index]['archived_at'] = date('Y-m-d H:i:s');
            $rows[$index]['archived_by'] = (int)$user['id'];
            $archived = true;
            return true;
        }
        return false;
    });

    if (!$update['ok'] || !$archived) {
        return ['ok' => false, 'error' => 'The item could not be archived.'];
    }

    return ['ok' => true, 'error' => ''];
});

if (!$result['ok']) {
    set_flash($result['error'] ?? 'The item could not be archived.', 'warning');
} else {
    set_flash('Item was archived. Its history is kept.');
}

redirect('inventory/index.php');
