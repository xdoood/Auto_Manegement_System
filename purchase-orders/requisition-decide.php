<?php
// purchase-orders/requisition-decide.php — engineer/owner approves, rejects
// or cancels a parts requisition. No stock changes here.
require '../includes/config.php';
require_area('requisition_approve');
require_role(['engineer', 'owner']);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    set_flash('Use the requisition page to make a decision.', 'warning');
    redirect('purchase-orders/index.php');
}

csrf_check();

$user = current_user();

$id = post_string('id');
$id = ctype_digit($id) ? (int)$id : 0;

$action = post_string('action');
$note   = trim(post_string('decision_note'));

if (!in_array($action, ['approve', 'reject', 'cancel'], true)) {
    set_flash('Choose Approve, Reject or Cancel.', 'warning');
    redirect('purchase-orders/requisition-view.php?id=' . $id);
}

if (mb_strlen($note) > 1000) {
    set_flash('The decision note must not be more than 1000 characters.', 'warning');
    redirect('purchase-orders/requisition-view.php?id=' . $id);
}

if ($action === 'reject' && mb_strlen($note) < 5) {
    set_flash('Write a short note explaining why the request is rejected.', 'warning');
    redirect('purchase-orders/requisition-view.php?id=' . $id);
}

$requisition = find_by_id(read_json('purchase_requisitions.json'), $id);

if (!$requisition) {
    http_response_code(404);
    exit('Requisition not found.');
}

if (($requisition['status'] ?? '') !== 'Pending') {
    set_flash('Only a pending requisition can be decided.', 'warning');
    redirect('purchase-orders/requisition-view.php?id=' . $id);
}

$purchaseOrders = read_json('purchase_orders.json');
if (active_purchase_order_for($purchaseOrders, $id)) {
    set_flash('This requisition already has an open purchase order.', 'warning');
    redirect('purchase-orders/requisition-view.php?id=' . $id);
}

$newStatus = 'Approved';
$word      = 'approved';

if ($action === 'reject') {
    $newStatus = 'Rejected';
    $word      = 'rejected';
} elseif ($action === 'cancel') {
    $newStatus = 'Cancelled';
    $word      = 'cancelled';
}

$saved  = false;
$reason = '';

$result = update_json('purchase_requisitions.json', function (&$rows) use (
    $id, $user, $action, $newStatus, $note, &$saved, &$reason
) {
    foreach ($rows as $index => $row) {
        if ((int)($row['id'] ?? 0) !== $id) {
            continue;
        }

        // Re-check inside the lock: the page may be stale.
        if (($row['status'] ?? '') !== 'Pending') {
            return false;
        }

        if ($action === 'approve') {
            // The report must be approved before the parts request.
            $jobOrders = read_json('job_orders.json');
            $jobOrder  = find_by_id($jobOrders, (int)($row['job_order_id'] ?? 0));

            if (!$jobOrder || ($jobOrder['status'] ?? '') !== 'Approved') {
                $reason = 'The job order must be approved before the requisition can be approved.';
                return false;
            }
        }

        $rows[$index]['status']       = $newStatus;
        $rows[$index]['decided_by']   = (int)$user['id'];
        $rows[$index]['decided_at']   = date('Y-m-d H:i:s');
        $rows[$index]['decision_note'] = $note;
        $rows[$index]['updated_at']   = date('Y-m-d H:i:s');

        $saved = true;
        return true;
    }

    return false;
});

if (!$result['ok']) {
    set_flash('The decision could not be saved. Please try again.', 'danger');
} elseif (!$saved) {
    set_flash($reason !== '' ? $reason : 'This requisition can no longer be decided.', 'warning');
} else {
    set_flash('Requisition #' . $id . ' was ' . $word . '.');
}

redirect('purchase-orders/requisition-view.php?id=' . $id);
