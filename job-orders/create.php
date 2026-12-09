<?php
// job-orders/create.php — open a new job order for a customer's vehicle.
require '../includes/config.php';
require_area('job_orders_manage');

$user = current_user();

$users = get_users();
$cars  = get_cars();

$usersById = index_by_id($users);

// Customers who may receive a job order.
$customers = [];
foreach ($users as $row) {
    if (($row['role'] ?? '') === 'customer' && ($row['status'] ?? 'active') === 'active') {
        $customers[] = $row;
    }
}

// Active technical employees who may be assigned.
$technicians = [];
foreach ($users as $row) {
    if (($row['role'] ?? '') === 'technical' && ($row['status'] ?? 'active') === 'active') {
        $technicians[] = $row;
    }
}

// Cars grouped by their owner, so the select can be built per customer.
$carsByOwner = [];
foreach ($cars as $car) {
    $carsByOwner[(int)($car['owner_id'] ?? 0)][] = $car;
}

$form = [
    'customer_id'   => '',
    'car_id'        => '',
    'complaint'     => '',
    'date'          => date('Y-m-d'),
    'technician_id' => '',
];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    $form = [
        'customer_id'   => post_string('customer_id'),
        'car_id'        => post_string('car_id'),
        'complaint'     => post_string('complaint'),
        'date'          => post_string('date'),
        'technician_id' => post_string('technician_id'),
    ];

    [$clean, $errors] = validate_job_order($form);

    // The customer must exist, be a customer and be active.
    $customer = $usersById[(int)$clean['customer_id']] ?? null;
    if (!isset($errors['customer_id'])
        && (!$customer
            || ($customer['role'] ?? '') !== 'customer'
            || ($customer['status'] ?? 'active') !== 'active')) {
        $errors['customer_id'] = 'Choose a customer from the list.';
    }

    // The car must exist and belong to the chosen customer.
    $car = null;
    foreach ($cars as $row) {
        if ((int)($row['id'] ?? 0) === (int)$clean['car_id']) {
            $car = $row;
            break;
        }
    }

    if (!isset($errors['car_id'])) {
        if (!$car) {
            $errors['car_id'] = 'Choose a vehicle from the list.';
        } elseif ((int)($car['owner_id'] ?? 0) !== (int)$clean['customer_id']) {
            $errors['car_id'] = 'That vehicle does not belong to the selected customer.';
        }
    }
    if (!isset($errors['customer_id']) && empty($carsByOwner[(int)$clean['customer_id']])) {
        $errors['car_id'] = 'This customer has no vehicles.';
    }

    // Optional technician: must be an active technical employee.
    $technicianId = 0;
    if ($clean['technician_id'] !== '') {
        $technician = $usersById[(int)$clean['technician_id']] ?? null;

        if (!$technician
            || ($technician['role'] ?? '') !== 'technical'
            || ($technician['status'] ?? 'active') !== 'active') {
            $errors['technician_id'] = 'Choose an active technical employee.';
        } else {
            $technicianId = (int)$technician['id'];
        }
    }

    if (!$errors) {
        $result = db_create_job_order($clean, $technicianId, (int)$user['id']);
        $newId = $result['value'] ?? 0;

        if ($result['ok']) {
            set_flash('Job order #' . $newId . ' has been created.');
            redirect('job-orders/view.php?id=' . $newId);
        }

        $errors['general'] = 'The job order could not be saved. Please try again.';
    }
}

$pageTitle = 'New Job Order';
require '../includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-end mb-3">
    <div>
        <h3 class="mb-1">New Job Order</h3>
        <p class="text-soft mb-0">Record a customer complaint and open a repair job.</p>
    </div>
    <a class="btn btn-outline-brand btn-sm" href="<?= e(url('job-orders/index.php')) ?>">Back to Job Orders</a>
</div>

<div class="card">
    <div class="card-body">
        <?php if (!empty($errors['general'])): ?>
            <div class="alert alert-danger py-2"><?= e($errors['general']) ?></div>
        <?php endif; ?>

        <?php if (!$customers): ?>
            <p class="text-soft mb-0">There are no active customer accounts yet.</p>
        <?php else: ?>
            <form method="post" novalidate>
                <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">

                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label">Customer</label>
                        <select name="customer_id" class="form-select">
                            <option value="">Choose a customer...</option>
                            <?php foreach ($customers as $customer): ?>
                                <option value="<?= e($customer['id']) ?>"
                                    <?= (string)$form['customer_id'] === (string)$customer['id'] ? 'selected' : '' ?>>
                                    <?= e($customer['name']) ?> (<?= e($customer['username']) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <?php if (isset($errors['customer_id'])): ?>
                            <div class="text-danger small mt-1"><?= e($errors['customer_id']) ?></div>
                        <?php endif; ?>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label">Vehicle</label>
                        <select name="car_id" class="form-select" disabled>
                            <option value="">Choose a vehicle...</option>
                        </select>
                        <template id="job-order-vehicles">
                            <?php foreach ($customers as $customer): ?>
                                <?php $ownerCars = $carsByOwner[(int)$customer['id']] ?? []; ?>
                                <?php if (!$ownerCars): ?>
                                    <?php continue; ?>
                                <?php endif; ?>
                                <optgroup label="<?= e($customer['name']) ?>" data-customer-id="<?= e($customer['id']) ?>">
                                    <?php foreach ($ownerCars as $car): ?>
                                        <option value="<?= e($car['id']) ?>"
                                            <?= (string)$form['car_id'] === (string)$car['id'] ? 'selected' : '' ?>>
                                            <?= e(car_label($car)) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </optgroup>
                            <?php endforeach; ?>
                        </template>
                        <?php if (isset($errors['car_id'])): ?>
                            <div class="text-danger small mt-1"><?= e($errors['car_id']) ?></div>
                        <?php endif; ?>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label">Date</label>
                        <input type="date" name="date" class="form-control"
                               value="<?= e($form['date']) ?>" max="<?= e(date('Y-m-d')) ?>">
                        <?php if (isset($errors['date'])): ?>
                            <div class="text-danger small mt-1"><?= e($errors['date']) ?></div>
                        <?php endif; ?>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label">Assign Technician (optional)</label>
                        <select name="technician_id" class="form-select">
                            <option value="">Leave unassigned</option>
                            <?php foreach ($technicians as $technician): ?>
                                <option value="<?= e($technician['id']) ?>"
                                    <?= (string)$form['technician_id'] === (string)$technician['id'] ? 'selected' : '' ?>>
                                    <?= e($technician['name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <?php if (isset($errors['technician_id'])): ?>
                            <div class="text-danger small mt-1"><?= e($errors['technician_id']) ?></div>
                        <?php endif; ?>
                    </div>

                    <div class="col-12">
                        <label class="form-label">Customer Complaint</label>
                        <textarea name="complaint" rows="4" class="form-control"
                                  placeholder="What did the customer report?"><?= e($form['complaint']) ?></textarea>
                        <?php if (isset($errors['complaint'])): ?>
                            <div class="text-danger small mt-1"><?= e($errors['complaint']) ?></div>
                        <?php endif; ?>
                    </div>
                </div>

                <button type="submit" class="btn btn-brand mt-3" disabled>Create Job Order</button>
            </form>
            <script>
                (() => {
                    const options = document.getElementById('job-order-vehicles');
                    const form = options.closest('form');
                    const customer = form.elements.customer_id;
                    const vehicle = form.elements.car_id;
                    const submit = form.querySelector('button[type="submit"]');
                    const groups = Array.from(options.content.querySelectorAll('optgroup'));

                    function showVehicles(resetSelection) {
                        const group = groups.find(group => group.dataset.customerId === customer.value);
                        const placeholder = vehicle.options[0];
                        placeholder.textContent = customer.value && !group
                            ? 'This customer has no vehicles.'
                            : 'Choose a vehicle...';
                        vehicle.replaceChildren(placeholder);
                        if (group) {
                            vehicle.append(group.cloneNode(true));
                        }
                        if (resetSelection || !group) {
                            vehicle.value = '';
                        }
                        vehicle.disabled = submit.disabled = !group;
                    }

                    showVehicles(false);
                    customer.addEventListener('change', () => showVehicles(true));
                })();
            </script>
        <?php endif; ?>
    </div>
</div>

<?php require '../includes/footer.php'; ?>
