<?php
/**
 * HouseRent Admin - Moderation Queue, Status Reports, OCR Merges & Payouts
 *
 * RBAC-protected dashboard for System Administrators to approve/reject pending
 * signboards (auto-crediting contributor points), verify rented/restore reports,
 * inspect multi-photo OCR merges, and approve/mark paid on MFS payout requests.
 */

require_once __DIR__ . '/../core/db.php';
require_once __DIR__ . '/../core/functions.php';

require_admin();

$pdo = get_db();

// Handle POST moderation actions (PRG pattern)
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $adminAction = trim((string) ($_POST['admin_action'] ?? ''));

    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        flash_set('error', 'Security token expired. Please reload and try again.');
        header('Location: index.php');
        exit;
    }

    if ($adminAction === 'approve_listing') {
        $listingId = (int) ($_POST['listing_id'] ?? 0);
        if ($listingId > 0) {
            $pdo->beginTransaction();
            try {
                $stmt = $pdo->prepare("UPDATE listings SET status = 'active', last_seen_at = NOW() WHERE id = ? AND status = 'pending'");
                $stmt->execute([$listingId]);
                if ($stmt->rowCount() > 0) {
                    $pts = award_listing_approval_points($pdo, $listingId);
                    $pdo->commit();
                    flash_set('success', 'Listing #' . $listingId . ' approved and published (+' . $pts . ' contributor points awarded).');
                } else {
                    $pdo->rollBack();
                    flash_set('warning', 'Listing #' . $listingId . ' is no longer pending.');
                }
            } catch (Throwable $ex) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                flash_set('error', 'Failed to approve listing #' . $listingId . '.');
            }
        }
    } elseif ($adminAction === 'reject_listing') {
        $listingId = (int) ($_POST['listing_id'] ?? 0);
        if ($listingId > 0) {
            $stmt = $pdo->prepare("UPDATE listings SET status = 'rejected' WHERE id = ? AND status = 'pending'");
            $stmt->execute([$listingId]);
            flash_set('info', 'Listing #' . $listingId . ' rejected.');
        }
    } elseif ($adminAction === 'verify_report') {
        $reportId = (int) ($_POST['report_id'] ?? 0);
        if ($reportId > 0) {
            $pdo->beginTransaction();
            try {
                $rStmt = $pdo->prepare("SELECT * FROM status_reports WHERE id = ? AND status = 'pending' FOR UPDATE");
                $rStmt->execute([$reportId]);
                $report = $rStmt->fetch();

                if ($report) {
                    $pdo->prepare("UPDATE status_reports SET status = 'verified' WHERE id = ?")->execute([$reportId]);

                    if ($report['report_type'] === 'vacant_again') {
                        $pdo->prepare(
                            "UPDATE listings SET status = 'active', marked_rented_at = NULL, last_seen_at = NOW() WHERE id = ?"
                        )->execute([(int) $report['listing_id']]);
                    } elseif ($report['report_type'] === 'rented') {
                        $pdo->prepare(
                            "UPDATE listings SET status = 'grayed_out', marked_rented_at = COALESCE(marked_rented_at, NOW()) WHERE id = ?"
                        )->execute([(int) $report['listing_id']]);
                    }

                    award_points(
                        $pdo,
                        (int) $report['user_id'],
                        10,
                        'Verified ' . str_replace('_', ' ', (string) $report['report_type']) . ' status report',
                        (int) $report['listing_id']
                    );

                    $pdo->commit();
                    flash_set('success', 'Status report verified (+10 pts awarded to reporter).');
                } else {
                    $pdo->rollBack();
                    flash_set('warning', 'Report is no longer pending.');
                }
            } catch (Throwable $ex) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                flash_set('error', 'Failed to verify status report.');
            }
        }
    } elseif ($adminAction === 'dismiss_report') {
        $reportId = (int) ($_POST['report_id'] ?? 0);
        if ($reportId > 0) {
            $pdo->prepare("UPDATE status_reports SET status = 'dismissed' WHERE id = ? AND status = 'pending'")->execute([$reportId]);
            flash_set('info', 'Status report dismissed.');
        }
    } elseif ($adminAction === 'mark_payout_paid') {
        $payoutId  = (int) ($_POST['payout_id'] ?? 0);
        $adminNote = mb_substr(trim((string) ($_POST['admin_note'] ?? 'Sent via MFS')), 0, 255);
        if ($payoutId > 0) {
            $stmt = $pdo->prepare("UPDATE payout_requests SET status = 'paid', admin_note = ?, processed_at = NOW() WHERE id = ? AND status = 'pending'");
            $stmt->execute([$adminNote, $payoutId]);
            flash_set('success', 'Payout request #' . $payoutId . ' marked as Paid.');
        }
    } elseif ($adminAction === 'reject_payout') {
        $payoutId  = (int) ($_POST['payout_id'] ?? 0);
        $adminNote = mb_substr(trim((string) ($_POST['admin_note'] ?? 'Invalid MFS details')), 0, 255);
        if ($payoutId > 0) {
            $pdo->beginTransaction();
            try {
                $pStmt = $pdo->prepare("SELECT * FROM payout_requests WHERE id = ? AND status = 'pending' FOR UPDATE");
                $pStmt->execute([$payoutId]);
                $payout = $pStmt->fetch();

                if ($payout) {
                    $pdo->prepare("UPDATE payout_requests SET status = 'rejected', admin_note = ?, processed_at = NOW() WHERE id = ?")
                        ->execute([$adminNote, $payoutId]);

                    award_points(
                        $pdo,
                        (int) $payout['user_id'],
                        (int) $payout['points_redeemed'],
                        'Payout #' . $payoutId . ' rejected - points refunded'
                    );
                    $pdo->commit();
                    flash_set('info', 'Payout request #' . $payoutId . ' rejected and points refunded.');
                } else {
                    $pdo->rollBack();
                    flash_set('warning', 'Payout request is no longer pending.');
                }
            } catch (Throwable $ex) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                flash_set('error', 'Failed to reject payout request.');
            }
        }
    }

    header('Location: index.php');
    exit;
}

// Fetch summary counts
$activeCount = (int) $pdo->query("SELECT COUNT(*) FROM listings WHERE status = 'active'")->fetchColumn();

// 1. Pending Listings Queue
$pendingListings = $pdo->query(
    "SELECT l.*, u.name AS uploader_name, la.name AS area_name, lci.name AS city_name,
            (SELECT li.image_path FROM listing_images li WHERE li.listing_id = l.id ORDER BY li.id ASC LIMIT 1) AS thumb_path
     FROM listings l
     INNER JOIN users u ON u.id = l.user_id
     INNER JOIN locations la ON la.id = l.area_id
     INNER JOIN locations lci ON lci.id = l.city_id
     WHERE l.status = 'pending'
     ORDER BY l.id ASC"
)->fetchAll();

// 2. Pending Status Reports Queue
$pendingReports = $pdo->query(
    "SELECT sr.*, l.title AS listing_title, l.status AS listing_status, u.name AS reporter_name
     FROM status_reports sr
     INNER JOIN listings l ON l.id = sr.listing_id
     INNER JOIN users u ON u.id = sr.user_id
     WHERE sr.status = 'pending'
     ORDER BY sr.id ASC"
)->fetchAll();

// 3. Multi-Photo OCR Merges / Sightings
$mergedListings = $pdo->query(
    "SELECT l.id, l.title, l.landlord_phone, l.normalized_phone, l.status, l.last_seen_at,
            la.name AS area_name, COUNT(li.id) AS photo_count
     FROM listings l
     INNER JOIN locations la ON la.id = l.area_id
     INNER JOIN listing_images li ON li.listing_id = l.id
     GROUP BY l.id, l.title, l.landlord_phone, l.normalized_phone, l.status, l.last_seen_at, la.name
     HAVING COUNT(li.id) > 1
     ORDER BY l.last_seen_at DESC
     LIMIT 12"
)->fetchAll();

// 4. Payout Requests Queue
$payoutRequests = $pdo->query(
    "SELECT pr.*, u.name AS user_name, u.points_balance
     FROM payout_requests pr
     INNER JOIN users u ON u.id = pr.user_id
     ORDER BY CASE pr.status WHEN 'pending' THEN 0 ELSE 1 END, pr.id DESC
     LIMIT 30"
)->fetchAll();

$pendingPayoutCount = 0;
foreach ($payoutRequests as $pr) {
    if ($pr['status'] === 'pending') {
        $pendingPayoutCount++;
    }
}

$csrfToken = csrf_token();
render_header('Admin Dashboard', true);
?>

<div style="display:flex; justify-content:space-between; align-items:center; gap:12px; flex-wrap:wrap; margin-bottom:18px;">
    <div>
        <h1 style="font-size:24px; margin-bottom:4px;">Admin Moderation &amp; Payouts</h1>
        <p style="font-size:14px; color:var(--text-muted);">
            Verify signboard uploads, review archive status reports, inspect merged sightings, and process contributor payouts.
        </p>
    </div>
    <div class="inline-actions">
        <a href="locations.php" class="btn btn-primary">Manage Locations</a>
        <a href="../index.php" class="btn btn-secondary">Public Browse</a>
    </div>
</div>

<section class="kpi-grid">
    <div class="card kpi-card">
        <div class="kpi-label">Pending Uploads</div>
        <div class="kpi-value" style="color:var(--fluent-blue);"><?= count($pendingListings) ?></div>
        <div class="kpi-sub">Awaiting signboard verification</div>
    </div>

    <div class="card kpi-card">
        <div class="kpi-label">Pending Reports</div>
        <div class="kpi-value"><?= count($pendingReports) ?></div>
        <div class="kpi-sub">Vacant-again &amp; status checks</div>
    </div>

    <div class="card kpi-card">
        <div class="kpi-label">Pending Payouts</div>
        <div class="kpi-value"><?= $pendingPayoutCount ?></div>
        <div class="kpi-sub">bKash / Nagad requests</div>
    </div>

    <div class="card kpi-card">
        <div class="kpi-label">Active Public Listings</div>
        <div class="kpi-value"><?= $activeCount ?></div>
        <div class="kpi-sub">Live in search results</div>
    </div>
</section>

<div class="admin-queue-grid">
    <section class="card">
        <h2 class="section-heading">1. Pending Signboard Uploads (<?= count($pendingListings) ?>)</h2>
        <?php if (empty($pendingListings)): ?>
            <p style="font-size:14px; color:var(--text-muted);">No pending To-Let uploads in queue.</p>
        <?php else: ?>
            <div class="table-wrap">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Photo</th>
                            <th>Listing &amp; Area</th>
                            <th>Phone &amp; Rent</th>
                            <th>Uploader</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($pendingListings as $item): ?>
                            <?php
                            $relPath = ltrim((string) ($item['thumb_path'] ?? ''), '/');
                            $hasImg  = ($relPath !== '' && file_exists(dirname(__DIR__) . '/' . $relPath));
                            ?>
                            <tr>
                                <td style="width:92px;">
                                    <?php if ($hasImg): ?>
                                        <img src="../<?= e($relPath) ?>" alt="<?= e($item['title']) ?>" style="width:84px; height:58px; object-fit:cover; border-radius:6px; border:1px solid var(--border-hairline);">
                                    <?php else: ?>
                                        <span class="pill pill-grayed">No photo</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <a href="../details.php?id=<?= (int) $item['id'] ?>" style="font-weight:600;">
                                        <?= e($item['title']) ?>
                                    </a>
                                    <div style="font-size:12px; color:var(--text-muted);">
                                        <?= e(category_label((string) $item['category'])) ?> &bull; <?= e($item['area_name'] . ', ' . $item['city_name']) ?>
                                    </div>
                                </td>
                                <td>
                                    <strong><?= e($item['landlord_phone']) ?></strong>
                                    <div style="font-size:12px; color:var(--text-muted);">৳<?= number_format((int) $item['monthly_rent']) ?>/mo</div>
                                </td>
                                <td>
                                    <?= e($item['uploader_name']) ?>
                                    <div style="font-size:12px; color:var(--text-muted);"><?= e(time_ago((string) $item['created_at'])) ?></div>
                                </td>
                                <td>
                                    <div class="inline-actions">
                                        <form method="post" action="index.php">
                                            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                                            <input type="hidden" name="admin_action" value="approve_listing">
                                            <input type="hidden" name="listing_id" value="<?= (int) $item['id'] ?>">
                                            <button type="submit" class="btn btn-primary btn-sm">Approve (+Points)</button>
                                        </form>
                                        <form method="post" action="index.php">
                                            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                                            <input type="hidden" name="admin_action" value="reject_listing">
                                            <input type="hidden" name="listing_id" value="<?= (int) $item['id'] ?>">
                                            <button type="submit" class="btn btn-danger-ghost btn-sm">Reject</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

    <section class="card">
        <h2 class="section-heading">2. Pending Vacancy &amp; Archive Reports (<?= count($pendingReports) ?>)</h2>
        <?php if (empty($pendingReports)): ?>
            <p style="font-size:14px; color:var(--text-muted);">No pending status reports to review.</p>
        <?php else: ?>
            <div class="table-wrap">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Listing</th>
                            <th>Report Type</th>
                            <th>Reporter Note</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($pendingReports as $rep): ?>
                            <tr>
                                <td>
                                    <a href="../details.php?id=<?= (int) $rep['listing_id'] ?>" style="font-weight:600;">
                                        <?= e($rep['listing_title']) ?>
                                    </a>
                                    <div style="font-size:12px; color:var(--text-muted);">Current status: <?= e($rep['listing_status']) ?></div>
                                </td>
                                <td><span class="pill pill-sublet"><?= e(ucfirst(str_replace('_', ' ', (string) $rep['report_type']))) ?></span></td>
                                <td>
                                    <div><?= e($rep['note'] ?: 'No note provided') ?></div>
                                    <div style="font-size:12px; color:var(--text-muted);">By <?= e($rep['reporter_name']) ?> &bull; <?= e(time_ago((string) $rep['created_at'])) ?></div>
                                </td>
                                <td>
                                    <div class="inline-actions">
                                        <form method="post" action="index.php">
                                            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                                            <input type="hidden" name="admin_action" value="verify_report">
                                            <input type="hidden" name="report_id" value="<?= (int) $rep['id'] ?>">
                                            <button type="submit" class="btn btn-primary btn-sm">Verify &amp; Apply</button>
                                        </form>
                                        <form method="post" action="index.php">
                                            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                                            <input type="hidden" name="admin_action" value="dismiss_report">
                                            <input type="hidden" name="report_id" value="<?= (int) $rep['id'] ?>">
                                            <button type="submit" class="btn btn-secondary btn-sm">Dismiss</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

    <section class="card">
        <h2 class="section-heading">3. Multi-Photo Sightings &amp; OCR Merges</h2>
        <?php if (empty($mergedListings)): ?>
            <p style="font-size:14px; color:var(--text-muted);">No multi-photo or merged listings yet.</p>
        <?php else: ?>
            <div class="table-wrap">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Listing</th>
                            <th>Normalized Phone</th>
                            <th>Photos Merged</th>
                            <th>Last Seen</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($mergedListings as $m): ?>
                            <tr>
                                <td>
                                    <a href="../details.php?id=<?= (int) $m['id'] ?>" style="font-weight:600;"><?= e($m['title']) ?></a>
                                    <div style="font-size:12px; color:var(--text-muted);"><?= e($m['area_name']) ?></div>
                                </td>
                                <td><code><?= e($m['normalized_phone']) ?></code></td>
                                <td><span class="pill pill-sublet"><?= (int) $m['photo_count'] ?> photos</span></td>
                                <td><?= e(time_ago((string) $m['last_seen_at'])) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

    <section class="card">
        <h2 class="section-heading">4. Contributor MFS Payout Requests</h2>
        <?php if (empty($payoutRequests)): ?>
            <p style="font-size:14px; color:var(--text-muted);">No payout requests submitted yet.</p>
        <?php else: ?>
            <div class="table-wrap">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Contributor</th>
                            <th>MFS Account</th>
                            <th>Amount</th>
                            <th>Status</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($payoutRequests as $pr): ?>
                            <?php
                            $pClass = match ($pr['status']) {
                                'paid'     => 'pill-active',
                                'rejected' => 'pill-godown',
                                default    => 'pill-sublet',
                            };
                            ?>
                            <tr>
                                <td>
                                    <strong><?= e($pr['user_name']) ?></strong>
                                    <div style="font-size:12px; color:var(--text-muted);"><?= e(time_ago((string) $pr['created_at'])) ?></div>
                                </td>
                                <td><?= e($pr['mfs_provider']) ?>: <code><?= e($pr['mfs_number']) ?></code></td>
                                <td>
                                    <strong>৳<?= number_format((float) $pr['amount_bdt'], 2) ?></strong>
                                    <div style="font-size:12px; color:var(--text-muted);"><?= (int) $pr['points_redeemed'] ?> pts</div>
                                </td>
                                <td>
                                    <span class="pill <?= e($pClass) ?>"><?= e(ucfirst((string) $pr['status'])) ?></span>
                                    <?php if (!empty($pr['admin_note'])): ?>
                                        <div style="font-size:12px; color:var(--text-muted); margin-top:3px;"><?= e($pr['admin_note']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($pr['status'] === 'pending'): ?>
                                        <form method="post" action="index.php" class="inline-actions">
                                            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                                            <input type="hidden" name="payout_id" value="<?= (int) $pr['id'] ?>">
                                            <input class="input" type="text" name="admin_note" placeholder="TrxID / Note" style="width:140px; padding:6px 8px; font-size:12.5px;">
                                            <button type="submit" name="admin_action" value="mark_payout_paid" class="btn btn-primary btn-sm">Mark Paid</button>
                                            <button type="submit" name="admin_action" value="reject_payout" class="btn btn-danger-ghost btn-sm">Reject</button>
                                        </form>
                                    <?php else: ?>
                                        <span style="font-size:12px; color:var(--text-muted);">Processed</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
</div>

<?php render_footer(true); ?>
