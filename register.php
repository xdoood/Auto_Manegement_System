<?php
// register.php — public Customer registration.
require 'includes/config.php';

// A logged-in user must not register again.
if (current_user()) {
    set_flash('You are already logged in.', 'info');
    redirect('dashboard/index.php');
}

$errors = [];
$form = [
    'username' => '',
    'name'     => '',
    'email'    => '',
    'age'      => '',
    'gender'   => '',
    'phone'    => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    // post_string() returns '' for array input, so string functions stay safe.
    foreach ($form as $key => $value) {
        $form[$key] = trim(post_string($key));
    }

    $password = post_string('password');
    $confirm  = post_string('confirm_password');

    $errors = validate_user_registration($form, $password);

    // ---- Confirm password ----------------------------------------------
    if ($password !== $confirm) {
        $errors['confirm_password'] = 'Passwords do not match.';
    }

    if (!$errors) {
        $passwordHash = password_hash($password, PASSWORD_DEFAULT);

        $result = db_register_customer($form, $passwordHash);
        if ($result['ok']) {
            set_flash('Your account has been created. You can log in now.');
            redirect('login.php');
        }

        $messages = [
            'username' => 'This username is already taken.',
            'email' => 'This email is already registered.',
            'general' => 'Your account could not be saved. Please try again.',
        ];
        $errors[$result['field']] = $messages[$result['field']];
    }
}

$pageTitle = 'Register';
require 'includes/header.php';
?>

<div class="row justify-content-center">
    <div class="col-md-8 col-lg-6">
        <div class="card">
            <div class="card-body p-4">
                <h4 class="mb-1">Create a Customer Account</h4>
                <p class="text-muted small mb-3">
                    Employee accounts are created by the Admin.
                </p>

                <?php if (!empty($errors['general'])): ?>
                    <div class="alert alert-danger py-2"><?= e($errors['general']) ?></div>
                <?php endif; ?>

                <form method="post" novalidate>
                    <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">

                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">Username</label>
                            <input type="text" name="username" class="form-control"
                                   value="<?= e($form['username']) ?>">
                            <?php if (isset($errors['username'])): ?>
                                <div class="text-danger small mt-1"><?= e($errors['username']) ?></div>
                            <?php endif; ?>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">Full Name</label>
                            <input type="text" name="name" class="form-control"
                                   value="<?= e($form['name']) ?>">
                            <?php if (isset($errors['name'])): ?>
                                <div class="text-danger small mt-1"><?= e($errors['name']) ?></div>
                            <?php endif; ?>
                        </div>

                        <div class="col-12">
                            <label class="form-label">Email</label>
                            <input type="email" name="email" class="form-control"
                                   value="<?= e($form['email']) ?>">
                            <?php if (isset($errors['email'])): ?>
                                <div class="text-danger small mt-1"><?= e($errors['email']) ?></div>
                            <?php endif; ?>
                        </div>

                        <div class="col-md-4">
                            <label class="form-label">Age</label>
                            <input type="number" name="age" class="form-control"
                                   value="<?= e($form['age']) ?>">
                            <?php if (isset($errors['age'])): ?>
                                <div class="text-danger small mt-1"><?= e($errors['age']) ?></div>
                            <?php endif; ?>
                        </div>

                        <div class="col-md-4">
                            <label class="form-label">Gender</label>
                            <select name="gender" class="form-select">
                                <option value="">Select...</option>
                                <option value="male"   <?= $form['gender'] === 'male' ? 'selected' : '' ?>>Male</option>
                                <option value="female" <?= $form['gender'] === 'female' ? 'selected' : '' ?>>Female</option>
                            </select>
                            <?php if (isset($errors['gender'])): ?>
                                <div class="text-danger small mt-1"><?= e($errors['gender']) ?></div>
                            <?php endif; ?>
                        </div>

                        <div class="col-md-4">
                            <label class="form-label">Phone</label>
                            <input type="text" name="phone" class="form-control"
                                   value="<?= e($form['phone']) ?>">
                            <?php if (isset($errors['phone'])): ?>
                                <div class="text-danger small mt-1"><?= e($errors['phone']) ?></div>
                            <?php endif; ?>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">Password</label>
                            <input type="password" name="password" class="form-control">
                            <?php if (isset($errors['password'])): ?>
                                <div class="text-danger small mt-1"><?= e($errors['password']) ?></div>
                            <?php endif; ?>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">Confirm Password</label>
                            <input type="password" name="confirm_password" class="form-control">
                            <?php if (isset($errors['confirm_password'])): ?>
                                <div class="text-danger small mt-1"><?= e($errors['confirm_password']) ?></div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <p class="text-muted small mt-3 mb-2">
                        Password needs more than 6 characters, an uppercase letter,
                        a lowercase letter, a number and a special character.
                    </p>

                    <button class="btn btn-brand w-100">Register</button>
                </form>

                <hr>
                <p class="text-muted small mb-0">
                    Already have an account? <a href="<?= e(url('login.php')) ?>">Login here</a>
                </p>
            </div>
        </div>
    </div>
</div>

<?php require 'includes/footer.php'; ?>
