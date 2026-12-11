<?php
/**
 * HouseRent — Shared Helpers, Security Guards & Light Fluent Layout
 *
 * Centralizes HTML escaping, CSRF tokens, flash messages, session/RBAC auth,
 * phone normalization, category labels, relative timestamps, and page chrome.
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

date_default_timezone_set('Asia/Dhaka');

/**
 * Escapes output safely for HTML rendering to prevent XSS.
 */
function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

/**
 * Checks whether a user is currently logged in.
 */
function is_logged_in(): bool
{
    return isset($_SESSION['user_id']) && (int) $_SESSION['user_id'] > 0;
}

/**
 * Returns the logged-in user summary from the PHP session, or null if guest.
 */
function current_user(): ?array
{
    if (!is_logged_in()) {
        return null;
    }

    return [
        'id'    => (int) $_SESSION['user_id'],
        'name'  => (string) ($_SESSION['user_name'] ?? 'User'),
        'email' => (string) ($_SESSION['user_email'] ?? ''),
        'role'  => (string) ($_SESSION['user_role'] ?? 'user'),
    ];
}

/**
 * Redirects guests to login.php when a protected page requires authentication.
 */
function require_login(bool $isAdmin = false): void
{
    if (is_logged_in()) {
        return;
    }

    $prefix = $isAdmin ? '../' : '';
    flash_set('warning', 'Please sign in to continue.');
    header('Location: ' . $prefix . 'login.php');
    exit;
}

/**
 * Ensures only System Administrators can access admin/* routes.
 */
function require_admin(): void
{
    require_login(true);

    $user = current_user();
    if ($user === null || $user['role'] !== 'admin') {
        flash_set('error', 'Administrator access is required for that page.');
        header('Location: ../index.php');
        exit;
    }
}

/**
 * Returns (and lazily creates) a per-session CSRF token for HTML forms.
 */
function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

/**
 * Verifies a submitted CSRF token against the session token.
 */
function verify_csrf(?string $token): bool
{
    if (empty($_SESSION['csrf_token']) || $token === null || $token === '') {
        return false;
    }

    return hash_equals($_SESSION['csrf_token'], $token);
}

/**
 * Stores a one-time flash banner message in the session.
 */
function flash_set(string $type, string $message): void
{
    $_SESSION['flash'] = [
        'type'    => $type,
        'message' => $message,
    ];
}

/**
 * Retrieves and clears the pending flash banner message, if any.
 */
function flash_get(): ?array
{
    if (empty($_SESSION['flash']) || !is_array($_SESSION['flash'])) {
        return null;
    }

    $flash = $_SESSION['flash'];
    unset($_SESSION['flash']);
    return $flash;
}

/**
 * Normalizes phone numbers (e.g. +880 1711-000001 -> 01711000001) for matching.
 */
function normalize_phone(string $raw): string
{
    $digits = preg_replace('/\D+/', '', $raw) ?? '';

    if (str_starts_with($digits, '8801') && strlen($digits) === 13) {
        return '0' . substr($digits, 3);
    }

    if (str_starts_with($digits, '1') && strlen($digits) === 10) {
        return '0' . $digits;
    }

    return $digits;
}

/**
 * Converts a database category code into a clean human-readable label.
 */
function category_label(string $code): string
{
    $labels = [
        'flat'          => 'Family Flat',
        'bachelor'      => 'Bachelor',
        'office'        => 'Office',
        'room_sublet'   => 'Room / Seat Sublet',
        'godown_sublet' => 'Godown (Gudam) Sublet',
    ];

    return $labels[$code] ?? ucfirst(str_replace('_', ' ', $code));
}

/**
 * Formats a MySQL datetime string as a relative age badge (e.g. "4 months ago").
 */
function time_ago(?string $datetime): string
{
    if ($datetime === null || trim($datetime) === '') {
        return 'Recently';
    }

    try {
        $then = new DateTimeImmutable($datetime);
        $now  = new DateTimeImmutable('now');
        if ($then >= $now) {
            return 'Just now';
        }
        $diff = $now->diff($then);

        if ($diff->y > 0) {
            return $diff->y . ($diff->y === 1 ? ' year ago' : ' years ago');
        }
        if ($diff->m > 0) {
            return $diff->m . ($diff->m === 1 ? ' month ago' : ' months ago');
        }
        if ($diff->d >= 7) {
            $weeks = (int) floor($diff->d / 7);
            return $weeks . ($weeks === 1 ? ' week ago' : ' weeks ago');
        }
        if ($diff->d > 0) {
            return $diff->d . ($diff->d === 1 ? ' day ago' : ' days ago');
        }
        if ($diff->h > 0) {
            return $diff->h . ($diff->h === 1 ? ' hour ago' : ' hours ago');
        }
        if ($diff->i > 0) {
            return $diff->i . ($diff->i === 1 ? ' minute ago' : ' minutes ago');
        }

        return 'Just now';
    } catch (Exception $ex) {
        return 'Recently';
    }
}

/**
 * Renders the shared HTML head, Microsoft 365 Light Fluent navbar, and flash banner.
 */
function render_header(string $title, bool $isAdmin = false): void
{
    $prefix = $isAdmin ? '../' : '';
    $user   = current_user();
    $flash  = flash_get();
    $page   = basename($_SERVER['SCRIPT_NAME'] ?? 'index.php');
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($title) ?> — HouseRent</title>
    <link rel="stylesheet" href="<?= e($prefix) ?>assets/style.css">
</head>
<body>
    <header class="site-header">
        <div class="container header-inner">
            <a href="<?= e($prefix) ?>index.php" class="brand">
                <span class="brand-mark">HR</span>
                <span>HouseRent</span>
            </a>

            <nav class="nav-links" aria-label="Main navigation">
                <a href="<?= e($prefix) ?>index.php" class="nav-link<?= (!$isAdmin && $page === 'index.php') ? ' is-active' : '' ?>">Browse</a>
                <a href="<?= e($prefix) ?>post_tolet.php" class="nav-link<?= ($page === 'post_tolet.php') ? ' is-active' : '' ?>">Post To-Let</a>
                <a href="<?= e($prefix) ?>wallet.php" class="nav-link<?= ($page === 'wallet.php') ? ' is-active' : '' ?>">Wallet</a>
                <?php if ($user !== null && $user['role'] === 'admin'): ?>
                    <a href="<?= e($prefix) ?>admin/index.php" class="nav-link<?= $isAdmin ? ' is-active' : '' ?>">Admin</a>
                <?php endif; ?>
            </nav>

            <div class="nav-actions">
                <?php if ($user !== null): ?>
                    <span class="nav-user">
                        <span><?= e($user['name']) ?></span>
                        <span class="role-badge"><?= e(ucfirst($user['role'])) ?></span>
                    </span>
                    <a href="<?= e($prefix) ?>logout.php" class="btn btn-ghost">Logout</a>
                <?php else: ?>
                    <a href="<?= e($prefix) ?>login.php" class="btn btn-ghost">Login</a>
                    <a href="<?= e($prefix) ?>register.php" class="btn btn-primary">Register</a>
                <?php endif; ?>
            </div>
        </div>
    </header>

    <main class="container page-main">
        <?php if ($flash !== null): ?>
            <?php
            $allowedTypes = ['success', 'error', 'info', 'warning'];
            $alertType = in_array($flash['type'], $allowedTypes, true) ? $flash['type'] : 'info';
            ?>
            <div class="alert alert-<?= e($alertType) ?>" role="alert">
                <?= e($flash['message']) ?>
            </div>
        <?php endif; ?>
    <?php
}

/**
 * Renders the shared minimal Fluent footer and includes assets/script.js.
 */
function render_footer(bool $isAdmin = false): void
{
    $prefix = $isAdmin ? '../' : '';
    ?>
    </main>

    <footer class="site-footer">
        <div class="container footer-inner">
            <span>HouseRent (<code>houserent.app</code>) — Crowdsourced To-Let Directory</span>
            <span>Map-Free Cascading Search &bull; Archive &bull; Sublets</span>
        </div>
    </footer>

    <script src="<?= e($prefix) ?>assets/script.js"></script>
</body>
</html>
    <?php
}
