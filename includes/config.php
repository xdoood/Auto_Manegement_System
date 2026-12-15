<?php
// includes/config.php
// Main settings file. Every page includes this first.

// URL path for the application. An empty path serves it at the web root.
$appUrl = getenv('AUTO_APP_URL');
define('APP_URL', $appUrl === false ? '/Auto_Manegement_System_Copy' : $appUrl);

// ---- Session cookie security -------------------------------------------
// Must run BEFORE session_start().
if (session_status() === PHP_SESSION_NONE) {
    // "secure" only when the page is really served over HTTPS.
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');

    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'httponly' => true,   // JavaScript cannot read the cookie
        'samesite' => 'Lax',  // not sent on most cross-site requests
        'secure'   => $isHttps,
    ]);

    session_start();
}

// ---- Shared helpers ----------------------------------------------------
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';
