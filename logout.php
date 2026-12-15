<?php
// logout.php — destroys the session and returns to the home page.
require 'includes/config.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    exit('Method not allowed.');
}
csrf_check();

$_SESSION = [];
session_destroy();

redirect('index.php');
