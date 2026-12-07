<?php
// purchase-orders/order-cancel.php — cancel an open purchase order.
// Issued stock is never put back. The requisition reopens so a replacement
// order can be created for the outstanding quantity.
require '../includes/config.php';
require_area('purchase_orders');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    set_flash('Use the Cancel Order form on a purchase order.', 'warning');
    redirect('purchase-orders/index.php');
}

csrf_check();

$user = current_user();

$id = post_string('id');
$id = ctype_digit($id) ? (int)$id : 0;

$reason = trim(post_string('cancel_reason'));

$result = with_stock_lock(function () use ($id, $user, $reason) {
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
        return ['ok' => false, 'error' => 'Legacy purchase orders cannot be cancelled.'];
    }

    $status = $order['status'] ?? '';

    if (!in_array($status, ['Pending', 'Partially Issued'], true)) {
        return ['ok' => false, 'error' => 'Only an open purchase order can be cancelled.'];
    }

    // Owner can cancel at any open stage. Manager only before any issue.
    if ($user['role'] === 'owner') {
        $allowed = true;
    } elseif ($user['role'] === 'manager' && $status === 'Pending') {
        $allowed = true;
    } else {
        $allowed = false;
    }

    if (!$allowed) {
        return ['ok' => false, 'error' => 'You are not allowed to cancel this purchase order.'];
    }

    if (mb_strlen($reason) < 5) {
        return ['ok' => false, 'error' => 'Write a short reason for cancelling the order.'];
    }

    if (mb_strlen($reason) > 1000) {
        return ['ok' => false, 'error' => 'The reason must not be more than 1000 characters.'];
    }

    $cancelled = false;

    $update = update_json('purchase_orders.json', function (&$rows) use ($id, $user, $reason, &$cancelled) {
        foreach ($rows as $index => $row) {
            if ((int)($row['id'] ?? 0) !== $id) {
                continue;
            }
            if (!in_array($row['status'] ?? '', ['Pending', 'Partially Issued'], true)) {
                return false;
            }

            $rows[$index]['status']        = 'Cancelled';
            $rows[$index]['cancelled_at']  = date('Y-m-d H:i:s');
            $rows[$index]['cancelled_by']  = (int)$user['id'];
            $rows[$index]['cancel_reason'] = $reason;

            $cancelled = true;
            return true;
        }
        return false;
    });

    if (!$update['ok'] || !$cancelled) {
        return ['ok' => false, 'error' => 'The purchase order could not be cancelled.'];
    }

    // Reopen the requisition when something is still outstanding.
    $requisition = find_by_id(read_json('purchase_requisitions.json'), (int)$order['requisition_id']);
    $reopened = false;

    if ($requisition) {
        $movements = read_json('stock_movements.json');
        $remaining = 0;

        foreach (($requisition['items'] ?? []) as $line) {
            $itemId    = (int)($line['item_id'] ?? 0);
            $approved  = (int)($line['quantity'] ?? 0);
            $issued    = issued_for_requisition($movements, (int)$requisition['id'], $itemId);
            $remaining += max(0, $approved - $issued);
        }

        if ($remaining > 0) {
            update_json('purchase_requisitions.json', function (&$rows) use ($requisition, &$reopened) {
                foreach ($rows as $index => $row) {
                    if ((int)($row['id'] ?? 0) !== (int)$requisition['id']) {
                        continue;
                    }
                    if (($row['status'] ?? '') !== 'Converted') {
                        return false;
                    }

                    $rows[$index]['status']            = 'Approved';
                    $rows[$index]['purchase_order_id'] = null;
                    $rows[$index]['updated_at']        = date('Y-m-d H:i:s');
                    $reopened = true;
                    return true;
                }
                return false;
            });
        }
    }

    return [
        'ok'       => true,
        'reopened' => $reopened,
        'error'    => $reopened ? '' : 'The order was cancelled, but the requisition could not be reopened automatically.',
    ];
});

if (empty($result['ok'])) {
    set_flash($result['error'] ?? 'The purchase order could not be cancelled.', 'warning');
    redirect('purchase-orders/order-view.php?id=' . $id);
}

if (!empty($result['error'])) {
    set_flash($result['error'], 'warning');
} else {
    set_flash('Purchase order #' . $id . ' was cancelled. The requisition is approved again for the outstanding quantity.');
}

redirect('purchase-orders/order-view.php?id=' . $id);
