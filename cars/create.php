<?php
require '../includes/config.php';
require_area('my_cars');

$user = current_user();
$fields = [
    'brand'        => ['Brand', 60],
    'model'        => ['Model', 60],
    'year'         => ['Year', null],
    'plate_number' => ['Plate Number', 30],
    'color'        => ['Color', 30],
];
$form = array_fill_keys(array_keys($fields), '');
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    foreach ($fields as $name => [$label, $maxLength]) {
        $form[$name] = trim(post_string($name));
        if ($form[$name] === '') {
            $errors[$name] = $label . ' is required.';
        } elseif ($maxLength !== null && mb_strlen($form[$name], 'UTF-8') > $maxLength) {
            $errors[$name] = $label . ' must be ' . $maxLength . ' characters or fewer.';
        }
    }

    $year = filter_var($form['year'], FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 1, 'max_range' => 2147483647],
    ]);
    if (!isset($errors['year']) && $year === false) {
        $errors['year'] = 'Enter a valid year.';
    }

    if (!$errors) {
        $result = db_create_customer_car((int)$user['id'], $form);
        if ($result['ok']) {
            redirect('customers/my-cars.php');
        }

        $errors['general'] = $result['error'] ?? 'The car could not be saved. Please try again.';
    }
}

$pageTitle = 'Add Car';
require '../includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center mb-3">
    <h3 class="mb-0">Add Car</h3>
    <a class="btn btn-outline-brand btn-sm" href="<?= e(url('customers/my-cars.php')) ?>">Back to My Cars</a>
</div>

<div class="card">
    <div class="card-body">
        <?php if (isset($errors['general'])): ?>
            <div class="alert alert-danger py-2"><?= e($errors['general']) ?></div>
        <?php endif; ?>

        <form method="post" novalidate>
            <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">

            <div class="row g-3">
                <?php foreach ($fields as $name => [$label, $maxLength]): ?>
                    <div class="col-md-6">
                        <label class="form-label" for="<?= e($name) ?>"><?= e($label) ?></label>
                        <input class="form-control" id="<?= e($name) ?>" name="<?= e($name) ?>"
                               value="<?= e($form[$name]) ?>" required
                               <?php if ($maxLength === null): ?>
                                   type="number" min="1" step="1"
                               <?php else: ?>
                                   type="text" maxlength="<?= e($maxLength) ?>"
                               <?php endif; ?>>
                        <?php if (isset($errors[$name])): ?>
                            <div class="text-danger small mt-1"><?= e($errors[$name]) ?></div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>

            <button class="btn btn-brand mt-3" type="submit">Add Car</button>
        </form>
    </div>
</div>

<?php require '../includes/footer.php'; ?>
