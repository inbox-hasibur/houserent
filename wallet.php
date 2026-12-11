<?php
/**
 * HouseRent - Contributor Points Wallet & MFS Payout Requests
 *
 * Displays the user's points balance, uploaded To-Let posts, point transaction
 * history, and MFS (bKash / Nagad) payout request form.
 */

require_once __DIR__ . '/core/db.php';
require_once __DIR__ . '/core/functions.php';

require_login();

$pdo         = get_db();
$sessionUser = current_user();
$userId      = (int) $sessionUser['id'];
$minRedeem   = 100;

// Handle MFS payout request submission (PRG pattern)
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $pointsRequested = (int) ($_POST['points_redeemed'] ?? 0);
    $mfsProvider     = (string) ($_POST['mfs_provider'] ?? '');
    $mfsNumberRaw    = trim((string) ($_POST['mfs_number'] ?? ''));
    $mfsNumber       = normalize_phone($mfsNumberRaw);

    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        flash_set('error', 'Security token expired. Please try again.');
        header('Location: wallet.php');
        exit;
    }

    if (!in_array($mfsProvider, ['bKash', 'Nagad'], true)) {
        flash_set('error', 'Please choose either bKash or Nagad.');
        header('Location: wallet.php');
        exit;
    }

    if (strlen($mfsNumber) < 11) {
        flash_set('error', 'Please enter a valid 11-digit MFS mobile number.');
        header('Location: wallet.php');
        exit;
    }

    if ($pointsRequested < $minRedeem) {
        flash_set('error', 'Minimum payout request is ' . $minRedeem . ' points.');
        header('Location: wallet.php');
        exit;
    }

    $pdo->beginTransaction();
    try {
        $balStmt = $pdo->prepare('SELECT points_balance FROM users WHERE id = ? FOR UPDATE');
        $balStmt->execute([$userId]);
        $currentBalance = (int) $balStmt->fetchColumn();

        if ($pointsRequested > $currentBalance) {
            $pdo->rollBack();
            flash_set('error', 'Insufficient points balance (' . $currentBalance . ' pts available).');
            header('Location: wallet.php');
            exit;
        }

        $amountBdt = number_format((float) $pointsRequested, 2, '.', '');

        $updUser = $pdo->prepare('UPDATE users SET mfs_number = ? WHERE id = ?');
        $updUser->execute([$mfsNumber, $userId]);

        award_points(
            $pdo,
            $userId,
            -$pointsRequested,
            'MFS payout request (' . $mfsProvider . ': ' . $mfsNumber . ')'
        );

        $payStmt = $pdo->prepare(
            "INSERT INTO payout_requests (user_id, points_redeemed, amount_bdt, mfs_provider, mfs_number, status)
             VALUES (?, ?, ?, ?, ?, 'pending')"
        );
        $payStmt->execute([$userId, $pointsRequested, $amountBdt, $mfsProvider, $mfsNumber]);

        $pdo->commit();
        flash_set('success', 'Payout request of ৳' . number_format((float) $amountBdt, 2) . ' via ' . $mfsProvider . ' submitted for admin approval.');
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        flash_set('error', 'Could not submit payout request. Please try again.');
    }

    header('Location: wallet.php');
    exit;
}

// Fetch current wallet summary
$userStmt = $pdo->prepare('SELECT id, name, email, phone, role, points_balance, mfs_number FROM users WHERE id = ? LIMIT 1');
$userStmt->execute([$userId]);
$userRow = $userStmt->fetch();

// Fetch user's uploaded listings
$listStmt = $pdo->prepare(
    "SELECT l.id, l.title, l.category, l.monthly_rent, l.status, l.created_at, la.name AS area_name, lci.name AS city_name
     FROM listings l
     INNER JOIN locations la ON la.id = l.area_id
     INNER JOIN locations lci ON lci.id = l.city_id
     WHERE l.user_id = ?
     ORDER BY l.id DESC"
);
$listStmt->execute([$userId]);
$myListings = $listStmt->fetchAll();

$approvedCount = 0;
foreach ($myListings as $row) {
    if (in_array($row['status'], ['active', 'grayed_out'], true)) {
        $approvedCount++;
    }
}

// Fetch transaction ledger
$txStmt = $pdo->prepare(
    'SELECT pt.*, l.title AS listing_title
     FROM point_transactions pt
     LEFT JOIN listings l ON l.id = pt.listing_id
     WHERE pt.user_id = ?
     ORDER BY pt.id DESC
     LIMIT 50'
);
$txStmt->execute([$userId]);
$transactions = $txStmt->fetchAll();

// Fetch payout history
$payStmt = $pdo->prepare(
    'SELECT * FROM payout_requests WHERE user_id = ? ORDER BY id DESC LIMIT 25'
);
$payStmt->execute([$userId]);
$payouts = $payStmt->fetchAll();

$totalPaidBdt = 0.0;
foreach ($payouts as $pay) {
    if ($pay['status'] === 'paid') {
        $totalPaidBdt += (float) $pay['amount_bdt'];
    }
}

$pointsBalance = (int) ($userRow['points_balance'] ?? 0);
$defaultMfs    = (string) ($userRow['mfs_number'] ?? $userRow['phone'] ?? '');
$csrfToken     = csrf_token();

render_header('Contributor Wallet');
?>

<div style="display:flex; justify-content:space-between; align-items:center; gap:12px; flex-wrap:wrap; margin-bottom:18px;">
    <div>
        <h1 style="font-size:24px; margin-bottom:4px;">Contributor Points Wallet</h1>
        <p style="font-size:14px; color:var(--text-muted);">
            Earn points for verified To-Let signboard photos and status reports (1 Point = ৳1.00).
        </p>
    </div>
    <a href="post_tolet.php" class="btn btn-primary">Post New To-Let</a>
</div>

<section class="kpi-grid">
    <div class="card kpi-card">
        <div class="kpi-label">Available Points</div>
        <div class="kpi-value" style="color:var(--fluent-blue);"><?= number_format($pointsBalance) ?> pts</div>
        <div class="kpi-sub">Cash value: ৳<?= number_format((float) $pointsBalance, 2) ?></div>
    </div>

    <div class="card kpi-card">
        <div class="kpi-label">Your Signboard Posts</div>
        <div class="kpi-value"><?= count($myListings) ?></div>
        <div class="kpi-sub"><?= $approvedCount ?> approved live</div>
    </div>

    <div class="card kpi-card">
        <div class="kpi-label">Total Paid Out</div>
        <div class="kpi-value">৳<?= number_format($totalPaidBdt, 2) ?></div>
        <div class="kpi-sub">Via bKash / Nagad MFS</div>
    </div>

    <div class="card kpi-card">
        <div class="kpi-label">Reward Rates</div>
        <div class="kpi-sub" style="margin-top:4px; color:var(--text-primary);">
            +50 signboard &bull; +20 extra photos<br>
            +15 details / merge &bull; +10 report
        </div>
    </div>
</section>

<div class="details-layout" style="margin-bottom:20px;">
    <div class="details-main">
        <div class="card">
            <h2 class="section-heading">Your Uploaded To-Let Signboards</h2>
            <?php if (empty($myListings)): ?>
                <p style="font-size:14px; color:var(--text-muted);">
                    You have not uploaded any To-Let signboards yet. Snap one near your lane to start earning!
                </p>
            <?php else: ?>
                <div class="table-wrap">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Listing</th>
                                <th>Location</th>
                                <th>Rent</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($myListings as $item): ?>
                                <?php
                                $pillClass = match ($item['status']) {
                                    'active'     => 'pill-active',
                                    'pending'    => 'pill-sublet',
                                    'rejected'   => 'pill-godown',
                                    default      => 'pill-grayed',
                                };
                                ?>
                                <tr>
                                    <td>
                                        <a href="details.php?id=<?= (int) $item['id'] ?>" style="font-weight:600;">
                                            <?= e($item['title']) ?>
                                        </a>
                                        <div style="font-size:12px; color:var(--text-muted);">
                                            <?= e(category_label((string) $item['category'])) ?> &bull; <?= e(time_ago((string) $item['created_at'])) ?>
                                        </div>
                                    </td>
                                    <td><?= e($item['area_name'] . ', ' . $item['city_name']) ?></td>
                                    <td>৳<?= number_format((int) $item['monthly_rent']) ?></td>
                                    <td><span class="pill <?= e($pillClass) ?>"><?= e(ucfirst(str_replace('_', ' ', (string) $item['status']))) ?></span></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>

        <div class="card">
            <h2 class="section-heading">Points Transaction History</h2>
            <?php if (empty($transactions)): ?>
                <p style="font-size:14px; color:var(--text-muted);">No point transactions recorded yet.</p>
            <?php else: ?>
                <div class="table-wrap">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Reason</th>
                                <th>Points</th>
                                <th>Date</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($transactions as $tx): ?>
                                <?php $pts = (int) $tx['points']; ?>
                                <tr>
                                    <td>
                                        <?= e($tx['reason']) ?>
                                        <?php if (!empty($tx['listing_title'])): ?>
                                            <div style="font-size:12px; color:var(--text-muted);">
                                                <a href="details.php?id=<?= (int) $tx['listing_id'] ?>"><?= e($tx['listing_title']) ?></a>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <span class="pill <?= $pts >= 0 ? 'pill-active' : 'pill-grayed' ?>">
                                            <?= $pts >= 0 ? '+' . $pts : $pts ?> pts
                                        </span>
                                    </td>
                                    <td style="color:var(--text-muted);"><?= e(time_ago((string) $tx['created_at'])) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <aside class="details-aside">
        <div class="card">
            <h2 class="section-heading">Request MFS Payout</h2>
            <p class="form-hint" style="margin-bottom:14px;">
                Minimum withdrawal: <?= $minRedeem ?> pts (৳<?= $minRedeem ?>). Requests are verified by an admin.
            </p>

            <form method="post" action="wallet.php">
                <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">

                <div class="form-group">
                    <label class="label" for="mfs_provider">MFS Provider</label>
                    <select class="select" id="mfs_provider" name="mfs_provider" required>
                        <option value="bKash">bKash</option>
                        <option value="Nagad">Nagad</option>
                    </select>
                </div>

                <div class="form-group">
                    <label class="label" for="mfs_number">Mobile Account Number</label>
                    <input class="input" type="text" id="mfs_number" name="mfs_number" value="<?= e($defaultMfs) ?>" required placeholder="017XXXXXXXX">
                </div>

                <div class="form-group">
                    <label class="label" for="points_redeemed">Points to Redeem</label>
                    <input
                        class="input"
                        type="number"
                        id="points_redeemed"
                        name="points_redeemed"
                        min="<?= $minRedeem ?>"
                        max="<?= max($minRedeem, $pointsBalance) ?>"
                        value="<?= $pointsBalance >= $minRedeem ? $pointsBalance : $minRedeem ?>"
                        <?= $pointsBalance < $minRedeem ? ' disabled' : '' ?>
                        required
                    >
                </div>

                <button type="submit" class="btn btn-primary btn-block"<?= $pointsBalance < $minRedeem ? ' disabled' : '' ?>>
                    <?= $pointsBalance >= $minRedeem ? 'Submit Payout Request' : 'Need at least ' . $minRedeem . ' pts' ?>
                </button>
            </form>
        </div>

        <div class="card">
            <h2 class="section-heading">Recent Payout Requests</h2>
            <?php if (empty($payouts)): ?>
                <p style="font-size:13.5px; color:var(--text-muted);">No payout requests yet.</p>
            <?php else: ?>
                <div style="display:flex; flex-direction:column; gap:10px;">
                    <?php foreach ($payouts as $pay): ?>
                        <?php
                        $pClass = match ($pay['status']) {
                            'paid'     => 'pill-active',
                            'rejected' => 'pill-godown',
                            default    => 'pill-sublet',
                        };
                        ?>
                        <div class="teamup-request-row">
                            <div>
                                <strong><?= e($pay['mfs_provider']) ?>: ৳<?= number_format((float) $pay['amount_bdt'], 2) ?></strong>
                                <div style="font-size:12px; color:var(--text-muted);">
                                    <?= e($pay['mfs_number']) ?> &bull; <?= e(time_ago((string) $pay['created_at'])) ?>
                                </div>
                                <?php if (!empty($pay['admin_note'])): ?>
                                    <div style="font-size:12px; color:var(--text-primary); margin-top:2px;">Note: <?= e($pay['admin_note']) ?></div>
                                <?php endif; ?>
                            </div>
                            <span class="pill <?= e($pClass) ?>"><?= e(ucfirst((string) $pay['status'])) ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </aside>
</div>

<?php render_footer(); ?>
