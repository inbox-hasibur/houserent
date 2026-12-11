<?php
/**
 * HouseRent — User Registration Page
 *
 * Registers new House Hunters and Contributors/Scouts with Bcrypt password
 * hashing, CSRF protection, and strict PDO prepared statements.
 */

require_once __DIR__ . '/core/db.php';
require_once __DIR__ . '/core/functions.php';

if (is_logged_in()) {
    header('Location: index.php');
    exit;
}

$errors = [];
$form   = [
    'name'  => '',
    'email' => '',
    'phone' => '',
    'role'  => 'user',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $form['name']    = trim((string) ($_POST['name'] ?? ''));
    $form['email']   = strtolower(trim((string) ($_POST['email'] ?? '')));
    $form['phone']   = trim((string) ($_POST['phone'] ?? ''));
    $selectedRole    = (string) ($_POST['role'] ?? 'user');
    $form['role']    = in_array($selectedRole, ['user', 'contributor'], true) ? $selectedRole : 'user';
    $password        = (string) ($_POST['password'] ?? '');
    $confirmPassword = (string) ($_POST['confirm_password'] ?? '');

    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Security token expired. Please reload the page and try again.';
    }
    if ($form['name'] === '' || mb_strlen($form['name']) < 2) {
        $errors[] = 'Please enter your full name (at least 2 characters).';
    }
    if (!filter_var($form['email'], FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Please enter a valid email address.';
    }

    $normalizedPhone = normalize_phone($form['phone']);
    if (strlen($normalizedPhone) < 8) {
        $errors[] = 'Please enter a valid contact phone number.';
    }
    if (strlen($password) < 6) {
        $errors[] = 'Password must be at least 6 characters long.';
    }
    if ($password !== $confirmPassword) {
        $errors[] = 'Password and confirm password do not match.';
    }

    if (empty($errors)) {
        $pdo = get_db();

        $checkStmt = $pdo->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
        $checkStmt->execute([$form['email']]);

        if ($checkStmt->fetch()) {
            $errors[] = 'An account with this email address already exists.';
        } else {
            $insertStmt = $pdo->prepare(
                'INSERT INTO users (name, email, phone, password_hash, role) VALUES (?, ?, ?, ?, ?)'
            );
            $insertStmt->execute([
                $form['name'],
                $form['email'],
                $normalizedPhone,
                password_hash($password, PASSWORD_DEFAULT),
                $form['role'],
            ]);

            flash_set('success', 'Account created successfully! Please sign in below.');
            header('Location: login.php');
            exit;
        }
    }
}

render_header('Create Account');
?>

<div class="auth-wrap">
    <div class="card auth-card">
        <div class="auth-header">
            <h1>Create Account</h1>
            <p>Join HouseRent as a house hunter or street To-Let scout.</p>
        </div>

        <?php if (!empty($errors)): ?>
            <div class="alert alert-error" role="alert">
                <?php foreach ($errors as $error): ?>
                    <div><?= e($error) ?></div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <form method="post" action="register.php" novalidate>
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">

            <div class="form-group">
                <label class="label" for="name">Full Name</label>
                <input class="input" type="text" id="name" name="name" value="<?= e($form['name']) ?>" required placeholder="e.g. Nadia Rahman">
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label class="label" for="email">Email Address</label>
                    <input class="input" type="email" id="email" name="email" value="<?= e($form['email']) ?>" required placeholder="you@example.com">
                </div>

                <div class="form-group">
                    <label class="label" for="phone">Phone Number</label>
                    <input class="input" type="text" id="phone" name="phone" value="<?= e($form['phone']) ?>" required placeholder="01711-000000">
                </div>
            </div>

            <div class="form-group">
                <label class="label" for="role">Account Type</label>
                <select class="select" id="role" name="role">
                    <option value="user"<?= $form['role'] === 'user' ? ' selected' : '' ?>>House Hunter / Tenant</option>
                    <option value="contributor"<?= $form['role'] === 'contributor' ? ' selected' : '' ?>>Contributor / Scout (Earn Points)</option>
                </select>
                <p class="form-hint">Scouts earn reward points for verified To-Let signboard uploads.</p>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label class="label" for="password">Password</label>
                    <input class="input" type="password" id="password" name="password" required minlength="6" placeholder="Min. 6 characters">
                </div>

                <div class="form-group">
                    <label class="label" for="confirm_password">Confirm Password</label>
                    <input class="input" type="password" id="confirm_password" name="confirm_password" required minlength="6" placeholder="Repeat password">
                </div>
            </div>

            <button type="submit" class="btn btn-primary btn-block">Create Account</button>
        </form>

        <div class="auth-footer">
            Already have an account? <a href="login.php">Sign in</a>
        </div>
    </div>
</div>

<?php render_footer(); ?>
