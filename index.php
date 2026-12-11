<?php
/**
 * HouseRent - Home & Map-Free Two-Column Cascading Search
 *
 * Implements Idealista-inspired left filter sidebar (Country -> Division -> District/City -> Area)
 * and right horizontal property feed supporting active & grayed-out archived listings.
 */

require_once __DIR__ . '/core/db.php';
require_once __DIR__ . '/core/functions.php';

/**
 * Formats rent in Bangladeshi Taka.
 */
function format_listing_rent(int $amount): string
{
    return '৳' . number_format($amount);
}

/**
 * Builds an index.php query string merging current GET parameters with overrides.
 */
function build_filter_url(array $overrides = []): string
{
    $allowedKeys = [
        'country_id', 'division_id', 'city_id', 'area_id',
        'category', 'min_rent', 'max_rent', 'min_beds',
        'q', 'show_archived', 'sort',
    ];

    $query = [];
    foreach ($allowedKeys as $key) {
        if (isset($_GET[$key]) && $_GET[$key] !== '') {
            $query[$key] = $_GET[$key];
        }
    }

    foreach ($overrides as $key => $value) {
        if ($value === null || $value === '') {
            unset($query[$key]);
        } else {
            $query[$key] = $value;
        }
    }

    $qs = http_build_query($query);
    return 'index.php' . ($qs !== '' ? '?' . $qs : '');
}

$pdo = get_db();

// Read and sanitize GET search filters
$countryId    = max(0, (int) ($_GET['country_id'] ?? 0));
$divisionId   = max(0, (int) ($_GET['division_id'] ?? 0));
$cityId       = max(0, (int) ($_GET['city_id'] ?? 0));
$areaId       = max(0, (int) ($_GET['area_id'] ?? 0));
$allowedCats  = ['flat', 'bachelor', 'office', 'room_sublet', 'godown_sublet'];
$rawCategory  = (string) ($_GET['category'] ?? '');
$category     = in_array($rawCategory, $allowedCats, true) ? $rawCategory : '';
$minRent      = (isset($_GET['min_rent']) && $_GET['min_rent'] !== '') ? max(0, (int) $_GET['min_rent']) : null;
$maxRent      = (isset($_GET['max_rent']) && $_GET['max_rent'] !== '') ? max(0, (int) $_GET['max_rent']) : null;
$minBeds      = (isset($_GET['min_beds']) && $_GET['min_beds'] !== '') ? max(0, (int) $_GET['min_beds']) : null;
$keyword      = trim((string) ($_GET['q'] ?? ''));
$showArchived = (($_GET['show_archived'] ?? '') === '1');
$rawSort      = (string) ($_GET['sort'] ?? 'recent');
$sort         = in_array($rawSort, ['recent', 'rent_asc', 'rent_desc'], true) ? $rawSort : 'recent';

// Load cascading location options so browser refresh preserves full hierarchy
$countries = $pdo->query("SELECT id, name FROM locations WHERE parent_id IS NULL AND level = 'country' ORDER BY name ASC")->fetchAll();
if ($countryId === 0 && count($countries) === 1) {
    $countryId = (int) $countries[0]['id'];
}

$divisions = [];
if ($countryId > 0) {
    $divStmt = $pdo->prepare("SELECT id, name FROM locations WHERE parent_id = ? AND level = 'division' ORDER BY name ASC");
    $divStmt->execute([$countryId]);
    $divisions = $divStmt->fetchAll();
}

$cities = [];
if ($divisionId > 0) {
    $cityStmt = $pdo->prepare("SELECT id, name FROM locations WHERE parent_id = ? AND level = 'city' ORDER BY name ASC");
    $cityStmt->execute([$divisionId]);
    $cities = $cityStmt->fetchAll();
}

$areas = [];
if ($cityId > 0) {
    $areaStmt = $pdo->prepare("SELECT id, name FROM locations WHERE parent_id = ? AND level = 'area' ORDER BY name ASC");
    $areaStmt->execute([$cityId]);
    $areas = $areaStmt->fetchAll();
}

// Build breadcrumb from selected locations
$breadcrumbParts = [];
foreach ([[$countries, $countryId], [$divisions, $divisionId], [$cities, $cityId], [$areas, $areaId]] as [$list, $selectedId]) {
    if ($selectedId > 0) {
        foreach ($list as $loc) {
            if ((int) $loc['id'] === $selectedId) {
                $breadcrumbParts[] = $loc['name'];
                break;
            }
        }
    }
}

// Build dynamic prepared listing query
$where  = [];
$params = [];

if ($showArchived) {
    $where[] = "l.status IN ('active', 'grayed_out')";
} else {
    $where[] = "l.status = 'active'";
}

if ($countryId > 0) {
    $where[]  = 'l.country_id = ?';
    $params[] = $countryId;
}
if ($divisionId > 0) {
    $where[]  = 'l.division_id = ?';
    $params[] = $divisionId;
}
if ($cityId > 0) {
    $where[]  = 'l.city_id = ?';
    $params[] = $cityId;
}
if ($areaId > 0) {
    $where[]  = 'l.area_id = ?';
    $params[] = $areaId;
}
if ($category !== '') {
    $where[]  = 'l.category = ?';
    $params[] = $category;
}
if ($minRent !== null) {
    $where[]  = 'l.monthly_rent >= ?';
    $params[] = $minRent;
}
if ($maxRent !== null) {
    $where[]  = 'l.monthly_rent <= ?';
    $params[] = $maxRent;
}
if ($minBeds !== null && $minBeds > 0) {
    $where[]  = 'l.bedrooms >= ?';
    $params[] = $minBeds;
}
if ($keyword !== '') {
    $like     = '%' . $keyword . '%';
    $where[]  = '(l.title LIKE ? OR l.address_line LIKE ? OR l.description LIKE ? OR la.name LIKE ?)';
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}

$orderSql = match ($sort) {
    'rent_asc'  => "CASE WHEN l.status = 'active' THEN 0 ELSE 1 END ASC, l.monthly_rent ASC, l.last_seen_at DESC",
    'rent_desc' => "CASE WHEN l.status = 'active' THEN 0 ELSE 1 END ASC, l.monthly_rent DESC, l.last_seen_at DESC",
    default     => "CASE WHEN l.status = 'active' THEN 0 ELSE 1 END ASC, l.last_seen_at DESC, l.id DESC",
};

$sql = "
    SELECT
        l.*,
        lc.name AS country_name,
        ld.name AS division_name,
        lci.name AS city_name,
        la.name AS area_name,
        (
            SELECT li.image_path
            FROM listing_images li
            WHERE li.listing_id = l.id
            ORDER BY CASE li.image_type WHEN 'signboard' THEN 0 WHEN 'exterior' THEN 1 ELSE 2 END, li.id ASC
            LIMIT 1
        ) AS primary_image,
        (
            SELECT COUNT(*)
            FROM team_ups t
            WHERE t.listing_id = l.id AND t.status = 'open'
        ) AS team_up_count
    FROM listings l
    INNER JOIN locations lc ON lc.id = l.country_id
    INNER JOIN locations ld ON ld.id = l.division_id
    INNER JOIN locations lci ON lci.id = l.city_id
    INNER JOIN locations la ON la.id = l.area_id
    WHERE " . implode(' AND ', $where) . "
    ORDER BY {$orderSql}
";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$listings = $stmt->fetchAll();
$resultCount = count($listings);

render_header('Browse Rentals');
?>

<section class="browse-topbar">
    <div class="browse-summary-row">
        <div class="browse-title-group">
            <div class="breadcrumb">
                <a href="index.php">Browse</a>
                <?php if (empty($breadcrumbParts)): ?>
                    <span>&rsaquo;</span>
                    <span>All Locations</span>
                <?php else: ?>
                    <?php foreach ($breadcrumbParts as $part): ?>
                        <span>&rsaquo;</span>
                        <span><?= e($part) ?></span>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
            <h1><?= e($resultCount . ($resultCount === 1 ? ' To-Let listing found' : ' To-Let listings found')) ?></h1>
        </div>

        <form method="get" action="index.php" class="sort-form">
            <?php foreach (['country_id', 'division_id', 'city_id', 'area_id', 'category', 'min_rent', 'max_rent', 'min_beds', 'q', 'show_archived'] as $keepKey): ?>
                <?php if (isset($_GET[$keepKey]) && $_GET[$keepKey] !== ''): ?>
                    <input type="hidden" name="<?= e($keepKey) ?>" value="<?= e((string) $_GET[$keepKey]) ?>">
                <?php endif; ?>
            <?php endforeach; ?>
            <label class="label" for="sort" style="margin:0;">Sort</label>
            <select class="select" id="sort" name="sort" onchange="this.form.submit()">
                <option value="recent"<?= $sort === 'recent' ? ' selected' : '' ?>>Most Recent</option>
                <option value="rent_asc"<?= $sort === 'rent_asc' ? ' selected' : '' ?>>Lowest Rent</option>
                <option value="rent_desc"<?= $sort === 'rent_desc' ? ' selected' : '' ?>>Highest Rent</option>
            </select>
        </form>
    </div>

    <div class="category-tabs" aria-label="Quick category filter">
        <a href="<?= e(build_filter_url(['category' => null])) ?>" class="category-tab<?= $category === '' ? ' is-active' : '' ?>">All</a>
        <a href="<?= e(build_filter_url(['category' => 'flat'])) ?>" class="category-tab<?= $category === 'flat' ? ' is-active' : '' ?>">Family Flat</a>
        <a href="<?= e(build_filter_url(['category' => 'bachelor'])) ?>" class="category-tab<?= $category === 'bachelor' ? ' is-active' : '' ?>">Bachelor</a>
        <a href="<?= e(build_filter_url(['category' => 'office'])) ?>" class="category-tab<?= $category === 'office' ? ' is-active' : '' ?>">Office</a>
        <a href="<?= e(build_filter_url(['category' => 'room_sublet'])) ?>" class="category-tab<?= $category === 'room_sublet' ? ' is-active' : '' ?>">Room Sublet</a>
        <a href="<?= e(build_filter_url(['category' => 'godown_sublet'])) ?>" class="category-tab<?= $category === 'godown_sublet' ? ' is-active' : '' ?>">Godown Sublet</a>
    </div>
</section>

<div class="mobile-filter-bar">
    <button type="button" class="btn btn-secondary btn-block" data-filter-toggle aria-expanded="false">
        Show Filters
    </button>
</div>

<div class="browse-layout">
    <aside class="card filter-panel" data-filter-panel>
        <h2>Filter Rentals</h2>
        <form method="get" action="index.php">
            <input type="hidden" name="sort" value="<?= e($sort) ?>">

            <div data-location-chain data-ajax-url="core/ajax.php">
                <div class="form-group">
                    <label class="label" for="country_id">Country</label>
                    <select class="select" id="country_id" name="country_id" data-location-level="country" data-placeholder="All Countries">
                        <option value="">All Countries</option>
                        <?php foreach ($countries as $item): ?>
                            <option value="<?= (int) $item['id'] ?>"<?= $countryId === (int) $item['id'] ? ' selected' : '' ?>>
                                <?= e($item['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label class="label" for="division_id">Division</label>
                    <select class="select" id="division_id" name="division_id" data-location-level="division" data-placeholder="All Divisions"<?= $countryId === 0 ? ' disabled' : '' ?>>
                        <option value="">All Divisions</option>
                        <?php foreach ($divisions as $item): ?>
                            <option value="<?= (int) $item['id'] ?>"<?= $divisionId === (int) $item['id'] ? ' selected' : '' ?>>
                                <?= e($item['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label class="label" for="city_id">District / City</label>
                    <select class="select" id="city_id" name="city_id" data-location-level="city" data-placeholder="All Districts / Cities"<?= $divisionId === 0 ? ' disabled' : '' ?>>
                        <option value="">All Districts / Cities</option>
                        <?php foreach ($cities as $item): ?>
                            <option value="<?= (int) $item['id'] ?>"<?= $cityId === (int) $item['id'] ? ' selected' : '' ?>>
                                <?= e($item['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label class="label" for="area_id">Area / Upazila / Thana</label>
                    <select class="select" id="area_id" name="area_id" data-location-level="area" data-placeholder="All Areas / Upazilas"<?= $cityId === 0 ? ' disabled' : '' ?>>
                        <option value="">All Areas / Upazilas</option>
                        <?php foreach ($areas as $item): ?>
                            <option value="<?= (int) $item['id'] ?>"<?= $areaId === (int) $item['id'] ? ' selected' : '' ?>>
                                <?= e($item['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="form-group">
                <label class="label" for="category">Property Category</label>
                <select class="select" id="category" name="category">
                    <option value="">All Categories</option>
                    <?php foreach ($allowedCats as $catCode): ?>
                        <option value="<?= e($catCode) ?>"<?= $category === $catCode ? ' selected' : '' ?>>
                            <?= e(category_label($catCode)) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label class="label" for="min_rent">Min Rent</label>
                    <input class="input" type="number" min="0" id="min_rent" name="min_rent" value="<?= $minRent !== null ? e((string) $minRent) : '' ?>" placeholder="e.g. 5000">
                </div>
                <div class="form-group">
                    <label class="label" for="max_rent">Max Rent</label>
                    <input class="input" type="number" min="0" id="max_rent" name="max_rent" value="<?= $maxRent !== null ? e((string) $maxRent) : '' ?>" placeholder="e.g. 30000">
                </div>
            </div>

            <div class="form-group">
                <label class="label" for="min_beds">Min Bedrooms</label>
                <select class="select" id="min_beds" name="min_beds">
                    <option value="">Any</option>
                    <?php foreach ([1, 2, 3, 4] as $beds): ?>
                        <option value="<?= $beds ?>"<?= $minBeds === $beds ? ' selected' : '' ?>><?= $beds ?>+ Bedrooms</option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group">
                <label class="label" for="q">Keyword</label>
                <input class="input" type="text" id="q" name="q" value="<?= e($keyword) ?>" placeholder="Road, block, lift, sublet...">
            </div>

            <div class="form-group">
                <label class="checkbox-row">
                    <input type="checkbox" name="show_archived" value="1"<?= $showArchived ? ' checked' : '' ?>>
                    <span>
                        <strong>Show Grayed-Out / Past Rentals</strong>
                        <span class="form-hint" style="display:block; margin-top:2px;">Check older rented listings to call proactively</span>
                    </span>
                </label>
            </div>

            <div class="filter-actions">
                <button type="submit" class="btn btn-primary" style="flex:1;">Apply Filters</button>
                <a href="index.php" class="btn btn-ghost">Reset</a>
            </div>
        </form>
    </aside>

    <section class="listings-feed" aria-label="Rental listings">
        <?php if (empty($listings)): ?>
            <div class="card empty-state">
                <h2>No matching To-Let signboards found</h2>
                <p>Try clearing some filters, enabling grayed-out past listings, or uploading a street To-Let photo from your area.</p>
                <div style="display:flex; justify-content:center; gap:10px; flex-wrap:wrap;">
                    <a href="post_tolet.php" class="btn btn-primary">Post a To-Let Signboard</a>
                    <a href="index.php" class="btn btn-secondary">Clear Filters</a>
                </div>
            </div>
        <?php else: ?>
            <?php foreach ($listings as $item): ?>
                <?php
                $isGrayed     = ($item['status'] === 'grayed_out');
                $imageRelPath = ltrim((string) ($item['primary_image'] ?? ''), '/');
                $hasImageFile = ($imageRelPath !== '' && file_exists(__DIR__ . '/' . $imageRelPath));

                $catClass = match ($item['category']) {
                    'godown_sublet' => 'pill-godown',
                    'room_sublet'   => 'pill-sublet',
                    default         => 'pill-grayed',
                };

                $specParts = [];
                if ((int) $item['bedrooms'] > 0) {
                    $specParts[] = (int) $item['bedrooms'] . ' Bed';
                }
                if ((int) $item['bathrooms'] > 0) {
                    $specParts[] = (int) $item['bathrooms'] . ' Bath';
                }
                if (trim((string) $item['floor_info']) !== '') {
                    $specParts[] = (string) $item['floor_info'];
                }
                ?>
                <article class="listing-card<?= $isGrayed ? ' is-grayed' : '' ?>">
                    <a href="details.php?id=<?= (int) $item['id'] ?>" class="listing-thumb" aria-label="View <?= e($item['title']) ?>">
                        <?php if ($hasImageFile): ?>
                            <img src="<?= e($imageRelPath) ?>" alt="<?= e($item['title']) ?>">
                        <?php else: ?>
                            <div class="listing-thumb-placeholder">
                                <svg width="34" height="34" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true">
                                    <rect x="3" y="4" width="18" height="16" rx="2"></rect>
                                    <path d="M7 9h10M7 13h6"></path>
                                </svg>
                                <span>To-Let Signboard</span>
                            </div>
                        <?php endif; ?>
                    </a>

                    <div class="listing-body">
                        <div>
                            <div class="listing-badges">
                                <span class="pill <?= e($catClass) ?>"><?= e(category_label((string) $item['category'])) ?></span>
                                <?php if ($isGrayed): ?>
                                    <span class="pill pill-grayed" data-status-pill>Marked rented <?= e(time_ago($item['marked_rented_at'] ?: $item['last_seen_at'])) ?></span>
                                <?php else: ?>
                                    <span class="pill pill-active" data-status-pill>Active</span>
                                <?php endif; ?>
                                <?php if ((int) $item['team_up_count'] > 0): ?>
                                    <span class="pill pill-sublet">Open Team-Up (<?= (int) $item['team_up_count'] ?>)</span>
                                <?php endif; ?>
                            </div>

                            <a href="details.php?id=<?= (int) $item['id'] ?>" class="listing-title">
                                <?= e($item['title']) ?>
                            </a>

                            <div class="listing-price">
                                <?= e(format_listing_rent((int) $item['monthly_rent'])) ?>
                                <span>/ month</span>
                            </div>

                            <?php if (!empty($specParts)): ?>
                                <div class="listing-specs"><?= e(implode(' • ', $specParts)) ?></div>
                            <?php endif; ?>

                            <div class="listing-location">
                                <?= e($item['area_name'] . ', ' . $item['city_name'] . ' - ' . $item['address_line']) ?>
                            </div>
                        </div>

                        <div class="listing-actions">
                            <?php $telClean = preg_replace('/[^\d+]/', '', (string) $item['landlord_phone']) ?? (string) $item['landlord_phone']; ?>
                            <a
                                href="tel:<?= e($telClean) ?>"
                                class="btn btn-primary btn-sm"
                                data-track-phone
                                data-listing-id="<?= (int) $item['id'] ?>"
                                data-ajax-url="core/ajax.php"
                            >
                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                    <path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"></path>
                                </svg>
                                <span><?= e($item['landlord_phone']) ?></span>
                            </a>
                            <button
                                type="button"
                                class="btn btn-secondary btn-sm"
                                data-copy-phone="<?= e($item['landlord_phone']) ?>"
                                title="Copy phone number"
                            >
                                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                    <rect x="9" y="9" width="13" height="13" rx="2" ry="2"></rect>
                                    <path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"></path>
                                </svg>
                                <span data-copy-label>Copy</span>
                            </button>
                            <a href="details.php?id=<?= (int) $item['id'] ?>" class="btn btn-secondary btn-sm">Details</a>
                            <?php if (is_logged_in() && !$isGrayed): ?>
                                <button
                                    type="button"
                                    class="btn btn-danger-ghost btn-sm"
                                    data-mark-rented-card
                                    data-listing-id="<?= (int) $item['id'] ?>"
                                    data-csrf="<?= e(csrf_token()) ?>"
                                    data-ajax-url="core/ajax.php"
                                >
                                    Mark Rented
                                </button>
                            <?php endif; ?>
                        </div>
                    </div>
                </article>
            <?php endforeach; ?>
        <?php endif; ?>
    </section>
</div>

<?php render_footer(); ?>
