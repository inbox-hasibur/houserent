<?php
/**
 * HouseRent — Crowdsourced To-Let Signboard Upload & OCR Auto-Fill
 *
 * Purpose:
 *   Allows contributors/scouts to upload a street To-Let signboard photo,
 *   run OCR extraction (core/ocr.php) to auto-fill phone and rent fields,
 *   select Flat / Room / Godown ("Gudam") Sublet, and trigger auto-merge/auto-restore.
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
    <title>Post To-Let Signboard — HouseRent</title>
    <link rel="stylesheet" href="assets/style.css">
</head>
<body>
    <main class="container">
        <h1>Post a Street To-Let Signboard</h1>
        <p>Placeholder page — signboard upload, OCR preview, and duplicate auto-merge will be implemented in Sprints 3–4.</p>
        <p><a href="index.php">Back to Search</a></p>
    </main>

    <script src="assets/script.js"></script>
</body>
</html>
