<?php
require '../includes/config.php';
require_area('approvals_view');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    set_flash('Use the approval request page to make a decision.', 'warning');
    redirect('approvals/index.php');
}

csrf_check();
$user = current_user();
$id = post_string('id');
$id = ctype_digit($id) ? (int)$id : 0;
$action = post_string('action');
$note = trim(post_string('decision_note'));

if (mb_strlen($note) > 1000) {
    set_flash('The decision note must not be more than 1000 characters.', 'warning');
    redirect('approvals/index.php');
}

if ($action === 'cancel') {
    if ($user['role'] !== 'manager') {
        http_response_code(403);
        exit('Only the manager who created a request can cancel it.');
    }

    $result = db_cancel_stock_adjustment_request($id, (int)$user['id']);
    if ($result['ok'] && $result['value']) {
        set_flash('Approval request #' . $id . ' was cancelled.');
    } else {
        set_flash('The request could not be cancelled.', 'warning');
    }
    redirect('approvals/index.php');
}

require_role('owner');
if (!in_array($action, ['approve', 'reject'], true)) {
    set_flash('Choose Approve or Reject.', 'warning');
    redirect('approvals/index.php');
}
if ($action === 'reject' && mb_strlen($note) < 5) {
    set_flash('Write a short note explaining the rejection.', 'warning');
    redirect('approvals/index.php');
}

$result = db_decide_stock_adjustment_request($id, (int)$user['id'], $action, $note);
if (!$result['ok']) {
    set_flash($result['error'] ?? 'The request could not be processed.', 'warning');
} elseif ($action === 'reject') {
    set_flash('Approval request #' . $id . ' was rejected.');
} else {
    set_flash('Approval request #' . $id . ' was approved and the stock adjustment was applied.');
}
redirect('approvals/index.php');
