<?php
/**
 * HouseRent Admin - Cascading Locations CRUD Manager
 *
 * Allows System Administrators to view, add, rename, and safely delete
 * Country, Division, District/City, and Area/Upazila records dynamically.
 */

require_once __DIR__ . '/../core/db.php';
require_once __DIR__ . '/../core/functions.php';

require_admin();

$pdo           = get_db();
$allowedLevels = ['country', 'division', 'city', 'area'];
$filterLevel   = in_array((string) ($_GET['level'] ?? ''), $allowedLevels, true) ? (string) $_GET['level'] : '';
$searchQ       = trim((string) ($_GET['q'] ?? ''));

// Handle Add / Rename / Delete POST actions (PRG pattern)
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $locAction = trim((string) ($_POST['loc_action'] ?? ''));

    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        flash_set('error', 'Security token expired. Please try again.');
        header('Location: locations.php');
        exit;
    }

    if ($locAction === 'add') {
        $level    = (string) ($_POST['level'] ?? '');
        $parentId = (int) ($_POST['parent_id'] ?? 0);
        $name     = trim((string) ($_POST['name'] ?? ''));

        if (!in_array($level, $allowedLevels, true) || mb_strlen($name) < 2) {
            flash_set('error', 'Please choose a valid level and enter a name (at least 2 characters).');
            header('Location: locations.php');
            exit;
        }

        $expectedParentLevel = match ($level) {
            'division' => 'country',
            'city'     => 'division',
            'area'     => 'city',
            default    => null,
        };

        if ($expectedParentLevel === null) {
            $parentId = null;
        } else {
            if ($parentId <= 0) {
                flash_set('error', 'Please select a parent ' . $expectedParentLevel . '.');
                header('Location: locations.php');
                exit;
            }
            $pStmt = $pdo->prepare('SELECT level FROM locations WHERE id = ? LIMIT 1');
            $pStmt->execute([$parentId]);
            $actualParentLevel = (string) ($pStmt->fetchColumn() ?: '');
            if ($actualParentLevel !== $expectedParentLevel) {
                flash_set('error', 'Selected parent must be a ' . $expectedParentLevel . '.');
                header('Location: locations.php');
                exit;
            }
        }

        if ($parentId === null) {
            $dupStmt = $pdo->prepare('SELECT id FROM locations WHERE parent_id IS NULL AND level = ? AND name = ? LIMIT 1');
            $dupStmt->execute([$level, $name]);
        } else {
            $dupStmt = $pdo->prepare('SELECT id FROM locations WHERE parent_id = ? AND level = ? AND name = ? LIMIT 1');
            $dupStmt->execute([$parentId, $level, $name]);
        }

        if ($dupStmt->fetch()) {
            flash_set('warning', 'A location named "' . $name . '" already exists under that parent.');
        } else {
            $insStmt = $pdo->prepare('INSERT INTO locations (parent_id, level, name) VALUES (?, ?, ?)');
            $insStmt->execute([$parentId, $level, $name]);
            flash_set('success', 'Added ' . ucfirst($level) . ': ' . $name);
        }
    } elseif ($locAction === 'rename') {
        $locId   = (int) ($_POST['location_id'] ?? 0);
        $newName = trim((string) ($_POST['name'] ?? ''));

        if ($locId > 0 && mb_strlen($newName) >= 2) {
            $upd = $pdo->prepare('UPDATE locations SET name = ? WHERE id = ?');
            $upd->execute([$newName, $locId]);
            flash_set('success', 'Location renamed to "' . $newName . '".');
        } else {
            flash_set('error', 'Location name must be at least 2 characters.');
        }
    } elseif ($locAction === 'delete') {
        $locId = (int) ($_POST['location_id'] ?? 0);
        if ($locId > 0) {
            $childStmt = $pdo->prepare('SELECT COUNT(*) FROM locations WHERE parent_id = ?');
            $childStmt->execute([$locId]);
            $childCount = (int) $childStmt->fetchColumn();

            $useStmt = $pdo->prepare(
                'SELECT COUNT(*) FROM listings WHERE country_id = ? OR division_id = ? OR city_id = ? OR area_id = ?'
            );
            $useStmt->execute([$locId, $locId, $locId, $locId]);
            $listingCount = (int) $useStmt->fetchColumn();

            if ($childCount > 0 || $listingCount > 0) {
                flash_set('warning', 'Cannot delete location: ' . $childCount . ' child location(s) and ' . $listingCount . ' listing(s) depend on it.');
            } else {
                $pdo->prepare('DELETE FROM locations WHERE id = ?')->execute([$locId]);
                flash_set('info', 'Location deleted.');
            }
        }
    }

    $qs = http_build_query(array_filter(['level' => $filterLevel, 'q' => $searchQ]));
    header('Location: locations.php' . ($qs !== '' ? '?' . $qs : ''));
    exit;
}

// Fetch parent options for Add Location form (Countries, Divisions, Cities)
$parentCandidates = $pdo->query(
    "SELECT c.id, c.level, c.name, p.name AS parent_name
     FROM locations c
     LEFT JOIN locations p ON p.id = c.parent_id
     WHERE c.level IN ('country', 'division', 'city')
     ORDER BY FIELD(c.level, 'country', 'division', 'city'), p.name ASC, c.name ASC"
)->fetchAll();

// Fetch filtered locations list
$where  = [];
$params = [];

if ($filterLevel !== '') {
    $where[]  = 'l.level = ?';
    $params[] = $filterLevel;
}
if ($searchQ !== '') {
    $where[]  = '(l.name LIKE ? OR p.name LIKE ?)';
    $params[] = '%' . $searchQ . '%';
    $params[] = '%' . $searchQ . '%';
}

$whereSql = !empty($where) ? ('WHERE ' . implode(' AND ', $where)) : '';

$countStmt = $pdo->prepare("SELECT COUNT(*) FROM locations l LEFT JOIN locations p ON p.id = l.parent_id {$whereSql}");
$countStmt->execute($params);
$totalMatches = (int) $countStmt->fetchColumn();

$listStmt = $pdo->prepare(
    "SELECT l.id, l.level, l.name, l.parent_id, p.name AS parent_name,
            (SELECT COUNT(*) FROM locations c WHERE c.parent_id = l.id) AS child_count
     FROM locations l
     LEFT JOIN locations p ON p.id = l.parent_id
     {$whereSql}
     ORDER BY FIELD(l.level, 'country', 'division', 'city', 'area'), p.name ASC, l.name ASC
     LIMIT 120"
);
$listStmt->execute($params);
$locations = $listStmt->fetchAll();

$csrfToken = csrf_token();
render_header('Manage Locations', true);
?>

<div style="display:flex; justify-content:space-between; align-items:center; gap:12px; flex-wrap:wrap; margin-bottom:18px;">
    <div>
        <h1 style="font-size:24px; margin-bottom:4px;">Manage Cascading Locations</h1>
        <p style="font-size:14px; color:var(--text-muted);">
            Add, rename, or clean up Countries, Divisions, Districts/Cities, and Areas/Upazilas.
        </p>
    </div>
    <a href="index.php" class="btn btn-secondary">Back to Admin Dashboard</a>
</div>

<div class="browse-layout">
    <aside class="card filter-panel">
        <h2 class="section-heading">Add New Location</h2>
        <form method="post" action="locations.php">
            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
            <input type="hidden" name="loc_action" value="add">

            <div class="form-group">
                <label class="label" for="add_level">Level</label>
                <select class="select" id="add_level" name="level" required>
                    <option value="area">Area / Upazila / Thana</option>
                    <option value="city">District / City</option>
                    <option value="division">Division</option>
                    <option value="country">Country</option>
                </select>
            </div>

            <div class="form-group">
                <label class="label" for="add_parent">Parent Location</label>
                <select class="select" id="add_parent" name="parent_id">
                    <option value="">None (only for Country)</option>
                    <?php foreach ($parentCandidates as $cand): ?>
                        <?php
                        $display = ucfirst((string) $cand['level']) . ': ' . $cand['name'];
                        if (!empty($cand['parent_name'])) {
                            $display .= ' (' . $cand['parent_name'] . ')';
                        }
                        ?>
                        <option value="<?= (int) $cand['id'] ?>">
                            <?= e($display) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <p class="form-hint">Choose City for Area, Division for City, Country for Division.</p>
            </div>

            <div class="form-group">
                <label class="label" for="add_name">Location Name</label>
                <input class="input" type="text" id="add_name" name="name" required placeholder="e.g. Bashundhara R/A">
            </div>

            <button type="submit" class="btn btn-primary btn-block">Add Location</button>
        </form>
    </aside>

    <section class="card">
        <div style="display:flex; justify-content:space-between; align-items:center; gap:10px; flex-wrap:wrap; margin-bottom:14px;">
            <h2 style="font-size:17px;">Locations Directory (<?= $totalMatches ?> matching)</h2>

            <form method="get" action="locations.php" class="inline-actions">
                <select class="select" name="level" style="width:auto; padding:6px 10px; font-size:13px;">
                    <option value="">All Levels</option>
                    <?php foreach ($allowedLevels as $lvl): ?>
                        <option value="<?= e($lvl) ?>"<?= $filterLevel === $lvl ? ' selected' : '' ?>>
                            <?= e(ucfirst($lvl)) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <input class="input" type="text" name="q" value="<?= e($searchQ) ?>" placeholder="Search name or parent..." style="width:190px; padding:6px 10px; font-size:13px;">
                <button type="submit" class="btn btn-secondary btn-sm">Filter</button>
                <a href="locations.php" class="btn btn-ghost btn-sm">Reset</a>
            </form>
        </div>

        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Level</th>
                        <th>Name</th>
                        <th>Parent</th>
                        <th>Children</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($locations)): ?>
                        <tr>
                            <td colspan="5" style="color:var(--text-muted);">No matching locations found.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($locations as $loc): ?>
                            <tr>
                                <td><span class="pill pill-sublet"><?= e(ucfirst((string) $loc['level'])) ?></span></td>
                                <td>
                                    <form method="post" action="locations.php?<?= e(http_build_query(array_filter(['level' => $filterLevel, 'q' => $searchQ]))) ?>" class="inline-actions">
                                        <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                                        <input type="hidden" name="loc_action" value="rename">
                                        <input type="hidden" name="location_id" value="<?= (int) $loc['id'] ?>">
                                        <input class="input" type="text" name="name" value="<?= e($loc['name']) ?>" style="width:180px; padding:5px 8px; font-size:13px;" required>
                                        <button type="submit" class="btn btn-secondary btn-sm">Save</button>
                                    </form>
                                </td>
                                <td style="color:var(--text-muted);"><?= !empty($loc['parent_name']) ? e($loc['parent_name']) : 'Root' ?></td>
                                <td><?= (int) $loc['child_count'] ?></td>
                                <td>
                                    <form method="post" action="locations.php?<?= e(http_build_query(array_filter(['level' => $filterLevel, 'q' => $searchQ]))) ?>">
                                        <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                                        <input type="hidden" name="loc_action" value="delete">
                                        <input type="hidden" name="location_id" value="<?= (int) $loc['id'] ?>">
                                        <button type="submit" class="btn btn-danger-ghost btn-sm">Delete</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <?php if ($totalMatches > 120): ?>
            <p class="form-hint" style="margin-top:10px;">Showing first 120 matching locations. Use the Level or Search filter above to narrow down.</p>
        <?php endif; ?>
    </section>
</div>

<?php render_footer(true); ?>
