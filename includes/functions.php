<?php
// includes/functions.php
// Small helper functions used by every page.

// ---- URLs --------------------------------------------------------------
// Build a full link so pages inside sub-folders still work.
function url($path = '')
{
    return APP_URL . '/' . ltrim($path, '/');
}

// Send the browser to another page and stop the script.
function redirect($path)
{
    header('Location: ' . url($path));
    exit;
}

// ---- HTML escaping -----------------------------------------------------
// Always use this when printing user data inside HTML.
function e($value)
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

// Make sure PHP errors are logged but never printed in the response,
// so file paths and stack traces stay out of the browser.
function hide_php_errors()
{
    ini_set('display_errors', '0');
    ini_set('log_errors', '1');
}
hide_php_errors();

// ---- JSON storage helpers (temporary "database") -----------------------

// Stop the request when a data file cannot be read correctly.
// We must never continue with an empty array, because that would look
// like "the database is empty" and could silently overwrite real data.
function json_storage_fail($message)
{
    error_log($message);
    http_response_code(500);
    exit('Storage error. The data file could not be read. Please contact the administrator.');
}

// Read a JSON file and return it as an array.
// A missing file is normal (nothing saved yet) and returns [].
function read_json($file)
{
    $path = DATA_PATH . '/' . $file;

    if (!file_exists($path)) {
        return [];
    }

    // Shared lock: other readers may read, writers must wait.
    $handle = @fopen($path, 'r');
    if ($handle === false) {
        json_storage_fail('read_json: could not open ' . $path);
    }

    flock($handle, LOCK_SH);

    $content = '';
    while (!feof($handle)) {
        $chunk = fread($handle, 8192);
        if ($chunk === false) {
            flock($handle, LOCK_UN);
            fclose($handle);
            json_storage_fail('read_json: read error in ' . $path);
        }
        $content .= $chunk;
    }

    flock($handle, LOCK_UN);
    fclose($handle);

    $data = json_decode($content, true);

    if (json_last_error() !== JSON_ERROR_NONE) {
        json_storage_fail('read_json: invalid JSON in ' . $path . ' - ' . json_last_error_msg());
    }

    if (!is_array($data)) {
        json_storage_fail('read_json: JSON root is not an array in ' . $path);
    }

    return $data;
}

// Write an array back to a JSON file.
// Returns true on success, false on failure.
function write_json($file, $data)
{
    $path = DATA_PATH . '/' . $file;

    $json = json_encode($data, JSON_PRETTY_PRINT);
    if ($json === false) {
        error_log('write_json: could not encode data for ' . $path . ' - ' . json_last_error_msg());
        return false;
    }

    // Exclusive lock: no other read/write happens while we write.
    $result = @file_put_contents($path, $json, LOCK_EX);

    if ($result === false) {
        error_log('write_json: could not write ' . $path);
        return false;
    }

    return true;
}

// Read-modify-write one JSON file while holding a single exclusive lock.
//
// $file      - file name inside data/
// $modifier  - function that receives the current records by reference and
//              returns true when the file should be saved, false to cancel.
//
// Returns ['ok' => bool, 'error' => string|null].
// The lock is held from read to write, so two requests cannot overwrite
// each other's changes or allocate the same id.
function update_json($file, $modifier)
{
    $path = DATA_PATH . '/' . $file;

    // 'c+' creates the file if missing, and lets us read and write.
    $handle = @fopen($path, 'c+');
    if ($handle === false) {
        error_log('update_json: could not open ' . $path);
        return ['ok' => false, 'error' => 'storage'];
    }

    if (!flock($handle, LOCK_EX)) {
        fclose($handle);
        error_log('update_json: could not lock ' . $path);
        return ['ok' => false, 'error' => 'storage'];
    }

    // ---- read (inside the lock) ---------------------------------------
    $content = '';
    while (!feof($handle)) {
        $chunk = fread($handle, 8192);
        if ($chunk === false) {
            flock($handle, LOCK_UN);
            fclose($handle);
            error_log('update_json: read error in ' . $path);
            return ['ok' => false, 'error' => 'storage'];
        }
        $content .= $chunk;
    }

    // An empty file is only valid when the file is new (size 0).
    $records = [];
    if (trim($content) !== '') {
        $decoded = json_decode($content, true);

        if (json_last_error() !== JSON_ERROR_NONE || !is_array($decoded)) {
            // Never treat corrupt data as an empty database.
            flock($handle, LOCK_UN);
            fclose($handle);
            error_log('update_json: invalid JSON in ' . $path . ' - ' . json_last_error_msg());
            return ['ok' => false, 'error' => 'storage'];
        }

        $records = $decoded;
    }

    // ---- modify (inside the lock) -------------------------------------
    $result = $modifier($records);
    if ($result !== true) {
        // Cancelled by the modifier. Nothing is written.
        flock($handle, LOCK_UN);
        fclose($handle);
        return ['ok' => true, 'error' => null];
    }

    // ---- write (inside the lock) --------------------------------------
    $json = json_encode($records, JSON_PRETTY_PRINT);
    if ($json === false) {
        flock($handle, LOCK_UN);
        fclose($handle);
        error_log('update_json: could not encode ' . $path);
        return ['ok' => false, 'error' => 'storage'];
    }

    if (!rewind($handle)) {
        flock($handle, LOCK_UN);
        fclose($handle);
        error_log('update_json: could not rewind ' . $path);
        return ['ok' => false, 'error' => 'storage'];
    }

    // Cut the old content, otherwise leftovers stay after the new JSON.
    if (!ftruncate($handle, 0)) {
        flock($handle, LOCK_UN);
        fclose($handle);
        error_log('update_json: could not truncate ' . $path);
        return ['ok' => false, 'error' => 'storage'];
    }

    $written = fwrite($handle, $json);
    if ($written === false || $written !== strlen($json)) {
        flock($handle, LOCK_UN);
        fclose($handle);
        error_log('update_json: short write in ' . $path);
        return ['ok' => false, 'error' => 'storage'];
    }

    fflush($handle);

    flock($handle, LOCK_UN);
    fclose($handle);

    return ['ok' => true, 'error' => null];
}

// ---- CSRF token -------------------------------------------------------
function csrf_token()
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(16));
    }
    return $_SESSION['csrf'];
}

// Stop the request if the submitted token does not match.
// Both tokens must exist and be non-empty before we compare them.
function csrf_check()
{
    $sessionToken = $_SESSION['csrf'] ?? '';
    $postedToken  = $_POST['csrf'] ?? '';

    $valid = is_string($sessionToken) && $sessionToken !== ''
             && is_string($postedToken) && $postedToken !== ''
             && hash_equals($sessionToken, $postedToken);

    if (!$valid) {
        http_response_code(403);
        exit('Invalid request. Please go back and try again.');
    }
}

// ---- Records -----------------------------------------------------------
// Read a POST field as a plain string.
// A missing value, or an array sent by an attacker (e.g. "username[]=x"),
// returns '' so string functions never receive the wrong type.
function post_string($key)
{
    $value = $_POST[$key] ?? '';
    return is_string($value) ? $value : '';
}

// Find one record by its "id" field. Returns null when not found.
function find_by_id($records, $id)
{
    foreach ($records as $record) {
        if ((int)$record['id'] === (int)$id) {
            return $record;
        }
    }
    return null;
}

// Next free numeric id for a list of records (1 when the list is empty).
function next_id($records)
{
    $max = 0;
    foreach ($records as $record) {
        $id = (int)($record['id'] ?? 0);
        if ($id > $max) {
            $max = $id;
        }
    }
    return $max + 1;
}

// ---- Roles -------------------------------------------------------------
// All roles in the system. Used for validation and for display labels.
function all_roles()
{
    return ['owner', 'manager', 'admin', 'engineer', 'technical', 'customer'];
}

// Turn "technical" into "Technical Employee" for display.
function role_label($role)
{
    $labels = [
        'owner'     => 'Owner',
        'manager'   => 'Manager',
        'admin'     => 'Admin',
        'engineer'  => 'Engineer',
        'technical' => 'Technical Employee',
        'customer'  => 'Customer',
    ];

    return $labels[$role] ?? ucfirst((string)$role);
}

// ---- Display helpers ---------------------------------------------------
// Format a number as money, e.g. 1234.5 -> "1,234.50 EGP".
function money($amount)
{
    return number_format((float)$amount, 2) . ' EGP';
}

// Count records where $field equals $value.
function count_where($records, $field, $value)
{
    $total = 0;
    foreach ($records as $record) {
        if (($record[$field] ?? null) === $value) {
            $total++;
        }
    }
    return $total;
}

// Sum one numeric field over a list of records.
function sum_field($records, $field)
{
    $total = 0;
    foreach ($records as $record) {
        $total += (float)($record[$field] ?? 0);
    }
    return $total;
}

// Stock status of an inventory item: out, low or ok.
function stock_status($item)
{
    if (($item['status'] ?? 'active') === 'archived') {
        return 'archived';
    }

    $quantity = (int)($item['quantity'] ?? 0);
    $minimum  = (int)($item['min_stock'] ?? 0);

    if ($quantity <= 0) {
        return 'out';
    }
    if ($quantity <= $minimum) {
        return 'low';
    }
    return 'ok';
}

// Human label for a stock status.
function stock_label($status)
{
    $labels = [
        'ok'       => 'Available',
        'low'      => 'Low Stock',
        'out'      => 'Out of Stock',
        'archived' => 'Archived',
    ];
    return $labels[$status] ?? 'Unknown';
}

// How many active inventory items are at or below their minimum stock level.
function count_low_stock($items)
{
    $total = 0;
    foreach ($items as $item) {
        if (($item['status'] ?? 'active') === 'archived') {
            continue;
        }
        if (stock_status($item) !== 'ok') {
            $total++;
        }
    }
    return $total;
}

// Only the items that are not archived.
function active_items($items)
{
    $active = [];
    foreach ($items as $item) {
        if (($item['status'] ?? 'active') !== 'archived') {
            $active[] = $item;
        }
    }
    return $active;
}

// Group records by one field, e.g. count job orders per status.
function count_by($records, $field)
{
    $totals = [];
    foreach ($records as $record) {
        $key = $record[$field] ?? 'Unknown';
        $totals[$key] = ($totals[$key] ?? 0) + 1;
    }
    return $totals;
}

// Turn a list of records into ["id" => record] for quick lookups.
function index_by_id($records)
{
    $map = [];

    foreach ($records as $record) {
        if (is_array($record)) {
            $map[(int)($record['id'] ?? 0)] = $record;
        }
    }

    return $map;
}

// "Toyota Corolla · ABC-123" for display.
function car_label($car)
{
    if (!is_array($car)) {
        return 'Unknown vehicle';
    }

    $label = trim(($car['brand'] ?? '') . ' ' . ($car['model'] ?? ''));
    $plate = trim((string)($car['plate_number'] ?? ''));

    if ($plate !== '') {
        $label .= ($label !== '' ? ' · ' : '') . $plate;
    }

    return $label !== '' ? $label : 'Unknown vehicle';
}

// Shorten long text so it fits in a table cell.
function shorten($text, $limit = 60)
{
    $text = trim((string)$text);

    if (mb_strlen($text) <= $limit) {
        return $text;
    }

    return mb_substr($text, 0, $limit - 1) . '…';
}

// ---- Job order workflow ------------------------------------------------
// The statuses a job order moves through, in order.
function job_statuses()
{
    return ['Open', 'Assigned', 'In Progress', 'Waiting for Engineer Review', 'Approved', 'Completed'];
}

// Statuses a purchase requisition (PR) can have.
function requisition_statuses()
{
    return ['Pending', 'Approved', 'Rejected', 'Converted', 'Cancelled'];
}

// Statuses a purchase order (PO) can have.
function po_statuses()
{
    return ['Pending', 'Partially Issued', 'Issued', 'Cancelled'];
}

// The only approval request type in this phase.
function approval_types()
{
    return ['stock_adjustment' => 'Stock quantity adjustment'];
}

// Check the plain fields of the job order form.
// Returns [$clean, $errors]. The customer, car and technician records are
// looked up by the page, because that needs the data files.
function validate_job_order($input)
{
    $clean = [
        'customer_id'   => trim((string)($input['customer_id'] ?? '')),
        'car_id'        => trim((string)($input['car_id'] ?? '')),
        'complaint'     => trim((string)($input['complaint'] ?? '')),
        'date'          => trim((string)($input['date'] ?? '')),
        'technician_id' => trim((string)($input['technician_id'] ?? '')),
    ];

    $errors = [];

    if (!ctype_digit($clean['customer_id'])) {
        $errors['customer_id'] = 'Choose a customer.';
    }

    if (!ctype_digit($clean['car_id'])) {
        $errors['car_id'] = 'Choose the customer\'s vehicle.';
    }

    if (mb_strlen($clean['complaint']) < 10) {
        $errors['complaint'] = 'Describe the complaint in at least 10 characters.';
    } elseif (mb_strlen($clean['complaint']) > 500) {
        $errors['complaint'] = 'Complaint must not be more than 500 characters.';
    }

    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $clean['date'])) {
        $errors['date'] = 'Enter a valid date (YYYY-MM-DD).';
    } else {
        $check = DateTime::createFromFormat('Y-m-d', $clean['date']);

        if (!$check || $check->format('Y-m-d') !== $clean['date']) {
            $errors['date'] = 'Enter a real calendar date.';
        } elseif ($clean['date'] > date('Y-m-d')) {
            $errors['date'] = 'The date cannot be in the future.';
        }
    }

    if ($clean['technician_id'] !== '' && !ctype_digit($clean['technician_id'])) {
        $errors['technician_id'] = 'Choose a valid technical employee.';
    }

    return [$clean, $errors];
}

// Check the plain fields of the technical report form.
function validate_report($input)
{
    $clean = [
        'examination_results' => trim((string)($input['examination_results'] ?? '')),
        'problems'            => trim((string)($input['problems'] ?? '')),
        'repairs'             => trim((string)($input['repairs'] ?? '')),
        'notes'               => trim((string)($input['notes'] ?? '')),
    ];

    $errors = [];

    if (mb_strlen($clean['examination_results']) < 10) {
        $errors['examination_results'] = 'Describe the examination in at least 10 characters.';
    } elseif (mb_strlen($clean['examination_results']) > 2000) {
        $errors['examination_results'] = 'Examination results must not be more than 2000 characters.';
    }

    if (mb_strlen($clean['problems']) < 5) {
        $errors['problems'] = 'List the problems found.';
    } elseif (mb_strlen($clean['problems']) > 2000) {
        $errors['problems'] = 'Problems must not be more than 2000 characters.';
    }

    if (mb_strlen($clean['repairs']) < 5) {
        $errors['repairs'] = 'Describe the repairs needed.';
    } elseif (mb_strlen($clean['repairs']) > 2000) {
        $errors['repairs'] = 'Repairs must not be more than 2000 characters.';
    }

    if (mb_strlen($clean['notes']) > 1000) {
        $errors['notes'] = 'Notes must not be more than 1000 characters.';
    }

    return [$clean, $errors];
}

// Pick a quiet pill colour for any status text.
function pill_class($status)
{
    $status = strtolower(trim((string)$status));

    if (in_array($status, ['completed', 'issued', 'approved', 'active', 'ok', 'available'], true)) {
        return 'pill-ok';
    }
    if (in_array($status, ['pending', 'waiting for engineer review', 'low', 'low stock', 'assigned',
                           'partially issued', 'executing', 'returned for revision'], true)) {
        return 'pill-warn';
    }
    if (in_array($status, ['rejected', 'cancelled', 'inactive', 'archived', 'out', 'out of stock'], true)) {
        return 'pill-bad';
    }
    if (in_array($status, ['in progress', 'open', 'converted'], true)) {
        return 'pill-info';
    }

    return 'pill-neutral';
}

// Validate and clean an inventory form. Returns [cleaned, errors].
function validate_item($input)
{
    $item = [
        'name'        => trim($input['name'] ?? ''),
        'description' => trim($input['description'] ?? ''),
        'quantity'    => trim($input['quantity'] ?? ''),
        'unit_price'  => trim($input['unit_price'] ?? ''),
        'min_stock'   => trim($input['min_stock'] ?? ''),
    ];

    $errors = [];

    if (mb_strlen($item['name']) < 3) {
        $errors['name'] = 'Item name must be at least 3 characters.';
    } elseif (mb_strlen($item['name']) > 60) {
        $errors['name'] = 'Item name must not be more than 60 characters.';
    }

    if (mb_strlen($item['description']) > 200) {
        $errors['description'] = 'Description must not be more than 200 characters.';
    }

    if ($item['quantity'] === '' || !ctype_digit($item['quantity'])) {
        $errors['quantity'] = 'Quantity must be a whole number (0 or more).';
    } elseif ((int)$item['quantity'] > 100000) {
        $errors['quantity'] = 'Quantity looks too large.';
    }

    if ($item['unit_price'] === '' || !is_numeric($item['unit_price'])) {
        $errors['unit_price'] = 'Unit price must be a number.';
    } elseif ((float)$item['unit_price'] < 0) {
        $errors['unit_price'] = 'Unit price cannot be negative.';
    }

    if ($item['min_stock'] === '' || !ctype_digit($item['min_stock'])) {
        $errors['min_stock'] = 'Minimum stock must be a whole number (0 or more).';
    }

    // Convert to the types stored in the JSON file.
    $item['quantity']   = (int)$item['quantity'];
    $item['unit_price'] = round((float)$item['unit_price'], 2);
    $item['min_stock']  = (int)$item['min_stock'];

    return [$item, $errors];
}

// ---- Legacy JSON stock code retained only as disabled compatibility text.
if (false) {
// Every operation that changes inventory.quantity uses the same lock file.
// The lock is always taken BEFORE any update_json() file lock, so there is
// only one lock order in the whole application.

function legacy_with_stock_lock(callable $work)
{
    $handle = @fopen(DATA_PATH . '/.stock.lock', 'c+');

    if ($handle === false) {
        return ['ok' => false, 'errors' => ['The stock lock file could not be opened.'], 'applied' => 0];
    }

    if (!flock($handle, LOCK_EX)) {
        fclose($handle);
        return ['ok' => false, 'errors' => ['The stock lock could not be acquired.'], 'applied' => 0];
    }

    $result = $work();

    flock($handle, LOCK_UN);
    fclose($handle);

    if (!is_array($result)) {
        return ['ok' => false, 'errors' => ['The stock operation returned no result.'], 'applied' => 0];
    }

    return $result;
}

// Apply every movement that was written but not yet applied.
// Fails closed: if any movement is invalid, nothing is written at all.
// MUST be called while the stock lock is held.
function legacy_reconcile_locked()
{
    $movements = get_movements();
    $inventory = get_inventory();

    $itemsById = index_by_id($inventory);

    $quantity = [];
    $lastId   = [];
    foreach ($inventory as $item) {
        $id = (int)($item['id'] ?? 0);
        $quantity[$id] = (int)($item['quantity'] ?? 0);
        $lastId[$id]   = (int)($item['last_movement_id'] ?? 0);
    }

    // Pending movements, oldest id first.
    $pending = [];
    foreach ($movements as $index => $movement) {
        if (empty($movement['applied'])) {
            $pending[] = $index;
        }
    }
    usort($pending, function ($a, $b) use ($movements) {
        return (int)$movements[$a]['id'] <=> (int)$movements[$b]['id'];
    });

    // ---- Validation pass (no writes) ----------------------------------
    $errors = [];
    $simQuantity = $quantity;
    $simLast     = $lastId;

    foreach ($pending as $index) {
        $movement   = $movements[$index];
        $movementId = (int)($movement['id'] ?? 0);
        $itemId     = (int)($movement['item_id'] ?? 0);

        if (!isset($itemsById[$itemId])) {
            $errors[] = 'Movement #' . $movementId . ' points at item #' . $itemId . ', which does not exist.';
            continue;
        }

        if (($itemsById[$itemId]['status'] ?? 'active') === 'archived') {
            $errors[] = 'Movement #' . $movementId . ' points at archived item #' . $itemId . '.';
            continue;
        }

        // Already included in the stored quantity: only the flag is missing.
        if ($movementId <= $simLast[$itemId]) {
            continue;
        }

        $simQuantity[$itemId] += (int)($movement['quantity'] ?? 0);

        if ($simQuantity[$itemId] < 0) {
            $errors[] = 'Movement #' . $movementId . ' would take item #' . $itemId
                      . ' below zero (' . $simQuantity[$itemId] . ').';
            continue;
        }

        $simLast[$itemId] = $movementId;
    }

    if ($errors) {
        return ['ok' => false, 'errors' => $errors, 'applied' => 0];
    }

    // ---- Apply pass ---------------------------------------------------
    $applied          = 0;
    $inventoryChanged = false;
    $ledgerChanged    = false;

    foreach ($pending as $index) {
        $movement   = $movements[$index];
        $movementId = (int)($movement['id'] ?? 0);
        $itemId     = (int)($movement['item_id'] ?? 0);

        // The stored quantity already contains this movement.
        if ($movementId <= $lastId[$itemId]) {
            $movements[$index]['applied'] = true;
            $ledgerChanged = true;
            continue;
        }

        $before = $quantity[$itemId];
        $after  = $before + (int)($movement['quantity'] ?? 0);

        $quantity[$itemId] = $after;
        $lastId[$itemId]   = $movementId;

        $movements[$index]['quantity_before'] = $before;
        $movements[$index]['quantity_after']  = $after;
        $movements[$index]['applied']         = true;

        $inventoryChanged = true;
        $ledgerChanged    = true;
        $applied++;
    }

    if ($inventoryChanged) {
        foreach ($inventory as $index => $item) {
            $id = (int)($item['id'] ?? 0);
            $inventory[$index]['quantity']         = $quantity[$id];
            $inventory[$index]['last_movement_id'] = $lastId[$id];
        }

        if (!write_json('inventory.json', $inventory)) {
            // Flags stay unapplied; the next reconcile tries again.
            return ['ok' => false, 'errors' => ['The inventory file could not be written.'], 'applied' => 0];
        }
    }

    if ($ledgerChanged && !write_json('stock_movements.json', $movements)) {
        return ['ok' => false, 'errors' => ['The stock ledger could not be written.'], 'applied' => 0];
    }

    return ['ok' => true, 'errors' => [], 'applied' => $applied];
}

// Write new movements, then change the inventory and mark them applied.
// MUST be called while the stock lock is held.
function legacy_apply_stock_changes_locked($changes)
{
    $reconcile = reconcile_locked();
    if (!$reconcile['ok']) {
        return $reconcile;
    }

    $inventory = get_inventory();
    $ledger    = get_movements();

    $itemsById = index_by_id($inventory);

    $knownKeys = [];
    foreach ($ledger as $movement) {
        $knownKeys[(string)($movement['key'] ?? '')] = true;
    }

    $quantity = [];
    $lastId   = [];
    foreach ($inventory as $item) {
        $id = (int)($item['id'] ?? 0);
        $quantity[$id] = (int)($item['quantity'] ?? 0);
        $lastId[$id]   = (int)($item['last_movement_id'] ?? 0);
    }

    $errors   = [];
    $newRows  = [];
    $usedKeys = [];
    $nextId   = next_id($ledger);

    foreach ($changes as $change) {
        $itemId = (int)($change['item_id'] ?? 0);
        $type   = (string)($change['type'] ?? '');
        $delta  = (int)($change['quantity'] ?? 0);
        $key    = (string)($change['key'] ?? '');

        if (!in_array($type, ['opening', 'issue', 'adjustment', 'write_off'], true)) {
            $errors[] = 'Unknown stock movement type.';
            continue;
        }

        if (!isset($itemsById[$itemId])) {
            $errors[] = 'Stock item #' . $itemId . ' no longer exists.';
            continue;
        }

        if (($itemsById[$itemId]['status'] ?? 'active') === 'archived') {
            $errors[] = 'Stock item "' . $itemsById[$itemId]['name'] . '" is archived.';
            continue;
        }

        $movementId = $nextId;

        if ($key === '') {
            $key = $type . ':' . $itemId . ':' . $movementId;
        }

        if (isset($knownKeys[$key]) || isset($usedKeys[$key])) {
            $errors[] = 'Duplicate stock movement key "' . $key . '".';
            continue;
        }

        $before = $quantity[$itemId];
        $after  = $before + $delta;

        if ($after < 0) {
            $errors[] = 'Item "' . $itemsById[$itemId]['name'] . '" would go below zero.';
            continue;
        }

        $row = [
            'id'              => $movementId,
            'key'             => $key,
            'type'            => $type,
            'item_id'         => $itemId,
            'item_name'       => $itemsById[$itemId]['name'],
            'quantity'        => $delta,
            'quantity_before' => $before,
            'quantity_after'  => $after,
            'reference_type'  => (string)($change['reference_type'] ?? ''),
            'reference_id'    => (int)($change['reference_id'] ?? 0),
            'user_id'         => isset($change['user_id']) ? (int)$change['user_id'] : null,
            'date'            => date('Y-m-d'),
            'created_at'      => date('Y-m-d H:i:s'),
            'applied'         => false,
            'note'            => (string)($change['note'] ?? ''),
        ];

        // Optional links kept on the movement for history pages.
        foreach (['requisition_id', 'purchase_order_id', 'job_order_id', 'report_id', 'issue_id', 'approval_id'] as $field) {
            if (array_key_exists($field, $change)) {
                $row[$field] = (int)$change[$field];
            }
        }

        $quantity[$itemId] = $after;
        $lastId[$itemId]   = $movementId;
        $usedKeys[$key]    = true;
        $newRows[]         = $row;
        $nextId++;
    }

    if ($errors) {
        return ['ok' => false, 'errors' => $errors, 'movement_ids' => []];
    }

    if (!$newRows) {
        return ['ok' => true, 'errors' => [], 'movement_ids' => []];
    }

    // 1. Ledger rows first, marked as not applied.
    $ledgerWithNew = array_merge($ledger, $newRows);

    if (!write_json('stock_movements.json', $ledgerWithNew)) {
        return ['ok' => false, 'errors' => ['The stock ledger could not be written.'], 'movement_ids' => []];
    }

    // 2. New quantities and high-water marks in one inventory write.
    foreach ($inventory as $index => $item) {
        $id = (int)($item['id'] ?? 0);
        $inventory[$index]['quantity']         = $quantity[$id];
        $inventory[$index]['last_movement_id'] = $lastId[$id];
    }

    if (!write_json('inventory.json', $inventory)) {
        return ['ok' => false, 'errors' => ['The inventory file could not be written; the movements stay pending.'], 'movement_ids' => []];
    }

    // 3. Mark the new rows as applied (only after the quantity is stored).
    $newIds = [];
    foreach ($newRows as $row) {
        $newIds[(int)$row['id']] = true;
    }

    $movementIds = [];
    foreach ($ledgerWithNew as $index => $movement) {
        $id = (int)($movement['id'] ?? 0);
        if (isset($newIds[$id])) {
            $ledgerWithNew[$index]['applied'] = true;
            $movementIds[] = $id;
        }
    }

    write_json('stock_movements.json', $ledgerWithNew);

    return ['ok' => true, 'errors' => [], 'movement_ids' => $movementIds];
}

// Convenience wrapper that takes the lock for a single stock change.
function legacy_apply_stock_changes($changes)
{
    return with_stock_lock(function () use ($changes) {
        return apply_stock_changes_locked($changes);
    });
}
}

// Purchase-order callers retain their existing callback contract, while the
// SQL stock implementation in db.php owns the actual transaction.
function with_stock_lock(callable $work)
{
    $pdo = db();
    $started = !$pdo->inTransaction();
    if ($started) {
        $pdo->beginTransaction();
    }

    try {
        $result = $work();
        if (!is_array($result)) {
            throw new RuntimeException('The stock operation returned no result.');
        }
        if ($started) {
            $pdo->commit();
        }
        return $result;
    } catch (Throwable $e) {
        if ($started && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        return ['ok' => false, 'errors' => [$e->getMessage()], 'applied' => 0];
    }
}

function reconcile_locked()
{
    return ['ok' => true, 'errors' => [], 'applied' => 0];
}

// How many units of one item were actually issued for a PR.
function issued_for_requisition($movements, $requisitionId, $itemId = null)
{
    $total = 0;

    foreach ($movements as $movement) {
        if (($movement['type'] ?? '') !== 'issue' || empty($movement['applied'])) {
            continue;
        }
        if ((int)($movement['requisition_id'] ?? 0) !== (int)$requisitionId) {
            continue;
        }
        if ($itemId !== null && (int)($movement['item_id'] ?? 0) !== (int)$itemId) {
            continue;
        }

        $total += -1 * (int)($movement['quantity'] ?? 0);
    }

    return $total;
}

// How many units of one item were actually issued through a PO.
function issued_for_purchase_order($movements, $purchaseOrderId, $itemId = null)
{
    $total = 0;

    foreach ($movements as $movement) {
        if (($movement['type'] ?? '') !== 'issue' || empty($movement['applied'])) {
            continue;
        }
        if ((int)($movement['purchase_order_id'] ?? 0) !== (int)$purchaseOrderId) {
            continue;
        }
        if ($itemId !== null && (int)($movement['item_id'] ?? 0) !== (int)$itemId) {
            continue;
        }

        $total += -1 * (int)($movement['quantity'] ?? 0);
    }

    return $total;
}

// Work out a purchase order's status from its issued quantities.
// Used by order-issue.php and the Re-sync action so both agree exactly.
function purchase_order_status_from_ledger($order, $movements, $purchaseOrderId)
{
    $complete = true;
    $anyIssued = false;

    foreach (($order['items'] ?? []) as $line) {
        $itemId  = (int)($line['item_id'] ?? 0);
        $ordered = (int)($line['quantity'] ?? 0);
        $issued  = issued_for_purchase_order($movements, $purchaseOrderId, $itemId);

        if ($issued > 0) {
            $anyIssued = true;
        }

        if ($issued < $ordered) {
            $complete = false;
        }
    }

    if ($complete) {
        return 'Issued';
    }

    return $anyIssued ? 'Partially Issued' : 'Pending';
}

// Next issue number for one PO (1, 2, 3 ...).
function next_issue_number($movements, $purchaseOrderId)
{
    $max = 0;

    foreach ($movements as $movement) {
        if (($movement['type'] ?? '') !== 'issue') {
            continue;
        }
        if ((int)($movement['purchase_order_id'] ?? 0) !== (int)$purchaseOrderId) {
            continue;
        }

        $issueId = (int)($movement['issue_id'] ?? 0);
        if ($issueId > $max) {
            $max = $issueId;
        }
    }

    return $max + 1;
}

// One line of a PR by item id, or null.
function requisition_item($requisition, $itemId)
{
    foreach (($requisition['items'] ?? []) as $line) {
        if ((int)($line['item_id'] ?? 0) === (int)$itemId) {
            return $line;
        }
    }
    return null;
}

// Find the PR that belongs to a report.
function find_requisition_by_report($requisitions, $reportId)
{
    foreach ($requisitions as $requisition) {
        if ((int)($requisition['report_id'] ?? 0) === (int)$reportId) {
            return $requisition;
        }
    }
    return null;
}

// The PO that is still being worked on for a PR, or null.
function active_purchase_order_for($purchaseOrders, $requisitionId)
{
    foreach ($purchaseOrders as $order) {
        if ((int)($order['requisition_id'] ?? 0) !== (int)$requisitionId) {
            continue;
        }
        if (in_array($order['status'] ?? '', ['Pending', 'Partially Issued'], true)) {
            return $order;
        }
    }
    return null;
}

// All POs created from one PR, newest first.
function purchase_orders_for_requisition($purchaseOrders, $requisitionId)
{
    $matches = [];

    foreach ($purchaseOrders as $order) {
        if ((int)($order['requisition_id'] ?? 0) === (int)$requisitionId) {
            $matches[] = $order;
        }
    }

    usort($matches, function ($a, $b) {
        return (int)$b['id'] <=> (int)$a['id'];
    });

    return $matches;
}

// Total ledgered quantity per item (only movements that are applied).
function ledger_totals($movements)
{
    $totals = [];

    foreach ($movements as $movement) {
        if (empty($movement['applied'])) {
            continue;
        }
        $itemId = (int)($movement['item_id'] ?? 0);
        $totals[$itemId] = ($totals[$itemId] ?? 0) + (int)($movement['quantity'] ?? 0);
    }

    return $totals;
}

// How many movements are still waiting to be applied.
function pending_movement_count($movements)
{
    $total = 0;

    foreach ($movements as $movement) {
        if (empty($movement['applied'])) {
            $total++;
        }
    }

    return $total;
}

// Human readable approval type.
function approval_type_label($type)
{
    $types = approval_types();
    return $types[$type] ?? ucfirst((string)$type);
}

// ---- Phase 8: service history and maintenance reminders -----------------
// A vehicle's service history is not stored anywhere. It is built from the
// job orders that are really finished, so there is only one source of truth.

// The day a job order was closed. Older records have no completed_at.
function job_completed_date($order)
{
    $completedAt = trim((string)($order['completed_at'] ?? ''));

    if ($completedAt !== '') {
        return substr($completedAt, 0, 10);
    }

    return (string)($order['date'] ?? '');
}

// Only a Completed job order is a service record. Waiting for Engineer
// Review or Approved are not finished work and are never counted.
function service_history_for_car($carId, $jobOrders, $reports)
{
    // Reports are looked up by job order id.
    $reportsByJob = [];
    foreach ($reports as $report) {
        if (is_array($report)) {
            $reportsByJob[(int)($report['job_order_id'] ?? 0)] = $report;
        }
    }

    $records = [];

    foreach ($jobOrders as $order) {
        if (!is_array($order)) {
            continue;
        }
        if ((int)($order['car_id'] ?? 0) !== (int)$carId) {
            continue;
        }
        if (($order['status'] ?? '') !== 'Completed') {
            continue;
        }

        // A job can be closed without a technical report.
        $report = $reportsByJob[(int)($order['id'] ?? 0)] ?? null;

        $records[] = [
            'job_order_id'        => (int)($order['id'] ?? 0),
            'report_id'           => (int)($report['id'] ?? 0),
            'date'                => job_completed_date($order),
            'complaint'           => (string)($order['complaint'] ?? ''),
            'examination_results' => (string)($report['examination_results'] ?? ''),
            'problems'            => (string)($report['problems'] ?? ''),
            'repairs'             => (string)($report['repairs'] ?? ''),
            'spare_parts'         => is_array($report['spare_parts'] ?? null) ? $report['spare_parts'] : [],
            'notes'               => (string)($report['notes'] ?? ''),
            'technician_id'       => (int)($order['technician_id'] ?? 0),
        ];
    }

    // Newest first. Two jobs closed the same day fall back to the job id.
    usort($records, function ($a, $b) {
        $byDate = strcmp((string)$b['date'], (string)$a['date']);

        return $byDate !== 0 ? $byDate : ((int)$b['job_order_id'] <=> (int)$a['job_order_id']);
    });

    return $records;
}

// The date of the last finished service, or '' when there is none.
function last_service_date($records)
{
    $latest = '';

    foreach ($records as $record) {
        $date = (string)($record['date'] ?? '');
        if ($date !== '' && $date > $latest) {
            $latest = $date;
        }
    }

    return $latest;
}

// Add months to a date without the end-of-month surprise.
// 2026-08-31 + 6 months is 2027-02-28, not 2027-03-03.
function add_months($date, $months)
{
    $day = (int)substr((string)$date, 8, 2);
    if ($day < 1) {
        $day = 1;
    }

    // Add from the first of the month, then put the day back.
    $firstOfMonth = substr((string)$date, 0, 7) . '-01';
    $target       = strtotime('+' . (int)$months . ' months', strtotime($firstOfMonth));

    if ($target === false) {
        return (string)$date;
    }

    $daysInTarget = (int)date('t', $target);
    if ($day > $daysInTarget) {
        $day = $daysInTarget;
    }

    return date('Y-m', $target) . '-' . str_pad((string)$day, 2, '0', STR_PAD_LEFT);
}

// How often the vehicle should be serviced, in months.
// The default is 6. Anything outside 1-60 falls back to the default.
function service_interval_months($car)
{
    $default = 6;
    $raw     = trim((string)($car['service_interval_months'] ?? ''));

    if ($raw === '' || !ctype_digit($raw)) {
        return $default;
    }

    $months = (int)$raw;

    if ($months < 1 || $months > 60) {
        return $default;
    }

    return $months;
}

// When the next service is due, or '' when the vehicle was never serviced.
function next_service_due($car, $records)
{
    $last = last_service_date($records);

    if ($last === '') {
        return '';
    }

    return add_months($last, service_interval_months($car));
}

// Whole days until the next service. Negative means overdue, null means
// there is no due date because the vehicle has no finished service.
// $today is passed by the tests so the result never depends on the clock.
function days_until_due($car, $records, $today = null)
{
    $due = next_service_due($car, $records);

    if ($due === '') {
        return null;
    }

    if ($today === null) {
        $today = date('Y-m-d');
    }

    $dueAt   = strtotime($due . ' 00:00:00');
    $todayAt = strtotime((string)$today . ' 00:00:00');

    if ($dueAt === false || $todayAt === false) {
        return null;
    }

    return (int)round(($dueAt - $todayAt) / 86400);
}

// Not scheduled / Overdue / Due soon (next 30 days) / Upcoming.
function reminder_status($car, $records, $today = null)
{
    $days = days_until_due($car, $records, $today);

    if ($days === null) {
        return 'Not scheduled';
    }
    if ($days < 0) {
        return 'Overdue';
    }
    if ($days <= 30) {
        return 'Due soon';
    }

    return 'Upcoming';
}

// Bootstrap pill colour for a reminder status.
function reminder_pill_class($status)
{
    if ($status === 'Overdue') {
        return 'pill-bad';
    }
    if ($status === 'Due soon') {
        return 'pill-warn';
    }
    if ($status === 'Upcoming') {
        return 'pill-ok';
    }

    return 'pill-neutral';
}

// ---- Flash messages ---------------------------------------------------
function set_flash($message, $type = 'success'){
    $_SESSION['flash'] = ['message' => $message, 'type' => $type];
}

function get_flash()
{
    $flash = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $flash;
}
