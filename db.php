<?php
declare(strict_types=1);
date_default_timezone_set('Asia/Kolkata');

$isLocal = in_array($_SERVER['HTTP_HOST'] ?? 'localhost', ['localhost', '127.0.0.1', 'localhost:8095', '127.0.0.1:8095'], true)
    || PHP_SAPI === 'cli';

// InfinityFree live hosting credentials (update DB_HOST and DB_PASS from your InfinityFree Control Panel -> MySQL Databases)
const LIVE_DB_HOST = 'sqlXXX.infinityfree.com'; // Replace with your InfinityFree MySQL Hostname
const LIVE_DB_NAME = 'if0_42312813_fitz_techno_gym';
const LIVE_DB_USER = 'if0_42312813';
const LIVE_DB_PASS = '';                        // Replace with your InfinityFree MySQL / Hosting Password

define('DB_HOST', $isLocal ? '127.0.0.1' : LIVE_DB_HOST);
define('DB_PORT', '3306');
define('DB_NAME', $isLocal ? 'fitz_techno_gym' : LIVE_DB_NAME);
define('DB_USER', $isLocal ? 'root' : LIVE_DB_USER);
define('DB_PASS', $isLocal ? '' : LIVE_DB_PASS);

function db(): ?PDO {
    static $pdo = false;
    if ($pdo !== false) {
        return $pdo;
    }
    global $isLocal;
    $downFile = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'fitz_db_down_' . md5(DB_HOST . DB_NAME) . '.txt';
    if (file_exists($downFile) && (time() - (int) @file_get_contents($downFile)) < 20) {
        $pdo = null;
        return null;
    }
    try {
        $opts = [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_TIMEOUT => $isLocal ? 1 : 3,
        ];
        if (DB_HOST === '127.0.0.1' || DB_HOST === 'localhost') {
            $conn = new PDO('mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';charset=utf8mb4', DB_USER, DB_PASS, $opts);
            $conn->exec('CREATE DATABASE IF NOT EXISTS `' . DB_NAME . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
            $conn->exec('USE `' . DB_NAME . '`');
        } else {
            // Shared hosting (InfinityFree / cPanel): connect directly to existing DB
            $conn = new PDO('mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';charset=utf8mb4', DB_USER, DB_PASS, $opts);
        }
        if (file_exists($downFile)) @unlink($downFile);
        try {
            $conn->exec("SET time_zone = '+05:30'");
        } catch (Throwable $tzEx) {}
        if (!$conn->query("SHOW TABLES LIKE 'plans'")->fetch()) {
            db_ensure_schema($conn);
        } elseif (!$conn->query("SHOW COLUMNS FROM `members` LIKE 'end_date'")->fetch()) {
            $conn->exec("ALTER TABLE `members` ADD COLUMN `end_date` VARCHAR(20) DEFAULT '' AFTER `join_date`");
        }
        if (!$conn->query("SHOW TABLES LIKE 'site_profile'")->fetch()) {
            $conn->exec("CREATE TABLE IF NOT EXISTS `site_profile` (`id` TINYINT PRIMARY KEY, `data_json` TEXT NOT NULL, `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP) ENGINE=InnoDB");
        }
        if ($conn->query("SHOW TABLES LIKE 'trainers'")->fetch() && !$conn->query("SHOW COLUMNS FROM `trainers` LIKE 'next_salary_date'")->fetch()) {
            $conn->exec("ALTER TABLE `trainers` ADD COLUMN `next_salary_date` VARCHAR(20) DEFAULT '' AFTER `join_date`");
        }
        if (!$conn->query("SHOW TABLES LIKE 'site_features'")->fetch()) {
            $conn->exec("CREATE TABLE IF NOT EXISTS `site_features` (`id` TINYINT PRIMARY KEY, `data_json` TEXT NOT NULL, `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP) ENGINE=InnoDB");
        }
        $pdo = $conn;
        return $pdo;
    } catch (Throwable $e) {
        @file_put_contents($downFile, (string) time());
        $pdo = null;
        return null;
    }
}

function db_ensure_schema(PDO $pdo): void {
    $sqlFile = __DIR__ . DIRECTORY_SEPARATOR . 'schema_live.sql';
    if (!file_exists($sqlFile)) {
        $sqlFile = __DIR__ . DIRECTORY_SEPARATOR . 'schema.sql';
    }
    if (!file_exists($sqlFile)) return;
    $sql = file_get_contents($sqlFile) ?: '';
    foreach (explode(';', $sql) as $stmt) {
        $stmt = trim(preg_replace('/^--.*$/m', '', $stmt));
        if ($stmt !== '') {
            $pdo->exec($stmt);
        }
    }
}

function norm_phone_10(string $raw): string {
    $d = preg_replace('/\D/', '', $raw) ?? '';
    if (strlen($d) === 12 && str_starts_with($d, '91')) {
        $d = substr($d, 2);
    }
    return strlen($d) > 10 ? substr($d, -10) : $d;
}
