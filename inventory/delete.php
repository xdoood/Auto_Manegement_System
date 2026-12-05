<?php
// inventory/delete.php — delete an inventory item.
// Deletion only happens on POST with a valid CSRF token, never from a link.
require '../includes/config.php';
require_area('inventory_edit');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    set_flash('Use the Delete button to remove an item.', 'warning');
    redirect('inventory/index.php');
}

csrf_check();

$id = post_string('id');
$id = ctype_digit($id) ? (int)$id : 0;

$removedName = '';
$found       = false;

$result = update_json('inventory.json', function (&$items) use ($id, &$removedName, &$found) {
    foreach ($items as $index => $item) {
        if ((int)$item['id'] === $id) {
            $removedName = $item['name'];
            $found = true;
            unset($items[$index]);
            break;
        }
    }

    if (!$found) {
        return false;
    }

    // Re-index the list so the JSON stays a clean array.
    $items = array_values($items);
    return true;
});

if (!$result['ok']) {
    set_flash('The item could not be deleted. Please try again.', 'danger');
} elseif (!$found) {
    set_flash('That item no longer exists.', 'warning');
} else {
    set_flash('Item "' . $removedName . '" has been deleted.');
}

redirect('inventory/index.php');
