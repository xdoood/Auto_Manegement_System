<?php
// approvals/index.php — owner sees every request; manager sees their own.
// This is separate from purchase requisition approval.
require '../includes/config.php';
require_area('approvals_view');

$user = current_user();

$approvals = read_json('approvals.json');
$inventory = read_json('inventory.json');
$users     = read_json('users.json');

$inventoryById = index_by_id($inventory);
$usersById     = index_by_id($users);

// Managers only see their own requests.
if ($user['role'] === 'manager') {
    $visible = [];
    foreach ($approvals as $approval) {
        if ((int)($approval['requester_id'] ?? 0) === (int)$user['id']) {
            $visible[] = $approval;
        }
    }
} else {
    $visible = $approvals;
}

// Newest first, pending at the top.
usort($visible, function ($a, $b) {
    $aPending = (($a['status'] ?? '') === 'Pending') ? 1 : 0;
    $bPending = (($b['status'] ?? '') === 'Pending') ? 1 : 0;

    if ($aPending !== $bPending) {
        return $bPending <=> $aPending;
    }
    return (int)($b['id'] ?? 0) <=> (int)($a['id'] ?? 0);
});

$pendingCount = 0;
foreach ($visible as $approval) {
    if (($approval['status'] ?? '') === 'Pending') {
        $pendingCount++;
    }
}

$pageTitle = 'Approval Requests';
require '../includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-end mb-3">
    <div>
        <h3 class="mb-1">Approval Requests</h3>
        <p class="text-soft mb-0">
            <?= $user['role'] === 'owner'
                ? 'Manager requests that need an owner decision.'
                : 'Requests you sent to the owner.' ?>
        </p>
    </div>
    <div class="d-flex gap-2">
        <?php if (can('approvals_request')): ?>
            <a class="btn btn-brand btn-sm" href="<?= e(url('approvals/create.php')) ?>">New Request</a>
        <?php endif; ?>
    </div>
</div>

<div class="row g-3 mb-3">
    <div class="col-6 col-lg-4">
        <div class="card card-hover h-100">
            <div class="card-body stat">
                <span class="stat-label">Pending</span>
                <span class="stat-value"><?= e($pendingCount) ?></span>
                <span class="stat-hint">waiting for a decision</span>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-4">
        <div class="card card-hover h-100">
            <div class="card-body stat">
                <span class="stat-label">Total Requests</span>
                <span class="stat-value"><?= e(count($visible)) ?></span>
                <span class="stat-hint">visible to you</span>
            </div>
        </div>
    </div>
    <div class="col-12 col-lg-4">
        <div class="card card-hover h-100">
            <div class="card-body stat">
                <span class="stat-label">How it works</span>
                <p class="stat-hint mb-0">
                    The requested action only runs after the owner approves it.
                    Approving a stock adjustment writes a stock-ledger entry.
                </p>
            </div>
        </div>
    </div>
</div>

<?php if (!$visible): ?>
    <div class="card">
        <div class="card-body">
            <p class="text-soft mb-0">No approval requests yet.</p>
        </div>
    </div>
<?php else: ?>
    <?php foreach ($visible as $approval): ?>
        <?php
        $status    = $approval['status'] ?? 'Pending';
        $requester = $usersById[(int)($approval['requester_id'] ?? 0)] ?? null;
        $decider   = $usersById[(int)($approval['decided_by'] ?? 0)] ?? null;
        $item      = $inventoryById[(int)($approval['related_id'] ?? 0)] ?? null;
        $target    = (int)($approval['payload']['quantity'] ?? 0);
        $current   = $item ? (int)($item['quantity'] ?? 0) : 0;
        ?>
        <div class="card mb-3">
            <div class="card-body">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                    <div>
                        <h6 class="section-title mb-1">
                            Request #<?= e($approval['id']) ?>
                            <span class="pill <?= e(pill_class($status)) ?>"><?= e($status) ?></span>
                        </h6>
                        <p class="text-soft mb-0">
                            <?= e(approval_type_label($approval['action_type'] ?? '')) ?> ·
                            by <?= e($requester['name'] ?? 'Unknown') ?> ·
                            <?= e($approval['created_at'] ?? '-') ?>
                        </p>
                    </div>
                    <span class="pill pill-neutral">
                        <?= e($item['name'] ?? 'item #' . ($approval['related_id'] ?? '?')) ?>
                    </span>
                </div>

                <p class="mb-2"><?= nl2br(e($approval['description'] ?? '')) ?></p>

                <table class="table table-sm mb-0">
                    <tbody>
                        <tr>
                            <td class="text-soft">Quantity when requested</td>
                            <td class="text-end"><?= e($approval['payload']['quantity_at_request'] ?? '-') ?></td>
                        </tr>
                        <tr>
                            <td class="text-soft">Requested target quantity</td>
                            <td class="text-end"><?= e($target) ?></td>
                        </tr>
                        <tr>
                            <td class="text-soft">Current quantity now</td>
                            <td class="text-end"><?= e($item ? $current : 'item missing') ?></td>
                        </tr>
                        <tr>
                            <td class="text-soft">Change if approved now</td>
                            <td class="text-end">
                                <?php if ($item): ?>
                                    <?= e($target - $current) ?>
                                <?php else: ?>
                                    -
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php if (!empty($approval['decision_note'])): ?>
                            <tr>
                                <td class="text-soft">Decision note</td>
                                <td class="text-end"><?= nl2br(e($approval['decision_note'])) ?></td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>

                <?php if ($status === 'Pending' && $user['role'] === 'owner'): ?>
                    <hr>
                    <form method="post" action="<?= e(url('approvals/decide.php')) ?>" novalidate>
                        <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                        <input type="hidden" name="id" value="<?= e($approval['id']) ?>">

                        <label class="form-label">Decision Note</label>
                        <input type="text" name="decision_note" class="form-control form-control-sm"
                               placeholder="Required when rejecting.">

                        <div class="d-flex flex-wrap gap-2 mt-2">
                            <button class="btn btn-brand btn-sm" name="action" value="approve"
                                    data-confirm="Approve and run this stock adjustment now?">
                                Approve &amp; Apply
                            </button>
                            <button class="btn btn-outline-danger btn-sm" name="action" value="reject">
                                Reject
                            </button>
                        </div>
                    </form>
                <?php elseif ($status === 'Executing' && $user['role'] === 'owner'): ?>
                    <hr>
                    <div class="alert alert-warning py-2">
                        This request started but did not finish. Resume it to apply the change.
                        Only one stock movement can ever be created for a request.
                    </div>
                    <form method="post" action="<?= e(url('approvals/decide.php')) ?>" novalidate
                          data-confirm="Resume and finish this stock adjustment?">
                        <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                        <input type="hidden" name="id" value="<?= e($approval['id']) ?>">
                        <input type="hidden" name="action" value="approve">
                        <button class="btn btn-brand btn-sm">Resume Approval</button>
                    </form>
                <?php elseif ($status === 'Pending' && $user['role'] === 'manager'
                          && (int)($approval['requester_id'] ?? 0) === (int)$user['id']): ?>
                    <form method="post" action="<?= e(url('approvals/decide.php')) ?>" class="mt-3"
                          data-confirm="Cancel this request?">
                        <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                        <input type="hidden" name="id" value="<?= e($approval['id']) ?>">
                        <input type="hidden" name="action" value="cancel">
                        <button class="btn btn-outline-brand btn-sm">Cancel My Request</button>
                    </form>
                <?php endif; ?>

                <?php if (!empty($approval['decided_at'])): ?>
                    <p class="stat-hint mt-3 mb-0">
                        Decided by <?= e($decider['name'] ?? 'owner') ?>
                        on <?= e($approval['decided_at']) ?>
                        <?php if (!empty($approval['executed_at'])): ?>
                            · applied on <?= e($approval['executed_at']) ?>
                        <?php endif; ?>
                    </p>
                <?php endif; ?>
            </div>
        </div>
    <?php endforeach; ?>
<?php endif; ?>

<?php require '../includes/footer.php'; ?>
