<?php
/**
 * HouseRent — User Logout Handler
 *
 * Clears session data and cookie safely, then redirects back to index.php.
 */

require_once __DIR__ . '/core/functions.php';

$_SESSION = [];

if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(
        session_name(),
        '',
        time() - 42000,
        $params['path'],
        $params['domain'],
        (bool) $params['secure'],
        (bool) $params['httponly']
    );
}

session_destroy();

session_start();
session_regenerate_id(true);
flash_set('info', 'You have been signed out.');

header('Location: index.php');
exit;
