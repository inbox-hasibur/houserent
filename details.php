<?php
/**
 * HouseRent - To-Let Signboard Details, Archive Lifecycle & Co-Tenant Team-Up
 *
 * Displays signboard/property gallery, location breadcrumb, archived status strip,
 * structured specs, AJAX phone reveal, Mark Rented / Report Vacant Again actions,
 * and interactive Co-Tenant Team-Up group creation & join request management.
 */

require_once __DIR__ . '/core/db.php';
require_once __DIR__ . '/core/functions.php';

/**
 * Formats monthly rent and deposit in Bangladeshi Taka.
 */
function format_detail_rent(int $amount): string
{
    return '৳' . number_format($amount);
}

$pdo         = get_db();
$currentUser = current_user();
$listingId   = max(0, (int) ($_GET['id'] ?? 0));
$listing     = null;

if ($listingId > 0) {
    $stmt = $pdo->prepare(
        "SELECT
            l.*,
            u.name AS contributor_name,
            lc.name AS country_name,
            ld.name AS division_name,
            lci.name AS city_name,
            la.name AS area_name
         FROM listings l
         INNER JOIN users u ON u.id = l.user_id
         INNER JOIN locations lc ON lc.id = l.country_id
         INNER JOIN locations ld ON ld.id = l.division_id
         INNER JOIN locations lci ON lci.id = l.city_id
         INNER JOIN locations la ON la.id = l.area_id
         WHERE l.id = ?
         LIMIT 1"
    );
    $stmt->execute([$listingId]);
    $row = $stmt->fetch();

    if ($row) {
        $isPublic = in_array($row['status'], ['active', 'grayed_out'], true);
        $isOwner  = ($currentUser !== null && $currentUser['id'] === (int) $row['user_id']);
        $isAdmin  = ($currentUser !== null && $currentUser['role'] === 'admin');
        if ($isPublic || $isOwner || $isAdmin) {
            $listing = $row;
        }
    }
}

if (!$listing) {
    http_response_code(404);
    render_header('Listing Not Found');
    ?>
    <div class="card empty-state">
        <h1>Listing Not Found</h1>
        <p>This To-Let signboard does not exist or is currently unavailable.</p>
        <a href="index.php" class="btn btn-primary">Back to Browse</a>
    </div>
    <?php
    render_footer();
    exit;
}

// Fetch listing photos and keep only files physically present on disk
$imgStmt = $pdo->prepare(
    "SELECT id, image_path, image_type
     FROM listing_images
     WHERE listing_id = ?
     ORDER BY CASE image_type WHEN 'signboard' THEN 0 WHEN 'exterior' THEN 1 ELSE 2 END, id ASC"
);
$imgStmt->execute([$listingId]);
$allImages   = $imgStmt->fetchAll();
$validImages = [];

foreach ($allImages as $img) {
    $rel = ltrim((string) $img['image_path'], '/');
    if ($rel !== '' && file_exists(__DIR__ . '/' . $rel)) {
        $img['clean_path'] = $rel;
        $validImages[]     = $img;
    }
}

// Check whether the logged-in user already has a pending vacant-again report
$hasPendingVacantReport = false;
if ($currentUser !== null && $listing['status'] === 'grayed_out') {
    $vacStmt = $pdo->prepare(
        "SELECT id
         FROM status_reports
         WHERE listing_id = ? AND user_id = ? AND report_type = 'vacant_again' AND status = 'pending'
         LIMIT 1"
    );
    $vacStmt->execute([$listingId, $currentUser['id']]);
    $hasPendingVacantReport = (bool) $vacStmt->fetch();
}

// Fetch open and filled Co-Tenant Team-Up groups plus their join requests
$teamStmt = $pdo->prepare(
    "SELECT t.*, u.name AS organizer_name
     FROM team_ups t
     INNER JOIN users u ON u.id = t.user_id
     WHERE t.listing_id = ? AND t.status IN ('open', 'filled')
     ORDER BY CASE t.status WHEN 'open' THEN 0 ELSE 1 END, t.id DESC"
);
$teamStmt->execute([$listingId]);
$teamUps = $teamStmt->fetchAll();

$requestsByTeamUp = [];
if (!empty($teamUps)) {
    $reqStmt = $pdo->prepare(
        'SELECT r.*, u.name AS requester_name
         FROM team_up_requests r
         INNER JOIN users u ON u.id = r.user_id
         WHERE r.team_up_id = ?
         ORDER BY r.id DESC'
    );
    foreach ($teamUps as $tu) {
        $reqStmt->execute([(int) $tu['id']]);
        $requestsByTeamUp[(int) $tu['id']] = $reqStmt->fetchAll();
    }
}

$isGrayed = ($listing['status'] === 'grayed_out');
$catClass = match ($listing['category']) {
    'godown_sublet' => 'pill-godown',
    'room_sublet'   => 'pill-sublet',
    default         => 'pill-grayed',
};
$csrfToken = csrf_token();

render_header((string) $listing['title']);
?>

<nav class="breadcrumb" aria-label="Location breadcrumb" style="margin-bottom:14px;">
    <a href="index.php">Browse</a>
    <span>&rsaquo;</span>
    <a href="index.php?country_id=<?= (int) $listing['country_id'] ?>"><?= e($listing['country_name']) ?></a>
    <span>&rsaquo;</span>
    <a href="index.php?country_id=<?= (int) $listing['country_id'] ?>&amp;division_id=<?= (int) $listing['division_id'] ?>"><?= e($listing['division_name']) ?></a>
    <span>&rsaquo;</span>
    <a href="index.php?country_id=<?= (int) $listing['country_id'] ?>&amp;division_id=<?= (int) $listing['division_id'] ?>&amp;city_id=<?= (int) $listing['city_id'] ?>"><?= e($listing['city_name']) ?></a>
    <span>&rsaquo;</span>
    <a href="index.php?country_id=<?= (int) $listing['country_id'] ?>&amp;division_id=<?= (int) $listing['division_id'] ?>&amp;city_id=<?= (int) $listing['city_id'] ?>&amp;area_id=<?= (int) $listing['area_id'] ?>"><?= e($listing['area_name']) ?></a>
</nav>

<?php if ($listing['status'] === 'pending'): ?>
    <div class="alert alert-warning" role="status">
        Pending Admin Approval: once verified by an administrator, this listing will appear in public search and credit points to your Wallet.
    </div>
<?php elseif ($listing['status'] === 'rejected'): ?>
    <div class="alert alert-error" role="status">
        This upload was rejected during moderation.
    </div>
<?php elseif ($isGrayed): ?>
    <div class="alert alert-info" role="status">
        This listing was marked rented <?= e(time_ago($listing['marked_rented_at'] ?: $listing['last_seen_at'])) ?>. You can still call the landlord to check upcoming availability or report if it is vacant again.
    </div>
<?php endif; ?>

<div class="details-layout">
    <div class="details-main">
        <div class="card">
            <?php if (!empty($validImages)): ?>
                <?php $firstImg = $validImages[0]; ?>
                <div class="gallery-stage">
                    <img src="<?= e($firstImg['clean_path']) ?>" alt="<?= e($listing['title']) ?>" data-gallery-main>
                </div>
                <div class="gallery-caption" data-gallery-caption>
                    Photo type: <?= e(ucfirst((string) $firstImg['image_type'])) ?>
                </div>
                <?php if (count($validImages) > 1): ?>
                    <div class="gallery-thumbs">
                        <?php foreach ($validImages as $idx => $img): ?>
                            <button
                                type="button"
                                class="gallery-thumb<?= $idx === 0 ? ' is-selected' : '' ?>"
                                data-gallery-thumb
                                data-full-src="<?= e($img['clean_path']) ?>"
                                data-full-alt="<?= e($listing['title']) ?>"
                                data-full-caption="Photo type: <?= e(ucfirst((string) $img['image_type'])) ?>"
                            >
                                <img src="<?= e($img['clean_path']) ?>" alt="<?= e($img['image_type']) ?> thumbnail">
                            </button>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            <?php else: ?>
                <div class="gallery-stage">
                    <div class="listing-thumb-placeholder">
                        <svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                            <rect x="3" y="4" width="18" height="16" rx="2"></rect>
                            <path d="M7 9h10M7 13h6"></path>
                        </svg>
                        <span>No physical To-Let photo uploaded yet for this demo record</span>
                    </div>
                </div>
            <?php endif; ?>
        </div>

        <div class="card">
            <div class="listing-badges">
                <span class="pill <?= e($catClass) ?>"><?= e(category_label((string) $listing['category'])) ?></span>
                <?php if ($isGrayed): ?>
                    <span class="pill pill-grayed">Marked rented <?= e(time_ago($listing['marked_rented_at'] ?: $listing['last_seen_at'])) ?></span>
                <?php else: ?>
                    <span class="pill pill-active">Active To-Let</span>
                <?php endif; ?>
            </div>

            <h1 style="font-size:23px; margin-bottom:6px;"><?= e($listing['title']) ?></h1>
            <p class="listing-location" style="margin-bottom:14px;">
                <?= e($listing['address_line'] . ', ' . $listing['area_name'] . ', ' . $listing['city_name'] . ', ' . $listing['division_name']) ?>
            </p>

            <div class="specs-grid">
                <div class="spec-item">
                    <div class="spec-label">Monthly Rent</div>
                    <div class="spec-value"><?= e(format_detail_rent((int) $listing['monthly_rent'])) ?></div>
                </div>
                <div class="spec-item">
                    <div class="spec-label">Advance Deposit</div>
                    <div class="spec-value">
                        <?= (int) $listing['advance_deposit'] > 0 ? e(format_detail_rent((int) $listing['advance_deposit'])) : 'Negotiable' ?>
                    </div>
                </div>
                <div class="spec-item">
                    <div class="spec-label">Category</div>
                    <div class="spec-value"><?= e(category_label((string) $listing['category'])) ?></div>
                </div>
                <div class="spec-item">
                    <div class="spec-label">Bedrooms</div>
                    <div class="spec-value"><?= (int) $listing['bedrooms'] > 0 ? (int) $listing['bedrooms'] : 'N/A' ?></div>
                </div>
                <div class="spec-item">
                    <div class="spec-label">Bathrooms</div>
                    <div class="spec-value"><?= (int) $listing['bathrooms'] ?></div>
                </div>
                <div class="spec-item">
                    <div class="spec-label">Floor</div>
                    <div class="spec-value"><?= trim((string) $listing['floor_info']) !== '' ? e($listing['floor_info']) : 'Not specified' ?></div>
                </div>
                <div class="spec-item">
                    <div class="spec-label">Last Seen / Verified</div>
                    <div class="spec-value"><?= e(time_ago((string) $listing['last_seen_at'])) ?></div>
                </div>
            </div>

            <h2 style="font-size:16px; margin:16px 0 8px;">Signboard Notes &amp; Description</h2>
            <p class="details-description">
                <?= trim((string) $listing['description']) !== '' ? nl2br(e((string) $listing['description'])) : 'No additional notes provided.' ?>
            </p>
        </div>

        <div class="card" id="team-up">
            <div style="display:flex; justify-content:space-between; align-items:center; gap:8px; flex-wrap:wrap; margin-bottom:10px;">
                <div>
                    <h2 style="font-size:17px;">Co-Tenant Team-Up</h2>
                    <p style="font-size:13px; color:var(--text-muted);">Split rent with verified co-tenants looking at this same unit.</p>
                </div>
                <span class="pill pill-sublet"><?= count($teamUps) ?> Group(s)</span>
            </div>

            <div class="alert alert-info" data-teamup-global-status hidden role="status"></div>

            <?php if (empty($teamUps)): ?>
                <p style="font-size:14px; color:var(--text-muted);">
                    No Co-Tenant Team-Up groups on this listing yet.
                </p>
            <?php else: ?>
                <?php foreach ($teamUps as $tu): ?>
                    <?php
                    $tuId        = (int) $tu['id'];
                    $isOrganizer = ($currentUser !== null && $currentUser['id'] === (int) $tu['user_id']);
                    $tuRequests  = $requestsByTeamUp[$tuId] ?? [];
                    $myRequest   = null;

                    if ($currentUser !== null && !$isOrganizer) {
                        foreach ($tuRequests as $req) {
                            if ((int) $req['user_id'] === $currentUser['id']) {
                                $myRequest = $req;
                                break;
                            }
                        }
                    }
                    ?>
                    <div class="teamup-card">
                        <div style="display:flex; justify-content:space-between; gap:8px; flex-wrap:wrap; margin-bottom:6px;">
                            <strong>Organized by <?= e($tu['organizer_name']) ?></strong>
                            <span class="pill <?= $tu['status'] === 'open' ? 'pill-active' : 'pill-grayed' ?>">
                                <?= (int) $tu['slots_filled'] ?> / <?= (int) $tu['slots_needed'] ?> slots filled (<?= e(ucfirst((string) $tu['status'])) ?>)
                            </span>
                        </div>

                        <div style="font-size:13.5px; margin-bottom:4px;">
                            Est. split: <strong><?= e(format_detail_rent((int) $tu['rent_per_person'])) ?> / person</strong>
                            &bull; Move-in: <?= e($tu['move_in_month']) ?>
                        </div>

                        <?php if (trim((string) $tu['note']) !== ''): ?>
                            <p style="font-size:13px; color:var(--text-muted); margin-bottom:8px;"><?= e($tu['note']) ?></p>
                        <?php endif; ?>

                        <?php if ($isOrganizer): ?>
                            <div class="teamup-requests-list">
                                <strong style="font-size:13px;">Join Requests (<?= count($tuRequests) ?>)</strong>
                                <?php if (empty($tuRequests)): ?>
                                    <p style="font-size:12.5px; color:var(--text-muted);">No co-tenant requests yet.</p>
                                <?php else: ?>
                                    <?php foreach ($tuRequests as $req): ?>
                                        <div class="teamup-request-row">
                                            <div>
                                                <strong><?= e($req['requester_name']) ?></strong>
                                                &bull; <span><?= e($req['contact_phone']) ?></span>
                                                <?php if (trim((string) $req['message']) !== ''): ?>
                                                    <div style="color:var(--text-muted); margin-top:2px;"><?= e($req['message']) ?></div>
                                                <?php endif; ?>
                                            </div>
                                            <div style="display:flex; align-items:center; gap:6px;">
                                                <?php if ($req['status'] === 'pending' && $tu['status'] === 'open'): ?>
                                                    <button
                                                        type="button"
                                                        class="btn btn-primary btn-sm"
                                                        data-teamup-respond
                                                        data-request-id="<?= (int) $req['id'] ?>"
                                                        data-decision="accepted"
                                                        data-csrf="<?= e($csrfToken) ?>"
                                                        data-ajax-url="core/ajax.php"
                                                    >
                                                        Accept
                                                    </button>
                                                    <button
                                                        type="button"
                                                        class="btn btn-danger-ghost btn-sm"
                                                        data-teamup-respond
                                                        data-request-id="<?= (int) $req['id'] ?>"
                                                        data-decision="declined"
                                                        data-csrf="<?= e($csrfToken) ?>"
                                                        data-ajax-url="core/ajax.php"
                                                    >
                                                        Decline
                                                    </button>
                                                <?php else: ?>
                                                    <span class="pill <?= $req['status'] === 'accepted' ? 'pill-active' : 'pill-grayed' ?>">
                                                        <?= e(ucfirst((string) $req['status'])) ?>
                                                    </span>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </div>
                        <?php elseif ($currentUser !== null): ?>
                            <?php if ($myRequest !== null): ?>
                                <div style="margin-top:8px;">
                                    <?php if ($myRequest['status'] === 'accepted'): ?>
                                        <span class="pill pill-active">Accepted! Organizer phone: <?= e($tu['contact_phone']) ?></span>
                                    <?php elseif ($myRequest['status'] === 'pending'): ?>
                                        <span class="pill pill-sublet">Join request sent (Pending organizer review)</span>
                                    <?php else: ?>
                                        <span class="pill pill-grayed">Join request declined</span>
                                    <?php endif; ?>
                                </div>
                            <?php elseif ($tu['status'] === 'open' && (int) $tu['slots_filled'] < (int) $tu['slots_needed']): ?>
                                <form class="teamup-requests-list" data-teamup-form data-ajax-url="core/ajax.php">
                                    <input type="hidden" name="action" value="teamup_join">
                                    <input type="hidden" name="team_up_id" value="<?= $tuId ?>">
                                    <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">

                                    <div class="alert alert-info" data-form-status hidden role="status"></div>

                                    <div class="form-row">
                                        <input class="input" type="text" name="contact_phone" required placeholder="Your phone (e.g. 01711000003)">
                                        <input class="input" type="text" name="message" maxlength="255" placeholder="Short intro (job, semester, budget)">
                                    </div>
                                    <div>
                                        <button type="submit" class="btn btn-secondary btn-sm">Request to Join Team-Up</button>
                                    </div>
                                </form>
                            <?php endif; ?>
                        <?php elseif ($tu['status'] === 'open'): ?>
                            <div style="margin-top:8px;">
                                <a href="login.php" class="btn btn-secondary btn-sm">Sign in to Request Joining</a>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>

            <?php if (!$isGrayed): ?>
                <div class="teamup-form-box">
                    <h3 style="font-size:15px; margin-bottom:8px;">Start a New Co-Tenant Team-Up</h3>
                    <?php if ($currentUser !== null): ?>
                        <form data-teamup-form data-ajax-url="core/ajax.php">
                            <input type="hidden" name="action" value="teamup_create">
                            <input type="hidden" name="listing_id" value="<?= $listingId ?>">
                            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">

                            <div class="alert alert-info" data-form-status hidden role="status"></div>

                            <div class="form-row">
                                <div class="form-group">
                                    <label class="label" for="tu_slots">Total People Needed</label>
                                    <input class="input" type="number" min="2" max="10" id="tu_slots" name="slots_needed" value="2" required>
                                </div>
                                <div class="form-group">
                                    <label class="label" for="tu_rent">Rent Split Per Person (BDT)</label>
                                    <input class="input" type="number" min="1" id="tu_rent" name="rent_per_person" value="<?= max(1, (int) floor((int) $listing['monthly_rent'] / 2)) ?>" required>
                                </div>
                            </div>

                            <div class="form-row">
                                <div class="form-group">
                                    <label class="label" for="tu_month">Target Move-In Month</label>
                                    <input class="input" type="text" id="tu_month" name="move_in_month" value="Next Month" required maxlength="40">
                                </div>
                                <div class="form-group">
                                    <label class="label" for="tu_phone">Your Contact Phone</label>
                                    <input class="input" type="text" id="tu_phone" name="contact_phone" required placeholder="e.g. 01711-000003">
                                </div>
                            </div>

                            <div class="form-group">
                                <label class="label" for="tu_note">Preference / Note (Optional)</label>
                                <input class="input" type="text" id="tu_note" name="note" maxlength="255" placeholder="e.g. Looking for 1 quiet university student or software intern">
                            </div>

                            <button type="submit" class="btn btn-primary btn-sm">Create Team-Up Group</button>
                        </form>
                    <?php else: ?>
                        <p style="font-size:13.5px; color:var(--text-muted); margin-bottom:10px;">
                            Want to split this rental with another house hunter? Sign in to create a Team-Up group.
                        </p>
                        <a href="login.php" class="btn btn-secondary btn-sm">Sign In to Start Team-Up</a>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <aside class="details-aside">
        <div class="card">
            <div class="listing-price" style="font-size:24px;">
                <?= e(format_detail_rent((int) $listing['monthly_rent'])) ?>
                <span>/ month</span>
            </div>
            <p class="form-hint" style="margin-bottom:14px;">
                Advance: <?= (int) $listing['advance_deposit'] > 0 ? e(format_detail_rent((int) $listing['advance_deposit'])) : 'Negotiable' ?>
            </p>

            <?php $telClean = preg_replace('/[^\d+]/', '', (string) $listing['landlord_phone']) ?? (string) $listing['landlord_phone']; ?>
            <div class="inline-actions">
                <a
                    href="tel:<?= e($telClean) ?>"
                    class="btn btn-primary"
                    style="flex:1;"
                    data-track-phone
                    data-listing-id="<?= (int) $listing['id'] ?>"
                    data-ajax-url="core/ajax.php"
                >
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"></path>
                    </svg>
                    <span><?= e($listing['landlord_phone']) ?></span>
                </a>
                <button
                    type="button"
                    class="btn btn-secondary"
                    data-copy-phone="<?= e($listing['landlord_phone']) ?>"
                    title="Copy phone number"
                >
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <rect x="9" y="9" width="13" height="13" rx="2" ry="2"></rect>
                        <path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"></path>
                    </svg>
                    <span data-copy-label>Copy</span>
                </button>
            </div>

            <ul class="meta-list" style="margin-top:16px; padding-top:14px; border-top:1px solid var(--border-hairline);">
                <li><strong>Spotted by:</strong> <?= e($listing['contributor_name']) ?></li>
                <li><strong>Posted:</strong> <?= e(time_ago((string) $listing['created_at'])) ?></li>
                <li><strong>Phone Views:</strong> <?= (int) $listing['phone_views'] ?></li>
            </ul>
        </div>

        <div class="card">
            <h3 style="font-size:15px; margin-bottom:8px;">Vacancy Status &amp; Archive</h3>

            <?php if (!$isGrayed): ?>
                <?php if ($currentUser !== null): ?>
                    <p style="font-size:13px; color:var(--text-muted); margin-bottom:10px;">
                        Called the landlord and heard it is already rented? Move it to the grayed-out archive so others do not waste time.
                    </p>
                    <form data-status-form data-ajax-url="core/ajax.php">
                        <input type="hidden" name="action" value="mark_rented">
                        <input type="hidden" name="listing_id" value="<?= $listingId ?>">
                        <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">

                        <div class="alert alert-info" data-form-status hidden role="status"></div>

                        <div class="form-group">
                            <input class="input" type="text" name="note" maxlength="255" placeholder="Optional note (e.g. Rented yesterday)">
                        </div>
                        <button type="submit" class="btn btn-danger-ghost btn-block btn-sm">Mark as Rented</button>
                    </form>
                <?php else: ?>
                    <p style="font-size:13px; color:var(--text-muted); margin-bottom:10px;">
                        Already rented? Sign in to mark this unit rented and archive it cleanly.
                    </p>
                    <a href="login.php" class="btn btn-secondary btn-block btn-sm">Sign In to Report Status</a>
                <?php endif; ?>
            <?php else: ?>
                <?php if ($hasPendingVacantReport): ?>
                    <div class="alert alert-info" style="margin-bottom:10px;">
                        Your "Vacant Again" report is pending admin review.
                    </div>
                <?php elseif ($currentUser !== null): ?>
                    <p style="font-size:13px; color:var(--text-muted); margin-bottom:10px;">
                        Saw the To-Let signboard back on the gate or confirmed it is open again? Report it for restoration review.
                    </p>
                    <form data-status-form data-ajax-url="core/ajax.php" style="margin-bottom:10px;">
                        <input type="hidden" name="action" value="report_vacant">
                        <input type="hidden" name="listing_id" value="<?= $listingId ?>">
                        <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">

                        <div class="alert alert-info" data-form-status hidden role="status"></div>

                        <div class="form-group">
                            <input class="input" type="text" name="note" maxlength="255" placeholder="Optional note (e.g. Gate To-Let seen today)">
                        </div>
                        <button type="submit" class="btn btn-primary btn-block btn-sm">Report Vacant Again</button>
                    </form>
                <?php else: ?>
                    <p style="font-size:13px; color:var(--text-muted); margin-bottom:10px;">
                        Sign in to report this archived listing vacant again.
                    </p>
                    <a href="login.php" class="btn btn-secondary btn-block btn-sm" style="margin-bottom:10px;">Sign In to Report Vacant</a>
                <?php endif; ?>

                <a href="post_tolet.php" class="btn btn-secondary btn-block btn-sm">Upload Fresh To-Let Photo (Auto-Restore)</a>
            <?php endif; ?>
        </div>

        <a href="index.php" class="btn btn-secondary btn-block">Back to Browse</a>
    </aside>
</div>

<?php render_footer(); ?>
