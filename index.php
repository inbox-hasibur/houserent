<?php
/**
 * HouseRent — Home & Map-Free Cascading Search Page
 *
 * Purpose:
 *   Displays the Idealista-inspired cascading location search (City -> Area -> Sub-Area),
 *   listing type filters (Flat, Room, Godown/Gudam Sublet), active To-Let cards,
 *   and the grayed-out historical vacancy archive.
 *
 * Planned Business Logic: Sprint 3 & Sprint 4
 */

require_once __DIR__ . '/core/db.php';
require_once __DIR__ . '/core/functions.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>HouseRent — Crowdsourced To-Let Directory</title>
    <link rel="stylesheet" href="assets/style.css">
</head>
<body>
    <header class="site-header">
        <div class="container">
            <a href="index.php" class="brand">HouseRent</a>
            <nav class="nav-links">
                <a href="post_tolet.php">Post To-Let</a>
                <a href="wallet.php">Wallet</a>
                <a href="login.php">Login</a>
            </nav>
        </div>
    </header>

    <main class="container">
        <h1>Find Offline To-Let Signboards Near You</h1>
        <p>Placeholder page — cascading location search and listings will be implemented in Sprints 3–4.</p>
    </main>

    <script src="assets/script.js"></script>
</body>
</html>
