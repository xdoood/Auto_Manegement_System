<?php
// job-orders/assign.php — assign a technical employee to a job order.
// POST only: assigning from a link would let any page change the data.
require '../includes/config.php';
require_area('job_orders_manage');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    set_flash('Use the assignment form to assign a technician.', 'warning');
    redirect('job-orders/index.php');
}

csrf_check();

$user = current_user();

$id = post_string('id');
$id = ctype_digit($id) ? (int)$id : 0;

$technicianId = post_string('technician_id');
$technicianId = ctype_digit($technicianId) ? (int)$technicianId : 0;

if ($id <= 0) {
    set_flash('That job order could not be found.', 'warning');
    redirect('job-orders/index.php');
}

// The technician must exist, be a technical employee and be active.
$technician = find_by_id(read_json('users.json'), $technicianId);

if (!$technician
    || ($technician['role'] ?? '') !== 'technical'
    || ($technician['status'] ?? 'active') !== 'active') {
    set_flash('Choose an active technical employee.', 'danger');
    redirect('job-orders/view.php?id=' . $id);
}

$changed = false;
$blocked = false;

$result = update_json('job_orders.json', function (&$orders) use ($id, $technicianId, $user, &$changed, &$blocked) {
    foreach ($orders as $index => $order) {
        if ((int)($order['id'] ?? 0) !== $id) {
            continue;
        }

        $status = $order['status'] ?? '';

        // Only a job that has not started yet may be assigned.
        if ($status !== 'Open' && $status !== 'Assigned') {
            $blocked = true;
            return false;
        }

        $orders[$index]['technician_id'] = $technicianId;
        $orders[$index]['status']        = 'Assigned';
        $orders[$index]['assigned_by']   = (int)$user['id'];
        $orders[$index]['assigned_at']   = date('Y-m-d H:i:s');

        $changed = true;
        return true;
    }

    return false;
});

if (!$result['ok']) {
    set_flash('The assignment could not be saved. Please try again.', 'danger');
} elseif ($blocked) {
    set_flash('This job order has already started, so it cannot be reassigned.', 'warning');
} elseif (!$changed) {
    set_flash('That job order no longer exists.', 'warning');
} else {
    set_flash('Job order #' . $id . ' has been assigned to ' . $technician['name'] . '.');
}

redirect('job-orders/view.php?id=' . $id);
