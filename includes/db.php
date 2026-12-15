<?php

/**
 * Open or reuse the application's PDO connection.
 *
 * @return PDO Shared connection.
 */
function db()
{
    static $pdo;
    if (!$pdo) {
        $host = getenv('AUTO_DB_HOST') ?: '127.0.0.1';
        $port = getenv('AUTO_DB_PORT') ?: '3306';
        $database = getenv('AUTO_DB_NAME') ?: 'auto_management';
        $username = getenv('AUTO_DB_USER') ?: 'root';
        $password = getenv('AUTO_DB_PASSWORD');
        $pdo = new PDO("mysql:host=$host;port=$port;dbname=$database;charset=utf8mb4",
            $username, $password === false ? '' : $password, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    }
    return $pdo;
}

/**
 * Execute a prepared query and fetch all result rows.
 *
 * @param string $sql SQL with placeholders.
 * @param array $params Bound parameter values.
 * @return array Associative result rows.
 */
function db_all($sql, $params = [])
{
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

/**
 * Execute a prepared query and fetch its first result row.
 *
 * @param string $sql SQL with placeholders.
 * @param array $params Bound parameter values.
 * @return array|null First associative row, if present.
 */
function db_one($sql, $params = [])
{
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    $row = $stmt->fetch();
    return $row === false ? null : $row;
}

/**
 * Prepare and execute a SQL statement.
 *
 * @param string $sql SQL with placeholders.
 * @param array $params Bound parameter values.
 * @return PDOStatement Executed statement.
 */
function db_run($sql, $params = [])
{
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    return $stmt;
}

/**
 * Apply signed stock deltas and record each movement in the ledger.
 *
 * @param array $changes Movement details with item IDs and signed deltas.
 * @return array Success flag, errors, and movement IDs.
 */
function apply_stock_changes($changes)
{
    $pdo = db();
    // Reuse the caller's transaction when stock is part of a larger operation.
    $owned = !$pdo->inTransaction();
    if ($owned) $pdo->beginTransaction();
    try {
        // Lock all affected inventory rows before applying any deltas.
        $ids = [];
        foreach ($changes as $change) $ids[(int)$change['item_id']] = true;
        $items = [];
        $q = $pdo->prepare('SELECT * FROM inventory WHERE id = ? FOR UPDATE');
        foreach (array_keys($ids) as $itemId) {
            $q->execute([$itemId]); $item = $q->fetch();
            if (!$item || $item['status'] === 'archived') throw new RuntimeException('Stock item is missing or archived.');
            $items[$itemId] = $item;
        }
        // Use movement keys to detect duplicate writes before updating stock.
        $keyCheck = $pdo->prepare('SELECT id FROM stock_movements WHERE `key` = ?');
        $insert = $pdo->prepare('INSERT INTO stock_movements (`key`,type,item_id,item_name,quantity,quantity_before,quantity_after,reference_type,reference_id,user_id,`date`,created_at,note,requisition_id,purchase_order_id,job_order_id,report_id,issue_id) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
        $update = $pdo->prepare('UPDATE inventory SET quantity = ? WHERE id = ?');
        $movementIds = [];
        foreach ($changes as $change) {
            $itemId=(int)$change['item_id']; $delta=(int)$change['quantity']; $key=(string)($change['key'] ?? ($change['type'].':'.$itemId.':'.uniqid()));
            $keyCheck->execute([$key]); if ($keyCheck->fetch()) throw new RuntimeException('Duplicate stock movement key.');
            // Calculate each delta from the balance updated by earlier movements in this batch.
            $before=(int)$items[$itemId]['quantity']; $after=$before+$delta;
            if ($after < 0) throw new RuntimeException('Stock cannot become negative.');
            $insert->execute([$key,$change['type'],$itemId,$items[$itemId]['name'],$delta,$before,$after,$change['reference_type'] ?? '',$change['reference_id'] ?? null,$change['user_id'] ?? null,date('Y-m-d'),date('Y-m-d H:i:s'),$change['note'] ?? '',$change['requisition_id'] ?? null,$change['purchase_order_id'] ?? null,$change['job_order_id'] ?? null,$change['report_id'] ?? null,$change['issue_id'] ?? null]);
            $movementIds[]=(int)$pdo->lastInsertId(); $update->execute([$after,$itemId]); $items[$itemId]['quantity']=$after;
        }
        if ($owned) $pdo->commit();
        return ['ok'=>true,'errors'=>[],'movement_ids'=>$movementIds];
    } catch (Throwable $e) { if ($owned && $pdo->inTransaction()) $pdo->rollBack(); return ['ok'=>false,'errors'=>[$e->getMessage()],'movement_ids'=>[]]; }
}

/**
 * Load all users ordered by ID.
 *
 * @return array User rows.
 */
function get_users() { return db_all('SELECT * FROM users ORDER BY id'); }
/**
 * Load all vehicles ordered by ID.
 *
 * @return array Vehicle rows.
 */
function get_cars() { return db_all('SELECT * FROM cars ORDER BY id'); }
/**
 * Load inventory items ordered by ID.
 *
 * @return array Inventory rows.
 */
function get_inventory() { return db_all('SELECT * FROM inventory ORDER BY id'); }
/**
 * Load job orders ordered by ID.
 *
 * @return array Job order rows.
 */
function get_job_orders() { return db_all('SELECT * FROM job_orders ORDER BY id'); }
/**
 * Load financial records ordered by ID.
 *
 * @return array Financial rows.
 */
function get_financials() { return db_all('SELECT * FROM financials ORDER BY id'); }

/**
 * Load stock ledger entries ordered by ID.
 *
 * @return array Stock movement rows.
 */
function get_movements() { return db_all('SELECT * FROM stock_movements ORDER BY id'); }

/**
 * Load technical reports with their spare parts.
 *
 * @return array Reports with nested spare part rows.
 */
function get_reports()
{
    $rows = db_all('SELECT r.* FROM reports r ORDER BY r.id');
    foreach ($rows as &$row) {
        $row['spare_parts'] = db_all('SELECT item_id, name, quantity FROM report_parts WHERE report_id = ? ORDER BY id', [$row['id']]);
    }
    return $rows;
}

/**
 * Load requisitions with their items and decision history.
 *
 * @return array Requisitions with nested item and history rows.
 */
function get_requisitions()
{
    $rows = db_all('SELECT * FROM purchase_requisitions ORDER BY id');
    foreach ($rows as &$row) {
        $row['items'] = db_all('SELECT item_id, name, quantity FROM requisition_items WHERE requisition_id = ? ORDER BY id', [$row['id']]);
        $row['history'] = db_all('SELECT revision, status, items_text, decided_by, decided_at, decision_note, purchase_order_id FROM requisition_history WHERE requisition_id = ? ORDER BY revision', [$row['id']]);
    }
    return $rows;
}

/**
 * Load purchase orders with their line items.
 *
 * @return array Orders with nested item rows.
 */
function get_purchase_orders()
{
    $rows = db_all('SELECT * FROM purchase_orders ORDER BY id');
    foreach ($rows as &$row) {
        $row['items'] = db_all('SELECT item_id, name, quantity FROM purchase_order_items WHERE purchase_order_id = ? ORDER BY id', [$row['id']]);
    }
    return $rows;
}

/**
 * Load approval requests with their stock adjustment payloads.
 *
 * @return array Approval rows with quantity payloads.
 */
function get_approvals()
{
    $rows = db_all('SELECT * FROM approvals ORDER BY id');
    // Expose the quantity columns together for callers that read the approval payload.
    foreach ($rows as &$row) {
        $row['payload'] = ['quantity' => $row['quantity'], 'quantity_at_request' => $row['quantity_at_request']];
    }
    return $rows;
}

// Each action owns its transaction. Validation failures carry their existing
// form message, while database errors use the page's generic save message.
/**
 * Run a callback in a transaction and handle operation or database failures.
 *
 * @param callable $action Operation to run.
 * @param bool $readCommitted Whether to use READ COMMITTED isolation.
 * @return array Success flag and callback value, or a failure with a message when available.
 */
function db_transaction(callable $action, $readCommitted = false)
{
    $started = false;
    try {
        $pdo = db();
        if ($readCommitted) {
            // Purchasing reads the ledger after waiting for its parent row locks.
            db_run('SET TRANSACTION ISOLATION LEVEL READ COMMITTED');
        }
        $pdo->beginTransaction();
        $started = true;
        $value = $action();
        $pdo->commit();
        return ['ok' => true, 'value' => $value];
    } catch (Throwable $e) {
        // Roll back only after this wrapper has successfully started a transaction.
        if ($started && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if ($e instanceof PDOException) {
            error_log($e->getMessage());
            return ['ok' => false];
        }
        if ($e instanceof RuntimeException) {
            return ['ok' => false, 'error' => $e->getMessage()];
        }
        throw $e;
    }
}

/**
 * Register a vehicle to an active customer.
 *
 * @param int $ownerId Customer account ID.
 * @param array $form Validated vehicle fields.
 * @return array Transaction result.
 */
function db_create_customer_car($ownerId, $form)
{
    /**
     * Insert the car while the customer row is locked.
     *
     * @return void
     */
    return db_transaction(function () use ($ownerId, $form) {
        // Lock the account while rechecking customer access for the insert.
        $owner = db_one('SELECT role, status FROM users WHERE id = ? FOR UPDATE', [$ownerId]);
        if (!$owner || $owner['role'] !== 'customer' || $owner['status'] !== 'active') {
            throw new RuntimeException('An active customer account is required to add a car.');
        }

        db_run('INSERT INTO cars (owner_id, brand, model, `year`, plate_number, color)
                VALUES (?, ?, ?, ?, ?, ?)', [
            $ownerId, $form['brand'], $form['model'], (int)$form['year'],
            $form['plate_number'], $form['color'],
        ]);
    });
}

/**
 * Look up an account's profile, role, and status.
 *
 * @param int|string $id User ID.
 * @return array|null Account fields, if found.
 */
function db_get_user($id)
{
    return db_one('SELECT id, username, name, email, phone, role, status FROM users WHERE id = ?', [$id]);
}

/**
 * Insert a new active user.
 *
 * @param array $form Validated account fields.
 * @param string $passwordHash Password hash.
 * @param string $role Role key.
 * @return void
 */
function db_insert_user($form, $passwordHash, $role)
{
    db_run('INSERT INTO users (username, name, email, phone, age, gender, password, role, status)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)', [
        $form['username'], $form['name'], $form['email'], $form['phone'], (int)$form['age'],
        $form['gender'], $passwordHash, $role, 'active',
    ]);
}

/**
 * Map a duplicate account key error to its form field.
 *
 * @param PDOException $exception Database exception.
 * @return string|null Username or email field, or null for other database errors.
 */
function db_user_duplicate_field(PDOException $exception)
{
    if ((int)($exception->errorInfo[1] ?? 0) !== 1062) {
        return null;
    }

    // Read the key name from MySQL's duplicate-key message to identify the field.
    $message = (string)($exception->errorInfo[2] ?? '');
    $key = substr($message, strrpos($message, ' ') + 1);
    return strpos($key, 'username') !== false ? 'username' : 'email';
}

/**
 * Insert a self-registered account with the customer role.
 *
 * @param array $form Validated registration fields.
 * @param string $passwordHash Password hash.
 * @return array Success flag and failing field on error.
 */
function db_register_customer($form, $passwordHash)
{
    try {
        db_insert_user($form, $passwordHash, 'customer');
        return ['ok' => true];
    } catch (PDOException $exception) {
        $field = db_user_duplicate_field($exception);
        if ($field !== null) {
            return ['ok' => false, 'field' => $field];
        }
        error_log($exception->getMessage());
        return ['ok' => false, 'field' => 'general'];
    }
}

/**
 * Require a current active administrator row or throw an error.
 *
 * @param array|null $admin Locked administrator row.
 * @return void
 */
function db_require_active_admin($admin)
{
    if (!$admin || $admin['role'] !== 'admin' || $admin['status'] !== 'active') {
        throw new RuntimeException('An active admin account is required to manage users.');
    }
}

/**
 * Create an account as an active administrator.
 *
 * @param array $form Validated account fields.
 * @param string $passwordHash Password hash.
 * @param int $adminId Acting administrator ID.
 * @return array Transaction result with a duplicate field or null as its success value.
 */
function db_create_user($form, $passwordHash, $adminId)
{
    /**
     * Check the administrator and insert the account.
     *
     * @return string|null Duplicate field name or null.
     */
    return db_transaction(function () use ($form, $passwordHash, $adminId) {
        // Hold the administrator row lock through the permission check and insert.
        $admin = db_one('SELECT role, status FROM users WHERE id = ? FOR UPDATE', [$adminId]);
        db_require_active_admin($admin);

        try {
            db_insert_user($form, $passwordHash, $form['role']);
        } catch (PDOException $exception) {
            $field = db_user_duplicate_field($exception);
            if ($field !== null) {
                return $field;
            }
            throw $exception;
        }

        return null;
    });
}

/**
 * Update another account or the administrator's own profile.
 *
 * @param int $id Target user ID.
 * @param array $form Validated account changes.
 * @param string|null $passwordHash New password hash, if supplied.
 * @param int $adminId Acting administrator ID.
 * @return array Transaction result with a duplicate field or null as its success value.
 */
function db_edit_user($id, $form, $passwordHash, $adminId)
{
    /**
     * Check the administrator and update the locked account.
     *
     * @return string|null Duplicate field name or null.
     */
    return db_transaction(function () use ($id, $form, $passwordHash, $adminId) {
        // Lock the actor and target in ID order before checking permissions.
        $lockedUsers = array_column(db_all(
            'SELECT id, role, status FROM users WHERE id IN (?, ?) ORDER BY id FOR UPDATE',
            [$id, $adminId]
        ), null, 'id');
        db_require_active_admin($lockedUsers[$adminId] ?? null);

        if (!isset($lockedUsers[$id])) {
            throw new RuntimeException('User not found.');
        }
        // Keep the acting administrator's own account active with its admin role.
        if ($id === $adminId && ($form['role'] !== 'admin' || $form['status'] !== 'active')) {
            throw new RuntimeException('Your own account must stay active with the Admin role.');
        }

        // Use the existing password hash when the caller supplies no replacement.
        try {
            db_run('UPDATE users SET name = ?, email = ?, phone = ?, role = ?, status = ?,
                    password = COALESCE(?, password) WHERE id = ?', [
                $form['name'], $form['email'], $form['phone'], $form['role'], $form['status'],
                $passwordHash, $id,
            ]);
        } catch (PDOException $exception) {
            $field = db_user_duplicate_field($exception);
            if ($field !== null) {
                return $field;
            }
            throw $exception;
        }

        return null;
    });
}

/**
 * Save a contact form submission with its timestamp.
 *
 * @param array $form Contact form fields.
 * @return bool Whether the message was saved.
 */
function db_save_contact_message($form)
{
    try {
        db_run('INSERT INTO messages (name, email, message, date) VALUES (?, ?, ?, ?)', [
            $form['name'], $form['email'], $form['message'], date('Y-m-d H:i:s'),
        ]);
        return true;
    } catch (PDOException $exception) {
        error_log($exception->getMessage());
        return false;
    }
}

/**
 * Replace a user's password hash.
 *
 * @param int $id User ID.
 * @param string $hash New password hash.
 * @return bool Whether a row changed.
 */
function db_update_password($id, $hash)
{
    return db_run('UPDATE users SET password = ? WHERE id = ?', [$hash, $id])->rowCount() > 0;
}

/**
 * Save profile details when the email is available.
 *
 * @param int $id User ID.
 * @param array $form Validated profile fields.
 * @return string updated, unchanged, or email_taken result code.
 */
function db_update_profile($id, $form)
{
    if (db_one('SELECT id FROM users WHERE LOWER(email) = LOWER(?) AND id <> ?', [$form['email'], $id])) {
        return 'email_taken';
    }

    $result = db_run('UPDATE users SET name = ?, email = ?, phone = ? WHERE id = ?',
        [$form['name'], $form['email'], $form['phone'], $id]);
    return $result->rowCount() > 0 ? 'updated' : 'unchanged';
}

/**
 * Set the vehicle's maintenance interval.
 *
 * @param int $id Vehicle ID.
 * @param int|null $months Service interval in months.
 * @return bool Whether the vehicle exists.
 */
function db_update_service_interval($id, $months)
{
    $result = db_run('UPDATE cars SET service_interval_months = ? WHERE id = ?', [$months, $id]);
    // An update to the existing interval can report zero changed rows.
    return $result->rowCount() > 0 || db_one('SELECT id FROM cars WHERE id = ?', [$id]) !== null;
}

/**
 * Record a pending stock adjustment and its starting quantity.
 *
 * @param int $userId Requester ID.
 * @param array $item Inventory row.
 * @param array $form Request description and target quantity.
 * @return int New approval request ID.
 */
function db_create_stock_adjustment_request($userId, $item, $form)
{
    // Save the current quantity as an audit snapshot alongside the requested target.
    db_run('INSERT INTO approvals (requester_id, action_type, related_type, related_id, description,
        quantity, quantity_at_request, status, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)', [
        $userId, 'stock_adjustment', 'inventory_item', (int)$item['id'], $form['description'],
        (int)$form['quantity'], (int)$item['quantity'], 'Pending', date('Y-m-d H:i:s'),
    ]);
    return (int)db()->lastInsertId();
}

/**
 * Cancel a pending stock request on behalf of its requester.
 *
 * @param int $id Approval request ID.
 * @param int $userId Requester ID.
 * @return array Transaction result with a boolean cancellation value.
 */
function db_cancel_stock_adjustment_request($id, $userId)
{
    /**
     * Cancel the request if it is still pending and belongs to the requester.
     *
     * @return bool Whether the request was cancelled.
     */
    return db_transaction(function () use ($id, $userId) {
        // Allow only the requester to cancel while the locked request is still pending.
        $approval = db_one('SELECT requester_id, status FROM approvals WHERE id = ? FOR UPDATE', [$id]);
        if (!$approval || (int)$approval['requester_id'] !== $userId || $approval['status'] !== 'Pending') {
            return false;
        }

        db_run('UPDATE approvals SET status = ?, decided_by = ?, decided_at = ?, decision_note = ? WHERE id = ?',
            ['Cancelled', $userId, date('Y-m-d H:i:s'), 'Cancelled by requester.', $id]);
        return true;
    });
}

/**
 * Reject a request or apply its target quantity and record approval.
 *
 * @param int $id Approval request ID.
 * @param int $userId Deciding user ID.
 * @param string $action Decision action.
 * @param string $note Decision note.
 * @return array Transaction result.
 */
function db_decide_stock_adjustment_request($id, $userId, $action, $note)
{
    /**
     * Record the decision and any stock adjustment together.
     *
     * @return void
     */
    return db_transaction(function () use ($id, $userId, $action, $note) {
        // Lock the pending request before deciding it once.
        $approval = db_one('SELECT * FROM approvals WHERE id = ? FOR UPDATE', [$id]);
        if (!$approval || $approval['status'] !== 'Pending') {
            throw new RuntimeException($action === 'reject'
                ? 'Only a pending request can be rejected.'
                : 'This request cannot be approved. It may already be decided.');
        }

        $now = date('Y-m-d H:i:s');
        if ($action === 'reject') {
            db_run('UPDATE approvals SET status = ?, decided_by = ?, decided_at = ?, decision_note = ? WHERE id = ?',
                ['Rejected', $userId, $now, $note, $id]);
            return;
        }

        if ($approval['action_type'] !== 'stock_adjustment') {
            throw new RuntimeException('Unknown approval type.');
        }

        // Lock the item so the adjustment uses the current balance.
        $item = db_one('SELECT * FROM inventory WHERE id = ? FOR UPDATE', [(int)$approval['related_id']]);
        if (!$item || $item['status'] === 'archived') {
            throw new RuntimeException('The inventory item is missing or archived.');
        }

        $target = (int)$approval['quantity'];
        if ($target < 0 || $target > 100000) {
            throw new RuntimeException('The requested target quantity is out of range.');
        }

        $before = (int)$item['quantity'];
        // Tie the movement key to the approval ID to detect duplicate execution.
        $key = 'adjust:approval:' . $id;
        if (db_one('SELECT id FROM stock_movements WHERE `key` = ?', [$key])) {
            throw new RuntimeException('This request has already created a stock movement.');
        }

        // Record the signed delta, update the balance, and mark the approval executed together.
        db_run('INSERT INTO stock_movements (`key`, type, item_id, item_name, quantity, quantity_before, quantity_after,
            reference_type, reference_id, user_id, `date`, created_at, note) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)', [
            $key, 'adjustment', $item['id'], $item['name'], $target - $before, $before, $target,
            'approval', $id, $userId, date('Y-m-d'), $now, 'Owner-approved stock adjustment #' . $id,
        ]);
        db_run('UPDATE inventory SET quantity = ? WHERE id = ?', [$target, $item['id']]);
        db_run('UPDATE approvals SET status = ?, decided_by = ?, decided_at = ?, decision_note = ?,
            executed_at = ?, quantity_before = ?, quantity_after = ? WHERE id = ?',
            ['Approved', $userId, $now, $note, $now, $before, $target, $id]);
    });
}

/**
 * Create an inventory item and record any opening stock.
 *
 * @param array $item Validated inventory fields.
 * @param int $openingQuantity Opening quantity.
 * @param int $userId Acting user ID.
 * @return array Transaction result.
 */
function db_create_inventory_item($item, $openingQuantity, $userId)
{
    /**
     * Create the item and its opening movement together.
     *
     * @return void
     */
    return db_transaction(function () use ($item, $openingQuantity, $userId) {
        db_run('INSERT INTO inventory (name, description, quantity, unit_price, min_stock, status)
            VALUES (?, ?, ?, ?, ?, ?)',
            [$item['name'], $item['description'], 0, $item['unit_price'], $item['min_stock'], 'active']);
        $id = (int)db()->lastInsertId();

        // Record opening stock as a ledger movement before setting the first balance.
        if ($openingQuantity > 0) {
            $lockedItem = db_one('SELECT name, status, quantity FROM inventory WHERE id = ? FOR UPDATE', [$id]);
            if (!$lockedItem || $lockedItem['status'] !== 'active') {
                throw new RuntimeException('The item could not be saved. Please try again.');
            }
            $before = (int)$lockedItem['quantity'];
            $after = $before + $openingQuantity;
            db_run('INSERT INTO stock_movements (`key`, type, item_id, item_name, quantity, quantity_before, quantity_after,
                reference_type, reference_id, user_id, `date`, created_at, note) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)', [
                'opening:' . $id, 'opening', $id, $lockedItem['name'], $openingQuantity, $before, $after,
                'inventory_item', $id, $userId, date('Y-m-d'), date('Y-m-d H:i:s'), 'Opening stock when the item was created',
            ]);
            db_run('UPDATE inventory SET quantity = ? WHERE id = ?', [$after, $id]);
        }
    });
}

/**
 * Update an active item and record any permitted stock correction.
 *
 * @param int $id Inventory item ID.
 * @param array $clean Validated item changes.
 * @param string $original Stock quantity shown when the form opened.
 * @param bool $isManager Whether the acting user is a manager.
 * @param int $userId Acting user ID.
 * @return array Transaction result.
 */
function db_edit_inventory_item($id, $clean, $original, $isManager, $userId)
{
    /**
     * Save the item and apply any authorized stock correction.
     *
     * @return void
     */
    return db_transaction(function () use ($id, $clean, $original, $isManager, $userId) {
        // Lock the stock row before comparing it with the quantity shown in the edit form.
        $fresh = db_one('SELECT * FROM inventory WHERE id = ? FOR UPDATE', [$id]);

        if (!$fresh) {
            throw new RuntimeException('This item no longer exists.');
        }

        if (($fresh['status'] ?? 'active') === 'archived') {
            throw new RuntimeException('Archived items cannot be edited.');
        }

        $currentQuantity = (int)$fresh['quantity'];

        // Managers keep the stock count unchanged; they request a change.
        if ($isManager && (int)$clean['quantity'] !== $currentQuantity) {
            throw new RuntimeException('Managers cannot change stock directly. Submit an approval request instead.');
        }

        // Owners may change stock, but only from the quantity they saw.
        if (!$isManager) {
            if (!ctype_digit($original) || (int)$original !== $currentQuantity) {
                throw new RuntimeException('Stock changed while the form was open. Reload the item and try again.');
            }

            $delta = (int)$clean['quantity'] - $currentQuantity;

            if ($delta !== 0) {
                $key = 'adjust:inventory:' . $id . ':' . bin2hex(random_bytes(16));
                db_run('INSERT INTO stock_movements (`key`, type, item_id, item_name, quantity, quantity_before, quantity_after,
                    reference_type, reference_id, user_id, `date`, created_at, note) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)', [
                    $key, 'adjustment', $id, $fresh['name'], $delta, $currentQuantity,
                    $currentQuantity + $delta, 'inventory_item', $id, $userId, date('Y-m-d'),
                    date('Y-m-d H:i:s'), 'Manual stock correction'
                ]);
                db_run('UPDATE inventory SET quantity = ? WHERE id = ?', [$currentQuantity + $delta, $id]);
            }
        }

        db_run('UPDATE inventory SET name = ?, description = ?, unit_price = ?, min_stock = ? WHERE id = ?',
            [$clean['name'], $clean['description'], $clean['unit_price'], $clean['min_stock'], $id]);
    });
}

/**
 * Archive an item once demand is cleared and write off remaining stock.
 *
 * @param int $id Inventory item ID.
 * @param array $user Acting user with ID and role.
 * @return array Transaction result.
 */
function db_archive_inventory_item($id, $user)
{
    /**
     * Check open demand and archive the item with its write-off.
     *
     * @return void
     */
    return db_transaction(function () use ($id, $user) {
        // Hold the item lock while checking demand and writing off stock.
        $item = db_one('SELECT * FROM inventory WHERE id = ? FOR UPDATE', [$id]);
        if (!$item) {
            throw new RuntimeException('Item not found.');
        }
        if ($item['status'] === 'archived') {
            throw new RuntimeException('This item is already archived.');
        }

        $quantity = (int)$item['quantity'];
        // Managers can archive only when the stock balance is already zero.
        if ($user['role'] === 'manager' && $quantity > 0) {
            throw new RuntimeException('A manager can only archive an item with zero stock.');
        }

        // Use the issue ledger to find any active requisition with remaining demand.
        $open = db_one(
            "SELECT r.id FROM purchase_requisitions r
             JOIN requisition_items i ON i.requisition_id = r.id
             WHERE r.status IN ('Pending', 'Approved') AND i.item_id = ?
             GROUP BY r.id
             HAVING SUM(i.quantity) > (
                 SELECT COALESCE(SUM(ABS(m.quantity)), 0) FROM stock_movements m
                 WHERE m.type = 'issue' AND m.requisition_id = r.id AND m.item_id = ?
             ) LIMIT 1",
            [$id, $id]
        );
        if ($open) {
            throw new RuntimeException('This item is still needed by requisition #' . $open['id'] . '.');
        }

        // Check open order lines against issued quantities before allowing archival.
        $open = db_one(
            "SELECT o.id FROM purchase_orders o
             JOIN purchase_order_items i ON i.purchase_order_id = o.id
             WHERE o.status IN ('Pending', 'Partially Issued') AND i.item_id = ?
             GROUP BY o.id
             HAVING SUM(i.quantity) > (
                 SELECT COALESCE(SUM(ABS(m.quantity)), 0) FROM stock_movements m
                 WHERE m.type = 'issue' AND m.purchase_order_id = o.id AND m.item_id = ?
             ) LIMIT 1",
            [$id, $id]
        );
        if ($open) {
            throw new RuntimeException('This item is still needed by purchase order #' . $open['id'] . '.');
        }

        $now = date('Y-m-d H:i:s');
        // Record the remaining balance as a write-off before zeroing it.
        if ($quantity > 0) {
            db_run('INSERT INTO stock_movements (type, item_id, item_name, quantity, quantity_before, quantity_after,
                reference_type, reference_id, user_id, `date`, created_at, note) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)', [
                'write_off', $id, $item['name'], -$quantity, $quantity, 0, 'inventory_item', $id, $user['id'],
                date('Y-m-d'), $now, 'Remaining stock written off when the item was archived',
            ]);
        }

        db_run('UPDATE inventory SET status = ?, quantity = 0, archived_at = ?, archived_by = ? WHERE id = ?',
            ['archived', $now, $user['id'], $id]);
    });
}

/**
 * Restore an archived item to active status.
 *
 * @param int $id Inventory item ID.
 * @return array Transaction result.
 */
function db_restore_inventory_item($id)
{
    /**
     * Restore the item after locking and checking its state.
     *
     * @return void
     */
    return db_transaction(function () use ($id) {
        // Lock the row while confirming that the item is still archived.
        $item = db_one('SELECT status FROM inventory WHERE id = ? FOR UPDATE', [$id]);
        if (!$item || $item['status'] !== 'archived') {
            throw new RuntimeException('The item could not be restored.');
        }
        db_run('UPDATE inventory SET status = ?, archived_at = NULL, archived_by = NULL WHERE id = ?',
            ['active', $id]);
    });
}

/**
 * Open a job for a customer's vehicle and optionally assign a technician.
 *
 * @param array $clean Validated job fields including customer and vehicle IDs.
 * @param int|null $technicianId Optional technician ID.
 * @param int $userId Creating user ID.
 * @return array Transaction result containing the new job ID on success.
 */
function db_create_job_order($clean, $technicianId, $userId)
{
    /**
     * Create the job after rechecking the related records.
     *
     * @return int New job order ID.
     */
    return db_transaction(function () use ($clean, $technicianId, $userId) {
        // Lock and recheck the customer, vehicle ownership, and optional technician before creating the job.
        $customer = db_one('SELECT role, status FROM users WHERE id = ? FOR UPDATE', [$clean['customer_id']]);
        $car = db_one('SELECT owner_id FROM cars WHERE id = ? FOR UPDATE', [$clean['car_id']]);
        $technician = $technicianId
            ? db_one('SELECT role, status FROM users WHERE id = ? FOR UPDATE', [$technicianId])
            : null;

        if (!$customer || $customer['role'] !== 'customer' || $customer['status'] !== 'active'
            || !$car || (int)$car['owner_id'] !== (int)$clean['customer_id']
            || ($technicianId && (!$technician || $technician['role'] !== 'technical'
                || $technician['status'] !== 'active'))) {
            throw new RuntimeException('The customer, vehicle or technician is no longer available.');
        }

        db_run('INSERT INTO job_orders
            (customer_id, car_id, complaint, `date`, technician_id, status, created_by, created_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)', [
            $clean['customer_id'], $clean['car_id'], $clean['complaint'], $clean['date'],
            $technicianId ?: null, $technicianId ? 'Assigned' : 'Open', $userId, date('Y-m-d H:i:s'),
        ]);
        return (int)db()->lastInsertId();
    });
}

/**
 * Assign or reassign an open or assigned job to an active technician.
 *
 * @param int $id Job order ID.
 * @param int $technicianId Technician ID.
 * @param int $userId Assigning user ID.
 * @return array Transaction result with assigned, missing, or blocked as its success value.
 */
function db_assign_job_order($id, $technicianId, $userId)
{
    /**
     * Assign the locked job after checking it and the technician.
     *
     * @return string Assigned, missing, or blocked result code.
     */
    return db_transaction(function () use ($id, $technicianId, $userId) {
        // Lock the job to check whether its current status allows assignment.
        $job = db_one('SELECT status FROM job_orders WHERE id = ? FOR UPDATE', [$id]);
        if (!$job) {
            return 'missing';
        }
        if (!in_array($job['status'], ['Open', 'Assigned'], true)) {
            return 'blocked';
        }

        $technician = db_one('SELECT role, status FROM users WHERE id = ? FOR UPDATE', [$technicianId]);
        if (!$technician || $technician['role'] !== 'technical' || $technician['status'] !== 'active') {
            throw new RuntimeException('Choose an active technical employee.');
        }

        db_run('UPDATE job_orders SET technician_id = ?, status = ?, assigned_by = ?, assigned_at = ? WHERE id = ?',
            [$technicianId, 'Assigned', $userId, date('Y-m-d H:i:s'), $id]);
        return 'assigned';
    });
}

/**
 * Start an assigned job as its assigned technician.
 *
 * @param int $id Job order ID.
 * @param int $technicianId Acting technician ID.
 * @return array Transaction result with a boolean start value.
 */
function db_start_job_order($id, $technicianId)
{
    /**
     * Start the job if the assigned technician still owns the assignment.
     *
     * @return bool Whether the job started.
     */
    return db_transaction(function () use ($id, $technicianId) {
        // Check the assigned technician and job state under the same lock as the transition.
        $job = db_one('SELECT status, technician_id FROM job_orders WHERE id = ? FOR UPDATE', [$id]);
        if (!$job || $job['status'] !== 'Assigned' || (int)$job['technician_id'] !== $technicianId) {
            return false;
        }
        db_run('UPDATE job_orders SET status = ?, started_at = ? WHERE id = ?',
            ['In Progress', date('Y-m-d H:i:s'), $id]);
        return true;
    });
}

/**
 * Complete an approved job once it has no pending requisition.
 *
 * @param int $id Job order ID.
 * @param int $userId Completing user ID.
 * @return array Transaction result with true, false, or pending_requisition as its value.
 */
function db_complete_job_order($id, $userId)
{
    /**
     * Complete the job if its status and requisitions allow it.
     *
     * @return bool|string Completion outcome or pending_requisition.
     */
    return db_transaction(function () use ($id, $userId) {
        $job = db_one('SELECT status FROM job_orders WHERE id = ? FOR UPDATE', [$id]);
        if (!$job || $job['status'] !== 'Approved') {
            return false;
        }
        // Block job completion while a linked requisition awaits a decision.
        $pendingRequisition = db_one('SELECT id FROM purchase_requisitions
            WHERE job_order_id = ? AND status = ? LIMIT 1 FOR UPDATE', [$id, 'Pending']);
        if ($pendingRequisition) {
            return 'pending_requisition';
        }
        db_run('UPDATE job_orders SET status = ?, completed_at = ?, completed_by = ? WHERE id = ?',
            ['Completed', date('Y-m-d H:i:s'), $userId, $id]);
        return true;
    });
}

/**
 * Approve a submitted report or return it and its job for corrections.
 *
 * @param int $id Job order ID.
 * @param int $reportId Report ID.
 * @param int $userId Reviewer ID.
 * @param bool $approve Whether to approve the report.
 * @param string $notes Review notes.
 * @return array Transaction result with a boolean review value.
 */
function db_review_job_report($id, $reportId, $userId, $approve, $notes)
{
    /**
     * Update the job and report review states together.
     *
     * @return bool Whether the review was recorded.
     */
    return db_transaction(function () use ($id, $reportId, $userId, $approve, $notes) {
        $job = db_one('SELECT status, approved_at FROM job_orders WHERE id = ? FOR UPDATE', [$id]);
        if (!$job || $job['status'] !== 'Waiting for Engineer Review') {
            return false;
        }
        // Confirm that the report belongs to the locked job before updating both review states.
        $report = db_one('SELECT id FROM reports WHERE id = ? AND job_order_id = ? FOR UPDATE', [$reportId, $id]);
        if (!$report) {
            return false;
        }

        $now = date('Y-m-d H:i:s');
        db_run('UPDATE job_orders SET status = ?, reviewed_by = ?, reviewed_at = ?, approved_at = ? WHERE id = ?',
            [$approve ? 'Approved' : 'In Progress', $userId, $now, $approve ? $now : $job['approved_at'], $id]);
        db_run('UPDATE reports SET review_status = ?, review_notes = ?, reviewed_by = ?, reviewed_at = ? WHERE id = ?',
            [$approve ? 'Approved' : 'Returned for correction', $notes, $userId, $now, $reportId]);
        return true;
    });
}

/**
 * Lock and fetch the latest report for a job inside a transaction.
 *
 * @param int $jobId Job order ID.
 * @return array|null Latest report, if present.
 */
function db_locked_job_report($jobId)
{
    return db_one('SELECT * FROM reports WHERE job_order_id = ? ORDER BY id DESC LIMIT 1 FOR UPDATE', [$jobId]);
}

/**
 * Lock and fetch a report's first requisition and its items.
 *
 * @param int $reportId Technical report ID.
 * @return array|null Requisition with items, if present.
 */
function db_locked_report_requisition($reportId)
{
    $requisition = db_one('SELECT * FROM purchase_requisitions WHERE report_id = ? ORDER BY id LIMIT 1 FOR UPDATE',
        [$reportId]);
    if ($requisition) {
        $requisition['items'] = db_locked_requisition_items($requisition['id']);
    }
    return $requisition;
}

/**
 * Reject revisions when parts were issued or an open purchase order exists.
 *
 * @param int $id Locked requisition ID.
 * @param string $issuedError Error message to use when parts were issued.
 * @param string $orderError Error message to use when an order is open.
 * @return void
 */
function db_check_job_requisition($id, $issuedError, $orderError)
{
    $orders = db_all('SELECT status FROM purchase_orders WHERE requisition_id = ? FOR UPDATE', [$id]);
    // The requisition lock also serializes new issues for this requisition.
    $issues = db_all('SELECT quantity FROM stock_movements WHERE requisition_id = ? AND type = ?',
        [$id, 'issue']);
    if (array_sum(array_column($issues, 'quantity')) < 0) {
        throw new RuntimeException($issuedError);
    }
    foreach ($orders as $order) {
        if (in_array($order['status'], ['Pending', 'Partially Issued'], true)) {
            throw new RuntimeException($orderError);
        }
    }
}

/**
 * Save a snapshot of a requisition decision if it has not been recorded.
 *
 * @param array $requisition Requisition with its locked item rows.
 * @return void
 */
function db_record_requisition_decision($requisition)
{
    if (empty($requisition['decided_by']) && empty($requisition['decided_at'])
        && !in_array($requisition['status'], ['Rejected', 'Approved', 'Cancelled'], true)) {
        return;
    }

    // Skip the snapshot if the current revision and decision timestamp were already recorded.
    $last = db_one('SELECT revision, decided_at FROM requisition_history WHERE requisition_id = ?
        ORDER BY revision DESC, id DESC LIMIT 1 FOR UPDATE', [$requisition['id']]);
    if ($last && (int)$last['revision'] === (int)$requisition['revision']
        && $last['decided_at'] === $requisition['decided_at']) {
        return;
    }

    $items = [];
    foreach ($requisition['items'] as $part) {
        $items[] = $part['name'] . ' × ' . $part['quantity'];
    }
    db_run('INSERT INTO requisition_history
        (requisition_id, revision, status, items_text, decided_by, decided_at, decision_note, purchase_order_id)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?)', [
        $requisition['id'], $requisition['revision'], $requisition['status'], implode(', ', $items),
        $requisition['decided_by'], $requisition['decided_at'], $requisition['decision_note'],
        $requisition['purchase_order_id'],
    ]);
}

/**
 * Synchronize a report's requisition with the parts on its current revision.
 *
 * @param int $jobId Job order ID.
 * @param int $reportId Technical report ID.
 * @param int $userId Requesting user ID.
 * @param array $parts Current requested parts.
 * @param int $revision Report revision number.
 * @param bool $reportChanged Whether the report contents changed.
 * @param string $now Write timestamp.
 * @param array|null $requisition Existing locked requisition with items, if present.
 * @return void
 */
function db_save_report_requisition($jobId, $reportId, $userId, $parts, $revision, $reportChanged, $now, $requisition)
{
    if (!$requisition) {
        if (!$parts) {
            return;
        }

        db_run('INSERT INTO purchase_requisitions
            (job_order_id, report_id, requested_by, status, revision, source_report_revision, created_at, updated_at, decision_note)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)', [$jobId, $reportId, $userId, 'Pending', 1, $revision, $now, $now, '']);
        $id = (int)db()->lastInsertId();
    } else {
        $id = (int)$requisition['id'];
        // Keep the current lines when this submission already matches the requisition revision.
        if ($requisition['items'] == $parts
            && ((!$reportChanged && $requisition['status'] === 'Pending')
                || (int)$requisition['source_report_revision'] === $revision)) {
            return;
        }

        // Save the prior decision before replacing its lines and resetting the requisition.
        db_record_requisition_decision($requisition);
        db_run('DELETE FROM requisition_items WHERE requisition_id = ?', [$id]);
        if (!$parts) {
            db_run('UPDATE purchase_requisitions SET status = ?, decision_note = ?, source_report_revision = ?,
                updated_at = ? WHERE id = ?', ['Cancelled', 'No parts requested on this report revision.', $revision, $now, $id]);
            return;
        }

        db_run('UPDATE purchase_requisitions SET job_order_id = ?, requested_by = ?, status = ?,
            revision = revision + 1, source_report_revision = ?, decided_by = NULL, decided_at = NULL,
            decision_note = ?, purchase_order_id = NULL, updated_at = ? WHERE id = ?',
            [$jobId, $userId, 'Pending', $revision, '', $now, $id]);
    }

    foreach ($parts as $part) {
        db_run('INSERT INTO requisition_items (requisition_id, item_id, name, quantity) VALUES (?, ?, ?, ?)',
            [$id, $part['item_id'], $part['name'], $part['quantity']]);
    }
}

/**
 * Submit a report and synchronize its requisition atomically.
 *
 * @param int $jobId Job order ID.
 * @param int $userId Submitting technician ID.
 * @param array $clean Validated report fields.
 * @param array $parts Requested part lines.
 * @return array Transaction result containing the report ID and stock shortages on success.
 */
function db_submit_job_report($jobId, $userId, $clean, $parts)
{
    /**
     * Write the report, its parts, and its requisition together.
     *
     * @return array Saved report ID and shortage messages.
     */
    return db_transaction(function () use ($jobId, $userId, $clean, $parts) {
        $job = db_one('SELECT status, technician_id FROM job_orders WHERE id = ? FOR UPDATE', [$jobId]);
        if (!$job || $job['status'] !== 'In Progress' || (int)$job['technician_id'] !== $userId) {
            throw new RuntimeException('This job order is no longer open for a report. Reload the page.');
        }

        $report = db_locked_job_report($jobId);
        $requisition = $report ? db_locked_report_requisition($report['id']) : null;
        if ($requisition) {
            db_check_job_requisition($requisition['id'],
                'Parts have already been issued for this request, so it cannot be revised.',
                'A purchase order already exists for this request, so it cannot be revised.');
        }

        // Acquire inventory locks in numeric item order before looking for shortages.
        $stockById = [];
        $itemIds = array_column($parts, 'item_id');
        sort($itemIds, SORT_NUMERIC);
        foreach ($itemIds as $itemId) {
            $item = db_one('SELECT name, status, quantity FROM inventory WHERE id = ? FOR UPDATE', [$itemId]);
            if (!$item) {
                throw new RuntimeException('One of the selected spare parts no longer exists.');
            }
            if ($item['status'] === 'archived') {
                throw new RuntimeException('One of the selected spare parts is archived and cannot be requested.');
            }
            $stockById[$itemId] = $item;
        }

        // Use current inventory names and report shortfalls without issuing any stock.
        $shortages = [];
        foreach ($parts as &$part) {
            $item = $stockById[$part['item_id']];
            $part['name'] = $item['name'];
            $stock = (int)$item['quantity'];
            if ($part['quantity'] > $stock) {
                $shortages[] = $part['name'] . ' needs ' . $part['quantity'] . ', only ' . $stock . ' in stock';
            }
        }
        unset($part);

        $now = date('Y-m-d H:i:s');
        $fields = [$userId, $clean['examination_results'], $clean['problems'], $clean['repairs'], $clean['notes']];
        $revision = 1;
        $changed = true;

        if ($report) {
            $reportId = (int)$report['id'];
            // Increment the report revision only when the fields or parts changed.
            $oldParts = db_all('SELECT item_id, name, quantity FROM report_parts
                WHERE report_id = ? ORDER BY id FOR UPDATE', [$reportId]);
            $changed = $oldParts != $parts;
            foreach ($clean as $field => $value) {
                $changed = $changed || ($report[$field] ?? '') !== $value;
            }
            $revision = (int)$report['revision'] + (int)$changed;

            db_run('UPDATE reports SET technician_id = ?, examination_results = ?, problems = ?, repairs = ?,
                notes = ?, revision = ?, updated_at = ?, review_status = ?, review_notes = ? WHERE id = ?',
                array_merge($fields, [$revision, $now, '', '', $reportId]));
            db_run('DELETE FROM report_parts WHERE report_id = ?', [$reportId]);
        } else {
            db_run('INSERT INTO reports
                (technician_id, examination_results, problems, repairs, notes, job_order_id, `date`, revision, created_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)', array_merge($fields, [$jobId, date('Y-m-d'), $revision, $now]));
            $reportId = (int)db()->lastInsertId();
        }

        foreach ($parts as $part) {
            db_run('INSERT INTO report_parts (report_id, item_id, name, quantity) VALUES (?, ?, ?, ?)',
                [$reportId, $part['item_id'], $part['name'], $part['quantity']]);
        }

        db_save_report_requisition($jobId, $reportId, $userId, $parts, $revision, $changed, $now, $requisition);
        db_run('UPDATE job_orders SET status = ?, submitted_at = ? WHERE id = ?',
            ['Waiting for Engineer Review', $now, $jobId]);
        return ['report_id' => $reportId, 'shortages' => $shortages];
    });
}

/**
 * Return an approved job and its report for revision when purchasing permits it.
 *
 * @param int $id Job order ID.
 * @param int $userId Reopening user ID.
 * @param string $reason Reason for reopening.
 * @return array Transaction result.
 */
function db_reopen_job_order($id, $userId, $reason)
{
    /**
     * Reset the job, report, and requisition for revision.
     *
     * @return void
     */
    return db_transaction(function () use ($id, $userId, $reason) {
        $job = db_one('SELECT status FROM job_orders WHERE id = ? FOR UPDATE', [$id]);
        if (!$job || $job['status'] !== 'Approved') {
            throw new RuntimeException('Only an approved job order can be returned for revision.');
        }

        $report = db_locked_job_report($id);
        $requisition = $report ? db_locked_report_requisition($report['id']) : null;
        $now = date('Y-m-d H:i:s');

        // Verify that purchasing permits revision and preserve the prior decision before resetting it.
        if ($requisition) {
            db_check_job_requisition($requisition['id'],
                'Parts have already been issued for this job, so the report can no longer be revised.',
                'Cancel or finish the open purchase order before returning the report.');
            db_record_requisition_decision($requisition);
            db_run('UPDATE purchase_requisitions SET status = ?, decided_by = NULL, decided_at = NULL,
                decision_note = ?, purchase_order_id = NULL, updated_at = ? WHERE id = ?',
                ['Pending', '', $now, $requisition['id']]);
        }

        if ($report) {
            db_run('UPDATE reports SET review_status = ?, review_notes = ? WHERE id = ?',
                ['Returned for revision', $reason, $report['id']]);
        }
        db_run('UPDATE job_orders SET status = ?, reopened_at = ?, reopened_by = ?, reopen_reason = ? WHERE id = ?',
            ['In Progress', $now, $userId, $reason, $id]);
    });
}

/**
 * Lock and fetch a requisition's line items.
 *
 * @param int $id Requisition ID.
 * @return array Locked requisition item rows.
 */
function db_locked_requisition_items($id)
{
    return db_all('SELECT item_id, name, quantity FROM requisition_items
        WHERE requisition_id = ? ORDER BY id FOR UPDATE', [$id]);
}

/**
 * Lock and fetch a purchase order's line items.
 *
 * @param int $id Purchase order ID.
 * @return array Locked purchase order item rows.
 */
function db_locked_purchase_order_items($id)
{
    return db_all('SELECT item_id, name, quantity FROM purchase_order_items
        WHERE purchase_order_id = ? ORDER BY id FOR UPDATE', [$id]);
}

/**
 * Lock the job linked to a requisition before locking the requisition.
 *
 * @param int $id Requisition ID.
 * @return array|null Job ID and status, if found.
 */
function db_locked_requisition_job($id)
{
    // Report revisions lock the job before the requisition.
    return db_one('SELECT id, status FROM job_orders
        WHERE id = (SELECT job_order_id FROM purchase_requisitions WHERE id = ?) FOR UPDATE', [$id]);
}

/**
 * Lock an order and its linked requisition in requisition-first order.
 *
 * @param int $id Purchase order ID.
 * @return array Order and requisition rows, either of which may be null.
 */
function db_locked_order_and_requisition($id)
{
    $link = db_one('SELECT requisition_id FROM purchase_orders WHERE id = ?', [$id]);
    if (!$link) {
        return [null, null];
    }

    // Order creation and report revisions lock the requisition before its orders.
    $requisition = $link['requisition_id']
        ? db_one('SELECT * FROM purchase_requisitions WHERE id = ? FOR UPDATE', [$link['requisition_id']])
        : null;
    $order = db_one('SELECT * FROM purchase_orders WHERE id = ? FOR UPDATE', [$id]);
    // Confirm the link still matches after acquiring both locks.
    if ($order && (int)$link['requisition_id'] !== (int)$order['requisition_id']) {
        throw new RuntimeException('The requisition linked to this order changed. Reload the order and try again.');
    }
    return [$order, $requisition];
}

/**
 * Check for a pending or partially issued order while locking any match.
 *
 * @param int $requisitionId Requisition ID.
 * @return bool Whether an open order exists.
 */
function db_has_open_purchase_order($requisitionId)
{
    return db_one('SELECT id FROM purchase_orders
        WHERE requisition_id = ? AND status IN (?, ?) LIMIT 1 FOR UPDATE',
        [$requisitionId, 'Pending', 'Partially Issued']) !== null;
}

/**
 * Read issue movements linked to a requisition or the supplied purchase order.
 *
 * @param int $requisitionId Requisition ID.
 * @param int|null $orderId Optional purchase order ID.
 * @return array Matching stock ledger rows.
 */
function db_purchase_issue_movements($requisitionId, $orderId = null)
{
    // With the parent rows locked, a committed read sees the latest issues
    // without taking locks on unrelated rows in the stock ledger.
    return db_all('SELECT item_id, type, quantity, requisition_id, purchase_order_id, issue_id
        FROM stock_movements WHERE type = ? AND (requisition_id = ? OR purchase_order_id = ?)',
        ['issue', $requisitionId, $orderId]);
}

/**
 * Lock each distinct inventory row in ascending ID order.
 *
 * @param array $itemIds Inventory item IDs.
 * @return array Inventory rows or missing-row nulls keyed by item ID.
 */
function db_locked_purchase_inventory($itemIds)
{
    $items = [];
    // Use consistent lock order when multiple operations touch the same parts.
    sort($itemIds, SORT_NUMERIC);
    foreach (array_unique($itemIds) as $itemId) {
        $items[$itemId] = db_one('SELECT name, status, quantity FROM inventory WHERE id = ? FOR UPDATE', [$itemId]);
    }
    return $items;
}

/**
 * Record a decision on a pending requisition after checking job and order state.
 *
 * @param int $id Requisition ID.
 * @param int $userId Deciding user ID.
 * @param string $status Target requisition status.
 * @param string $note Decision note.
 * @return array Transaction result with false for a missing requisition or true for a saved decision.
 */
function db_decide_requisition($id, $userId, $status, $note)
{
    /**
     * Record a decision after rechecking the locked requisition.
     *
     * @return bool Whether a decision was recorded.
     */
    return db_transaction(function () use ($id, $userId, $status, $note) {
        // For approval, lock the job before the requisition and require the job to be approved.
        $job = $status === 'Approved' ? db_locked_requisition_job($id) : null;
        $requisition = db_one('SELECT status, job_order_id FROM purchase_requisitions WHERE id = ? FOR UPDATE', [$id]);
        if (!$requisition) {
            return false;
        }
        if ($requisition['status'] !== 'Pending') {
            throw new RuntimeException('Only a pending requisition can be decided.');
        }
        if (db_has_open_purchase_order($id)) {
            throw new RuntimeException('This requisition already has an open purchase order.');
        }
        if ($status === 'Approved' && (!$job || (int)$job['id'] !== (int)$requisition['job_order_id']
            || $job['status'] !== 'Approved')) {
            throw new RuntimeException('The job order must be approved before the requisition can be approved.');
        }

        $now = date('Y-m-d H:i:s');
        db_run('UPDATE purchase_requisitions SET status = ?, decided_by = ?, decided_at = ?,
            decision_note = ?, updated_at = ? WHERE id = ?', [$status, $userId, $now, $note, $now, $id]);
        return true;
    }, true);
}

/**
 * Convert an approved requisition's remaining active lines to an order.
 *
 * @param int $id Requisition ID.
 * @param int $userId Creating user ID.
 * @return array Transaction result containing the new order ID on success.
 */
function db_create_purchase_order($id, $userId)
{
    /**
     * Create the order and convert its source requisition together.
     *
     * @return int New order ID.
     */
    return db_transaction(function () use ($id, $userId) {
        // The new order references the job as well as the requisition.
        $job = db_locked_requisition_job($id);
        $requisition = db_one('SELECT * FROM purchase_requisitions WHERE id = ? FOR UPDATE', [$id]);
        if (!$requisition) {
            throw new RuntimeException('Requisition not found.');
        }
        if ($requisition['status'] !== 'Approved') {
            throw new RuntimeException('Only an approved requisition can become a purchase order.');
        }
        if (db_has_open_purchase_order($id)) {
            throw new RuntimeException('This requisition already has an open purchase order.');
        }
        if (!$job || (int)$job['id'] !== (int)$requisition['job_order_id']) {
            throw new RuntimeException('The purchase order could not be created.');
        }

        // Order only unissued quantities for parts still available in the catalog.
        $items = db_locked_requisition_items($id);
        $movements = db_purchase_issue_movements($id);
        $inventory = db_locked_purchase_inventory(array_filter(array_column($items, 'item_id')));
        $lines = [];
        foreach ($items as $line) {
            $itemId = (int)$line['item_id'];
            $remaining = (int)$line['quantity'] - issued_for_requisition($movements, $id, $itemId);
            $item = $inventory[$itemId] ?? null;
            if ($remaining > 0 && $item && $item['status'] !== 'archived') {
                $lines[] = [$itemId, $item['name'], $remaining];
            }
        }
        if (!$lines) {
            throw new RuntimeException('There is nothing left to issue on this requisition.');
        }

        $now = date('Y-m-d H:i:s');
        db_run('INSERT INTO purchase_orders
            (requisition_id, job_order_id, report_id, `date`, status, created_by, created_at, cancel_reason)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            [$id, $requisition['job_order_id'], $requisition['report_id'], date('Y-m-d'), 'Pending', $userId, $now, '']);
        $orderId = (int)db()->lastInsertId();
        foreach ($lines as [$itemId, $name, $quantity]) {
            db_run('INSERT INTO purchase_order_items (purchase_order_id, item_id, name, quantity) VALUES (?, ?, ?, ?)',
                [$orderId, $itemId, $name, $quantity]);
        }
        db_run('UPDATE purchase_requisitions SET status = ?, purchase_order_id = ?, updated_at = ? WHERE id = ?',
            ['Converted', $orderId, $now, $id]);
        return $orderId;
    }, true);
}

/**
 * Cancel an open order and reopen its requisition if demand remains.
 *
 * @param int $id Purchase order ID.
 * @param array $user Acting user with ID and role.
 * @param string $reason Cancellation reason.
 * @return array Transaction result indicating whether the requisition reopened.
 */
function db_cancel_purchase_order($id, $user, $reason)
{
    /**
     * Cancel the order and release any remaining quantity back to the requisition.
     *
     * @return bool Whether the requisition reopened.
     */
    return db_transaction(function () use ($id, $user, $reason) {
        [$order, $requisition] = db_locked_order_and_requisition($id);
        if (!$order) {
            throw new RuntimeException('Purchase order not found.');
        }
        if (empty($order['requisition_id']) || !empty($order['legacy'])) {
            throw new RuntimeException('Legacy purchase orders cannot be cancelled.');
        }
        $status = $order['status'];
        if (!in_array($status, ['Pending', 'Partially Issued'], true)) {
            throw new RuntimeException('Only an open purchase order can be cancelled.');
        }
        // Owners can cancel any open order, and managers can cancel pending orders only.
        if ($user['role'] !== 'owner' && ($user['role'] !== 'manager' || $status !== 'Pending')) {
            throw new RuntimeException('You are not allowed to cancel this purchase order.');
        }
        if (mb_strlen($reason) < 5) {
            throw new RuntimeException('Write a short reason for cancelling the order.');
        }
        if (mb_strlen($reason) > 1000) {
            throw new RuntimeException('The reason must not be more than 1000 characters.');
        }

        $now = date('Y-m-d H:i:s');
        db_run('UPDATE purchase_orders SET status = ?, cancelled_at = ?, cancelled_by = ?, cancel_reason = ? WHERE id = ?',
            ['Cancelled', $now, $user['id'], $reason, $id]);

        // Reopen the converted requisition only if the ledger shows outstanding demand.
        if (!$requisition || $requisition['status'] !== 'Converted') {
            return false;
        }
        $requisitionId = (int)$requisition['id'];
        $items = db_locked_requisition_items($requisitionId);
        $movements = db_purchase_issue_movements($requisitionId);
        foreach ($items as $line) {
            $issued = issued_for_requisition($movements, $requisitionId, (int)$line['item_id']);
            if ((int)$line['quantity'] > $issued) {
                db_run('UPDATE purchase_requisitions SET status = ?, purchase_order_id = NULL, updated_at = ? WHERE id = ?',
                    ['Approved', $now, $requisitionId]);
                return true;
            }
        }
        return false;
    }, true);
}

/**
 * Issue validated parts and update the order status from the ledger.
 *
 * @param int $id Purchase order ID.
 * @param int $userId Issuing user ID.
 * @param mixed $issueInput Submitted quantities keyed by item ID.
 * @param mixed $snapshotInput Submitted already-issued quantities keyed by item ID.
 * @return array Transaction result containing the updated order status on success.
 */
function db_issue_purchase_order($id, $userId, $issueInput, $snapshotInput)
{
    /**
     * Write stock movements and update order status together.
     *
     * @return string Updated purchase order status.
     */
    return db_transaction(function () use ($id, $userId, $issueInput, $snapshotInput) {
        [$order, $requisition] = db_locked_order_and_requisition($id);
        if (!$order) {
            throw new RuntimeException('Purchase order not found.');
        }
        if (empty($order['requisition_id']) || !empty($order['legacy'])) {
            throw new RuntimeException('Legacy purchase orders are read-only.');
        }
        if (!in_array($order['status'], ['Pending', 'Partially Issued'], true)) {
            throw new RuntimeException('This purchase order is not open for issuing.');
        }
        if (!$requisition) {
            throw new RuntimeException('The requisition linked to this order is missing.');
        }

        $order['items'] = db_locked_purchase_order_items($id);
        $requisition['items'] = db_locked_requisition_items($requisition['id']);
        $movements = db_purchase_issue_movements($requisition['id'], $id);

        if (!is_array($issueInput) || !is_array($snapshotInput)) {
            throw new RuntimeException('The issue form could not be read.');
        }

        // Every posted key must be a real line of this order.
        $orderItemIds = [];
        foreach (($order['items'] ?? []) as $line) {
            $itemId = (int)($line['item_id'] ?? 0);

            if ($itemId <= 0 || isset($orderItemIds[$itemId])) {
                throw new RuntimeException('This purchase order has an invalid or duplicate part line.');
            }
            $orderItemIds[$itemId] = true;
        }

        foreach (array_keys($issueInput) as $key) {
            if (!isset($orderItemIds[(int)$key])) {
                throw new RuntimeException('The issue form contains a part that is not on this order.');
            }
        }

        $inventory = db_locked_purchase_inventory(array_keys($orderItemIds));
        $errors = [];
        $changes = [];
        $issueId = next_issue_number($movements, $id);

        foreach (($order['items'] ?? []) as $line) {
            $itemId     = (int)($line['item_id'] ?? 0);
            $requested  = (int)($line['quantity'] ?? 0);
            $rawQty     = $issueInput[$itemId] ?? '0';

            if (!is_string($rawQty) || !ctype_digit(trim($rawQty))) {
                $errors[] = 'Enter a whole number for "' . ($line['name'] ?? 'part') . '".';
                continue;
            }

            $issueQty = (int)trim($rawQty);
            if ($issueQty === 0) {
                continue;
            }

            // Replay / stale-tab protection: the page must still see the same
            // already-issued quantity that the server sees now.
            $rawBefore = $snapshotInput[$itemId] ?? null;
            if ($rawBefore === null || !is_string($rawBefore) || !ctype_digit(trim($rawBefore))) {
                $errors[] = 'The issue page is out of date. Reload the order and try again.';
                continue;
            }

            $poIssued = issued_for_purchase_order($movements, $id, $itemId);

            if ((int)trim($rawBefore) !== $poIssued) {
                $errors[] = 'Someone already issued parts for "' . ($line['name'] ?? 'part')
                          . '". Reload the order before issuing again.';
                continue;
            }

            // Cap each issue by the remaining quantity on both the requisition and the order.
            $prIssued    = issued_for_requisition($movements, (int)$requisition['id'], $itemId);
            $prLine      = requisition_item($requisition, $itemId);
            $prApproved  = $prLine ? (int)($prLine['quantity'] ?? 0) : 0;
            $prRemaining = max(0, $prApproved - $prIssued);
            $poRemaining = max(0, $requested - $poIssued);
            $allowedByRequest = min($poRemaining, $prRemaining);

            $item  = $inventory[$itemId] ?? null;
            $stock = $item ? (int)($item['quantity'] ?? 0) : 0;

            if (!$item) {
                $errors[] = 'Part "' . ($line['name'] ?? 'item') . '" no longer exists in the inventory.';
                continue;
            }

            if (($item['status'] ?? 'active') === 'archived') {
                $errors[] = 'Part "' . $item['name'] . '" is archived and cannot be issued.';
                continue;
            }

            $allowed = min($allowedByRequest, $stock);

            if ($issueQty > $allowed) {
                if ($stock < $allowedByRequest) {
                    $errors[] = 'Not enough stock for "' . $item['name'] . '": '
                              . $allowedByRequest . ' needed, only ' . $stock . ' available.';
                } else {
                    $errors[] = 'You can issue at most ' . $allowed . ' of "' . $item['name'] . '".';
                }
                continue;
            }

            $changes[] = [
                'key'               => 'issue:po:' . $id . ':' . $issueId . ':' . $itemId,
                'type'              => 'issue',
                'item_id'           => $itemId,
                'quantity'          => -1 * $issueQty,
                'reference_type'    => 'purchase_order',
                'reference_id'      => $id,
                'user_id'           => $userId,
                'note'              => 'Issued through purchase order #' . $id,
                'requisition_id'    => (int)$requisition['id'],
                'purchase_order_id' => $id,
                'job_order_id'      => (int)($order['job_order_id'] ?? 0),
                'report_id'         => (int)($order['report_id'] ?? 0),
                'issue_id'          => $issueId,
            ];
        }

        if ($errors) {
            throw new RuntimeException(implode(' ', $errors));
        }

        if (!$changes) {
            throw new RuntimeException('Enter at least one quantity to issue.');
        }

        // Record all issues before recalculating the order status in the same transaction.
        $stockResult = apply_stock_changes($changes);
        if (!$stockResult['ok']) {
            error_log(implode(' ', $stockResult['errors']));
            throw new RuntimeException('The parts could not be issued.');
        }

        $movements = db_purchase_issue_movements($requisition['id'], $id);
        $status = purchase_order_status_from_ledger($order, $movements, $id);
        $now = date('Y-m-d H:i:s');
        db_run('UPDATE purchase_orders SET status = ?, updated_at = ?, issued_at = ? WHERE id = ?',
            [$status, $now, $status === 'Issued' ? $now : $order['issued_at'], $id]);
        return $status;
    }, true);
}
