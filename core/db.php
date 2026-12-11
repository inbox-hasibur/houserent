<?php
/**
 * HouseRent — Database Connection (PDO MySQL)
 *
 * Purpose:
 *   Loads optional local overrides from core/local_config.php (git-ignored)
 *   and provides a strict PDO connection with prepared statements enabled.
 *
 * Planned Business Logic: Sprint 2 (after importing core/database.sql)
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
 * Returns a shared PDO instance when Sprint 2 database setup is complete.
 *
 * @return PDO|null
 */
function get_db(): ?PDO
{
    // Placeholder for Sprint 2: connect to MySQL using PDO prepared statements.
    return null;
}
