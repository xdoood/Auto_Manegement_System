<?php

function db()
{
    static $pdo;
    if (!$pdo) {
        $pdo = new PDO('mysql:host=127.0.0.1;dbname=auto_management;charset=utf8mb4', 'root', '', [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    }
    return $pdo;
}

function db_all($sql, $params = [])
{
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

function db_one($sql, $params = [])
{
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    $row = $stmt->fetch();
    return $row === false ? null : $row;
}

function db_run($sql, $params = [])
{
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    return $stmt;
}

function apply_stock_changes($changes)
{
    $pdo = db();
    $owned = !$pdo->inTransaction();
    if ($owned) $pdo->beginTransaction();
    try {
        $ids = [];
        foreach ($changes as $change) $ids[(int)$change['item_id']] = true;
        $items = [];
        $q = $pdo->prepare('SELECT * FROM inventory WHERE id = ? FOR UPDATE');
        foreach (array_keys($ids) as $itemId) {
            $q->execute([$itemId]); $item = $q->fetch();
            if (!$item || $item['status'] === 'archived') throw new RuntimeException('Stock item is missing or archived.');
            $items[$itemId] = $item;
        }
        $keyCheck = $pdo->prepare('SELECT id FROM stock_movements WHERE `key` = ?');
        $insert = $pdo->prepare('INSERT INTO stock_movements (`key`,type,item_id,item_name,quantity,quantity_before,quantity_after,reference_type,reference_id,user_id,`date`,created_at,note,requisition_id,purchase_order_id,job_order_id,report_id,issue_id) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
        $update = $pdo->prepare('UPDATE inventory SET quantity = ? WHERE id = ?');
        $movementIds = [];
        foreach ($changes as $change) {
            $itemId=(int)$change['item_id']; $delta=(int)$change['quantity']; $key=(string)($change['key'] ?? ($change['type'].':'.$itemId.':'.uniqid()));
            $keyCheck->execute([$key]); if ($keyCheck->fetch()) throw new RuntimeException('Duplicate stock movement key.');
            $before=(int)$items[$itemId]['quantity']; $after=$before+$delta;
            if ($after < 0) throw new RuntimeException('Stock cannot become negative.');
            $insert->execute([$key,$change['type'],$itemId,$items[$itemId]['name'],$delta,$before,$after,$change['reference_type'] ?? '',$change['reference_id'] ?? null,$change['user_id'] ?? null,date('Y-m-d'),date('Y-m-d H:i:s'),$change['note'] ?? '',$change['requisition_id'] ?? null,$change['purchase_order_id'] ?? null,$change['job_order_id'] ?? null,$change['report_id'] ?? null,$change['issue_id'] ?? null]);
            $movementIds[]=(int)$pdo->lastInsertId(); $update->execute([$after,$itemId]); $items[$itemId]['quantity']=$after;
        }
        if ($owned) $pdo->commit();
        return ['ok'=>true,'errors'=>[],'movement_ids'=>$movementIds];
    } catch (Throwable $e) { if ($owned && $pdo->inTransaction()) $pdo->rollBack(); return ['ok'=>false,'errors'=>[$e->getMessage()],'movement_ids'=>[]]; }
}

function get_users() { return db_all('SELECT * FROM users ORDER BY id'); }
function get_cars() { return db_all('SELECT * FROM cars ORDER BY id'); }
function get_inventory() { return db_all('SELECT * FROM inventory ORDER BY id'); }
function get_job_orders() { return db_all('SELECT * FROM job_orders ORDER BY id'); }
function get_financials() { return db_all('SELECT * FROM financials ORDER BY id'); }

function get_movements() { return db_all('SELECT * FROM stock_movements ORDER BY id'); }

function get_reports()
{
    $rows = db_all('SELECT r.* FROM reports r ORDER BY r.id');
    foreach ($rows as &$row) {
        $row['spare_parts'] = db_all('SELECT item_id, name, quantity FROM report_parts WHERE report_id = ? ORDER BY id', [$row['id']]);
    }
    return $rows;
}

function get_requisitions()
{
    $rows = db_all('SELECT * FROM purchase_requisitions ORDER BY id');
    foreach ($rows as &$row) {
        $row['items'] = db_all('SELECT item_id, name, quantity FROM requisition_items WHERE requisition_id = ? ORDER BY id', [$row['id']]);
        $row['history'] = db_all('SELECT revision, status, items_text, decided_by, decided_at, decision_note, purchase_order_id FROM requisition_history WHERE requisition_id = ? ORDER BY revision', [$row['id']]);
    }
    return $rows;
}

function get_purchase_orders()
{
    $rows = db_all('SELECT * FROM purchase_orders ORDER BY id');
    foreach ($rows as &$row) {
        $row['items'] = db_all('SELECT item_id, name, quantity FROM purchase_order_items WHERE purchase_order_id = ? ORDER BY id', [$row['id']]);
    }
    return $rows;
}

function get_approvals()
{
    $rows = db_all('SELECT * FROM approvals ORDER BY id');
    foreach ($rows as &$row) {
        $row['payload'] = ['quantity' => $row['quantity'], 'quantity_at_request' => $row['quantity_at_request']];
    }
    return $rows;
}

// Each action owns its transaction. Validation failures carry their existing
// form message, while database errors use the page's generic save message.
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

function db_create_customer_car($ownerId, $form)
{
    return db_transaction(function () use ($ownerId, $form) {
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

function db_get_user($id)
{
    return db_one('SELECT id, username, name, email, phone, role, status FROM users WHERE id = ?', [$id]);
}

function db_insert_user($form, $passwordHash, $role)
{
    db_run('INSERT INTO users (username, name, email, phone, age, gender, password, role, status)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)', [
        $form['username'], $form['name'], $form['email'], $form['phone'], (int)$form['age'],
        $form['gender'], $passwordHash, $role, 'active',
    ]);
}

function db_user_duplicate_field(PDOException $exception)
{
    if ((int)($exception->errorInfo[1] ?? 0) !== 1062) {
        return null;
    }

    $message = (string)($exception->errorInfo[2] ?? '');
    $key = substr($message, strrpos($message, ' ') + 1);
    return strpos($key, 'username') !== false ? 'username' : 'email';
}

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

function db_require_active_admin($admin)
{
    if (!$admin || $admin['role'] !== 'admin' || $admin['status'] !== 'active') {
        throw new RuntimeException('An active admin account is required to manage users.');
    }
}

function db_create_user($form, $passwordHash, $adminId)
{
    return db_transaction(function () use ($form, $passwordHash, $adminId) {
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

function db_edit_user($id, $form, $passwordHash, $adminId)
{
    return db_transaction(function () use ($id, $form, $passwordHash, $adminId) {
        $lockedUsers = array_column(db_all(
            'SELECT id, role, status FROM users WHERE id IN (?, ?) ORDER BY id FOR UPDATE',
            [$id, $adminId]
        ), null, 'id');
        db_require_active_admin($lockedUsers[$adminId] ?? null);

        if (!isset($lockedUsers[$id])) {
            throw new RuntimeException('User not found.');
        }
        if ($id === $adminId && ($form['role'] !== 'admin' || $form['status'] !== 'active')) {
            throw new RuntimeException('Your own account must stay active with the Admin role.');
        }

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

function db_update_password($id, $hash)
{
    return db_run('UPDATE users SET password = ? WHERE id = ?', [$hash, $id])->rowCount() > 0;
}

function db_update_profile($id, $form)
{
    if (db_one('SELECT id FROM users WHERE LOWER(email) = LOWER(?) AND id <> ?', [$form['email'], $id])) {
        return 'email_taken';
    }

    $result = db_run('UPDATE users SET name = ?, email = ?, phone = ? WHERE id = ?',
        [$form['name'], $form['email'], $form['phone'], $id]);
    return $result->rowCount() > 0 ? 'updated' : 'unchanged';
}

function db_update_service_interval($id, $months)
{
    $result = db_run('UPDATE cars SET service_interval_months = ? WHERE id = ?', [$months, $id]);
    return $result->rowCount() > 0 || db_one('SELECT id FROM cars WHERE id = ?', [$id]) !== null;
}

function db_create_stock_adjustment_request($userId, $item, $form)
{
    db_run('INSERT INTO approvals (requester_id, action_type, related_type, related_id, description,
        quantity, quantity_at_request, status, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)', [
        $userId, 'stock_adjustment', 'inventory_item', (int)$item['id'], $form['description'],
        (int)$form['quantity'], (int)$item['quantity'], 'Pending', date('Y-m-d H:i:s'),
    ]);
    return (int)db()->lastInsertId();
}

function db_cancel_stock_adjustment_request($id, $userId)
{
    return db_transaction(function () use ($id, $userId) {
        $approval = db_one('SELECT requester_id, status FROM approvals WHERE id = ? FOR UPDATE', [$id]);
        if (!$approval || (int)$approval['requester_id'] !== $userId || $approval['status'] !== 'Pending') {
            return false;
        }

        db_run('UPDATE approvals SET status = ?, decided_by = ?, decided_at = ?, decision_note = ? WHERE id = ?',
            ['Cancelled', $userId, date('Y-m-d H:i:s'), 'Cancelled by requester.', $id]);
        return true;
    });
}

function db_decide_stock_adjustment_request($id, $userId, $action, $note)
{
    return db_transaction(function () use ($id, $userId, $action, $note) {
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

        $item = db_one('SELECT * FROM inventory WHERE id = ? FOR UPDATE', [(int)$approval['related_id']]);
        if (!$item || $item['status'] === 'archived') {
            throw new RuntimeException('The inventory item is missing or archived.');
        }

        $target = (int)$approval['quantity'];
        if ($target < 0 || $target > 100000) {
            throw new RuntimeException('The requested target quantity is out of range.');
        }

        $before = (int)$item['quantity'];
        $key = 'adjust:approval:' . $id;
        if (db_one('SELECT id FROM stock_movements WHERE `key` = ?', [$key])) {
            throw new RuntimeException('This request has already created a stock movement.');
        }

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

function db_create_inventory_item($item, $openingQuantity, $userId)
{
    return db_transaction(function () use ($item, $openingQuantity, $userId) {
        db_run('INSERT INTO inventory (name, description, quantity, unit_price, min_stock, status)
            VALUES (?, ?, ?, ?, ?, ?)',
            [$item['name'], $item['description'], 0, $item['unit_price'], $item['min_stock'], 'active']);
        $id = (int)db()->lastInsertId();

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

function db_edit_inventory_item($id, $clean, $original, $isManager, $userId)
{
    return db_transaction(function () use ($id, $clean, $original, $isManager, $userId) {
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

function db_archive_inventory_item($id, $user)
{
    return db_transaction(function () use ($id, $user) {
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

function db_restore_inventory_item($id)
{
    return db_transaction(function () use ($id) {
        $item = db_one('SELECT status FROM inventory WHERE id = ? FOR UPDATE', [$id]);
        if (!$item || $item['status'] !== 'archived') {
            throw new RuntimeException('The item could not be restored.');
        }
        db_run('UPDATE inventory SET status = ?, archived_at = NULL, archived_by = NULL WHERE id = ?',
            ['active', $id]);
    });
}

function db_create_job_order($clean, $technicianId, $userId)
{
    return db_transaction(function () use ($clean, $technicianId, $userId) {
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

function db_assign_job_order($id, $technicianId, $userId)
{
    return db_transaction(function () use ($id, $technicianId, $userId) {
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

function db_start_job_order($id, $technicianId)
{
    return db_transaction(function () use ($id, $technicianId) {
        $job = db_one('SELECT status, technician_id FROM job_orders WHERE id = ? FOR UPDATE', [$id]);
        if (!$job || $job['status'] !== 'Assigned' || (int)$job['technician_id'] !== $technicianId) {
            return false;
        }
        db_run('UPDATE job_orders SET status = ?, started_at = ? WHERE id = ?',
            ['In Progress', date('Y-m-d H:i:s'), $id]);
        return true;
    });
}

function db_complete_job_order($id, $userId)
{
    return db_transaction(function () use ($id, $userId) {
        $job = db_one('SELECT status FROM job_orders WHERE id = ? FOR UPDATE', [$id]);
        if (!$job || $job['status'] !== 'Approved') {
            return false;
        }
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

function db_review_job_report($id, $reportId, $userId, $approve, $notes)
{
    return db_transaction(function () use ($id, $reportId, $userId, $approve, $notes) {
        $job = db_one('SELECT status, approved_at FROM job_orders WHERE id = ? FOR UPDATE', [$id]);
        if (!$job || $job['status'] !== 'Waiting for Engineer Review') {
            return false;
        }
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

function db_locked_job_report($jobId)
{
    return db_one('SELECT * FROM reports WHERE job_order_id = ? ORDER BY id DESC LIMIT 1 FOR UPDATE', [$jobId]);
}

function db_locked_report_requisition($reportId)
{
    $requisition = db_one('SELECT * FROM purchase_requisitions WHERE report_id = ? ORDER BY id LIMIT 1 FOR UPDATE',
        [$reportId]);
    if ($requisition) {
        $requisition['items'] = db_locked_requisition_items($requisition['id']);
    }
    return $requisition;
}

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

function db_record_requisition_decision($requisition)
{
    if (empty($requisition['decided_by']) && empty($requisition['decided_at'])
        && !in_array($requisition['status'], ['Rejected', 'Approved', 'Cancelled'], true)) {
        return;
    }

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
        if ($requisition['items'] == $parts
            && ((!$reportChanged && $requisition['status'] === 'Pending')
                || (int)$requisition['source_report_revision'] === $revision)) {
            return;
        }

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

function db_submit_job_report($jobId, $userId, $clean, $parts)
{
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

function db_reopen_job_order($id, $userId, $reason)
{
    return db_transaction(function () use ($id, $userId, $reason) {
        $job = db_one('SELECT status FROM job_orders WHERE id = ? FOR UPDATE', [$id]);
        if (!$job || $job['status'] !== 'Approved') {
            throw new RuntimeException('Only an approved job order can be returned for revision.');
        }

        $report = db_locked_job_report($id);
        $requisition = $report ? db_locked_report_requisition($report['id']) : null;
        $now = date('Y-m-d H:i:s');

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

function db_locked_requisition_items($id)
{
    return db_all('SELECT item_id, name, quantity FROM requisition_items
        WHERE requisition_id = ? ORDER BY id FOR UPDATE', [$id]);
}

function db_locked_purchase_order_items($id)
{
    return db_all('SELECT item_id, name, quantity FROM purchase_order_items
        WHERE purchase_order_id = ? ORDER BY id FOR UPDATE', [$id]);
}

function db_locked_requisition_job($id)
{
    // Report revisions lock the job before the requisition.
    return db_one('SELECT id, status FROM job_orders
        WHERE id = (SELECT job_order_id FROM purchase_requisitions WHERE id = ?) FOR UPDATE', [$id]);
}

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
    if ($order && (int)$link['requisition_id'] !== (int)$order['requisition_id']) {
        throw new RuntimeException('The requisition linked to this order changed. Reload the order and try again.');
    }
    return [$order, $requisition];
}

function db_has_open_purchase_order($requisitionId)
{
    return db_one('SELECT id FROM purchase_orders
        WHERE requisition_id = ? AND status IN (?, ?) LIMIT 1 FOR UPDATE',
        [$requisitionId, 'Pending', 'Partially Issued']) !== null;
}

function db_purchase_issue_movements($requisitionId, $orderId = null)
{
    // With the parent rows locked, a committed read sees the latest issues
    // without taking locks on unrelated rows in the stock ledger.
    return db_all('SELECT item_id, type, quantity, requisition_id, purchase_order_id, issue_id
        FROM stock_movements WHERE type = ? AND (requisition_id = ? OR purchase_order_id = ?)',
        ['issue', $requisitionId, $orderId]);
}

function db_locked_purchase_inventory($itemIds)
{
    $items = [];
    sort($itemIds, SORT_NUMERIC);
    foreach (array_unique($itemIds) as $itemId) {
        $items[$itemId] = db_one('SELECT name, status, quantity FROM inventory WHERE id = ? FOR UPDATE', [$itemId]);
    }
    return $items;
}

function db_decide_requisition($id, $userId, $status, $note)
{
    return db_transaction(function () use ($id, $userId, $status, $note) {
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

function db_create_purchase_order($id, $userId)
{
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

function db_cancel_purchase_order($id, $user, $reason)
{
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

function db_issue_purchase_order($id, $userId, $issueInput, $snapshotInput)
{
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
