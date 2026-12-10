<?php
// dashboard/customer.php — Customer dashboard: own vehicles and visits only.
require '../includes/config.php';
require_area('my_cars');

$user = current_user();

// Everything is filtered by the session id — never by a URL value.
$myCars = [];
foreach (get_cars() as $car) {
    if ((int)($car['owner_id'] ?? 0) === (int)$user['id']) {
        $myCars[] = $car;
    }
}

$myCarIds = array_column($myCars, 'id');

$myOrders = [];
foreach (get_job_orders() as $jo) {
    if ((int)($jo['customer_id'] ?? 0) === (int)$user['id']) {
        $myOrders[] = $jo;
    }
}

usort($myOrders, function ($a, $b) {
    return strcmp($b['date'], $a['date']);
});

$lastVisit = $myOrders[0] ?? null;
$completed = count_where($myOrders, 'status', 'Completed');

// Phase 8: one reminder per vehicle, from the combined service history.
$reports = get_reports();

$carReminders = [];
$overdueCount = 0;
$dueSoonCount = 0;
$nextDueDate  = '';

foreach ($myCars as $car) {
    $carHistory = service_history_for_car((int)($car['id'] ?? 0), $myOrders, $reports);
    $carDue     = next_service_due($car, $carHistory);
    $carStatus  = reminder_status($car, $carHistory);

    if ($carStatus === 'Overdue') {
        $overdueCount++;
    } elseif ($carStatus === 'Due soon') {
        $dueSoonCount++;
    }

    if ($carDue !== '' && ($nextDueDate === '' || $carDue < $nextDueDate)) {
        $nextDueDate = $carDue;
    }

    $carReminders[] = [
        'car'    => $car,
        'due'    => $carDue,
        'status' => $carStatus,
    ];
}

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

<?php if ($overdueCount > 0 || $dueSoonCount > 0): ?>
    <div class="alert alert-<?= $overdueCount > 0 ? 'danger' : 'warning' ?>">
        <?php if ($overdueCount > 0): ?>
            <?= e($overdueCount) ?> of your <?= $overdueCount === 1 ? 'vehicles is' : 'vehicles are' ?> overdue for service.
        <?php else: ?>
            <?= e($dueSoonCount) ?> of your <?= $dueSoonCount === 1 ? 'vehicles is' : 'vehicles are' ?> due for service within 30 days.
        <?php endif; ?>
        <?php if ($nextDueDate !== ''): ?>
            The earliest due date is <?= e($nextDueDate) ?>.
        <?php endif; ?>
    </div>
<?php elseif ($myCars && $nextDueDate !== ''): ?>
    <div class="alert alert-info py-2">
        Your next service is due on <?= e($nextDueDate) ?>.
    </div>
<?php endif; ?>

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
    <div class="col-lg-7">        <div class="card h-100">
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
                    <a class="btn btn-brand btn-sm mt-2" href="<?= e(url('cars/create.php')) ?>">Add Car</a>
                <?php else: ?>
                    <ul class="list-unstyled mb-0">
                        <?php foreach ($carReminders as $reminder): ?>
                            <li class="py-2 border-bottom" style="border-color: #f0f2f5 !important;">
                                <div class="d-flex justify-content-between align-items-start">
                                    <div>
                                        <div><?= e($reminder['car']['brand']) ?> <?= e($reminder['car']['model']) ?></div>
                                        <div class="stat-hint">
                                            <?= e($reminder['car']['plate_number']) ?> · <?= e($reminder['car']['year']) ?>
                                        </div>
                                        <div class="stat-hint">
                                            Service: <?= e($reminder['due'] !== '' ? 'due ' . $reminder['due'] : 'not scheduled') ?>
                                        </div>
                                    </div>
                                    <span class="pill <?= e(reminder_pill_class($reminder['status'])) ?>">
                                        <?= e($reminder['status']) ?>
                                    </span>
                                </div>
                            </li>
                        <?php endforeach; ?>
                    </ul>

                    <a class="btn btn-outline-brand btn-sm mt-3"
                       href="<?= e(url('customers/my-cars.php')) ?>">View Service History</a>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php require '../includes/footer.php'; ?>
