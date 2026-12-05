<?php
// logout.php — destroys the session and returns to the home page.
require 'includes/config.php';

$_SESSION = [];
session_destroy();

redirect('index.php');
