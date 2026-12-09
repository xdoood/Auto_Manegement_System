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

function db_in_transaction() { return db()->inTransaction(); }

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

function apply_stock_changes_locked($changes) { return apply_stock_changes($changes); }

function get_users() { return db_all('SELECT * FROM users ORDER BY id'); }
function get_cars() { return db_all('SELECT * FROM cars ORDER BY id'); }
function get_inventory() { return db_all('SELECT * FROM inventory ORDER BY id'); }
function get_job_orders() { return db_all('SELECT * FROM job_orders ORDER BY id'); }
function get_financials() { return db_all('SELECT * FROM financials ORDER BY id'); }

// SQL movements are committed with their stock change. Keep the flag that
// existing issued-quantity helpers use to identify settled movements.
function get_movements() { return db_all('SELECT stock_movements.*, 1 AS applied FROM stock_movements ORDER BY id'); }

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

// A job action owns its transaction. Validation failures carry their existing
// form message, while database errors use the page's generic save message.
function db_job_transaction(callable $action)
{
    $pdo = db();
    try {
        $pdo->beginTransaction();
        $value = $action();
        $pdo->commit();
        return ['ok' => true, 'value' => $value];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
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

function db_create_job_order($clean, $technicianId, $userId)
{
    return db_job_transaction(function () use ($clean, $technicianId, $userId) {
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
    return db_job_transaction(function () use ($id, $technicianId, $userId) {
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
    return db_job_transaction(function () use ($id, $technicianId) {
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
    return db_job_transaction(function () use ($id, $userId) {
        $job = db_one('SELECT status FROM job_orders WHERE id = ? FOR UPDATE', [$id]);
        if (!$job || $job['status'] !== 'Approved') {
            return false;
        }
        db_run('UPDATE job_orders SET status = ?, completed_at = ?, completed_by = ? WHERE id = ?',
            ['Completed', date('Y-m-d H:i:s'), $userId, $id]);
        return true;
    });
}

function db_review_job_report($id, $reportId, $userId, $approve, $notes)
{
    return db_job_transaction(function () use ($id, $reportId, $userId, $approve, $notes) {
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
        $requisition['items'] = db_all('SELECT item_id, name, quantity FROM requisition_items
            WHERE requisition_id = ? ORDER BY id FOR UPDATE', [$requisition['id']]);
    }
    return $requisition;
}

function db_check_job_requisition($id, $issuedError, $orderError)
{
    $orders = db_all('SELECT status FROM purchase_orders WHERE requisition_id = ? FOR UPDATE', [$id]);
    $issues = db_all('SELECT quantity FROM stock_movements WHERE requisition_id = ? AND type = ? FOR UPDATE',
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
    return db_job_transaction(function () use ($jobId, $userId, $clean, $parts) {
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
    return db_job_transaction(function () use ($id, $userId, $reason) {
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
