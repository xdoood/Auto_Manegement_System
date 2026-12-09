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
        $row['payload'] = [
            'quantity' => $row['quantity'],
            'quantity_at_request' => $row['quantity_at_request'],
        ];
    }
    return $rows;
}
