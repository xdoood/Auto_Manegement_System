<?php
// cars/view.php — one vehicle with its finished services and its reminder.
// A customer may only open a vehicle they own; the id comes from the URL,
// but ownership is always checked against the session before anything shows.
require '../includes/config.php';
require_login();

$user = current_user();

$id = $_GET['id'] ?? '';
$id = is_string($id) && ctype_digit($id) ? (int)$id : 0;

$cars = read_json('cars.json');
$car  = find_by_id($cars, $id);

// Customers use their own area, staff use the vehicle area. Either way the
// car must exist, and a customer must own it. A 404 is used so the page does
// not reveal that another customer's vehicle exists.
if (!$car) {
    http_response_code(404);
    exit('Vehicle not found.');
}

if ($user['role'] === 'customer') {
    require_area('my_cars');
    require_car_owner($car);
} else {
    require_area('service_history');
}

$ownersById = index_by_id(read_json('users.json'));
$owner      = $ownersById[(int)($car['owner_id'] ?? 0)] ?? null;

$jobOrders = read_json('job_orders.json');
$reports   = read_json('reports.json');

$history   = service_history_for_car($id, $jobOrders, $reports);
$lastDate  = last_service_date($history);
$nextDue   = next_service_due($car, $history);
$dueStatus = reminder_status($car, $history);
$interval  = service_interval_months($car);

$formError = '';

// ---- Staff only: change how often the vehicle should be serviced --------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    if (!can('service_interval_edit')) {
        http_response_code(403);
        exit('Access denied. You do not have permission to change the service interval.');
    }

    $raw = trim(post_string('service_interval_months'));

    if ($raw === '') {
        $newInterval = 6;          // back to the workshop default
    } elseif (!ctype_digit($raw)) {
        $formError = 'Enter a whole number of months.';
    } elseif ((int)$raw < 1 || (int)$raw > 60) {
        $formError = 'The interval must be between 1 and 60 months.';
    } else {
        $newInterval = (int)$raw;
    }

    if ($formError === '') {
        $saved = false;

        $result = update_json('cars.json', function (&$rows) use ($id, $newInterval, &$saved) {
            foreach ($rows as $index => $row) {
                if ((int)($row['id'] ?? 0) !== $id) {
                    continue;
                }

                $rows[$index]['service_interval_months'] = $newInterval;
                $saved = true;
                return true;
            }

            // The vehicle disappeared while the form was open. Write nothing.
            return false;
        });

        if ($result['ok'] && $saved) {
            set_flash('The service interval for this vehicle is now every '
                . $newInterval . ' months.');
            redirect('cars/view.php?id=' . $id);
        }

        $formError = 'The service interval could not be saved. Please try again.';
    }
}

$pageTitle = 'Vehicle — ' . car_label($car);
require '../includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-end mb-3">
    <div>
        <h3 class="mb-1"><?= e(car_label($car)) ?></h3>
        <p class="text-soft mb-0">
            <?= e($car['year'] ?? '-') ?> · <?= e($car['color'] ?? 'colour not recorded') ?>
            <?php if ($owner): ?>
                · Owner: <?= e($owner['name']) ?>
            <?php endif; ?>
        </p>
    </div>
    <div class="d-flex gap-2">
        <span class="pill <?= e(reminder_pill_class($dueStatus)) ?>"><?= e($dueStatus) ?></span>
        <?php if (can('service_history')): ?>
            <a class="btn btn-outline-brand btn-sm" href="<?= e(url('cars/index.php')) ?>">All Vehicles</a>
        <?php else: ?>
            <a class="btn btn-outline-brand btn-sm" href="<?= e(url('customers/my-cars.php')) ?>">My Cars</a>
        <?php endif; ?>
    </div>
</div>

<div class="row g-3 mb-3">
    <div class="col-md-6 col-lg-3">
        <div class="card card-hover h-100">
            <div class="card-body stat">
                <span class="stat-label">Finished Services</span>
                <span class="stat-value"><?= e(count($history)) ?></span>
                <span class="stat-hint">completed job orders</span>
            </div>
        </div>
    </div>
    <div class="col-md-6 col-lg-3">
        <div class="card card-hover h-100">
            <div class="card-body stat">
                <span class="stat-label">Last Service</span>
                <span class="stat-value" style="font-size: 1.1rem;"><?= e($lastDate !== '' ? $lastDate : 'none') ?></span>
                <span class="stat-hint"><?= $lastDate !== '' ? 'recorded date' : 'no finished service yet' ?></span>
            </div>
        </div>
    </div>
    <div class="col-md-6 col-lg-3">
        <div class="card card-hover h-100">
            <div class="card-body stat">
                <span class="stat-label">Next Service Due</span>
                <span class="stat-value" style="font-size: 1.1rem;"><?= e($nextDue !== '' ? $nextDue : 'not scheduled') ?></span>
                <span class="stat-hint">every <?= e($interval) ?> months</span>
            </div>
        </div>
    </div>
    <div class="col-md-6 col-lg-3">
        <div class="card card-hover h-100">
            <div class="card-body stat">
                <span class="stat-label">Reminder</span>
                <span class="stat-value" style="font-size: 1.1rem;"><?= e($dueStatus) ?></span>
                <span class="stat-hint">set by the workshop</span>
            </div>
        </div>
    </div>
</div>

<?php if ($dueStatus === 'Overdue' || $dueStatus === 'Due soon'): ?>
    <div class="alert alert-<?= $dueStatus === 'Overdue' ? 'danger' : 'warning' ?>">
        <?php if ($dueStatus === 'Overdue'): ?>
            This vehicle was due for service on <?= e($nextDue) ?>. Please book a visit.
        <?php else: ?>
            This vehicle is due for service on <?= e($nextDue) ?>. Please book a visit soon.
        <?php endif; ?>
    </div>
<?php endif; ?>

<?php if (!empty($car['notes'])): ?>
    <div class="card mb-3">
        <div class="card-body">
            <h6 class="section-title">Vehicle Notes</h6>
            <p class="mb-0"><?= e($car['notes']) ?></p>
        </div>
    </div>
<?php endif; ?>

<?php if (can('service_interval_edit')): ?>
    <div class="card mb-3">
        <div class="card-body">
            <h6 class="section-title">Service Interval</h6>
            <p class="text-soft small">
                How often this vehicle should come back for service. The reminder date is
                worked out from the last completed job order. Leave the box empty to go back
                to the workshop default of 6 months.
            </p>

            <?php if ($formError !== ''): ?>
                <div class="alert alert-danger py-2"><?= e($formError) ?></div>
            <?php endif; ?>

            <form method="post" class="row g-2 align-items-end" novalidate>
                <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                <div class="col-sm-4">
                    <label class="form-label" for="service_interval_months">Interval (months)</label>
                    <input type="number" class="form-control form-control-sm"
                           id="service_interval_months" name="service_interval_months"
                           min="1" max="60" step="1"
                           value="<?= e($car['service_interval_months'] ?? '') ?>"
                           placeholder="6">
                </div>
                <div class="col-sm-4">
                    <button class="btn btn-brand btn-sm">Save Interval</button>
                </div>
            </form>
        </div>
    </div>
<?php endif; ?>

<div class="card">
    <div class="card-body">
        <h6 class="section-title">Service History</h6>

        <?php if (!$history): ?>
            <p class="text-soft mb-0">
                No finished service is recorded for this vehicle yet. History appears here
                once a job order for it is marked completed.
            </p>
        <?php else: ?>
            <?php foreach ($history as $record): ?>
                <div class="border rounded p-3 mb-3">
                    <div class="d-flex flex-wrap justify-content-between align-items-start mb-2">
                        <div>
                            <strong><?= e($record['date'] !== '' ? $record['date'] : 'date not recorded') ?></strong>
                            <span class="pill pill-neutral ms-2">JO #<?= e($record['job_order_id']) ?></span>
                        </div>
                        <?php if (can('service_history') && $record['technician_id'] > 0): ?>
                            <span class="stat-hint">
                                Technician ID <?= e($record['technician_id']) ?>
                            </span>
                        <?php endif; ?>
                    </div>

                    <?php if ($record['complaint'] !== ''): ?>
                        <p class="mb-1"><strong>Reported problem:</strong> <?= e($record['complaint']) ?></p>
                    <?php endif; ?>

                    <?php if ($record['problems'] !== ''): ?>
                        <p class="mb-1"><strong>Found:</strong> <?= e($record['problems']) ?></p>
                    <?php endif; ?>

                    <?php if ($record['examination_results'] !== ''): ?>
                        <p class="mb-1"><strong>Examination:</strong> <?= e($record['examination_results']) ?></p>
                    <?php endif; ?>

                    <?php if ($record['repairs'] !== ''): ?>
                        <p class="mb-1"><strong>Work done:</strong> <?= e($record['repairs']) ?></p>
                    <?php endif; ?>

                    <?php if ($record['spare_parts']): ?>
                        <p class="mb-1"><strong>Parts used:</strong></p>
                        <ul class="mb-1">
                            <?php foreach ($record['spare_parts'] as $part): ?>
                                <li>
                                    <?= e($part['name'] ?? 'Unnamed part') ?>
                                    × <?= e($part['quantity'] ?? 0) ?>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>

                    <?php // Internal workshop notes are for staff only. ?>
                    <?php if (can('service_history') && $record['notes'] !== ''): ?>
                        <p class="mb-0 text-soft"><strong>Internal notes:</strong> <?= e($record['notes']) ?></p>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>

<?php require '../includes/footer.php'; ?>
