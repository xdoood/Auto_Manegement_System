<?php
// dashboard/owner.php — Owner dashboard: financial and business performance.
require '../includes/config.php';
require_area('financials');

$user = current_user();

$financials = read_json('financials.json');
$jobOrders  = read_json('job_orders.json');
$inventory  = active_items(read_json('inventory.json'));
$approvals  = read_json('approvals.json');

$pendingApprovals = 0;
foreach ($approvals as $approval) {
    if (($approval['status'] ?? '') === 'Pending') {
        $pendingApprovals++;
    }
}

$today = date('Y-m-d');

// Group records by day so daily / weekly / monthly views share one code path.
$daily = [];
foreach ($financials as $row) {
    if (($row['source'] ?? '') !== 'daily') {
        continue;
    }
    $day = $row['date'];
    if (!isset($daily[$day])) {
        $daily[$day] = ['sales' => 0, 'expenses' => 0, 'manufacturer_gain' => 0];
    }
    $daily[$day]['sales']             += (float)$row['sales'];
    $daily[$day]['expenses']          += (float)$row['expenses'];
    $daily[$day]['manufacturer_gain'] += (float)$row['manufacturer_gain'];
}
krsort($daily);

$latestDay = array_key_first($daily) ?? null;
$todayRow  = $daily[$latestDay] ?? ['sales' => 0, 'expenses' => 0, 'manufacturer_gain' => 0];

// Sum a slice of the daily list.
$sumRange = function ($rows, $days) use ($daily) {
    $slice = array_slice($rows, 0, $days);
    $total = ['sales' => 0, 'expenses' => 0, 'manufacturer_gain' => 0];
    foreach ($slice as $row) {
        foreach ($total as $key => $value) {
            $total[$key] += $row[$key];
        }
    }
    return $total;
};

$dailyRows = array_values($daily);
$week      = $sumRange($dailyRows, 7);
$month     = $sumRange($dailyRows, 30);

$yearly = [];
foreach ($financials as $row) {
    if (($row['source'] ?? '') !== 'yearly summary') {
        continue;
    }
    $yearly[] = $row;
}
usort($yearly, function ($a, $b) { return strcmp($a['date'], $b['date']); });

$pageTitle = 'Owner Dashboard';
require '../includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-end mb-3">
    <div>
        <h3 class="mb-1">Owner Dashboard</h3>
        <p class="text-soft mb-0">Business performance for <?= e($user['name']) ?>.</p>
    </div>
    <span class="pill pill-neutral">demo data</span>
</div>

<div class="row g-3 mb-3">
    <div class="col-6 col-lg-3">
        <div class="card card-hover h-100">
            <div class="card-body stat">
                <span class="stat-label">Today Sales</span>
                <span class="stat-value"><?= e(money($todayRow['sales'])) ?></span>
                <span class="stat-hint"><?= e($latestDay ?? 'no data') ?></span>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="card card-hover h-100">
            <div class="card-body stat">
                <span class="stat-label">Today Expenses</span>
                <span class="stat-value"><?= e(money($todayRow['expenses'])) ?></span>
                <span class="stat-hint">parts and labour</span>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="card card-hover h-100">
            <div class="card-body stat">
                <span class="stat-label">Today Net Profit</span>
                <span class="stat-value"><?= e(money($todayRow['sales'] - $todayRow['expenses'])) ?></span>
                <span class="stat-hint">sales − expenses</span>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="card card-hover h-100">
            <div class="card-body stat">
                <span class="stat-label">Manufacturers' Gains</span>
                <span class="stat-value"><?= e(money($todayRow['manufacturer_gain'])) ?></span>
                <span class="stat-hint">today</span>
            </div>
        </div>
    </div>
</div>

<div class="row g-3">
    <div class="col-lg-7">
        <div class="card h-100">
            <div class="card-body">
                <h6 class="section-title">Performance Periods</h6>

                <table class="table mb-0">
                    <thead>
                        <tr>
                            <th>Period</th>
                            <th class="text-end">Sales</th>
                            <th class="text-end">Expenses</th>
                            <th class="text-end">Net Profit</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td>Today</td>
                            <td class="text-end"><?= e(money($todayRow['sales'])) ?></td>
                            <td class="text-end"><?= e(money($todayRow['expenses'])) ?></td>
                            <td class="text-end"><?= e(money($todayRow['sales'] - $todayRow['expenses'])) ?></td>
                        </tr>
                        <tr>
                            <td>Last 7 Days</td>
                            <td class="text-end"><?= e(money($week['sales'])) ?></td>
                            <td class="text-end"><?= e(money($week['expenses'])) ?></td>
                            <td class="text-end"><?= e(money($week['sales'] - $week['expenses'])) ?></td>
                        </tr>
                        <tr>
                            <td>Last 30 Days</td>
                            <td class="text-end"><?= e(money($month['sales'])) ?></td>
                            <td class="text-end"><?= e(money($month['expenses'])) ?></td>
                            <td class="text-end"><?= e(money($month['sales'] - $month['expenses'])) ?></td>
                        </tr>
                    </tbody>
                </table>

                <p class="stat-hint mt-3 mb-0">
                    Figures come from data/financials.json, which holds demonstration data only.
                </p>
            </div>
        </div>
    </div>

    <div class="col-lg-5">
        <div class="card h-100">
            <div class="card-body">
                <h6 class="section-title">Last Five Years</h6>

                <table class="table mb-0">
                    <thead>
                        <tr>
                            <th>Year</th>
                            <th class="text-end">Sales</th>
                            <th class="text-end">Net Profit</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($yearly as $row): ?>
                            <tr>
                                <td><?= e(substr($row['date'], 0, 4)) ?></td>
                                <td class="text-end"><?= e(money($row['sales'])) ?></td>
                                <td class="text-end">
                                    <?= e(money((float)$row['sales'] - (float)$row['expenses'])) ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<div class="row g-3 mt-1">
    <div class="col-md-4">
        <div class="card card-hover h-100">
            <div class="card-body stat">
                <span class="stat-label">Job Orders</span>
                <span class="stat-value"><?= e(count($jobOrders)) ?></span>
                <span class="stat-hint">
                    <?= e(count_where($jobOrders, 'status', 'Open')) ?> open ·
                    <?= e(count_where($jobOrders, 'status', 'In Progress')) ?> in progress ·
                    <?= e(count_where($jobOrders, 'status', 'Completed')) ?> completed
                </span>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="card card-hover h-100">
            <div class="card-body stat">
                <span class="stat-label">Inventory Items</span>
                <span class="stat-value"><?= e(count($inventory)) ?></span>
                <span class="stat-hint">
                    <?= e(count_low_stock($inventory)) ?> need restocking
                </span>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="card card-hover h-100">
            <div class="card-body stat">
                <span class="stat-label">Owner Approvals</span>
                <span class="stat-value"><?= e($pendingApprovals) ?></span>
                <span class="stat-hint">
                    <a href="<?= e(url('approvals/index.php')) ?>">pending manager requests</a>
                </span>
            </div>
        </div>
    </div>
</div>

<?php require '../includes/footer.php'; ?>
