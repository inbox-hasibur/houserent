<?php
/**
 * HouseRent — User Login Page
 *
 * Authenticates House Hunters, Contributors/Scouts, and Administrators using
 * email or phone number with password_verify() and PHP session regeneration.
 */

require_once __DIR__ . '/core/db.php';
require_once __DIR__ . '/core/functions.php';

if (is_logged_in()) {
    $user = current_user();
    $target = ($user !== null && $user['role'] === 'admin') ? 'admin/index.php' : 'index.php';
    header('Location: ' . $target);
    exit;
}

$errors     = [];
$identifier = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $identifier = trim((string) ($_POST['identifier'] ?? ''));
    $password   = (string) ($_POST['password'] ?? '');

    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Security token expired. Please reload the page and try again.';
    }
    if ($identifier === '' || $password === '') {
        $errors[] = 'Please enter both your email/phone and password.';
    }

    if (empty($errors)) {
        $pdo             = get_db();
        $normalizedPhone = normalize_phone($identifier);

        $stmt = $pdo->prepare(
            'SELECT id, name, email, phone, password_hash, role
             FROM users
             WHERE email = ? OR phone = ? OR phone = ?
             LIMIT 1'
        );
        $stmt->execute([strtolower($identifier), $identifier, $normalizedPhone]);
        $user = $stmt->fetch();

        if (!$user || !password_verify($password, $user['password_hash'])) {
            $errors[] = 'Invalid email/phone or password.';
        } else {
            session_regenerate_id(true);
            $_SESSION['user_id']    = (int) $user['id'];
            $_SESSION['user_name']  = (string) $user['name'];
            $_SESSION['user_email'] = (string) $user['email'];
            $_SESSION['user_role']  = (string) $user['role'];

            flash_set('success', 'Welcome back, ' . $user['name'] . '!');
            $destination = ($user['role'] === 'admin') ? 'admin/index.php' : 'index.php';
            header('Location: ' . $destination);
            exit;
        }
    }
}

render_header('Sign In');
?>

<div class="auth-wrap">
    <div class="card auth-card">
        <div class="auth-header">
            <h1>Sign In</h1>
            <p>Access your HouseRent account, saved team-ups, or scout wallet.</p>
        </div>

        <?php if (!empty($errors)): ?>
            <div class="alert alert-error" role="alert">
                <?php foreach ($errors as $error): ?>
                    <div><?= e($error) ?></div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <form method="post" action="login.php" novalidate>
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">

            <div class="form-group">
                <label class="label" for="identifier">Email or Phone Number</label>
                <input class="input" type="text" id="identifier" name="identifier" value="<?= e($identifier) ?>" required placeholder="e.g. scout@houserent.app or 01711000002">
            </div>

            <div class="form-group">
                <label class="label" for="password">Password</label>
                <input class="input" type="password" id="password" name="password" required placeholder="Enter your password">
            </div>

            <button type="submit" class="btn btn-primary btn-block">Sign In</button>
        </form>

        <div class="demo-box">
            <strong>Demo Accounts (Password: <code>password123</code>)</strong>
            <ul>
                <li>Admin: <code>admin@houserent.app</code></li>
                <li>Scout: <code>scout@houserent.app</code></li>
                <li>Hunter: <code>hunter@houserent.app</code></li>
            </ul>
        </div>

        <div class="auth-footer">
            New to HouseRent? <a href="register.php">Create an account</a>
        </div>
    </div>
</div>

<?php render_footer(); ?>
