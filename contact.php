<?php
// contact.php — public Contact page with a validated contact form.
require 'includes/config.php';

$errors = [];
$form = ['name' => '', 'email' => '', 'message' => ''];
$sent = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    $form['name']    = trim(post_string('name'));
    $form['email']   = trim(post_string('email'));
    $form['message'] = trim(post_string('message'));

    // Backend validation — never trust the browser.
    if (mb_strlen($form['name']) < 3) {
        $errors[] = 'Name must be at least 3 characters.';
    }
    if (!filter_var($form['email'], FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Please enter a valid email address.';
    }
    if (mb_strlen($form['message']) < 10) {
        $errors[] = 'Message must be at least 10 characters.';
    }

    if (!$errors) {
        // No email sending is configured yet, so the message is saved to a file
        // instead of being lost. Wrapped in update_json so concurrent
        // submissions cannot overwrite each other.
        $saved = false;

        $result = update_json('messages.json', function (&$messages) use ($form, &$saved) {
            $messages[] = [
                'id'      => next_id($messages),
                'name'    => $form['name'],
                'email'   => $form['email'],
                'message' => $form['message'],
                'date'    => date('Y-m-d H:i:s'),
            ];
            $saved = true;
            return true;
        });

        if ($result['ok'] && $saved) {
            $sent = true;
            $form = ['name' => '', 'email' => '', 'message' => ''];
        } else {
            $errors[] = 'Your message could not be saved. Please try again.';
        }
    }
}

$pageTitle = 'Contact Us';
require 'includes/header.php';
?>

<h1 class="h3 mb-3">Contact Us</h1>

<div class="row g-3">
    <div class="col-md-5">
        <div class="card h-100">
            <div class="card-body">
                <h6>Workshop Information</h6>
                <ul class="list-unstyled small text-muted mb-0">
                    <li class="mb-2"><strong>Phone:</strong> 0100 000 0000</li>
                    <li class="mb-2"><strong>Email:</strong> info@workshop.test</li>
                    <li class="mb-2"><strong>Address:</strong> 12 Industrial Street, Cairo</li>
                    <li><strong>Working hours:</strong> Sat - Thu, 9:00 AM - 6:00 PM</li>
                </ul>
            </div>
        </div>
    </div>

    <div class="col-md-7">
        <div class="card">
            <div class="card-body">
                <h6 class="mb-3">Send us a message</h6>

                <?php if ($sent): ?>
                    <div class="alert alert-success py-2">
                        Thank you. Your message has been received.
                    </div>
                <?php endif; ?>

                <?php foreach ($errors as $error): ?>
                    <div class="alert alert-danger py-2"><?= e($error) ?></div>
                <?php endforeach; ?>

                <form method="post" novalidate>
                    <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">

                    <div class="mb-3">
                        <label class="form-label">Your Name</label>
                        <input type="text" name="name" class="form-control"
                               value="<?= e($form['name']) ?>">
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Email</label>
                        <input type="email" name="email" class="form-control"
                               value="<?= e($form['email']) ?>">
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Message</label>
                        <textarea name="message" rows="4" class="form-control"><?= e($form['message']) ?></textarea>
                    </div>

                    <button class="btn btn-brand">Send Message</button>
                </form>
            </div>
        </div>
    </div>
</div>

<?php require 'includes/footer.php'; ?>
