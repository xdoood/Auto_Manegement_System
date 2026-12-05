<?php
// index.php — public Home page.
require 'includes/config.php';

$pageTitle = 'Home';
require 'includes/header.php';
?>

<div class="hero p-4 p-md-5 mb-4">
    <div class="row align-items-center g-4">
        <div class="col-lg-7">
            <h1 class="display-6 mb-2">Car Repair Workshop</h1>
            <p class="text-soft mb-4" style="max-width: 46ch;">
                Job orders, technical inspections, spare parts and service history —
                organised in one place for the whole team.
            </p>

            <?php if (current_user()): ?>
                <a class="btn btn-brand" href="<?= e(url('dashboard/index.php')) ?>">Go to Dashboard</a>
                <a class="btn btn-outline-brand ms-2" href="<?= e(url('profile/index.php')) ?>">My Profile</a>
            <?php else: ?>
                <a class="btn btn-brand" href="<?= e(url('login.php')) ?>">Login</a>
                <a class="btn btn-outline-brand ms-2" href="<?= e(url('register.php')) ?>">Register</a>
            <?php endif; ?>
        </div>

        <div class="col-lg-5">
            <div class="card">
                <div class="card-body">
                    <div class="row g-3">
                        <div class="col-6 stat">
                            <span class="stat-label">Workshop</span>
                            <span class="stat-value" style="font-size: 1.25rem;">Since 2010</span>
                            <span class="stat-hint">15+ years</span>
                        </div>
                        <div class="col-6 stat">
                            <span class="stat-label">Team</span>
                            <span class="stat-value" style="font-size: 1.25rem;">Engineers</span>
                            <span class="stat-hint">& technical staff</span>
                        </div>
                        <div class="col-6 stat">
                            <span class="stat-label">Phone</span>
                            <span class="stat-value" style="font-size: 1.25rem;">0100 000 0000</span>
                            <span class="stat-hint">Sat – Thu</span>
                        </div>
                        <div class="col-6 stat">
                            <span class="stat-label">Address</span>
                            <span class="stat-value" style="font-size: 1.25rem;">Cairo</span>
                            <span class="stat-hint">12 Industrial St.</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<h2 class="h5 mb-3">Our Main Services</h2>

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
            <div class="card card-hover h-100">
                <div class="card-body">
                    <h6 class="card-title mb-2"><?= e($service[0]) ?></h6>
                    <p class="text-soft small mb-0"><?= e($service[1]) ?></p>
                </div>
            </div>
        </div>
    <?php endforeach; ?>
</div>

<div class="row g-3">
    <div class="col-md-6">
        <div class="card card-hover h-100">
            <div class="card-body">
                <h6 class="card-title mb-2">About the Workshop</h6>
                <p class="text-soft small mb-3">
                    We have served car owners for more than 15 years with a team of
                    experienced engineers and technical employees.
                </p>
                <a class="btn btn-outline-brand btn-sm" href="<?= e(url('about.php')) ?>">Read more</a>
            </div>
        </div>
    </div>
    <div class="col-md-6">
        <div class="card card-hover h-100">
            <div class="card-body">
                <h6 class="card-title mb-2">Contact Information</h6>
                <ul class="list-unstyled small text-soft mb-3">
                    <li>Phone: 0100 000 0000</li>
                    <li>Email: info@workshop.test</li>
                    <li>Address: 12 Industrial Street, Cairo</li>
                </ul>
                <a class="btn btn-outline-brand btn-sm" href="<?= e(url('contact.php')) ?>">Contact us</a>
            </div>
        </div>
    </div>
</div>

<?php require 'includes/footer.php'; ?>
