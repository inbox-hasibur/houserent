<?php
/**
 * HouseRent — To-Let Signboard Details Page
 *
 * Displays signboard/property gallery, full location breadcrumb, archived status strip,
 * structured specs, AJAX "View Phone / Call" reveal, and seeded Team-Up previews.
 */

require_once __DIR__ . '/core/db.php';
require_once __DIR__ . '/core/functions.php';

/**
 * Formats currency consistently with index.php.
 */
function format_detail_rent(int $amount, string $countryName): string
{
    $symbol = ($countryName === 'Spain') ? '€' : '৳';
    return $symbol . number_format($amount);
}

$pdo       = get_db();
$listingId = max(0, (int) ($_GET['id'] ?? 0));
$listing   = null;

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
         WHERE l.id = ? AND l.status IN ('active', 'grayed_out')
         LIMIT 1"
    );
    $stmt->execute([$listingId]);
    $listing = $stmt->fetch();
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

// Fetch listing photos and retain only images physically present on disk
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

// Fetch open Co-Tenant Team-Up groups for this listing
$teamStmt = $pdo->prepare(
    "SELECT t.*, u.name AS organizer_name
     FROM team_ups t
     INNER JOIN users u ON u.id = t.user_id
     WHERE t.listing_id = ? AND t.status = 'open'
     ORDER BY t.id DESC"
);
$teamStmt->execute([$listingId]);
$teamUps = $teamStmt->fetchAll();

$isGrayed = ($listing['status'] === 'grayed_out');
$catClass = match ($listing['category']) {
    'godown_sublet' => 'pill-godown',
    'room_sublet'   => 'pill-sublet',
    default         => 'pill-grayed',
};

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

<?php if ($isGrayed): ?>
    <div class="alert alert-info" role="status">
        This listing was marked rented <?= e(time_ago($listing['marked_rented_at'] ?: $listing['last_seen_at'])) ?> — you can still call the landlord to check upcoming availability.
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
                <?= e($listing['address_line'] . ' • ' . $listing['area_name'] . ', ' . $listing['city_name'] . ', ' . $listing['country_name']) ?>
            </p>

            <div class="specs-grid">
                <div class="spec-item">
                    <div class="spec-label">Monthly Rent</div>
                    <div class="spec-value"><?= e(format_detail_rent((int) $listing['monthly_rent'], (string) $listing['country_name'])) ?></div>
                </div>
                <div class="spec-item">
                    <div class="spec-label">Advance Deposit</div>
                    <div class="spec-value">
                        <?= (int) $listing['advance_deposit'] > 0 ? e(format_detail_rent((int) $listing['advance_deposit'], (string) $listing['country_name'])) : 'Negotiable' ?>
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

        <div class="card">
            <div style="display:flex; justify-content:space-between; align-items:center; gap:8px; flex-wrap:wrap; margin-bottom:8px;">
                <h2 style="font-size:17px;">Co-Tenant Team-Up</h2>
                <span class="pill pill-sublet">Sprint 5 Interactive</span>
            </div>

            <?php if (empty($teamUps)): ?>
                <p style="font-size:14px; color:var(--text-muted);">
                    No open Co-Tenant Team-Up groups on this listing yet. Creating and joining rent-splitting groups arrives in Sprint 5.
                </p>
            <?php else: ?>
                <?php foreach ($teamUps as $tu): ?>
                    <div class="teamup-card">
                        <div style="display:flex; justify-content:space-between; gap:8px; flex-wrap:wrap; margin-bottom:6px;">
                            <strong>Organized by <?= e($tu['organizer_name']) ?></strong>
                            <span class="pill pill-active">
                                <?= (int) $tu['slots_filled'] ?> / <?= (int) $tu['slots_needed'] ?> slots filled
                            </span>
                        </div>
                        <div style="font-size:13.5px; margin-bottom:4px;">
                            Est. split: <strong><?= e(format_detail_rent((int) $tu['rent_per_person'], (string) $listing['country_name'])) ?> / person</strong>
                            &bull; Move-in: <?= e($tu['move_in_month']) ?>
                        </div>
                        <?php if (trim((string) $tu['note']) !== ''): ?>
                            <p style="font-size:13px; color:var(--text-muted);"><?= e($tu['note']) ?></p>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
                <p class="form-hint" style="margin-top:10px;">Sending join requests &amp; managing slots will go live in Sprint 5.</p>
            <?php endif; ?>
        </div>
    </div>

    <aside class="details-aside">
        <div class="card">
            <div class="listing-price" style="font-size:24px;">
                <?= e(format_detail_rent((int) $listing['monthly_rent'], (string) $listing['country_name'])) ?>
                <span>/ month</span>
            </div>
            <p class="form-hint" style="margin-bottom:14px;">
                Advance: <?= (int) $listing['advance_deposit'] > 0 ? e(format_detail_rent((int) $listing['advance_deposit'], (string) $listing['country_name'])) : 'Negotiable' ?>
            </p>

            <button
                type="button"
                class="btn btn-primary btn-block"
                data-reveal-phone
                data-listing-id="<?= (int) $listing['id'] ?>"
                data-ajax-url="core/ajax.php"
            >
                View Phone / Call Landlord
            </button>

            <ul class="meta-list" style="margin-top:16px; padding-top:14px; border-top:1px solid var(--border-hairline);">
                <li><strong>Spotted by:</strong> <?= e($listing['contributor_name']) ?></li>
                <li><strong>Posted:</strong> <?= e(time_ago((string) $listing['created_at'])) ?></li>
                <li><strong>Phone Views:</strong> <?= (int) $listing['phone_views'] ?></li>
            </ul>
        </div>

        <div class="card">
            <h3 style="font-size:15px; margin-bottom:6px;">Status Reporting (Mark Rented / Vacant Again)</h3>
            <p style="font-size:13px; color:var(--text-muted);">
                Community status reporting to move rented flats into the grayed-out archive or flag newly vacant units will be enabled in Sprint 5.
            </p>
        </div>

        <a href="index.php" class="btn btn-secondary btn-block">Back to Browse</a>
    </aside>
</div>

<?php render_footer(); ?>
