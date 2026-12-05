<?php
// customers/my-cars.php — Customer's own vehicles.
// The customer id comes from the session only, never from the URL.
require '../includes/config.php';
require_area('my_cars');

$user = current_user();
$cars = [];

// Only records that belong to the logged-in customer.
foreach (read_json('cars.json') as $car) {
    if ((int)($car['owner_id'] ?? 0) === (int)$user['id']) {
        $cars[] = $car;
    }
}

$pageTitle = 'My Cars';
require '../includes/header.php';
?>

<h3 class="mb-1">My Cars</h3>
<p class="text-muted">Vehicles registered to <?= e($user['name']) ?>.</p>

<?php if (!$cars): ?>
    <div class="alert alert-info">
        You have no vehicles registered yet.
    </div>
<?php else: ?>
    <div class="row g-3">
        <?php foreach ($cars as $car): ?>
            <div class="col-md-6">
                <div class="card h-100">
                    <div class="card-body">
                        <h6 class="card-title mb-1">
                            <?= e($car['brand']) ?> <?= e($car['model']) ?>
                        </h6>
                        <p class="text-muted small mb-3">
                            Car ID: <?= e($car['id']) ?>
                        </p>

                        <ul class="list-unstyled small mb-0">
                            <li><strong>Year:</strong> <?= e($car['year']) ?></li>
                            <li><strong>Plate Number:</strong> <?= e($car['plate_number']) ?></li>
                            <li><strong>Color:</strong> <?= e($car['color'] ?? '-') ?></li>
                        </ul>

                        <?php if (!empty($car['notes'])): ?>
                            <p class="text-muted small mt-3 mb-0"><?= e($car['notes']) ?></p>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php require '../includes/footer.php'; ?>
