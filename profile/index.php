<?php
// profile/index.php — view and edit your own profile, and change password.
// Only the logged-in user's own record is ever loaded.
require '../includes/config.php';
require_login();

$user = current_user();
$errors = [];
$form = [];

// Load the current record from storage using the session id.
$users = read_json('users.json');
$me = find_by_id($users, $user['id']);

if (!$me) {
    // Session points to a user that no longer exists.
    $_SESSION = [];
    session_destroy();
    redirect('login.php');
}

// Roles that may edit their own personal details.
$canEdit = in_array($me['role'], ['customer'], true);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    $action = post_string('action');

    // ---- Change password ----------------------------------------------
    if ($action === 'password') {
        $current = post_string('current_password');
        $new     = post_string('new_password');
        $confirm = post_string('confirm_password');

        if ($current === '') {
            $errors['password'] = 'Enter your current password.';
        } elseif (!password_verify($current, $me['password'])) {
            $errors['password'] = 'Your current password is not correct.';
        } elseif (strlen($new) <= 6) {
            $errors['password'] = 'New password must be more than 6 characters.';
        } elseif (strlen($new) > 72) {
            $errors['password'] = 'New password must not be longer than 72 characters.';
        } elseif (!preg_match('/[A-Z]/', $new) || !preg_match('/[a-z]/', $new)
                  || !preg_match('/[0-9]/', $new) || !preg_match('/[^A-Za-z0-9]/', $new)) {
            $errors['password'] = 'New password needs uppercase, lowercase, a number and a special character.';
        } elseif ($new !== $confirm) {
            $errors['password'] = 'Passwords do not match.';
        } else {
            $hash = password_hash($new, PASSWORD_DEFAULT);

            // Update only the password field, inside the lock.
            $result = update_json('users.json', function (&$records) use ($user, $hash) {
                foreach ($records as $index => $record) {
                    if ((int)$record['id'] === (int)$user['id']) {
                        $records[$index]['password'] = $hash;
                        return true;
                    }
                }
                return false;
            });

            if ($result['ok']) {
                set_flash('Your password has been changed.');
                redirect('profile/index.php');
            }

            $errors['password'] = 'Your password could not be saved. Please try again.';
        }
    }

    // ---- Update personal details --------------------------------------
    if ($action === 'details') {
        if (!$canEdit) {
            http_response_code(403);
            exit('Your account details are managed by the Admin.');
        }

        $form['name']  = trim(post_string('name'));
        $form['email'] = trim(post_string('email'));
        $form['phone'] = trim(post_string('phone'));

        if (mb_strlen($form['name']) <= 2) {
            $errors['details'] = 'Full name must be more than 2 characters.';
        } elseif (preg_match('/[0-9]/', $form['name'])) {
            $errors['details'] = 'Full name must not contain numbers.';
        } elseif (!filter_var($form['email'], FILTER_VALIDATE_EMAIL)) {
            $errors['details'] = 'Please enter a valid email address.';
        } elseif (!preg_match('/^[0-9]{7,15}$/', $form['phone'])) {
            $errors['details'] = 'Phone must be 7 to 15 digits.';
        }

        if (!$errors) {
            $saved       = false;
            $emailTaken  = false;

            $result = update_json('users.json', function (&$records) use ($user, $form, &$saved, &$emailTaken) {
                foreach ($records as $record) {
                    if ((int)$record['id'] !== (int)$user['id']
                        && strtolower($record['email'] ?? '') === strtolower($form['email'])) {
                        $emailTaken = true;
                    }
                }

                if ($emailTaken) {
                    return false;
                }

                foreach ($records as $index => $record) {
                    if ((int)$record['id'] === (int)$user['id']) {
                        $records[$index]['name']  = $form['name'];
                        $records[$index]['email'] = $form['email'];
                        $records[$index]['phone'] = $form['phone'];
                        $saved = true;
                        return true;
                    }
                }

                return false;
            });

            if ($result['ok'] && $saved) {
                // Keep the session copy in step with the file.
                $_SESSION['user']['name']  = $form['name'];
                $_SESSION['user']['email'] = $form['email'];

                set_flash('Your profile has been updated.');
                redirect('profile/index.php');
            }

            if (!$result['ok']) {
                $errors['details'] = 'Your profile could not be saved. Please try again.';
            } elseif ($emailTaken) {
                $errors['details'] = 'That email is already used by another account.';
            }
        }
    }
}

// Re-read so the page always shows saved values.
$me = find_by_id(read_json('users.json'), $user['id']);

$pageTitle = 'My Profile';
require '../includes/header.php';
?>

<h3 class="mb-1">My Profile</h3>
<p class="text-soft">Your account information and password.</p>

<div class="row g-3">
    <div class="col-lg-5">
        <div class="card h-100">
            <div class="card-body">
                <h6 class="section-title">Account</h6>

                <table class="table mb-0">
                    <tbody>
                        <tr>
                            <td class="text-soft">Username</td>
                            <td class="text-end"><?= e($me['username']) ?></td>
                        </tr>
                        <tr>
                            <td class="text-soft">Role</td>
                            <td class="text-end"><?= e(role_label($me['role'])) ?></td>
                        </tr>
                        <tr>
                            <td class="text-soft">Status</td>
                            <td class="text-end">
                                <span class="pill <?= e(pill_class($me['status'] ?? 'active')) ?>">
                                    <?= e($me['status'] ?? 'active') ?>
                                </span>
                            </td>
                        </tr>
                        <tr>
                            <td class="text-soft">Age</td>
                            <td class="text-end"><?= e($me['age'] ?? '-') ?></td>
                        </tr>
                        <tr>
                            <td class="text-soft">Gender</td>
                            <td class="text-end"><?= e(ucfirst($me['gender'] ?? '-')) ?></td>
                        </tr>
                    </tbody>
                </table>

                <?php if (!$canEdit): ?>
                    <p class="stat-hint mt-3 mb-0">
                        Staff account details are managed by the Admin.
                    </p>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="col-lg-7">
        <div class="card mb-3">
            <div class="card-body">
                <h6 class="section-title">Personal Details</h6>

                <?php if (!empty($errors['details'])): ?>
                    <div class="alert alert-danger py-2"><?= e($errors['details']) ?></div>
                <?php endif; ?>

                <form method="post" novalidate>
                    <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="action" value="details">

                    <div class="row g-3">
                        <div class="col-12">
                            <label class="form-label">Full Name</label>
                            <input type="text" name="name" class="form-control"
                                   value="<?= e($form['name'] ?? $me['name']) ?>"
                                   <?= $canEdit ? '' : 'disabled' ?>>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Email</label>
                            <input type="email" name="email" class="form-control"
                                   value="<?= e($form['email'] ?? $me['email']) ?>"
                                   <?= $canEdit ? '' : 'disabled' ?>>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Phone</label>
                            <input type="text" name="phone" class="form-control"
                                   value="<?= e($form['phone'] ?? $me['phone']) ?>"
                                   <?= $canEdit ? '' : 'disabled' ?>>
                        </div>
                    </div>

                    <?php if ($canEdit): ?>
                        <button class="btn btn-brand mt-3">Save Details</button>
                    <?php endif; ?>
                </form>
            </div>
        </div>

        <div class="card">
            <div class="card-body">
                <h6 class="section-title">Change Password</h6>

                <?php if (!empty($errors['password'])): ?>
                    <div class="alert alert-danger py-2"><?= e($errors['password']) ?></div>
                <?php endif; ?>

                <form method="post" novalidate>
                    <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="action" value="password">

                    <div class="row g-3">
                        <div class="col-12">
                            <label class="form-label">Current Password</label>
                            <input type="password" name="current_password" class="form-control">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">New Password</label>
                            <input type="password" name="new_password" id="newPassword" class="form-control">
                            <button type="button" class="btn btn-link btn-sm px-0"
                                    data-toggle-password="newPassword">Show</button>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Confirm New Password</label>
                            <input type="password" name="confirm_password" class="form-control">
                        </div>
                    </div>

                    <button class="btn btn-brand mt-3">Change Password</button>
                </form>

                <p class="stat-hint mt-3 mb-0">
                    Needs more than 6 characters with uppercase, lowercase, a number and a special character.
                </p>
            </div>
        </div>
    </div>
</div>

<?php require '../includes/footer.php'; ?>
