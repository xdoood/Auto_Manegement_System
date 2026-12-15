<?php
// Create an administrator from a trusted shell after importing schema.sql.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/db.php';

if ($argc !== 7) {
    fwrite(STDERR, "Usage: php database/bootstrap-admin.php USERNAME \"FULL NAME\" EMAIL PHONE AGE GENDER\n");
    exit(1);
}

$form = array_combine(
    ['username', 'name', 'email', 'phone', 'age', 'gender'],
    array_map('trim', array_slice($argv, 1))
);
$password = bin2hex(random_bytes(16)) . 'Aa1!';
$errors = validate_user_registration($form, $password);
if ($errors) {
    fwrite(STDERR, implode(PHP_EOL, $errors) . PHP_EOL);
    exit(1);
}

try {
    db_insert_user($form, password_hash($password, PASSWORD_DEFAULT), 'admin');
} catch (PDOException $exception) {
    $field = db_user_duplicate_field($exception);
    $message = $field === null
        ? 'Could not create the administrator. Check the database settings and schema.'
        : "An account already uses that $field.";
    fwrite(STDERR, $message . PHP_EOL);
    exit(1);
}

echo "Administrator created. Store this generated password securely and change it from Profile." . PHP_EOL;
echo $password . PHP_EOL;
