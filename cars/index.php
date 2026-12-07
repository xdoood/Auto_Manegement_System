<?php
// cars/index.php — every vehicle, with the date of its last service and
// when the next one is due. Staff only: a customer uses My Cars instead.
require '../includes/config.php';
require_area('service_history');

$user = current_user();

$cars      = read_json('cars.json');
$jobOrders = read_json('job_orders.json');
$reports   = read_json('reports.json');
$ownersById = index_by_id(read_json('users.json'));

// ---- Filters -----------------------------------------------------------
$search = $_GET['q'] ?? '';
$search = is_string($search) ? trim($search) : '';

$statusFilter = $_GET['reminder'] ?? '';
$statusFilter = is_string($statusFilter) ? $statusFilter : '';
if (!in_array($statusFilter, ['Overdue', 'Due soon', 'Upcoming', 'Not scheduled'], true)) {
    $statusFilter = '';
}

// Build one row per vehicle: the record plus its reminder values, so the
// search box can look at the owner name and the plate too.
$rows = [];
foreach ($cars as $car) {
    if (!is_array($car)) {
        continue;
    }

    $history  = service_history_for_car((int)($car['id'] ?? 0), $jobOrders, $reports);
    $status   = reminder_status($car, $history);
    $owner    = $ownersById[(int)($car['owner_id'] ?? 0)] ?? null;

    $rows[] = [
        'car'          => $car,
        'owner'        => $owner,
        'services'     => count($history),
        'last'         => last_service_date($history),
        'due'          => next_service_due($car, $history),
        'status'       => $status,
        'interval'     => service_interval_months($car),
    ];
}

// ---- Search and reminder filter ---------------------------------------
$filtered = [];
foreach ($rows as $row) {
    if ($statusFilter !== '' && $row['status'] !== $statusFilter) {
        continue;
    }

    if ($search !== '') {
        $haystack = strtolower(implode(' ', [
            (string)($row['car']['brand'] ?? ''),
            (string)($row['car']['model'] ?? ''),
            (string)($row['car']['plate_number'] ?? ''),
            (string)($row['owner']['name'] ?? ''),
            (string)($row['owner']['email'] ?? ''),
        ]));

        if (strpos($haystack, strtolower($search)) === false) {
            continue;
        }
    }

    $filtered[] = $row;
}

// Soonest due first. Vehicles with no due date go to the end.
usort($filtered, function ($a, $b) {
    $aDue = $a['due'] === '' ? '9999-12-31' : $a['due'];
    $bDue = $b['due'] === '' ? '9999-12-31' : $b['due'];

    $byDue = strcmp($aDue, $bDue);

    return $byDue !== 0 ? $byDue : strcmp(car_label($a['car']), car_label($b['car']));
});

$counts = ['Overdue' => 0, 'Due soon' => 0, 'Upcoming' => 0, 'Not scheduled' => 0];
foreach ($rows as $row) {
    $counts[$row['status']] = ($counts[$row['status']] ?? 0) + 1;
}

$pageTitle = 'Vehicles';
require '../includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-end mb-3">
    <div>
        <h3 class="mb-1">Vehicles</h3>
        <p class="text-soft mb-0">Service history and maintenance reminders for every vehicle.</p>
    </div>
</div>

<div class="row g-3 mb-3">
    <div class="col-6 col-lg-3">
        <div class="card card-hover h-100">
            <div class="card-body stat">
                <span class="stat-label">Overdue</span>
                <span class="stat-value"><?= e($counts['Overdue']) ?></span>
                <span class="stat-hint">past the due date</span>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="card card-hover h-100">
            <div class="card-body stat">
                <span class="stat-label">Due Soon</span>
                <span class="stat-value"><?= e($counts['Due soon']) ?></span>
                <span class="stat-hint">within 30 days</span>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="card card-hover h-100">
            <div class="card-body stat">
                <span class="stat-label">Upcoming</span>
                <span class="stat-value"><?= e($counts['Upcoming']) ?></span>
                <span class="stat-hint">later than 30 days</span>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="card card-hover h-100">
            <div class="card-body stat">
                <span class="stat-label">Not Scheduled</span>
                <span class="stat-value"><?= e($counts['Not scheduled']) ?></span>
                <span class="stat-hint">no finished service yet</span>
            </div>
        </div>
    </div>
</div>

<div class="card">
    <div class="card-body">
        <form method="get" class="row g-2 align-items-end mb-3">
            <div class="col-md-6">
                <label class="form-label">Search</label>
                <input type="search" name="q" class="form-control form-control-sm"
                       value="<?= e($search) ?>" placeholder="Owner, vehicle or plate">
            </div>
            <div class="col-md-3">
                <label class="form-label">Reminder</label>
                <select name="reminder" class="form-select form-select-sm">
                    <option value="">All reminders</option>
                    <?php foreach (['Overdue', 'Due soon', 'Upcoming', 'Not scheduled'] as $status): ?>
                        <option value="<?= e($status) ?>" <?= $statusFilter === $status ? 'selected' : '' ?>>
                            <?= e($status) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <button class="btn btn-brand btn-sm">Filter</button>
                <a class="btn btn-outline-brand btn-sm"
                   href="<?= e(url('cars/index.php')) ?>">Reset</a>
            </div>
        </form>

        <?php if (!$cars): ?>
            <p class="text-soft mb-0">No vehicles are registered yet.</p>
        <?php elseif (!$filtered): ?>
            <p class="text-soft mb-0">No vehicle matches this search.</p>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table mb-0">
                    <thead>
                        <tr>
                            <th>Vehicle</th>
                            <th>Owner</th>
                            <th class="text-center">Services</th>
                            <th>Last Service</th>
                            <th>Next Due</th>
                            <th class="text-end">Reminder</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($filtered as $row): ?>
                            <tr>
                                <td>
                                    <div><?= e(car_label($row['car'])) ?></div>
                                    <div class="stat-hint"><?= e($row['car']['year'] ?? '-') ?></div>
                                </td>
                                <td class="text-soft"><?= e($row['owner']['name'] ?? 'Unknown owner') ?></td>
                                <td class="text-center"><?= e($row['services']) ?></td>
                                <td class="text-soft"><?= e($row['last'] !== '' ? $row['last'] : '-') ?></td>
                                <td class="text-soft"><?= e($row['due'] !== '' ? $row['due'] : '-') ?></td>
                                <td class="text-end">
                                    <span class="pill <?= e(reminder_pill_class($row['status'])) ?>">
                                        <?= e($row['status']) ?>
                                    </span>
                                </td>
                                <td class="text-end">
                                    <a class="btn btn-outline-brand btn-sm"
                                       href="<?= e(url('cars/view.php?id=' . (int)$row['car']['id'])) ?>">History</a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php require '../includes/footer.php'; ?>
