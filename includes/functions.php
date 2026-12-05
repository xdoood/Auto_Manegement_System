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
    $labels = ['ok' => 'Available', 'low' => 'Low Stock', 'out' => 'Out of Stock'];
    return $labels[$status] ?? 'Unknown';
}

// How many inventory items are at or below their minimum stock level.
function count_low_stock($items)
{
    $total = 0;
    foreach ($items as $item) {
        if (stock_status($item) !== 'ok') {
            $total++;
        }
    }
    return $total;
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
    return ['Open', 'Assigned', 'In Progress', 'Waiting for Engineer Review', 'Completed'];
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
    if (in_array($status, ['pending', 'waiting for engineer review', 'low', 'low stock', 'assigned'], true)) {
        return 'pill-warn';
    }
    if (in_array($status, ['rejected', 'cancelled', 'inactive', 'out', 'out of stock'], true)) {
        return 'pill-bad';
    }
    if (in_array($status, ['in progress', 'open'], true)) {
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
