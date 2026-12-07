<?php
// purchase-orders/order-resync.php — recalculate a purchase order's status
// from the stock ledger after a failed status save. Owner/engineer only.
// This never creates or changes stock movements; it only updates the status.
require '../includes/config.php';
require_area('purchase_orders');
require_role(['owner', 'engineer']);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    set_flash('Use the Re-sync Order Status button on a purchase order.', 'warning');
    redirect('purchase-orders/index.php');
}

csrf_check();

$id = post_string('id');
$id = ctype_digit($id) ? (int)$id : 0;

$result = with_stock_lock(function () use ($id) {
    // Settle any waiting movements first so the computed status is true.
    $reconcile = reconcile_locked();
    if (!$reconcile['ok']) {
        return ['ok' => false, 'error' => 'Stock repair is required: ' . implode(' ', $reconcile['errors'])];
    }

    $orders = read_json('purchase_orders.json');
    $order  = find_by_id($orders, $id);

    if (!$order) {
        return ['ok' => false, 'error' => 'Purchase order not found.'];
    }

    if (empty($order['requisition_id']) || !empty($order['legacy'])) {
        return ['ok' => false, 'error' => 'Legacy purchase orders are read-only.'];
    }

    $status = $order['status'] ?? '';

    if (!in_array($status, ['Pending', 'Partially Issued', 'Issued'], true)) {
        return ['ok' => false, 'error' => 'Only an open or issued purchase order can be re-synced.'];
    }

    $movements    = read_json('stock_movements.json');
    $ledgerStatus = purchase_order_status_from_ledger($order, $movements, $id);

    if ($ledgerStatus === $status) {
        return ['ok' => true, 'error' => '', 'status' => $status, 'changed' => false];
    }

    $saved = false;

    $update = update_json('purchase_orders.json', function (&$rows) use ($id, $ledgerStatus, &$saved) {
        foreach ($rows as $index => $row) {
            if ((int)($row['id'] ?? 0) !== $id) {
                continue;
            }
            if (!in_array($row['status'] ?? '', ['Pending', 'Partially Issued', 'Issued'], true)) {
                return false;
            }

            $rows[$index]['status']     = $ledgerStatus;
            $rows[$index]['updated_at'] = date('Y-m-d H:i:s');

            if ($ledgerStatus === 'Issued' && empty($row['issued_at'])) {
                $rows[$index]['issued_at'] = date('Y-m-d H:i:s');
            }

            $saved = true;
            return true;
        }
        return false;
    });

    if (!$update['ok'] || !$saved) {
        return ['ok' => false, 'error' => 'The order status could not be saved. Please try again.'];
    }

    return ['ok' => true, 'error' => '', 'status' => $ledgerStatus, 'changed' => true];
});

if (empty($result['ok'])) {
    set_flash($result['error'] ?? 'The order status could not be re-synced.', 'warning');
} elseif (empty($result['changed'])) {
    set_flash('The order status already matches the stock ledger.');
} else {
    set_flash('Purchase order #' . $id . ' status was re-synced to "' . $result['status'] . '".');
}

redirect('purchase-orders/order-view.php?id=' . $id);
