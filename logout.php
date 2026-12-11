<?php
/**
 * HouseRent — User Logout Handler
 *
 * Purpose:
 *   Clears the active PHP session and redirects the user back to index.php.
 *
 * Planned Business Logic: Sprint 2
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Placeholder: clear session data and redirect to home page.
$_SESSION = [];
session_destroy();

header('Location: index.php');
exit;
