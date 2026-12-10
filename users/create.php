<?php
require __DIR__ . '/../includes/config.php';
require_area('users');

$adminId = (int)current_user()['id'];
$roles = all_roles();
$errors = [];
$form = [
    'name' => '',
    'username' => '',
    'email' => '',
    'phone' => '',
    'age' => '',
    'gender' => '',
    'role' => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    foreach ($form as $field => $value) {
        $form[$field] = trim(post_string($field));
    }
    $password = post_string('password');
    $errors = validate_user_registration($form, $password);

    if (!in_array($form['role'], $roles, true)) {
        $errors['role'] = 'Please select a role.';
    }

    if (!$errors) {
        $result = db_create_user($form, password_hash($password, PASSWORD_DEFAULT), $adminId);
        $duplicateField = $result['value'] ?? null;
        if ($result['ok'] && $duplicateField === null) {
            set_flash('User account created.');
            redirect('dashboard/admin.php');
        }

        $messages = [
            'username' => 'This username is already taken.',
            'email' => 'This email is already registered.',
            'general' => $result['error'] ?? 'The user could not be saved. Please try again.',
        ];
        $field = $duplicateField ?? 'general';
        $errors[$field] = $messages[$field];
    }
}

$pageTitle = 'Add User';
require __DIR__ . '/../includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <h3 class="mb-0">Add User</h3>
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
                    'username' => ['Username', 'text'],
                    'email' => ['Email', 'email'],
                    'phone' => ['Phone', 'tel'],
                    'age' => ['Age', 'number'],
                ] as $field => [$label, $type]): ?>
                    <div class="<?= $field === 'age' ? 'col-md-4' : 'col-md-6' ?>">
                        <label for="<?= e($field) ?>" class="form-label"><?= e($label) ?></label>
                        <input id="<?= e($field) ?>" type="<?= e($type) ?>" name="<?= e($field) ?>"
                               class="form-control" value="<?= e($form[$field]) ?>">
                        <?php if (isset($errors[$field])): ?>
                            <div class="text-danger small mt-1"><?= e($errors[$field]) ?></div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>

                <div class="col-md-4">
                    <label for="gender" class="form-label">Gender</label>
                    <select id="gender" name="gender" class="form-select">
                        <option value="">Select...</option>
                        <option value="male" <?= $form['gender'] === 'male' ? 'selected' : '' ?>>Male</option>
                        <option value="female" <?= $form['gender'] === 'female' ? 'selected' : '' ?>>Female</option>
                    </select>
                    <?php if (isset($errors['gender'])): ?>
                        <div class="text-danger small mt-1"><?= e($errors['gender']) ?></div>
                    <?php endif; ?>
                </div>

                <div class="col-md-4">
                    <label for="role" class="form-label">Role</label>
                    <select id="role" name="role" class="form-select">
                        <option value="">Select...</option>
                        <?php foreach ($roles as $role): ?>
                            <option value="<?= e($role) ?>" <?= $form['role'] === $role ? 'selected' : '' ?>>
                                <?= e(role_label($role)) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <?php if (isset($errors['role'])): ?>
                        <div class="text-danger small mt-1"><?= e($errors['role']) ?></div>
                    <?php endif; ?>
                </div>

                <div class="col-md-6">
                    <label for="password" class="form-label">Password</label>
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

            <button class="btn btn-brand mt-3">Add User</button>
        </form>
    </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
