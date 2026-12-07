<?php
// purchase-orders/order-issue.php — record the parts actually handed out.
// This is the only place where inventory.quantity is reduced for a job.
require '../includes/config.php';
require_area('purchase_orders');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    set_flash('Use the Issue Parts form on a purchase order.', 'warning');
    redirect('purchase-orders/index.php');
}

csrf_check();

$user = current_user();

$id = post_string('id');
$id = ctype_digit($id) ? (int)$id : 0;

$issueInput    = $_POST['issue_qty'] ?? [];
$snapshotInput = $_POST['issued_before'] ?? [];

$result = with_stock_lock(function () use ($id, $user, $issueInput, $snapshotInput) {
    // Never work on top of an unreconciled ledger.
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

    if (!in_array($order['status'] ?? '', ['Pending', 'Partially Issued'], true)) {
        return ['ok' => false, 'error' => 'This purchase order is not open for issuing.'];
    }

    $requisition = find_by_id(read_json('purchase_requisitions.json'), (int)$order['requisition_id']);

    if (!$requisition) {
        return ['ok' => false, 'error' => 'The requisition linked to this order is missing.'];
    }

    $inventory = index_by_id(read_json('inventory.json'));
    $movements = read_json('stock_movements.json');

    if (!is_array($issueInput) || !is_array($snapshotInput)) {
        return ['ok' => false, 'error' => 'The issue form could not be read.'];
    }

    // Every posted key must be a real line of this order.
    $orderItemIds = [];
    foreach (($order['items'] ?? []) as $line) {
        $itemId = (int)($line['item_id'] ?? 0);

        if ($itemId <= 0 || isset($orderItemIds[$itemId])) {
            return ['ok' => false, 'error' => 'This purchase order has an invalid or duplicate part line.'];
        }
        $orderItemIds[$itemId] = true;
    }

    foreach (array_keys($issueInput) as $key) {
        if (!isset($orderItemIds[(int)$key])) {
            return ['ok' => false, 'error' => 'The issue form contains a part that is not on this order.'];
        }
    }

    $errors   = [];
    $changes  = [];
    $issueId  = next_issue_number($movements, $id);

    foreach (($order['items'] ?? []) as $line) {
        $itemId     = (int)($line['item_id'] ?? 0);
        $requested  = (int)($line['quantity'] ?? 0);
        $rawQty     = $issueInput[$itemId] ?? '0';
        $rawBefore  = $snapshotInput[$itemId] ?? null;

        if (!is_string($rawQty) || !ctype_digit(trim($rawQty))) {
            $errors[] = 'Enter a whole number for "' . ($line['name'] ?? 'part') . '".';
            continue;
        }

        // Replay / stale-tab protection: the page must still see the same
        // already-issued quantity that the server sees now.
        if ($rawBefore === null || !is_string($rawBefore) || !ctype_digit(trim($rawBefore))) {
            $errors[] = 'The issue page is out of date. Reload the order and try again.';
            continue;
        }

        $issueQty = (int)trim($rawQty);

        if ($issueQty === 0) {
            continue;
        }

        $poIssued = issued_for_purchase_order($movements, $id, $itemId);

        if ((int)trim($rawBefore) !== $poIssued) {
            $errors[] = 'Someone already issued parts for "' . ($line['name'] ?? 'part')
                      . '". Reload the order before issuing again.';
            continue;
        }

        $prIssued    = issued_for_requisition($movements, (int)$requisition['id'], $itemId);
        $prLine      = requisition_item($requisition, $itemId);
        $prApproved  = $prLine ? (int)($prLine['quantity'] ?? 0) : 0;
        $prRemaining = max(0, $prApproved - $prIssued);
        $poRemaining = max(0, $requested - $poIssued);
        $allowedByRequest = min($poRemaining, $prRemaining);

        $item  = $inventory[$itemId] ?? null;
        $stock = $item ? (int)($item['quantity'] ?? 0) : 0;

        if (!$item) {
            $errors[] = 'Part "' . ($line['name'] ?? 'item') . '" no longer exists in the inventory.';
            continue;
        }

        if (($item['status'] ?? 'active') === 'archived') {
            $errors[] = 'Part "' . $item['name'] . '" is archived and cannot be issued.';
            continue;
        }

        $allowed = min($allowedByRequest, $stock);

        if ($issueQty > $allowed) {
            if ($stock < $allowedByRequest) {
                $errors[] = 'Not enough stock for "' . $item['name'] . '": '
                          . $allowedByRequest . ' needed, only ' . $stock . ' available.';
            } else {
                $errors[] = 'You can issue at most ' . $allowed . ' of "' . $item['name'] . '".';
            }
            continue;
        }

        $changes[] = [
            'key'               => 'issue:po:' . $id . ':' . $issueId . ':' . $itemId,
            'type'              => 'issue',
            'item_id'           => $itemId,
            'quantity'          => -1 * $issueQty,
            'reference_type'    => 'purchase_order',
            'reference_id'      => $id,
            'user_id'           => (int)$user['id'],
            'note'              => 'Issued through purchase order #' . $id,
            'requisition_id'    => (int)$requisition['id'],
            'purchase_order_id' => $id,
            'job_order_id'      => (int)($order['job_order_id'] ?? 0),
            'report_id'         => (int)($order['report_id'] ?? 0),
            'issue_id'          => $issueId,
        ];
    }

    if ($errors) {
        return ['ok' => false, 'error' => implode(' ', $errors)];
    }

    if (!$changes) {
        return ['ok' => false, 'error' => 'Enter at least one quantity to issue.'];
    }

    $stockResult = apply_stock_changes_locked($changes);
    if (!$stockResult['ok']) {
        return ['ok' => false, 'error' => implode(' ', $stockResult['errors'])];
    }

    // Work out the new status from the ledger.
    $movements = read_json('stock_movements.json');
    $newStatus = purchase_order_status_from_ledger($order, $movements, $id);
    $saved     = false;

    $update = update_json('purchase_orders.json', function (&$rows) use ($id, $newStatus, &$saved) {
        foreach ($rows as $index => $row) {
            if ((int)($row['id'] ?? 0) !== $id) {
                continue;
            }
            if (!in_array($row['status'] ?? '', ['Pending', 'Partially Issued'], true)) {
                return false;
            }

            $rows[$index]['status']     = $newStatus;
            $rows[$index]['updated_at'] = date('Y-m-d H:i:s');

            if ($newStatus === 'Issued') {
                $rows[$index]['issued_at'] = date('Y-m-d H:i:s');
            }

            $saved = true;
            return true;
        }
        return false;
    });

    // The status write can fail (for example a locked or unwritable file) even
    // though the stock was already issued. Recompute from the ledger and retry
    // once before reporting the problem.
    if (!$update['ok'] || !$saved) {
        $movements = read_json('stock_movements.json');
        $retryStatus = purchase_order_status_from_ledger($order, $movements, $id);
        $retried     = false;

        $retry = update_json('purchase_orders.json', function (&$rows) use ($id, $retryStatus, &$retried) {
            foreach ($rows as $index => $row) {
                if ((int)($row['id'] ?? 0) !== $id) {
                    continue;
                }
                if (!in_array($row['status'] ?? '', ['Pending', 'Partially Issued'], true)) {
                    return false;
                }

                $rows[$index]['status']     = $retryStatus;
                $rows[$index]['updated_at'] = date('Y-m-d H:i:s');

                if ($retryStatus === 'Issued') {
                    $rows[$index]['issued_at'] = date('Y-m-d H:i:s');
                }

                $retried = true;
                return true;
            }
            return false;
        });

        if (!$retry['ok'] || !$retried) {
            return [
                'ok'    => false,
                'error' => 'Stock WAS issued for purchase order #' . $id
                         . ', but the order status could not be saved. The ledger is correct;'
                         . ' use Re-sync Order Status on the order page to update it.',
            ];
        }
    }

    return ['ok' => true, 'error' => '', 'status' => purchase_order_status_from_ledger($order, read_json('stock_movements.json'), $id)];
});

if (empty($result['ok'])) {
    set_flash($result['error'] ?? 'The parts could not be issued.', 'warning');
    redirect('purchase-orders/order-view.php?id=' . $id);
}

if (!empty($result['error'])) {
    set_flash($result['error'], 'warning');
} else {
    set_flash('Stock issued. Purchase order #' . $id . ' is now "' . $result['status'] . '".');
}

redirect('purchase-orders/order-view.php?id=' . $id);
