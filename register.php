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

    // ---- Username ------------------------------------------------------
    if (mb_strlen($form['username']) < 3) {
        $errors['username'] = 'Username must be at least 3 characters.';
    } elseif (mb_strlen($form['username']) > 20) {
        $errors['username'] = 'Username must not be more than 20 characters.';
    } elseif (!preg_match('/^[A-Za-z]+$/', $form['username'])) {
        $errors['username'] = 'Username may contain letters only.';
    }

    // ---- Full name -----------------------------------------------------
    if (mb_strlen($form['name']) <= 2) {
        $errors['name'] = 'Full name must be more than 2 characters.';
    } elseif (preg_match('/[0-9]/', $form['name'])) {
        $errors['name'] = 'Full name must not contain numbers.';
    }

    // ---- Email ---------------------------------------------------------
    if (!filter_var($form['email'], FILTER_VALIDATE_EMAIL)) {
        $errors['email'] = 'Please enter a valid email address.';
    }

    // ---- Age -----------------------------------------------------------
    if ($form['age'] === '' || !ctype_digit($form['age'])) {
        $errors['age'] = 'Age must be a number.';
    } elseif ((int)$form['age'] < 18) {
        $errors['age'] = 'You must be 18 years or older to register.';
    }

    // ---- Gender --------------------------------------------------------
    if (!in_array($form['gender'], ['male', 'female'], true)) {
        $errors['gender'] = 'Please select a gender.';
    }

    // ---- Phone ---------------------------------------------------------
    if (!preg_match('/^[0-9]{7,15}$/', $form['phone'])) {
        $errors['phone'] = 'Phone must be 7 to 15 digits.';
    }

    // ---- Password ------------------------------------------------------
    if (strlen($password) <= 6) {
        $errors['password'] = 'Password must be more than 6 characters.';
    } elseif (strlen($password) > 72) {
        // Bcrypt only uses the first 72 bytes, so longer passwords are rejected.
        $errors['password'] = 'Password must not be longer than 72 characters.';
    } elseif (!preg_match('/[A-Z]/', $password)) {
        $errors['password'] = 'Password must contain an uppercase letter.';
    } elseif (!preg_match('/[a-z]/', $password)) {
        $errors['password'] = 'Password must contain a lowercase letter.';
    } elseif (!preg_match('/[0-9]/', $password)) {
        $errors['password'] = 'Password must contain a number.';
    } elseif (!preg_match('/[^A-Za-z0-9]/', $password)) {
        $errors['password'] = 'Password must contain a special character.';
    }

    // ---- Confirm password ----------------------------------------------
    if ($password !== $confirm) {
        $errors['confirm_password'] = 'Passwords do not match.';
    }

    // ---- Save (single locked read-modify-write) -------------------------
    // The duplicate checks, the new id and the append all happen inside
    // update_json(), so two people registering at the same time cannot
    // overwrite each other or receive the same id.
    if (!$errors) {
        $passwordHash = password_hash($password, PASSWORD_DEFAULT);

        $result = update_json('users.json', function (&$users) use ($form, $passwordHash, &$errors) {
            $takenUsername = false;
            $takenEmail    = false;

            foreach ($users as $u) {
                if (strtolower($u['username'] ?? '') === strtolower($form['username'])) {
                    $takenUsername = true;
                }
                if (strtolower($u['email'] ?? '') === strtolower($form['email'])) {
                    $takenEmail = true;
                }
            }

            if ($takenUsername) {
                $errors['username'] = 'This username is already taken.';
            }
            if ($takenEmail) {
                $errors['email'] = 'This email is already registered.';
            }

            // Return false to cancel the write and keep the file unchanged.
            if ($takenUsername || $takenEmail) {
                return false;
            }

            $users[] = [
                'id'       => next_id($users),
                'username' => $form['username'],
                'name'     => $form['name'],
                'email'    => $form['email'],
                'phone'    => $form['phone'],
                'age'      => (int)$form['age'],
                'gender'   => $form['gender'],
                'password' => $passwordHash,
                'role'     => 'customer',   // public registration always creates customers
                'status'   => 'active',
            ];

            return true;
        });

        if ($result['ok'] && !$errors) {
            set_flash('Your account has been created. You can log in now.');
            redirect('login.php');
        }

        if (!$result['ok']) {
            $errors['general'] = 'Your account could not be saved. Please try again.';
        }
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
