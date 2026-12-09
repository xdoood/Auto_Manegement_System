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

$result = db_issue_purchase_order($id, (int)$user['id'], $issueInput, $snapshotInput);
if (!$result['ok']) {
    set_flash($result['error'] ?? 'The parts could not be issued.', 'warning');
} else {
    set_flash('Stock issued. Purchase order #' . $id . ' is now "' . $result['value'] . '".');
}

redirect('purchase-orders/order-view.php?id=' . $id);
