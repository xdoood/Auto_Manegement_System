<?php
// customers/my-cars.php — Customer's own vehicles.
// The customer id comes from the session only, never from the URL.
require '../includes/config.php';
require_area('my_cars');

$user = current_user();
$cars = [];

// Only records that belong to the logged-in customer.
foreach (get_cars() as $car) {
    if ((int)($car['owner_id'] ?? 0) === (int)$user['id']) {
        $cars[] = $car;
    }
}

// Phase 8: each card shows when the next service is due.
$jobOrders = get_job_orders();
$reports   = get_reports();

$pageTitle = 'My Cars';
require '../includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-start gap-2">
    <div>
        <h3 class="mb-1">My Cars</h3>
        <p class="text-muted">Vehicles registered to <?= e($user['name']) ?>.</p>
    </div>
    <a class="btn btn-brand btn-sm" href="<?= e(url('cars/create.php')) ?>">Add Car</a>
</div>

<?php if (!$cars): ?>
    <div class="alert alert-info">
        You have no vehicles registered yet.
    </div>
<?php else: ?>
    <div class="row g-3">
        <?php foreach ($cars as $car): ?>
            <div class="col-md-6">
                <div class="card h-100">
                    <?php
                    // Reminder values for this vehicle only.
                    $carHistory = service_history_for_car((int)$car['id'], $jobOrders, $reports);
                    $carDue     = next_service_due($car, $carHistory);
                    $carStatus  = reminder_status($car, $carHistory);
                    ?>
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-start">
                            <h6 class="card-title mb-1">
                                <?= e($car['brand']) ?> <?= e($car['model']) ?>
                            </h6>
                            <span class="pill <?= e(reminder_pill_class($carStatus)) ?>">
                                <?= e($carStatus) ?>
                            </span>
                        </div>
                        <p class="text-muted small mb-3">
                            Car ID: <?= e($car['id']) ?>
                        </p>

                        <ul class="list-unstyled small mb-0">
                            <li><strong>Year:</strong> <?= e($car['year']) ?></li>
                            <li><strong>Plate Number:</strong> <?= e($car['plate_number']) ?></li>
                            <li><strong>Color:</strong> <?= e($car['color'] ?? '-') ?></li>
                            <li><strong>Next Service:</strong> <?= e($carDue !== '' ? $carDue : 'not scheduled') ?></li>
                        </ul>

                        <?php if (!empty($car['notes'])): ?>
                            <p class="text-muted small mt-3 mb-0"><?= e($car['notes']) ?></p>
                        <?php endif; ?>

                        <a class="btn btn-outline-brand btn-sm mt-3"
                           href="<?= e(url('cars/view.php?id=' . (int)$car['id'])) ?>">
                            View History
                        </a>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php require '../includes/footer.php'; ?>
