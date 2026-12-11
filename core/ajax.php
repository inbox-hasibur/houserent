<?php
/**
 * HouseRent — JSON AJAX Endpoint Handler
 *
 * Handles lightweight asynchronous requests from assets/script.js:
 *   - action=locations    (GET)      : Cascading Country -> Division -> City -> Area options
 *   - action=reveal_phone (POST/GET) : Increments phone_views and returns phone + tel: link
 *   - action=ocr_scan     (POST)     : Scans uploaded signboard image and returns parsed clues
 */

ini_set('display_errors', '0');

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/ocr.php';

header('Content-Type: application/json; charset=utf-8');

/**
 * Outputs a clean JSON response and terminates execution.
 */
function json_response(array $payload, int $statusCode = 200): void
{
    http_response_code($statusCode);
    echo json_encode($payload);
    exit;
}

try {
    $pdo    = get_db();
    $action = trim((string) ($_GET['action'] ?? $_POST['action'] ?? ''));

    if ($action === 'locations') {
        $parentId = (int) ($_GET['parent_id'] ?? 0);
        $level    = trim((string) ($_GET['level'] ?? ''));

        if ($parentId > 0) {
            $stmt = $pdo->prepare(
                'SELECT id, name, level
                 FROM locations
                 WHERE parent_id = ?
                 ORDER BY name ASC'
            );
            $stmt->execute([$parentId]);
            $rows = $stmt->fetchAll();
        } elseif ($level === 'country') {
            $stmt = $pdo->prepare(
                'SELECT id, name, level
                 FROM locations
                 WHERE parent_id IS NULL AND level = ?
                 ORDER BY name ASC'
            );
            $stmt->execute(['country']);
            $rows = $stmt->fetchAll();
        } else {
            $rows = [];
        }

        json_response([
            'ok'        => true,
            'locations' => $rows,
        ]);
    }

    if ($action === 'reveal_phone') {
        $listingId = (int) ($_POST['listing_id'] ?? $_GET['listing_id'] ?? 0);
        if ($listingId <= 0) {
            json_response([
                'ok'    => false,
                'error' => 'Invalid listing ID.',
            ], 400);
        }

        $stmt = $pdo->prepare(
            "SELECT id, landlord_phone
             FROM listings
             WHERE id = ? AND status IN ('active', 'grayed_out')
             LIMIT 1"
        );
        $stmt->execute([$listingId]);
        $listing = $stmt->fetch();

        if (!$listing) {
            json_response([
                'ok'    => false,
                'error' => 'Listing not found.',
            ], 404);
        }

        $updateStmt = $pdo->prepare('UPDATE listings SET phone_views = phone_views + 1 WHERE id = ?');
        $updateStmt->execute([$listingId]);

        $phone    = (string) $listing['landlord_phone'];
        $telClean = preg_replace('/[^\d+]/', '', $phone) ?? $phone;

        json_response([
            'ok'    => true,
            'phone' => $phone,
            'tel'   => 'tel:' . $telClean,
        ]);
    }

    if ($action === 'ocr_scan') {
        if (!is_logged_in()) {
            json_response([
                'ok'    => false,
                'error' => 'Please sign in to scan To-Let signboards.',
            ], 401);
        }

        if (!verify_csrf($_POST['csrf_token'] ?? null)) {
            json_response([
                'ok'    => false,
                'error' => 'Security token expired. Reload the page and try again.',
            ], 403);
        }

        if (empty($_FILES['signboard_photo'])) {
            json_response([
                'ok'    => false,
                'error' => 'Please choose a signboard photo first.',
            ], 400);
        }

        $validation = validate_uploaded_image($_FILES['signboard_photo']);
        if (!$validation['ok']) {
            json_response([
                'ok'    => false,
                'error' => $validation['error'] ?? 'Invalid image upload.',
            ], 400);
        }

        $result = extract_signboard_info((string) $_FILES['signboard_photo']['tmp_name']);
        json_response($result);
    }

    json_response([
        'ok'    => false,
        'error' => 'Unsupported AJAX action.',
    ], 400);
} catch (Throwable $ex) {
    json_response([
        'ok'    => false,
        'error' => 'Server error processing request.',
    ], 500);
}
