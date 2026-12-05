<?php
// includes/header.php
// Shared top of every page: HTML head + navigation bar.
// Set $pageTitle before including (optional).
$pageTitle = $pageTitle ?? 'Workshop Management';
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
<body class="bg-light">

<nav class="navbar navbar-expand-lg navbar-dark bg-dark mb-4">
    <div class="container">
        <a class="navbar-brand" href="<?= e(url('index.php')) ?>">Auto Workshop</a>

        <button class="navbar-toggler" type="button" data-bs-toggle="collapse"
                data-bs-target="#mainNav" aria-label="Toggle navigation">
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
            </ul>

            <ul class="navbar-nav align-items-lg-center">
                <?php if ($navUser): ?>
                    <li class="nav-item">
                        <a class="nav-link" href="<?= e(url('dashboard/index.php')) ?>">Dashboard</a>
                    </li>
                    <li class="nav-item">
                        <span class="navbar-text text-white-50 px-lg-2">
                            <?= e($navUser['name']) ?> (<?= e(role_label($navUser['role'])) ?>)
                        </span>
                    </li>
                    <li class="nav-item">
                        <a class="btn btn-outline-light btn-sm ms-lg-2" href="<?= e(url('logout.php')) ?>">Logout</a>
                    </li>
                <?php else: ?>
                    <li class="nav-item">
                        <a class="btn btn-outline-light btn-sm me-2" href="<?= e(url('login.php')) ?>">Login</a>
                    </li>
                    <li class="nav-item">
                        <a class="btn btn-primary btn-sm" href="<?= e(url('register.php')) ?>">Register</a>
                    </li>
                <?php endif; ?>
            </ul>
        </div>
    </div>
</nav>

<main class="container pb-5">
<?php
// Flash message (shown once after a redirect)
$flash = get_flash();
if ($flash):
?>
    <div class="alert alert-<?= e($flash['type']) ?>"><?= e($flash['message']) ?></div>
<?php endif; ?>
