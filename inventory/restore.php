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

$result = with_stock_lock(function () use ($id) {
    $restored = false;

    $update = update_json('inventory.json', function (&$rows) use ($id, &$restored) {
        foreach ($rows as $index => $row) {
            if ((int)($row['id'] ?? 0) !== $id) {
                continue;
            }
            if (($row['status'] ?? 'active') !== 'archived') {
                return false;
            }

            $rows[$index]['status'] = 'active';
            unset($rows[$index]['archived_at'], $rows[$index]['archived_by']);
            $restored = true;
            return true;
        }
        return false;
    });

    if (!$update['ok'] || !$restored) {
        return ['ok' => false, 'error' => 'The item could not be restored.'];
    }

    return ['ok' => true, 'error' => ''];
});

if (!$result['ok']) {
    set_flash($result['error'] ?? 'The item could not be restored.', 'warning');
} else {
    set_flash('Item restored. Add stock with an owner adjustment if needed.');
}

redirect('inventory/index.php');
