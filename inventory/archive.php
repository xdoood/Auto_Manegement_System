<?php
// inventory/archive.php: retire an item without deleting it.
require '../includes/config.php';
require_area('inventory_edit');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
  set_flash('Use the Archive button to retire an item.', 'warning');
  redirect('inventory/index.php');
}
csrf_check();

$user = current_user();
$id   = post_string('id');
$id   = ctype_digit($id) ? (int)$id : 0;

$pdo   = db();
$error = '';
$pdo->beginTransaction();

try {
  $item = db_one('SELECT * FROM inventory WHERE id = ? FOR UPDATE', [$id]);
  if (!$item) {
    throw new RuntimeException('Item not found.');
  }
  if ($item['status'] === 'archived') {
    throw new RuntimeException('This item is already archived.');
  }

  $quantity = (int)$item['quantity'];
  if ($user['role'] === 'manager' && $quantity > 0) {
    throw new RuntimeException('A manager can only archive an item with zero stock.');
  }

  // Still needed by an open requisition?
  $open = db_one(
    "SELECT r.id FROM purchase_requisitions r
         JOIN requisition_items i ON i.requisition_id = r.id
         WHERE r.status IN ('Pending','Approved') AND i.item_id = ?
         GROUP BY r.id
         HAVING SUM(i.quantity) > (SELECT COALESCE(SUM(ABS(m.quantity)), 0) FROM stock_movements m
             WHERE m.type = 'issue' AND m.requisition_id = r.id AND m.item_id = ?)
         LIMIT 1",
    [$id, $id]
  );
  if ($open) {
    throw new RuntimeException('This item is still needed by requisition #' . $open['id'] . '.');
  }

  // Still needed by an open purchase order?
  $open = db_one(
    "SELECT o.id FROM purchase_orders o
         JOIN purchase_order_items i ON i.purchase_order_id = o.id
         WHERE o.status IN ('Pending','Partially Issued') AND i.item_id = ?
         GROUP BY o.id
         HAVING SUM(i.quantity) > (SELECT COALESCE(SUM(ABS(m.quantity)), 0) FROM stock_movements m
             WHERE m.type = 'issue' AND m.purchase_order_id = o.id AND m.item_id = ?)
         LIMIT 1",
    [$id, $id]
  );
  if ($open) {
    throw new RuntimeException('This item is still needed by purchase order #' . $open['id'] . '.');
  }

  // Write off the remaining stock.
  if ($quantity > 0) {
    db_run(
      'INSERT INTO stock_movements (type, item_id, item_name, quantity, quantity_before, quantity_after,
             reference_type, reference_id, user_id, `date`, created_at, note) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)',
      [
        'write_off',
        $id,
        $item['name'],
        -$quantity,
        $quantity,
        0,
        'inventory_item',
        $id,
        $user['id'],
        date('Y-m-d'),
        date('Y-m-d H:i:s'),
        'Remaining stock written off when the item was archived'
      ]
    );
  }

  db_run(
    "UPDATE inventory SET status = 'archived', quantity = 0, archived_at = ?, archived_by = ? WHERE id = ?",
    [date('Y-m-d H:i:s'), $user['id'], $id]
  );
  $pdo->commit();
} catch (Throwable $e) {
  $pdo->rollBack();
  $error = $e instanceof RuntimeException && !($e instanceof PDOException)
    ? $e->getMessage() : 'The item could not be archived.';
}

set_flash($error ?: 'Item was archived. Its history is kept.', $error ? 'warning' : 'success');
redirect('inventory/index.php');
