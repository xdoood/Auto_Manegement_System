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

$action   = post_string('action');
$note     = trim(post_string('decision_note'));
$statuses = ['approve' => 'Approved', 'reject' => 'Rejected', 'cancel' => 'Cancelled'];

if (!isset($statuses[$action])) {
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

$status = $statuses[$action];
$result = db_decide_requisition($id, (int)$user['id'], $status, $note);

if (!$result['ok']) {
    if (isset($result['error'])) {
        set_flash($result['error'], 'warning');
    } else {
        set_flash('The decision could not be saved. Please try again.', 'danger');
    }
} elseif (!$result['value']) {
    http_response_code(404);
    exit('Requisition not found.');
} else {
    set_flash('Requisition #' . $id . ' was ' . strtolower($status) . '.');
}

redirect('purchase-orders/requisition-view.php?id=' . $id);
