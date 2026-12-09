<?php
// inventory/restore.php — bring an archived item back into the catalogue.
// Restoring does not add stock; use an owner stock adjustment for that.
require '../includes/config.php';
require_area('inventory_edit');
require_role('owner');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    set_flash('Use the Restore button to bring an item back.', 'warning');
    redirect('inventory/index.php');
}

csrf_check();

$id = post_string('id');
$id = ctype_digit($id) ? (int)$id : 0;

$pdo=db(); $pdo->beginTransaction();
try { $item=db_one('SELECT id,status FROM inventory WHERE id=? FOR UPDATE',[$id]);
    if (!$item || $item['status'] !== 'archived') throw new RuntimeException('The item could not be restored.');
    db_run('UPDATE inventory SET status="active", archived_at=NULL, archived_by=NULL WHERE id=?',[$id]); $pdo->commit(); $result=['ok'=>true,'error'=>''];
} catch (Throwable $e) { if($pdo->inTransaction())$pdo->rollBack(); $result=['ok'=>false,'error'=>$e->getMessage()]; }

if (!$result['ok']) {
    set_flash($result['error'] ?? 'The item could not be restored.', 'warning');
} else {
    set_flash('Item restored. Add stock with an owner adjustment if needed.');
}

redirect('inventory/index.php');
