<?php
// includes/functions.php
// Small helper functions used by every page.

// ---- URLs --------------------------------------------------------------
// Build a full link so pages inside sub-folders still work.
/**
 * Build an application-relative URL.
 *
 * @param string $path Path relative to the application.
 * @return string URL including the application prefix.
 */
function url($path = '')
{
    return APP_URL . '/' . ltrim($path, '/');
}

// Send the browser to another page and stop the script.
/**
 * Send a redirect and stop the request.
 *
 * @param string $path Application-relative destination.
 * @return never
 */
function redirect($path)
{
    header('Location: ' . url($path));
    exit;
}

// ---- HTML escaping -----------------------------------------------------
// Always use this when printing user data inside HTML.
/**
 * Escape a value for HTML output.
 *
 * @param mixed $value Value to render.
 * @return string Escaped text.
 */
function e($value)
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

// Make sure PHP errors are logged but never printed in the response,
// so file paths and stack traces stay out of the browser.
/**
 * Disable PHP error display and enable error logging.
 *
 * @return void
 */
function hide_php_errors()
{
    ini_set('display_errors', '0');
    ini_set('log_errors', '1');
}
hide_php_errors();

// ---- CSRF token -------------------------------------------------------
/**
 * Get or initialize the CSRF token for the session.
 *
 * @return string Session CSRF token.
 */
function csrf_token()
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(16));
    }
    return $_SESSION['csrf'];
}

// Stop the request if the submitted token does not match.
// Both tokens must exist and be non-empty before we compare them.
/**
 * Reject a POST with an absent or invalid CSRF token.
 *
 * @return void
 */
function csrf_check()
{
    $sessionToken = $_SESSION['csrf'] ?? '';
    $postedToken  = $_POST['csrf'] ?? '';

    // Compare only non-empty strings and use a timing-safe equality check.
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
/**
 * Read a scalar string from POST data.
 *
 * @param string $key POST field name.
 * @return string Posted text, or an empty string for missing or non-string input.
 */
function post_string($key)
{
    $value = $_POST[$key] ?? '';
    return is_string($value) ? $value : '';
}

/**
 * Validate the common account fields.
 *
 * @param array $form Submitted account details.
 * @return array Error messages keyed by field.
 */
function validate_user_details($form)
{
    $errors = [];

    if (mb_strlen($form['name']) <= 2) {
        $errors['name'] = 'Full name must be more than 2 characters.';
    } elseif (preg_match('/[0-9]/', $form['name'])) {
        $errors['name'] = 'Full name must not contain numbers.';
    }

    if (!filter_var($form['email'], FILTER_VALIDATE_EMAIL)) {
        $errors['email'] = 'Please enter a valid email address.';
    }

    if (!preg_match('/^[0-9]{7,15}$/', $form['phone'])) {
        $errors['phone'] = 'Phone must be 7 to 15 digits.';
    }

    return $errors;
}

/**
 * Check the account password rules.
 *
 * @param string $password Plaintext password.
 * @return string|null First error message, or null on success.
 */
function user_password_error($password)
{
    if (strlen($password) <= 6) {
        return 'Password must be more than 6 characters.';
    } elseif (strlen($password) > 72) {
        // Bcrypt only uses the first 72 bytes.
        return 'Password must not be longer than 72 characters.';
    } elseif (strpos($password, "\0") !== false) {
        return 'Password must not contain null bytes.';
    } elseif (!preg_match('/[A-Z]/', $password)) {
        return 'Password must contain an uppercase letter.';
    } elseif (!preg_match('/[a-z]/', $password)) {
        return 'Password must contain a lowercase letter.';
    } elseif (!preg_match('/[0-9]/', $password)) {
        return 'Password must contain a number.';
    } elseif (!preg_match('/[^A-Za-z0-9]/', $password)) {
        return 'Password must contain a special character.';
    }

    return null;
}

/**
 * Validate account details, username, and password for registration.
 *
 * @param array $form Submitted registration fields.
 * @param string $password Plaintext password.
 * @return array Error messages keyed by field.
 */
function validate_user_registration($form, $password)
{
    $errors = validate_user_details($form);

    if (mb_strlen($form['username']) < 3) {
        $errors['username'] = 'Username must be at least 3 characters.';
    } elseif (mb_strlen($form['username']) > 20) {
        $errors['username'] = 'Username must not be more than 20 characters.';
    } elseif (!preg_match('/^[A-Za-z]+$/', $form['username'])) {
        $errors['username'] = 'Username may contain letters only.';
    }

    if ($form['age'] === '' || !ctype_digit($form['age'])) {
        $errors['age'] = 'Age must be a number.';
    } elseif ((int)$form['age'] < 18) {
        $errors['age'] = 'You must be 18 years or older to register.';
    }

    if (!in_array($form['gender'], ['male', 'female'], true)) {
        $errors['gender'] = 'Please select a gender.';
    }

    $passwordError = user_password_error($password);
    if ($passwordError !== null) {
        $errors['password'] = $passwordError;
    }

    return $errors;
}

// Find one record by its "id" field. Returns null when not found.
/**
 * Find the first record with a matching numeric ID.
 *
 * @param array $records Records to search.
 * @param int|string $id Record ID.
 * @return array|null Matching record, if found.
 */
function find_by_id($records, $id)
{
    foreach ($records as $record) {
        if ((int)$record['id'] === (int)$id) {
            return $record;
        }
    }
    return null;
}

// ---- Roles -------------------------------------------------------------
// All roles in the system. Used for validation and for display labels.
/**
 * List the supported role keys.
 *
 * @return array Role keys.
 */
function all_roles()
{
    return ['owner', 'manager', 'admin', 'engineer', 'technical', 'customer'];
}

// Turn "technical" into "Technical Employee" for display.
/**
 * Get the display label for a role key.
 *
 * @param string $role Role key.
 * @return string Role label.
 */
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
/**
 * Format an amount in Egyptian pounds.
 *
 * @param float|int|string $amount Numeric amount.
 * @return string Amount with two decimals and the EGP suffix.
 */
function money($amount)
{
    return number_format((float)$amount, 2) . ' EGP';
}

// Count records where $field equals $value.
/**
 * Count records whose field matches a value.
 *
 * @param array $records Records to scan.
 * @param string $field Field name.
 * @param mixed $value Value to match.
 * @return int Number of matching records.
 */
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

// Stock status of an inventory item: out, low or ok.
/**
 * Classify an item using its archive state and stock levels.
 *
 * @param array $item Inventory row.
 * @return string Stock status key.
 */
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
/**
 * Get the display label for a stock status.
 *
 * @param string $status Stock status key.
 * @return string Stock label.
 */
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
/**
 * Count active items with low or depleted stock.
 *
 * @param array $items Inventory rows.
 * @return int Number of low or depleted items.
 */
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
/**
 * Filter out archived inventory items.
 *
 * @param array $items Inventory rows.
 * @return array Non-archived inventory rows.
 */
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
/**
 * Count records grouped by a field value.
 *
 * @param array $records Records to group.
 * @param string $field Grouping field.
 * @return array Counts keyed by field value.
 */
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
/**
 * Index records by numeric ID.
 *
 * @param array $records Records to index.
 * @return array Records keyed by ID.
 */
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
/**
 * Build a vehicle label from its brand, model and plate when present.
 *
 * @param array|null $car Vehicle row.
 * @return string Vehicle label or a placeholder.
 */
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
/**
 * Truncate text by character count and add an ellipsis as needed.
 *
 * @param string $text Text to shorten.
 * @param int $limit Maximum output length.
 * @return string Display text.
 */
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
/**
 * List the supported job order statuses.
 *
 * @return array Job status strings.
 */
function job_statuses()
{
    return ['Open', 'Assigned', 'In Progress', 'Waiting for Engineer Review', 'Approved', 'Completed'];
}

// The only approval request type in this phase.
/**
 * List approval types and their display labels.
 *
 * @return array Labels keyed by approval type.
 */
function approval_types()
{
    return ['stock_adjustment' => 'Stock quantity adjustment'];
}

// Check the plain fields of the job order form.
// Returns [$clean, $errors]. The customer, car and technician records are
// looked up separately.
/**
 * Normalize and validate submitted job order fields.
 *
 * @param array $input Submitted job order fields.
 * @return array Cleaned fields and field errors.
 */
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
/**
 * Normalize and validate the text fields of a technical report.
 *
 * @param array $input Submitted report fields.
 * @return array Cleaned fields and field errors.
 */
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
/**
 * Map a status label to its badge class.
 *
 * @param string $status Status label.
 * @return string CSS class.
 */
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
/**
 * Normalize and validate inventory form data.
 *
 * @param array $input Submitted inventory fields.
 * @return array Cleaned item fields and field errors.
 */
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

    // Convert numeric fields before saving.
    $item['quantity']   = (int)$item['quantity'];
    $item['unit_price'] = round((float)$item['unit_price'], 2);
    $item['min_stock']  = (int)$item['min_stock'];

    return [$item, $errors];
}

// How many units of one item were actually issued for a PR.
/**
 * Sum units issued against a requisition, optionally for one part.
 *
 * @param array $movements Stock ledger rows.
 * @param int|string $requisitionId Requisition ID.
 * @param int|string|null $itemId Optional item ID.
 * @return int Units issued.
 */
function issued_for_requisition($movements, $requisitionId, $itemId = null)
{
    $total = 0;

    foreach ($movements as $movement) {
        if (($movement['type'] ?? '') !== 'issue') {
            continue;
        }
        if ((int)($movement['requisition_id'] ?? 0) !== (int)$requisitionId) {
            continue;
        }
        if ($itemId !== null && (int)($movement['item_id'] ?? 0) !== (int)$itemId) {
            continue;
        }

        // Convert negative stock deltas into positive issued units.
        $total += -1 * (int)($movement['quantity'] ?? 0);
    }

    return $total;
}

// How many units of one item were actually issued through a PO.
/**
 * Sum units issued against an order, optionally for one part.
 *
 * @param array $movements Stock ledger rows.
 * @param int|string $purchaseOrderId Purchase order ID.
 * @param int|string|null $itemId Optional item ID.
 * @return int Units issued.
 */
function issued_for_purchase_order($movements, $purchaseOrderId, $itemId = null)
{
    $total = 0;

    foreach ($movements as $movement) {
        if (($movement['type'] ?? '') !== 'issue') {
            continue;
        }
        if ((int)($movement['purchase_order_id'] ?? 0) !== (int)$purchaseOrderId) {
            continue;
        }
        if ($itemId !== null && (int)($movement['item_id'] ?? 0) !== (int)$itemId) {
            continue;
        }

        // Convert negative stock deltas into positive issued units.
        $total += -1 * (int)($movement['quantity'] ?? 0);
    }

    return $total;
}

// Work out a purchase order's status from its issued quantities.
/**
 * Derive fulfillment status from the issued quantities on the order.
 *
 * @param array $order Purchase order with its item lines.
 * @param array $movements Stock ledger rows.
 * @param int|string $purchaseOrderId Purchase order ID.
 * @return string Issued, Partially Issued, or Pending.
 */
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
/**
 * Find the next issue sequence number for an order.
 *
 * @param array $movements Stock ledger rows.
 * @param int|string $purchaseOrderId Purchase order ID.
 * @return int One more than the largest issue number, starting at one.
 */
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
/**
 * Find a part line on a requisition.
 *
 * @param array $requisition Requisition with its item lines.
 * @param int|string $itemId Item ID.
 * @return array|null Matching item line, if found.
 */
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
/**
 * Find the first requisition linked to a report.
 *
 * @param array $requisitions Requisitions to search.
 * @param int|string $reportId Technical report ID.
 * @return array|null Matching requisition, if found.
 */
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
/**
 * Find an open purchase order for a requisition.
 *
 * @param array $purchaseOrders Purchase orders to search.
 * @param int|string $requisitionId Requisition ID.
 * @return array|null Pending or partially issued order, if found.
 */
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
/**
 * Collect a requisition's purchase orders in descending ID order.
 *
 * @param array $purchaseOrders Purchase orders to search.
 * @param int|string $requisitionId Requisition ID.
 * @return array Matching purchase orders.
 */
function purchase_orders_for_requisition($purchaseOrders, $requisitionId)
{
    $matches = [];

    foreach ($purchaseOrders as $order) {
        if ((int)($order['requisition_id'] ?? 0) === (int)$requisitionId) {
            $matches[] = $order;
        }
    }

    /**
     * Compare purchase orders by descending ID.
     *
     * @param array $a First purchase order.
     * @param array $b Second purchase order.
     * @return int Comparison result for descending order.
     */
    usort($matches, function ($a, $b) {
        return (int)$b['id'] <=> (int)$a['id'];
    });

    return $matches;
}

// Total ledgered quantity per item.
/**
 * Sum signed stock movements by item.
 *
 * @param array $movements Stock ledger rows.
 * @return array Net quantity keyed by item ID.
 */
function ledger_totals($movements)
{
    $totals = [];

    foreach ($movements as $movement) {
        $itemId = (int)($movement['item_id'] ?? 0);
        $totals[$itemId] = ($totals[$itemId] ?? 0) + (int)($movement['quantity'] ?? 0);
    }

    return $totals;
}

// Human readable approval type.
/**
 * Get a display label for an approval type.
 *
 * @param string $type Approval type key.
 * @return string Label or capitalized type key.
 */
function approval_type_label($type)
{
    $types = approval_types();
    return $types[$type] ?? ucfirst((string)$type);
}

// ---- Phase 8: service history and maintenance reminders -----------------
// A vehicle's service history is not stored anywhere. It is built from the
// job orders that are really finished, so there is only one source of truth.

// The day a job order was closed. Older records have no completed_at.
/**
 * Get the job's completion date, using its original date for older records.
 *
 * @param array $order Job order row.
 * @return string Date string, or empty when absent.
 */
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
/**
 * Build a vehicle's completed service history with available report details.
 *
 * @param int|string $carId Vehicle ID.
 * @param array $jobOrders Job order rows.
 * @param array $reports Technical report rows.
 * @return array Service records, newest first.
 */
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
    /**
     * Compare service records by descending date and job ID.
     *
     * @param array $a First service record.
     * @param array $b Second service record.
     * @return int Comparison result for descending order.
     */
    usort($records, function ($a, $b) {
        $byDate = strcmp((string)$b['date'], (string)$a['date']);

        return $byDate !== 0 ? $byDate : ((int)$b['job_order_id'] <=> (int)$a['job_order_id']);
    });

    return $records;
}

// The date of the last finished service, or '' when there is none.
/**
 * Find the most recent date in the service history.
 *
 * @param array $records Service history records.
 * @return string Latest date, or an empty string when absent.
 */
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
/**
 * Add calendar months and clamp the day to the last day of the target month.
 *
 * @param string $date Date in YYYY-MM-DD format.
 * @param int $months Number of months to add.
 * @return string Resulting date, or the original if the target cannot be parsed.
 */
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
/**
 * Read the vehicle's service interval and default to six months when invalid.
 *
 * @param array $car Vehicle row.
 * @return int Service interval in months.
 */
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
/**
 * Compute the next service date from the last completed service.
 *
 * @param array $car Vehicle row.
 * @param array $records Service history records.
 * @return string Due date, or empty when there is no completed service.
 */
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
/**
 * Calculate whole days between a reference date and the service due date.
 *
 * @param array $car Vehicle row.
 * @param array $records Service history records.
 * @param string|null $today Reference date in YYYY-MM-DD format, defaulting to today.
 * @return int|null Days remaining, negative if overdue, or null if unavailable.
 */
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

    // Round midnight-to-midnight differences to whole days across clock changes.
    return (int)round(($dueAt - $todayAt) / 86400);
}

// Not scheduled / Overdue / Due soon (next 30 days) / Upcoming.
/**
 * Classify service timing using a 30-day due-soon window.
 *
 * @param array $car Vehicle row.
 * @param array $records Service history records.
 * @param string|null $today Reference date in YYYY-MM-DD format, defaulting to today.
 * @return string Not scheduled, Overdue, Due soon, or Upcoming.
 */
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
/**
 * Map a maintenance reminder status to a badge class.
 *
 * @param string $status Reminder status.
 * @return string CSS class.
 */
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
/**
 * Store a message in the session for the next page.
 *
 * @param string $message Message text.
 * @param string $type Alert type.
 * @return void
 */
function set_flash($message, $type = 'success'){
    $_SESSION['flash'] = ['message' => $message, 'type' => $type];
}

/**
 * Read and clear the pending flash message.
 *
 * @return array|null Flash message with its type, if present.
 */
function get_flash()
{
    $flash = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $flash;
}
