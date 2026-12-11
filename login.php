<?php
/**
 * HouseRent — User Login Page
 *
 * Purpose:
 *   Authenticates House Hunters, Contributors/Scouts, and System Administrators
 *   using email/phone and password_verify() with PHP sessions.
 *
 * Planned Business Logic: Sprint 2
 */

require_once __DIR__ . '/core/db.php';
require_once __DIR__ . '/core/functions.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login — HouseRent</title>
    <link rel="stylesheet" href="assets/style.css">
</head>
<body>
    <main class="container">
        <h1>Login to HouseRent</h1>
        <p>Placeholder page — session authentication will be implemented in Sprint 2.</p>
        <p><a href="register.php">Create an account</a> | <a href="index.php">Home</a></p>
    </main>

    <script src="assets/script.js"></script>
</body>
</html>
