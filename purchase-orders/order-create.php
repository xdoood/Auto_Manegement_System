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

$result = db_create_purchase_order($id, (int)$user['id']);
if (!$result['ok']) {
    set_flash($result['error'] ?? 'The purchase order could not be created.', 'warning');
    redirect('purchase-orders/requisition-view.php?id=' . $id);
}

$orderId = $result['value'];
set_flash('Purchase order #' . $orderId . ' was created. Issue the parts when they are handed out.');
redirect('purchase-orders/order-view.php?id=' . $orderId);
