<?php
require_once dirname(__DIR__, 2) . '/config/bootstrap.php';

// Clear session data
$_SESSION = [];

// Expire the session cookie in the browser
if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(
        session_name(),
        '',
        time() - 42000,
        $params['path'],
        $params['domain'],
        $params['secure'],
        $params['httponly']
    );
}

// Destroy the session completely
session_destroy();

// Redirect to login page relative to this directory
header('Location: login.php');
exit();
