<?php
/**
 * HouseRent — JSON AJAX Endpoint Handler
 *
 * Purpose:
 *   Handles lightweight asynchronous requests from assets/script.js:
 *   - Cascading location dropdowns (City -> Area -> Sub-Area)
 *   - Live OCR auto-fill preview on signboard upload
 *   - Quick status actions (report rented, co-tenant interest)
 *
 * Planned Business Logic: Sprint 3–5
 */

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/functions.php';

header('Content-Type: application/json; charset=utf-8');

$action = $_GET['action'] ?? $_POST['action'] ?? '';

// Placeholder JSON response for Sprint 1 initialization
echo json_encode([
    'ok'      => true,
    'action'  => $action,
    'message' => 'AJAX endpoint stub ready (implementation starts in Sprint 3).',
]);
