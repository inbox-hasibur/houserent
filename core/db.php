<?php
/**
 * HouseRent — Database Connection (PDO MySQL)
 *
 * Purpose:
 *   Loads optional local overrides from core/local_config.php (git-ignored)
 *   and provides a cached singleton PDO instance with prepared statements.
 */

// Default XAMPP / Laragon local development credentials
$dbConfig = [
    'host'    => '127.0.0.1',
    'dbname'  => 'houserent',
    'user'    => 'root',
    'pass'    => '',
    'charset' => 'utf8mb4',
];

$localConfigPath = __DIR__ . '/local_config.php';
if (file_exists($localConfigPath)) {
    $localOverrides = require $localConfigPath;
    if (is_array($localOverrides)) {
        $dbConfig = array_merge($dbConfig, $localOverrides);
    }
}

/**
 * Returns a shared PDO instance connected to the HouseRent MySQL database.
 */
function get_db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    global $dbConfig;

    $dsn = sprintf(
        'mysql:host=%s;dbname=%s;charset=%s',
        $dbConfig['host'],
        $dbConfig['dbname'],
        $dbConfig['charset']
    );

    try {
        $pdo = new PDO($dsn, $dbConfig['user'], $dbConfig['pass'], [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
        return $pdo;
    } catch (PDOException $ex) {
        http_response_code(500);

        // Return clean JSON if an AJAX request hits a database error.
        $scriptName = $_SERVER['SCRIPT_NAME'] ?? '';
        if (str_contains($scriptName, 'ajax.php')) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode([
                'ok'    => false,
                'error' => 'Database connection failed. Please import core/database.sql.',
            ]);
            exit;
        }

        // Otherwise show a clean Microsoft 365 Light Fluent setup card (no raw stack trace).
        $dbNameSafe = htmlspecialchars((string) $dbConfig['dbname'], ENT_QUOTES, 'UTF-8');
        echo <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Database Setup Required — HouseRent</title>
    <style>
        body { margin: 0; font-family: "Segoe UI", system-ui, sans-serif; background: #FAFAFC; color: #1B1F23; display: grid; place-items: center; min-height: 100vh; padding: 24px; }
        .setup-card { max-width: 540px; width: 100%; background: #FFFFFF; border: 1px solid #E5E7EB; border-radius: 10px; padding: 28px; box-shadow: 0 4px 12px rgba(15, 23, 42, 0.05); }
        .setup-badge { display: inline-block; padding: 4px 10px; border-radius: 999px; background: #EFF6FC; color: #0F6CBD; font-size: 12px; font-weight: 600; margin-bottom: 12px; }
        h1 { font-size: 20px; margin: 0 0 10px; }
        p, li { font-size: 14px; color: #616A75; line-height: 1.6; }
        ol { padding-left: 20px; margin: 14px 0 18px; }
        code { background: #F5F6F8; padding: 2px 6px; border-radius: 4px; color: #1B1F23; }
        .btn { display: inline-block; padding: 9px 16px; background: #0F6CBD; color: #FFFFFF; border-radius: 6px; text-decoration: none; font-size: 14px; font-weight: 600; }
    </style>
</head>
<body>
    <div class="setup-card">
        <span class="setup-badge">HouseRent Setup</span>
        <h1>MySQL Database Not Ready</h1>
        <p>HouseRent could not connect to the <code>{$dbNameSafe}</code> database yet.</p>
        <ol>
            <li>Start <strong>Apache</strong> and <strong>MySQL</strong> in XAMPP or Laragon.</li>
            <li>Open <a href="http://localhost/phpmyadmin" target="_blank" rel="noopener">phpMyAdmin</a> and import <code>core/database.sql</code>.</li>
            <li>If your MySQL user/password differs from <code>root</code> / empty, set it in <code>core/local_config.php</code>.</li>
        </ol>
        <a class="btn" href="">Retry Connection</a>
    </div>
</body>
</html>
HTML;
        exit;
    }
}
