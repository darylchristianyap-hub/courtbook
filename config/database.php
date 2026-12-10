<?php
// Database settings. XAMPP defaults: host localhost, user root, empty password.
// Override by editing the constants below or by setting environment variables (CB_DB_HOST, CB_DB_PORT, CB_DB_NAME, CB_DB_USER, CB_DB_PASS).
const DB_HOST = 'localhost';
const DB_PORT = '3306';
const DB_NAME = 'courtbook_db';
const DB_USER = 'root';
const DB_PASS = '';
const APP_TIMEZONE = 'Asia/Manila';   // venue timezone: all booking times use this

date_default_timezone_set(APP_TIMEZONE);

// XAMPP defaults apply only on your own computer; the Docker image sets CB_REQUIRE_ENV so production never falls back to them.
function db_env(string $key, string $local): string {
    $v = getenv($key);
    if ($v !== false && ($v !== '' || $key === 'CB_DB_PASS')) return $v;
    if (getenv('CB_REQUIRE_ENV')) throw new RuntimeException("Missing environment variable $key");
    return $local;
}

function db(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        $dsn = 'mysql:host=' . db_env('CB_DB_HOST', DB_HOST) . ';port=' . db_env('CB_DB_PORT', DB_PORT) . ';dbname=' . db_env('CB_DB_NAME', DB_NAME) . ';charset=utf8mb4';
        $pdo = new PDO($dsn, db_env('CB_DB_USER', DB_USER), db_env('CB_DB_PASS', DB_PASS), [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::MYSQL_ATTR_INIT_COMMAND => "SET time_zone = '" . date('P') . "'",
        ]);
    }
    return $pdo;
}
