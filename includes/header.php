<?php
// includes/header.php
// Shared top of every page: HTML head + navigation bar.
// Set $pageTitle before including (optional).
$pageTitle = $pageTitle ?? 'Workshop Management';
// Use the signed-in account and area permissions to decide which navigation links to show.
$navUser = current_user();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle) ?> | Auto Workshop</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="<?= e(url('assets/css/style.css')) ?>" rel="stylesheet">
</head>
<body>

<nav class="navbar navbar-expand-lg sticky-top">
    <div class="container">
        <a class="navbar-brand" href="<?= e(url('index.php')) ?>">
            Auto Workshop
        </a>

        <button class="navbar-toggler border-0" type="button" data-bs-toggle="collapse"
                data-bs-target="#mainNav" aria-controls="mainNav" aria-expanded="false" aria-label="Toggle navigation">
            <span class="navbar-toggler-icon"></span>
        </button>

        <div class="collapse navbar-collapse" id="mainNav">
            <ul class="navbar-nav me-auto">
                <li class="nav-item">
                    <a class="nav-link" href="<?= e(url('index.php')) ?>">Home</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link" href="<?= e(url('about.php')) ?>">About</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link" href="<?= e(url('contact.php')) ?>">Contact</a>
                </li>

                <?php if ($navUser): ?>
                    <li class="nav-item">
                        <a class="nav-link" href="<?= e(url('dashboard/index.php')) ?>">Dashboard</a>
                    </li>

                    <?php if (can('job_orders')): ?>
                        <li class="nav-item">
                            <a class="nav-link" href="<?= e(url('job-orders/index.php')) ?>">Job Orders</a>
                        </li>
                    <?php endif; ?>

                    <?php if (can('inventory')): ?>
                        <li class="nav-item">
                            <a class="nav-link" href="<?= e(url('inventory/index.php')) ?>">Inventory</a>
                        </li>
                    <?php endif; ?>

                    <?php if (can('purchase_orders')): ?>
                        <li class="nav-item">
                            <a class="nav-link" href="<?= e(url('purchase-orders/index.php')) ?>">Purchase Orders</a>
                        </li>
                    <?php endif; ?>

                    <?php if (can('service_history')): ?>
                        <li class="nav-item">
                            <a class="nav-link" href="<?= e(url('cars/index.php')) ?>">Vehicles</a>
                        </li>
                    <?php endif; ?>

                    <?php if (can('approvals_view')): ?>
                        <li class="nav-item">
                            <a class="nav-link" href="<?= e(url('approvals/index.php')) ?>">Approvals</a>
                        </li>
                    <?php endif; ?>

                    <?php if (can('my_cars')): ?>
                        <li class="nav-item">
                            <a class="nav-link" href="<?= e(url('customers/my-cars.php')) ?>">My Cars</a>
                        </li>
                    <?php endif; ?>
                <?php endif; ?>
            </ul>

            <ul class="navbar-nav align-items-lg-center gap-lg-2">
                <?php if ($navUser): ?>
                    <li class="nav-item">
                        <a class="nav-link" href="<?= e(url('profile/index.php')) ?>">
                            <?= e($navUser['name']) ?>
                            <span class="text-soft">(<?= e(role_label($navUser['role'])) ?>)</span>
                        </a>
                    </li>
                    <li class="nav-item">
                        <form method="post" action="<?= e(url('logout.php')) ?>">
                            <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                            <button type="submit" class="btn btn-outline-brand btn-sm">Logout</button>
                        </form>
                    </li>
                <?php else: ?>
                    <li class="nav-item">
                        <a class="btn btn-outline-brand btn-sm" href="<?= e(url('login.php')) ?>">Login</a>
                    </li>
                    <li class="nav-item">
                        <a class="btn btn-brand btn-sm" href="<?= e(url('register.php')) ?>">Register</a>
                    </li>
                <?php endif; ?>
            </ul>
        </div>
    </div>
</nav>

<main class="container py-4 pb-5">
<?php
// Flash message (shown once after a redirect)
$flash = get_flash();
if ($flash):
?>
    <div class="alert alert-<?= e($flash['type']) ?>"><?= e($flash['message']) ?></div>
<?php endif; ?>
