<?php
// approvals/decide.php — the owner approves (and executes) or rejects an
// approval request. A manager may only cancel their own pending request.
require '../includes/config.php';
require_area('approvals_view');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    set_flash('Use the approval request page to make a decision.', 'warning');
    redirect('approvals/index.php');
}

csrf_check();

$user = current_user();

$id = post_string('id');
$id = ctype_digit($id) ? (int)$id : 0;

$action = post_string('action');
$note   = trim(post_string('decision_note'));

if (mb_strlen($note) > 1000) {
    set_flash('The decision note must not be more than 1000 characters.', 'warning');
    redirect('approvals/index.php');
}

// ---- Manager cancels their own pending request -------------------------
if ($action === 'cancel') {
    if ($user['role'] !== 'manager') {
        http_response_code(403);
        exit('Only the manager who created a request can cancel it.');
    }

    $cancelled = false;

    $result = update_json('approvals.json', function (&$rows) use ($id, $user, &$cancelled) {
        foreach ($rows as $index => $row) {
            if ((int)($row['id'] ?? 0) !== $id) {
                continue;
            }
            if ((int)($row['requester_id'] ?? 0) !== (int)$user['id']) {
                return false;
            }
            if (($row['status'] ?? '') !== 'Pending') {
                return false;
            }

            $rows[$index]['status']        = 'Cancelled';
            $rows[$index]['decided_by']    = (int)$user['id'];
            $rows[$index]['decided_at']    = date('Y-m-d H:i:s');
            $rows[$index]['decision_note'] = 'Cancelled by requester.';
            $cancelled = true;
            return true;
        }
        return false;
    });

    set_flash($result['ok'] && $cancelled
        ? 'Approval request #' . $id . ' was cancelled.'
        : 'The request could not be cancelled.', $cancelled ? 'success' : 'warning');

    redirect('approvals/index.php');
}

// ---- Only the owner decides approve or reject --------------------------
require_role('owner');

if (!in_array($action, ['approve', 'reject'], true)) {
    set_flash('Choose Approve or Reject.', 'warning');
    redirect('approvals/index.php');
}

if ($action === 'reject' && mb_strlen($note) < 5) {
    set_flash('Write a short note explaining the rejection.', 'warning');
    redirect('approvals/index.php');
}

// ---- Reject ------------------------------------------------------------
if ($action === 'reject') {
    $rejected = false;

    $result = update_json('approvals.json', function (&$rows) use ($id, $user, $note, &$rejected) {
        foreach ($rows as $index => $row) {
            if ((int)($row['id'] ?? 0) !== $id) {
                continue;
            }
            if (($row['status'] ?? '') !== 'Pending') {
                return false;
            }

            $rows[$index]['status']        = 'Rejected';
            $rows[$index]['decided_by']    = (int)$user['id'];
            $rows[$index]['decided_at']    = date('Y-m-d H:i:s');
            $rows[$index]['decision_note'] = $note;
            $rejected = true;
            return true;
        }
        return false;
    });

    set_flash($result['ok'] && $rejected
        ? 'Approval request #' . $id . ' was rejected.'
        : 'Only a pending request can be rejected.', $rejected ? 'success' : 'warning');

    redirect('approvals/index.php');
}

// ---- Approve: claim, then execute under the stock lock -----------------
// A request left in "Executing" by an interrupted page is resumed: the claim
// step accepts it again and the execution block below is idempotent because
// the movement key is always "adjust:approval:<id>".
$claimed = false;

$claim = update_json('approvals.json', function (&$rows) use ($id, $user, &$claimed) {
    foreach ($rows as $index => $row) {
        if ((int)($row['id'] ?? 0) !== $id) {
            continue;
        }

        $status = $row['status'] ?? '';

        if ($status === 'Executing') {
            // Resume an interrupted run; do not overwrite the original claim.
            $claimed = true;
            return true;
        }

        if ($status !== 'Pending') {
            return false;
        }

        $rows[$index]['status']     = 'Executing';
        $rows[$index]['decided_by'] = (int)$user['id'];
        $rows[$index]['started_at'] = date('Y-m-d H:i:s');
        $claimed = true;
        return true;
    }
    return false;
});

if (!$claim['ok'] || !$claimed) {
    set_flash('This request cannot be approved. It may already be decided.', 'warning');
    redirect('approvals/index.php');
}

$result = with_stock_lock(function () use ($id, $user, $note) {
    // 1. Reconcile first, so the ledger is consistent before we look at it.
    $reconcile = reconcile_locked();
    if (!$reconcile['ok']) {
        return ['ok' => false, 'error' => 'Stock repair is required: ' . implode(' ', $reconcile['errors']), 'revert' => false];
    }

    // 2. Re-read the request and the ledger after reconciliation.
    $approvals = read_json('approvals.json');
    $approval  = find_by_id($approvals, $id);

    if (!$approval) {
        return ['ok' => false, 'error' => 'Approval request not found.', 'revert' => false];
    }

    if (($approval['status'] ?? '') === 'Approved') {
        return ['ok' => true, 'error' => '', 'revert' => false];
    }

    if (($approval['status'] ?? '') !== 'Executing') {
        return ['ok' => false, 'error' => 'This request is no longer pending.', 'revert' => false];
    }

    if (($approval['action_type'] ?? '') !== 'stock_adjustment') {
        return ['ok' => false, 'error' => 'Unknown approval type.', 'revert' => true];
    }

    $movements  = read_json('stock_movements.json');
    $inventory  = index_by_id(read_json('inventory.json'));
    $key        = 'adjust:approval:' . $id;

    // 3. Does an earlier attempt already have a movement for this request?
    $existing = null;
    foreach ($movements as $movement) {
        if ((string)($movement['key'] ?? '') === $key) {
            $existing = $movement;
            break;
        }
    }

    if ($existing && !empty($existing['applied'])) {
        // Already applied: only finalise the request.
        return finalize_approval($id, $user, $note, $existing, '', false);
    }

    if ($existing) {
        return [
            'ok'     => false,
            'error'  => 'A stock movement for this request exists but is not applied after a clean reconcile.',
            'revert' => false,
        ];
    }

    // 4. No movement yet. Validate the item and the target.
    $itemId = (int)($approval['related_id'] ?? 0);
    $item   = $inventory[$itemId] ?? null;

    if (!$item || ($item['status'] ?? 'active') === 'archived') {
        // Safe to return to Pending: reconcile was clean and the key is absent.
        return ['ok' => false, 'error' => 'The inventory item is missing or archived.', 'revert' => true];
    }

    $target = $approval['payload']['quantity'] ?? null;

    if (!is_int($target) && !ctype_digit((string)$target)) {
        return ['ok' => false, 'error' => 'The requested target quantity is not valid.', 'revert' => true];
    }

    $target = (int)$target;

    if ($target < 0 || $target > 100000) {
        return ['ok' => false, 'error' => 'The requested target quantity is out of range.', 'revert' => true];
    }

    $current = (int)$item['quantity'];
    $delta   = $target - $current;

    // 5. Apply the change (a zero delta still writes an idempotency movement).
    $change = [
        'key'            => $key,
        'type'           => 'adjustment',
        'item_id'        => $itemId,
        'quantity'       => $delta,
        'reference_type' => 'approval',
        'reference_id'   => $id,
        'user_id'        => (int)$user['id'],
        'note'           => 'Owner-approved stock adjustment #' . $id,
        'approval_id'    => $id,
    ];

    $stockResult = apply_stock_changes_locked([$change]);

    if (!$stockResult['ok']) {
        // apply_stock_changes_locked() failed before writing anything, so no
        // movement for this request can exist. It is safe to return the
        // request to Pending so the owner can retry.
        return ['ok' => false, 'error' => implode(' ', $stockResult['errors']), 'revert' => true];
    }

    // 6. Finalise with the real before/after values.
    $movements = read_json('stock_movements.json');
    $applied   = null;
    foreach ($movements as $movement) {
        if ((string)($movement['key'] ?? '') === $key) {
            $applied = $movement;
            break;
        }
    }

    return finalize_approval($id, $user, $note, $applied, '', false);
});

// ---- Revert to Pending only when it is provably safe -------------------
if (empty($result['ok']) && !empty($result['revert'])) {
    update_json('approvals.json', function (&$rows) use ($id) {
        foreach ($rows as $index => $row) {
            if ((int)($row['id'] ?? 0) !== $id) {
                continue;
            }
            if (($row['status'] ?? '') !== 'Executing') {
                return false;
            }

            $rows[$index]['status']     = 'Pending';
            $rows[$index]['decided_by'] = null;
            $rows[$index]['decided_at'] = null;
            $rows[$index]['started_at'] = null;
            return true;
        }
        return false;
    });
}

if (empty($result['ok'])) {
    set_flash($result['error'] ?? 'The request could not be approved.', 'warning');
    redirect('approvals/index.php');
}

set_flash('Approval request #' . $id . ' was approved and the stock adjustment was applied.');
redirect('approvals/index.php');

// ---- Helper ------------------------------------------------------------
// Mark the request Approved. Never touches stock.
function finalize_approval($id, $user, $note, $movement, $error, $revert)
{
    $before = $movement ? (int)($movement['quantity_before'] ?? 0) : null;
    $after  = $movement ? (int)($movement['quantity_after'] ?? 0) : null;

    $done = false;

    $result = update_json('approvals.json', function (&$rows) use ($id, $user, $note, $before, $after, &$done) {
        foreach ($rows as $index => $row) {
            if ((int)($row['id'] ?? 0) !== $id) {
                continue;
            }
            if (($row['status'] ?? '') !== 'Executing') {
                return false;
            }

            $rows[$index]['status']          = 'Approved';
            $rows[$index]['decided_by']      = (int)$user['id'];
            $rows[$index]['decided_at']      = date('Y-m-d H:i:s');
            $rows[$index]['decision_note']   = $note;
            $rows[$index]['executed_at']     = date('Y-m-d H:i:s');
            $rows[$index]['quantity_before'] = $before;
            $rows[$index]['quantity_after']  = $after;
            $done = true;
            return true;
        }
        return false;
    });

    if (!$result['ok'] || !$done) {
        return ['ok' => false, 'error' => 'The stock change was applied, but the request could not be finalised. Open it again.', 'revert' => false];
    }

    return ['ok' => true, 'error' => '', 'revert' => false];
}
