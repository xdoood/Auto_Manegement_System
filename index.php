<?php
// index.php — public Home page.
require 'includes/config.php';

$pageTitle = 'Home';
require 'includes/header.php';
?>

<div class="p-5 mb-4 bg-white rounded-3 shadow-sm">
    <h1 class="display-6">Car Repair Workshop</h1>
    <p class="lead text-muted">
        A complete workshop management system: job orders, technical inspections,
        spare parts, and service history — all in one place.
    </p>

    <?php if (current_user()): ?>
        <a class="btn btn-dark" href="<?= e(url('dashboard/index.php')) ?>">Go to Dashboard</a>
    <?php else: ?>
        <a class="btn btn-dark me-2" href="<?= e(url('login.php')) ?>">Login</a>
        <a class="btn btn-outline-dark" href="<?= e(url('register.php')) ?>">Register</a>
    <?php endif; ?>
</div>

<h2 class="h4 mb-3">Our Main Services</h2>

<div class="row g-3 mb-4">
    <?php
    $services = [
        ['Engine Repair', 'Diagnostics and full engine overhaul for all car models.'],
        ['Brake System', 'Brake pads, discs, fluid change and safety inspection.'],
        ['Oil & Filters', 'Regular oil change, air filter and cabin filter replacement.'],
        ['Electrical Work', 'Battery, alternator, wiring and electronic fault repair.'],
        ['Suspension', 'Shock absorbers, steering and alignment adjustment.'],
        ['AC Service', 'Air conditioning gas refill, cleaning and compressor repair.'],
    ];
    foreach ($services as $service):
    ?>
        <div class="col-md-6 col-lg-4">
            <div class="card h-100">
                <div class="card-body">
                    <h6 class="card-title"><?= e($service[0]) ?></h6>
                    <p class="card-text text-muted small mb-0"><?= e($service[1]) ?></p>
                </div>
            </div>
        </div>
    <?php endforeach; ?>
</div>

<div class="row g-3">
    <div class="col-md-6">
        <div class="card h-100">
            <div class="card-body">
                <h6 class="card-title">About the Workshop</h6>
                <p class="card-text text-muted small mb-0">
                    We have served car owners for more than 15 years with a team of
                    experienced engineers and technical employees.
                </p>
            </div>
        </div>
    </div>
    <div class="col-md-6">
        <div class="card h-100">
            <div class="card-body">
                <h6 class="card-title">Contact Information</h6>
                <ul class="list-unstyled small text-muted mb-0">
                    <li>Phone: 0100 000 0000</li>
                    <li>Email: info@workshop.test</li>
                    <li>Address: 12 Industrial Street, Cairo</li>
                </ul>
            </div>
        </div>
    </div>
</div>

<?php require 'includes/footer.php'; ?>
