<?php
// login.php — login form and server-side check.
require 'includes/config.php';

// Already logged in? Go to the dashboard.
if (current_user()) {
    redirect('dashboard/index.php');
}

$errors = [];
$username = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    $username = trim(post_string('username'));
    $password = post_string('password');

    // Backend validation — never trust the browser.
    if ($username === '') {
        $errors[] = 'Username or email is required.';
    }
    if ($password === '') {
        $errors[] = 'Password is required.';
    }

    if (!$errors) {
        $users = get_users();
        $found = null;

        foreach ($users as $u) {
            // Username OR email is accepted.
            if (
                strtolower($u['username']) === strtolower($username)
                || strtolower($u['email'] ?? '') === strtolower($username)
            ) {
                $found = $u;
                break;
            }
        }

        // One generic message for both "no user" and "wrong password"
        // so we do not reveal which accounts exist.
        if (!$found || !password_verify($password, $found['password'])) {
            $errors[] = 'Invalid username or password.';
        } elseif (($found['status'] ?? null) !== 'active') {
            $errors[] = 'Your account is inactive. Please contact the admin.';
        } else {
            session_regenerate_id(true);
            $_SESSION['user'] = [
                'id'       => $found['id'],
                'name'     => $found['name'],
                'username' => $found['username'],
                'email'    => $found['email'] ?? '',
                'role'     => $found['role'],
            ];
            set_flash('Welcome back, ' . $found['name'] . '!');
            redirect('dashboard/index.php');
        }
    }
}

$pageTitle = 'Login';
require 'includes/header.php';
?>

<div class="row justify-content-center">
    <div class="col-md-5 col-lg-4">
        <div class="card shadow-sm">
            <div class="card-body p-4">
                <h4 class="mb-3">Sign in</h4>

                <?php foreach ($errors as $error): ?>
                    <div class="alert alert-danger py-2"><?= e($error) ?></div>
                <?php endforeach; ?>

                <form method="post" novalidate>
                    <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">

                    <div class="mb-3">
                        <label class="form-label">Username or Email</label>
                        <input type="text" name="username" class="form-control"
                            value="<?= e($username) ?>" autofocus>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Password</label>
                        <input type="password" name="password" class="form-control">
                    </div>

                    <button class="btn btn-brand w-100">Login</button>
                </form>

                <hr>
                <p class="text-muted small mb-1">Demo accounts (password <strong>Admin@123</strong>):</p>
                <p class="text-muted small mb-0">
                    owner, manager, admin, engineer, technical, customer
                </p>
            </div>
        </div>
    </div>
</div>

<?php require 'includes/footer.php'; ?>