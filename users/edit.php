<?php
require __DIR__ . '/../includes/config.php';
require_area('users');

$adminId = (int)current_user()['id'];
$id = $_GET['id'] ?? '';
$id = is_string($id) && ctype_digit($id) ? (int)$id : 0;
$account = $id > 0 ? db_get_user($id) : null;

if (!$account) {
    http_response_code(404);
    exit('User not found.');
}

$editingSelf = $id === $adminId;
$roles = all_roles();
$statuses = ['active' => 'Active', 'inactive' => 'Inactive'];
$errors = [];
$form = [
    'name' => $account['name'],
    'email' => $account['email'],
    'phone' => $account['phone'],
    'role' => $account['role'],
    'status' => $account['status'],
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    foreach ($form as $field => $value) {
        $form[$field] = trim(post_string($field));
    }
    $password = post_string('password');
    $errors = validate_user_details($form);

    if (!in_array($form['role'], $roles, true)) {
        $errors['role'] = 'Please select a role.';
    }
    if (!isset($statuses[$form['status']])) {
        $errors['status'] = 'Please select a status.';
    }
    if ($password !== '' && ($passwordError = user_password_error($password)) !== null) {
        $errors['password'] = $passwordError;
    }

    if (!$errors) {
        $passwordHash = $password === '' ? null : password_hash($password, PASSWORD_DEFAULT);
        $result = db_edit_user($id, $form, $passwordHash, $adminId);
        $duplicateField = $result['value'] ?? null;
        if ($result['ok'] && $duplicateField === null) {
            set_flash('User account updated.');
            redirect('dashboard/admin.php');
        }

        if ($duplicateField === 'email') {
            $errors['email'] = 'This email is already registered.';
        } else {
            $errors['general'] = $result['error'] ?? 'The user could not be saved. Please try again.';
        }
    }
}

$pageTitle = 'Edit User';
$roleOptions = $editingSelf ? ['admin'] : $roles;
$statusOptions = $editingSelf ? ['active' => $statuses['active']] : $statuses;
require __DIR__ . '/../includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <h3 class="mb-1">Edit User</h3>
        <p class="text-soft mb-0"><?= e($account['username']) ?></p>
    </div>
    <a class="btn btn-outline-brand btn-sm" href="<?= e(url('dashboard/admin.php')) ?>">Back to Users</a>
</div>

<div class="card">
    <div class="card-body">
        <?php if (isset($errors['general'])): ?>
            <div class="alert alert-danger py-2"><?= e($errors['general']) ?></div>
        <?php endif; ?>

        <form method="post" novalidate>
            <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">

            <div class="row g-3">
                <?php foreach ([
                    'name' => ['Full Name', 'text'],
                    'email' => ['Email', 'email'],
                    'phone' => ['Phone', 'tel'],
                ] as $field => [$label, $type]): ?>
                    <div class="col-md-4">
                        <label for="<?= e($field) ?>" class="form-label"><?= e($label) ?></label>
                        <input id="<?= e($field) ?>" type="<?= e($type) ?>" name="<?= e($field) ?>"
                               class="form-control" value="<?= e($form[$field]) ?>">
                        <?php if (isset($errors[$field])): ?>
                            <div class="text-danger small mt-1"><?= e($errors[$field]) ?></div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>

                <div class="col-md-4">
                    <label for="role" class="form-label">Role</label>
                    <select id="role" name="role" class="form-select">
                        <?php foreach ($roleOptions as $role): ?>
                            <option value="<?= e($role) ?>" <?= $form['role'] === $role ? 'selected' : '' ?>>
                                <?= e(role_label($role)) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <?php if (isset($errors['role'])): ?>
                        <div class="text-danger small mt-1"><?= e($errors['role']) ?></div>
                    <?php endif; ?>
                </div>

                <div class="col-md-4">
                    <label for="status" class="form-label">Status</label>
                    <select id="status" name="status" class="form-select">
                        <?php foreach ($statusOptions as $status => $label): ?>
                            <option value="<?= e($status) ?>" <?= $form['status'] === $status ? 'selected' : '' ?>>
                                <?= e($label) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <?php if (isset($errors['status'])): ?>
                        <div class="text-danger small mt-1"><?= e($errors['status']) ?></div>
                    <?php endif; ?>
                </div>

                <div class="col-md-4">
                    <label for="password" class="form-label">New Password (optional)</label>
                    <input id="password" type="password" name="password" class="form-control"
                           autocomplete="new-password" aria-describedby="password-help">
                    <?php if (isset($errors['password'])): ?>
                        <div class="text-danger small mt-1"><?= e($errors['password']) ?></div>
                    <?php endif; ?>
                    <div id="password-help" class="text-muted small mt-1">
                        Password needs more than 6 characters, an uppercase letter,
                        a lowercase letter, a number and a special character.
                    </div>
                </div>
            </div>

            <button class="btn btn-brand mt-3">Save Changes</button>
        </form>
    </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
