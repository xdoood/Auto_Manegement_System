<?php
// dashboard/customer.php — Customer dashboard: own vehicles and visits only.
require '../includes/config.php';
require_area('my_cars');

$user = current_user();

// Everything is filtered by the session id — never by a URL value.
$myCars = [];
foreach (read_json('cars.json') as $car) {
    if ((int)($car['owner_id'] ?? 0) === (int)$user['id']) {
        $myCars[] = $car;
    }
}

$myCarIds = array_column($myCars, 'id');

$myOrders = [];
foreach (read_json('job_orders.json') as $jo) {
    if ((int)($jo['customer_id'] ?? 0) === (int)$user['id']) {
        $myOrders[] = $jo;
    }
}

usort($myOrders, function ($a, $b) {
    return strcmp($b['date'], $a['date']);
});

$lastVisit = $myOrders[0] ?? null;
$completed = count_where($myOrders, 'status', 'Completed');

$pageTitle = 'Customer Dashboard';
require '../includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-end mb-3">
    <div>
        <h3 class="mb-1">Welcome, <?= e($user['name']) ?></h3>
        <p class="text-soft mb-0">Your vehicles and workshop visits.</p>
    </div>
    <a class="btn btn-outline-brand btn-sm" href="<?= e(url('customers/my-cars.php')) ?>">My Cars</a>
</div>

<div class="row g-3 mb-3">
    <div class="col-6 col-lg-3">
        <div class="card card-hover h-100">
            <div class="card-body stat">
                <span class="stat-label">My Vehicles</span>
                <span class="stat-value"><?= e(count($myCars)) ?></span>
                <span class="stat-hint">registered to you</span>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="card card-hover h-100">
            <div class="card-body stat">
                <span class="stat-label">Workshop Visits</span>
                <span class="stat-value"><?= e(count($myOrders)) ?></span>
                <span class="stat-hint">job orders</span>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="card card-hover h-100">
            <div class="card-body stat">
                <span class="stat-label">Completed</span>
                <span class="stat-value"><?= e($completed) ?></span>
                <span class="stat-hint">finished services</span>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="card card-hover h-100">
            <div class="card-body stat">
                <span class="stat-label">Last Visit</span>
                <span class="stat-value" style="font-size: 1.1rem;">
                    <?= e($lastVisit['date'] ?? 'none') ?>
                </span>
                <span class="stat-hint">
                    <?= $lastVisit ? 'JO #' . e($lastVisit['id']) : 'no visits yet' ?>
                </span>
            </div>
        </div>
    </div>
</div>

<div class="row g-3">
    <div class="col-lg-7">
        <div class="card h-100">
            <div class="card-body">
                <h6 class="section-title">Visit History</h6>

                <?php if (!$myOrders): ?>
                    <p class="text-soft mb-0">No workshop visits recorded yet.</p>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table mb-0">
                            <thead>
                                <tr>
                                    <th>JO</th>
                                    <th>Date</th>
                                    <th>Complaint</th>
                                    <th class="text-end">Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($myOrders as $jo): ?>
                                    <tr>
                                        <td>#<?= e($jo['id']) ?></td>
                                        <td class="text-soft"><?= e($jo['date']) ?></td>
                                        <td><?= e($jo['complaint']) ?></td>
                                        <td class="text-end">
                                            <span class="pill <?= e(pill_class($jo['status'])) ?>">
                                                <?= e($jo['status']) ?>
                                            </span>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="col-lg-5">
        <div class="card h-100">
            <div class="card-body">
                <h6 class="section-title">My Vehicles</h6>

                <?php if (!$myCars): ?>
                    <p class="text-soft mb-0">You have no vehicles registered yet.</p>
                <?php else: ?>
                    <ul class="list-unstyled mb-0">
                        <?php foreach ($myCars as $car): ?>
                            <li class="py-2 border-bottom" style="border-color: #f0f2f5 !important;">
                                <div class="d-flex justify-content-between align-items-start">
                                    <div>
                                        <div><?= e($car['brand']) ?> <?= e($car['model']) ?></div>
                                        <div class="stat-hint">
                                            <?= e($car['plate_number']) ?> · <?= e($car['year']) ?>
                                        </div>
                                    </div>
                                    <span class="pill pill-neutral">ID <?= e($car['id']) ?></span>
                                </div>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>

                <p class="stat-hint mt-3 mb-0">
                    Service history and maintenance reminders arrive in a later phase.
                </p>
            </div>
        </div>
    </div>
</div>

<?php require '../includes/footer.php'; ?>
