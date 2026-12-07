<?php
// purchase-orders/order-create.php — create a purchase order from an
// approved requisition. One PR can have only one active PO at a time.
require '../includes/config.php';
require_area('purchase_orders');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    set_flash('Use the Create Purchase Order button on an approved requisition.', 'warning');
    redirect('purchase-orders/index.php');
}

csrf_check();

$user = current_user();

$id = post_string('id');
$id = ctype_digit($id) ? (int)$id : 0;

// The stock lock also serialises PO creation, so two clicks cannot create
// two active purchase orders for the same requisition.
$result = with_stock_lock(function () use ($id, $user) {
    // Apply any waiting stock movements first, so the quantities below are
    // the true remaining amounts and never exceed what was approved.
    $reconcile = reconcile_locked();
    if (!$reconcile['ok']) {
        return ['ok' => false, 'error' => 'Stock repair is required: ' . implode(' ', $reconcile['errors'])];
    }

    $requisition = find_by_id(read_json('purchase_requisitions.json'), $id);

    if (!$requisition) {
        return ['ok' => false, 'error' => 'Requisition not found.'];
    }

    if (($requisition['status'] ?? '') !== 'Approved') {
        return ['ok' => false, 'error' => 'Only an approved requisition can become a purchase order.'];
    }

    $purchaseOrders = read_json('purchase_orders.json');

    if (active_purchase_order_for($purchaseOrders, $id)) {
        return ['ok' => false, 'error' => 'This requisition already has an open purchase order.'];
    }

    $movements = read_json('stock_movements.json');
    $inventory = index_by_id(read_json('inventory.json'));

    // Only the part of the request that was not issued yet.
    $lines = [];
    foreach (($requisition['items'] ?? []) as $line) {
        $itemId    = (int)($line['item_id'] ?? 0);
        $requested = (int)($line['quantity'] ?? 0);
        $issued    = issued_for_requisition($movements, $id, $itemId);
        $remaining = $requested - $issued;

        if ($remaining <= 0) {
            continue;
        }

        $item = $inventory[$itemId] ?? null;
        if (!$item || ($item['status'] ?? 'active') === 'archived') {
            continue;
        }

        $lines[] = [
            'item_id'  => $itemId,
            'name'     => $item['name'],
            'quantity' => $remaining,
        ];
    }

    if (!$lines) {
        return ['ok' => false, 'error' => 'There is nothing left to issue on this requisition.'];
    }

    $newId = next_id($purchaseOrders);
    $now   = date('Y-m-d H:i:s');

    $purchaseOrders[] = [
        'id'                => $newId,
        'requisition_id'    => $id,
        'job_order_id'      => (int)($requisition['job_order_id'] ?? 0),
        'report_id'         => (int)($requisition['report_id'] ?? 0),
        'items'             => $lines,
        'date'              => date('Y-m-d'),
        'status'            => 'Pending',
        'created_by'        => (int)$user['id'],
        'created_at'        => $now,
        'cancelled_at'      => null,
        'cancel_reason'     => '',
        'legacy'            => false,
    ];

    if (!write_json('purchase_orders.json', $purchaseOrders)) {
        return ['ok' => false, 'error' => 'The purchase order could not be saved.'];
    }

    // Mark the requisition as converted, pointing at its new order.
    $linked = false;
    $linkResult = update_json('purchase_requisitions.json', function (&$rows) use ($id, $newId, &$linked) {
        foreach ($rows as $index => $row) {
            if ((int)($row['id'] ?? 0) !== $id) {
                continue;
            }
            if (($row['status'] ?? '') !== 'Approved') {
                return false;
            }

            $rows[$index]['status']            = 'Converted';
            $rows[$index]['purchase_order_id'] = $newId;
            $rows[$index]['updated_at']        = date('Y-m-d H:i:s');
            $linked = true;
            return true;
        }
        return false;
    });

    if (!$linkResult['ok'] || !$linked) {
        return [
            'ok'    => true,
            'id'    => $newId,
            'error' => 'The purchase order was created, but the requisition link could not be saved.',
        ];
    }

    return ['ok' => true, 'id' => $newId, 'error' => ''];
});

if (empty($result['ok'])) {
    set_flash($result['error'] ?? 'The purchase order could not be created.', 'warning');
    redirect('purchase-orders/requisition-view.php?id=' . $id);
}

if (!empty($result['error'])) {
    set_flash($result['error'], 'warning');
} else {
    set_flash('Purchase order #' . $result['id'] . ' was created. Issue the parts when they are handed out.');
}

redirect('purchase-orders/order-view.php?id=' . (int)$result['id']);
