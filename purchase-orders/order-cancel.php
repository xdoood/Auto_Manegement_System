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

$result = db_cancel_purchase_order($id, $user, $reason);
if (!$result['ok']) {
    set_flash($result['error'] ?? 'The purchase order could not be cancelled.', 'warning');
} elseif (!$result['value']) {
    set_flash('The order was cancelled, but the requisition could not be reopened automatically.', 'warning');
} else {
    set_flash('Purchase order #' . $id . ' was cancelled. The requisition is approved again for the outstanding quantity.');
}

redirect('purchase-orders/order-view.php?id=' . $id);
