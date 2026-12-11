<?php
/**
 * HouseRent - JSON AJAX Endpoint Handler
 *
 * Handles asynchronous requests from assets/script.js:
 *   - action=locations      (GET)      : Cascading Country -> Division -> City -> Area options
 *   - action=reveal_phone   (POST/GET) : Increments phone_views and returns phone + tel link
 *   - action=ocr_scan       (POST)     : Scans uploaded signboard image and returns parsed clues
 *   - action=mark_rented    (POST)     : Records rented report and sets listing status to grayed_out
 *   - action=report_vacant  (POST)     : Records vacant_again report on grayed_out listing for review
 *   - action=teamup_create  (POST)     : Creates a new Co-Tenant Team-Up group on an active listing
 *   - action=teamup_join    (POST)     : Sends a join request to an open Team-Up group
 *   - action=teamup_respond (POST)     : Organizer accepts or declines a pending join request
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

/**
 * Ensures the caller is signed in with a valid CSRF token for mutating POST actions.
 */
function require_ajax_auth_and_csrf(): array
{
    if (!is_logged_in()) {
        json_response([
            'ok'    => false,
            'error' => 'Please sign in first to perform this action.',
        ], 401);
    }

    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        json_response([
            'ok'    => false,
            'error' => 'Security token expired. Please reload the page and try again.',
        ], 403);
    }

    return current_user();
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
        require_ajax_auth_and_csrf();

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

    if ($action === 'mark_rented') {
        $user      = require_ajax_auth_and_csrf();
        $listingId = (int) ($_POST['listing_id'] ?? 0);
        $note      = mb_substr(trim((string) ($_POST['note'] ?? '')), 0, 255);

        if ($listingId <= 0) {
            json_response(['ok' => false, 'error' => 'Invalid listing ID.'], 400);
        }

        $stmt = $pdo->prepare('SELECT id, status FROM listings WHERE id = ? LIMIT 1');
        $stmt->execute([$listingId]);
        $listing = $stmt->fetch();

        if (!$listing) {
            json_response(['ok' => false, 'error' => 'Listing not found.'], 404);
        }
        if ($listing['status'] !== 'active') {
            json_response(['ok' => false, 'error' => 'Only active listings can be marked as rented.'], 400);
        }

        $pdo->beginTransaction();
        try {
            $repStmt = $pdo->prepare(
                "INSERT INTO status_reports (listing_id, user_id, report_type, note, status)
                 VALUES (?, ?, 'rented', ?, 'verified')"
            );
            $repStmt->execute([$listingId, (int) $user['id'], $note]);

            $updStmt = $pdo->prepare(
                "UPDATE listings
                 SET status = 'grayed_out',
                     marked_rented_at = NOW()
                 WHERE id = ?"
            );
            $updStmt->execute([$listingId]);

            $ptCheck = $pdo->prepare(
                "SELECT id FROM point_transactions WHERE user_id = ? AND listing_id = ? AND reason LIKE 'Verified rented%' LIMIT 1"
            );
            $ptCheck->execute([(int) $user['id'], $listingId]);
            if (!$ptCheck->fetch()) {
                award_points($pdo, (int) $user['id'], 10, 'Verified rented status report', $listingId);
            }

            $pdo->commit();
        } catch (Throwable $txEx) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $txEx;
        }

        json_response([
            'ok'         => true,
            'status'     => 'grayed_out',
            'badge_text' => 'Marked rented Just now',
            'message'    => 'Listing moved to the grayed-out archive. Thank you for keeping listings accurate.',
        ]);
    }

    if ($action === 'report_vacant') {
        $user      = require_ajax_auth_and_csrf();
        $listingId = (int) ($_POST['listing_id'] ?? 0);
        $note      = mb_substr(trim((string) ($_POST['note'] ?? '')), 0, 255);

        if ($listingId <= 0) {
            json_response(['ok' => false, 'error' => 'Invalid listing ID.'], 400);
        }

        $stmt = $pdo->prepare('SELECT id, status FROM listings WHERE id = ? LIMIT 1');
        $stmt->execute([$listingId]);
        $listing = $stmt->fetch();

        if (!$listing) {
            json_response(['ok' => false, 'error' => 'Listing not found.'], 404);
        }
        if ($listing['status'] !== 'grayed_out') {
            json_response(['ok' => false, 'error' => 'This listing is not currently archived.'], 400);
        }

        $dupStmt = $pdo->prepare(
            "SELECT id
             FROM status_reports
             WHERE listing_id = ? AND user_id = ? AND report_type = 'vacant_again' AND status = 'pending'
             LIMIT 1"
        );
        $dupStmt->execute([$listingId, (int) $user['id']]);
        if ($dupStmt->fetch()) {
            json_response([
                'ok'    => false,
                'error' => 'You already submitted a vacancy report for admin review.',
            ], 400);
        }

        $insStmt = $pdo->prepare(
            "INSERT INTO status_reports (listing_id, user_id, report_type, note, status)
             VALUES (?, ?, 'vacant_again', ?, 'pending')"
        );
        $insStmt->execute([$listingId, (int) $user['id'], $note]);

        json_response([
            'ok'      => true,
            'message' => 'Vacancy report submitted for admin review. You can also upload a fresh To-Let photo to auto-restore immediately.',
        ]);
    }

    if ($action === 'teamup_create') {
        $user          = require_ajax_auth_and_csrf();
        $listingId     = (int) ($_POST['listing_id'] ?? 0);
        $slotsNeeded   = (int) ($_POST['slots_needed'] ?? 0);
        $rentPerPerson = (int) ($_POST['rent_per_person'] ?? 0);
        $moveInMonth   = mb_substr(trim((string) ($_POST['move_in_month'] ?? '')), 0, 40);
        $contactPhone  = trim((string) ($_POST['contact_phone'] ?? ''));
        $note          = mb_substr(trim((string) ($_POST['note'] ?? '')), 0, 255);

        if ($listingId <= 0) {
            json_response(['ok' => false, 'error' => 'Invalid listing ID.'], 400);
        }
        if ($slotsNeeded < 2 || $slotsNeeded > 10) {
            json_response(['ok' => false, 'error' => 'Total people / slots needed must be between 2 and 10.'], 400);
        }
        if ($rentPerPerson <= 0) {
            json_response(['ok' => false, 'error' => 'Please enter a valid rent split per person.'], 400);
        }
        if ($moveInMonth === '') {
            json_response(['ok' => false, 'error' => 'Please specify your target move-in month.'], 400);
        }
        if (strlen(normalize_phone($contactPhone)) < 8) {
            json_response(['ok' => false, 'error' => 'Please enter a valid contact phone number.'], 400);
        }

        $listingStmt = $pdo->prepare('SELECT id, status FROM listings WHERE id = ? LIMIT 1');
        $listingStmt->execute([$listingId]);
        $listing = $listingStmt->fetch();

        if (!$listing || $listing['status'] !== 'active') {
            json_response(['ok' => false, 'error' => 'Team-Ups can only be created on active listings.'], 400);
        }

        $insStmt = $pdo->prepare(
            "INSERT INTO team_ups (listing_id, user_id, slots_needed, slots_filled, rent_per_person, move_in_month, note, contact_phone, status)
             VALUES (?, ?, ?, 1, ?, ?, ?, ?, 'open')"
        );
        $insStmt->execute([
            $listingId,
            (int) $user['id'],
            $slotsNeeded,
            $rentPerPerson,
            $moveInMonth,
            $note,
            $contactPhone,
        ]);

        json_response([
            'ok'         => true,
            'team_up_id' => (int) $pdo->lastInsertId(),
            'message'    => 'Co-Tenant Team-Up group created.',
        ]);
    }

    if ($action === 'teamup_join') {
        $user         = require_ajax_auth_and_csrf();
        $teamUpId     = (int) ($_POST['team_up_id'] ?? 0);
        $contactPhone = trim((string) ($_POST['contact_phone'] ?? ''));
        $message      = mb_substr(trim((string) ($_POST['message'] ?? '')), 0, 255);

        if ($teamUpId <= 0) {
            json_response(['ok' => false, 'error' => 'Invalid Team-Up group ID.'], 400);
        }
        if (strlen(normalize_phone($contactPhone)) < 8) {
            json_response(['ok' => false, 'error' => 'Please enter a valid contact phone number.'], 400);
        }

        $tuStmt = $pdo->prepare('SELECT id, user_id, slots_needed, slots_filled, status FROM team_ups WHERE id = ? LIMIT 1');
        $tuStmt->execute([$teamUpId]);
        $group = $tuStmt->fetch();

        if (!$group) {
            json_response(['ok' => false, 'error' => 'Team-Up group not found.'], 404);
        }
        if ((int) $group['user_id'] === (int) $user['id']) {
            json_response(['ok' => false, 'error' => 'You are the organizer of this Team-Up group.'], 400);
        }
        if ($group['status'] !== 'open' || (int) $group['slots_filled'] >= (int) $group['slots_needed']) {
            json_response(['ok' => false, 'error' => 'This Team-Up group is already filled or closed.'], 400);
        }

        $dupStmt = $pdo->prepare('SELECT id FROM team_up_requests WHERE team_up_id = ? AND user_id = ? LIMIT 1');
        $dupStmt->execute([$teamUpId, (int) $user['id']]);
        if ($dupStmt->fetch()) {
            json_response(['ok' => false, 'error' => 'You already sent a join request for this group.'], 400);
        }

        $insStmt = $pdo->prepare(
            "INSERT INTO team_up_requests (team_up_id, user_id, message, contact_phone, status)
             VALUES (?, ?, ?, ?, 'pending')"
        );
        $insStmt->execute([$teamUpId, (int) $user['id'], $message, $contactPhone]);

        json_response([
            'ok'      => true,
            'message' => 'Join request sent to the group organizer.',
        ]);
    }

    if ($action === 'teamup_respond') {
        $user      = require_ajax_auth_and_csrf();
        $requestId = (int) ($_POST['request_id'] ?? 0);
        $decision  = trim((string) ($_POST['decision'] ?? ''));

        if ($requestId <= 0 || !in_array($decision, ['accepted', 'declined'], true)) {
            json_response(['ok' => false, 'error' => 'Invalid Team-Up decision request.'], 400);
        }

        $reqStmt = $pdo->prepare(
            "SELECT
                r.id, r.team_up_id, r.status AS request_status,
                t.user_id AS organizer_id, t.slots_needed, t.slots_filled, t.status AS group_status
             FROM team_up_requests r
             INNER JOIN team_ups t ON t.id = r.team_up_id
             WHERE r.id = ?
             LIMIT 1"
        );
        $reqStmt->execute([$requestId]);
        $row = $reqStmt->fetch();

        if (!$row) {
            json_response(['ok' => false, 'error' => 'Join request not found.'], 404);
        }
        if ((int) $row['organizer_id'] !== (int) $user['id']) {
            json_response(['ok' => false, 'error' => 'Only the group organizer can respond to requests.'], 403);
        }
        if ($row['request_status'] !== 'pending') {
            json_response(['ok' => false, 'error' => 'This request has already been processed.'], 400);
        }
        if ($decision === 'accepted' && ($row['group_status'] !== 'open' || (int) $row['slots_filled'] >= (int) $row['slots_needed'])) {
            json_response(['ok' => false, 'error' => 'All slots in this group are already filled.'], 400);
        }

        $pdo->beginTransaction();
        try {
            $updReq = $pdo->prepare('UPDATE team_up_requests SET status = ? WHERE id = ?');
            $updReq->execute([$decision, $requestId]);

            if ($decision === 'accepted') {
                $newFilled      = (int) $row['slots_filled'] + 1;
                $newGroupStatus = ($newFilled >= (int) $row['slots_needed']) ? 'filled' : 'open';
                $updGroup       = $pdo->prepare('UPDATE team_ups SET slots_filled = ?, status = ? WHERE id = ?');
                $updGroup->execute([$newFilled, $newGroupStatus, (int) $row['team_up_id']]);
            }

            $pdo->commit();
        } catch (Throwable $txEx) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $txEx;
        }

        json_response([
            'ok'       => true,
            'decision' => $decision,
            'message'  => $decision === 'accepted' ? 'Co-tenant request accepted.' : 'Co-tenant request declined.',
        ]);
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
