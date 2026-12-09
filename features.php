<?php
declare(strict_types=1);
require_once __DIR__ . '/db.php';

// Default Super Admin password: superfitz2026
const SUPER_ADMIN_PASS_HASH = '$2y$12$8n7X3vK1qR9wP5mZ2tY4uOeJ6hL0bC3dF5gH7jK9lM1nO3pQ5rS7u';

function features_catalog(): array {
    return [
        // Admin Dashboard Modules
        'members' => [
            'label' => 'Members & Payments',
            'group' => 'Admin Dashboard',
            'desc' => 'Member management, fee tracking, Next Payment countdowns, WhatsApp reminders, receipts & attendance.',
        ],
        'trainers' => [
            'label' => 'Trainers & Salary',
            'group' => 'Admin Dashboard',
            'desc' => 'Trainer roster, monthly salary payouts, Next Salary Date countdowns & 1-day-before alerts.',
        ],
        'leads' => [
            'label' => 'Leads & Bookings',
            'group' => 'Admin Dashboard',
            'desc' => 'Customer inquiries, appointment bookings, live draft leads & CSV export.',
        ],
        'media' => [
            'label' => 'Media Manager',
            'group' => 'Admin Dashboard',
            'desc' => 'Upload, manage and bulk-delete gym photos & workout videos.',
        ],
        'analytics' => [
            'label' => 'Analytics & Excel (.xlsx) Report',
            'group' => 'Admin Dashboard',
            'desc' => '4-tab analytics dashboard and downloadable multi-sheet Excel (.xlsx) reports.',
        ],
        'rates' => [
            'label' => 'Membership Rates Manager',
            'group' => 'Admin Dashboard',
            'desc' => 'Add, edit or delete live membership plans shown on Plans & FAQ pages.',
        ],
        'visitors' => [
            'label' => 'Visitor Activity',
            'group' => 'Admin Dashboard',
            'desc' => 'Per-visitor page tracking, device breakdown and page ranking.',
        ],
        'questions' => [
            'label' => 'Gym Help Questions',
            'group' => 'Admin Dashboard',
            'desc' => 'View questions asked in the website chat assistant.',
        ],
        'logs' => [
            'label' => 'Activity Logs',
            'group' => 'Admin Dashboard',
            'desc' => 'Full audit trail of admin & visitor actions.',
        ],
        'backup' => [
            'label' => 'One-Click Data Backup (.zip)',
            'group' => 'Admin Dashboard',
            'desc' => 'Download full ZIP backup of all gym data from the dashboard.',
        ],
        'reviews_sync' => [
            'label' => 'Real Reviews & Monthly Auto-Sync',
            'group' => 'Admin Dashboard',
            'desc' => 'Manage real customer reviews & automatic Google Places monthly sync.',
        ],
        'profile_edit' => [
            'label' => 'Admin Profile & Contact Settings',
            'group' => 'Admin Dashboard',
            'desc' => 'Edit gym name, phone, address, hours, social links & admin password.',
        ],
        // Website Frontend Modules
        'site_chat' => [
            'label' => 'Website "Ask Gym" Chat Bot',
            'group' => 'Website Frontend',
            'desc' => 'Floating AI/FAQ chat widget on all public pages.',
        ],
        'site_booking' => [
            'label' => 'Booking Modal & Free Diet Popup',
            'group' => 'Website Frontend',
            'desc' => 'Book Appointment modal and Free 7-Day Diet Chart lead capture popup.',
        ],
        'site_clock' => [
            'label' => 'Live IST Corner Clock',
            'group' => 'Website Frontend',
            'desc' => 'Live ticking IST date & time pill on website and dashboard.',
        ],
        'site_reviews' => [
            'label' => 'Live Reviews Auto-Load',
            'group' => 'Website Frontend',
            'desc' => 'Dynamic live reviews hydration on reviews.html.',
        ],
    ];
}

function features_default_config(): array {
    $flags = [];
    foreach (array_keys(features_catalog()) as $k) {
        $flags[$k] = true;
    }
    return [
        'flags' => $flags,
        'hide_disabled_tabs' => false,
        'plan_label' => 'Full Access Plan',
        'lock_message' => 'This feature is currently disabled on your plan. Please contact your developer/service provider to activate it.',
        'support_contact' => '',
        'super_pass_hash' => '',
        'updated_at' => '',
    ];
}

function features_load(?PDO $pdo = null): array {
    static $cache = null;
    if ($cache !== null && $pdo === null) {
        return $cache;
    }
    $def = features_default_config();
    $saved = null;
    if ($pdo === null) {
        $pdo = db();
    }
    if ($pdo) {
        try {
            $row = $pdo->query('SELECT data_json FROM site_features WHERE id = 1')->fetch();
            if ($row && !empty($row['data_json'])) {
                $j = json_decode((string) $row['data_json'], true);
                if (is_array($j)) $saved = $j;
            }
        } catch (Throwable $e) {
            // fallback to JSON
        }
    }
    $file = __DIR__ . DIRECTORY_SEPARATOR . 'data' . DIRECTORY_SEPARATOR . 'features.json';
    if (!is_array($saved) && is_file($file)) {
        $j = json_decode((string) @file_get_contents($file), true);
        if (is_array($j)) $saved = $j;
    }
    $merged = $def;
    if (is_array($saved)) {
        $merged = array_merge($def, $saved);
        $merged['flags'] = array_merge($def['flags'], is_array($saved['flags'] ?? null) ? $saved['flags'] : []);
        foreach ($merged['flags'] as $k => $v) {
            $merged['flags'][$k] = (bool) $v;
        }
    }
    $cache = $merged;
    return $merged;
}

function features_save(array $cfg, ?PDO $pdo = null): void {
    $dir = __DIR__ . DIRECTORY_SEPARATOR . 'data';
    if (!is_dir($dir)) @mkdir($dir, 0755, true);
    $cfg['updated_at'] = date('Y-m-d H:i:s');
    $json = json_encode($cfg, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    @file_put_contents($dir . DIRECTORY_SEPARATOR . 'features.json', (string) $json, LOCK_EX);
    if ($pdo === null) {
        $pdo = db();
    }
    if ($pdo) {
        try {
            $pdo->prepare('INSERT INTO site_features (id, data_json, updated_at) VALUES (1, ?, ?) ON DUPLICATE KEY UPDATE data_json=VALUES(data_json), updated_at=VALUES(updated_at)')
                ->execute([(string) $json, $cfg['updated_at']]);
        } catch (Throwable $e) {
            // JSON copy already saved
        }
    }
}

function super_admin_verify(string $password, ?array $cfg = null): bool {
    $cfg = $cfg ?? features_load();
    $customHash = trim((string) ($cfg['super_pass_hash'] ?? ''));
    if ($customHash !== '') {
        return password_verify($password, $customHash);
    }
    // Default password check: superfitz2026
    return hash_equals('superfitz2026', $password);
}

function is_super_admin(): bool {
    return !empty($_SESSION['fitz_super_admin']);
}

function feature_enabled(string $key, ?array $cfg = null, bool $bypassForSuper = true): bool {
    if ($bypassForSuper && is_super_admin()) {
        return true;
    }
    $cfg = $cfg ?? features_load();
    return !empty($cfg['flags'][$key]);
}

if (realpath(__FILE__) === realpath((string) ($_SERVER['SCRIPT_FILENAME'] ?? ''))) {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate');
    $cfg = features_load();
    echo json_encode([
        'flags' => [
            'site_chat' => !empty($cfg['flags']['site_chat']),
            'site_booking' => !empty($cfg['flags']['site_booking']),
            'site_clock' => !empty($cfg['flags']['site_clock']),
            'site_reviews' => !empty($cfg['flags']['site_reviews']),
        ],
        'updated_at' => $cfg['updated_at'] ?? '',
    ], JSON_UNESCAPED_UNICODE);
}
