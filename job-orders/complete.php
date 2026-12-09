<?php
// job-orders/complete.php — close a job order after the repair is really done.
// This is a separate action; approving a report or issuing parts never calls it.
require '../includes/config.php';
require_area('job_orders_manage');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    set_flash('Use the Mark Completed button to close a job order.', 'warning');
    redirect('job-orders/index.php');
}

csrf_check();

$user = current_user();

$id = post_string('id');
$id = ctype_digit($id) ? (int)$id : 0;

$result = db_complete_job_order($id, (int)$user['id']);
$completed = $result['value'] ?? false;

if (!$result['ok']) {
    set_flash('The job order could not be completed. Please try again.', 'danger');
} elseif (!$completed) {
    set_flash('Only an approved job order can be marked completed.', 'warning');
} else {
    set_flash('Job order #' . $id . ' is completed.');
}

redirect('job-orders/view.php?id=' . $id);
