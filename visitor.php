<?php
declare(strict_types=1);
require_once __DIR__ . '/log_helper.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$page = preg_replace('/[^a-z0-9._-]/i', '', (string) ($_GET['p'] ?? 'index.html')) ?: 'index.html';
$ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
$ua = $_SERVER['HTTP_USER_AGENT'] ?? '';
$hash = hash('sha256', $ip . '|' . $ua);
$dev = preg_match('/mobile|android|iphone|ipad/i', $ua) ? 'Mobile' : 'Desktop';
$cookieVid = $_COOKIE['fitz_vid'] ?? '';
$now = date('Y-m-d H:i:s');

$pdo = db();
if ($pdo) {
    try {
        $vid = preg_match('/^V-\d+$/', $cookieVid) ? $cookieVid : '';
        if ($vid === '') {
            $st = $pdo->prepare('SELECT visitor_code FROM visitors WHERE ip_hash = ? LIMIT 1');
            $st->execute([$hash]);
            $vid = (string) ($st->fetchColumn() ?: '');
        }
        if ($vid === '') {
            $cnt = (int) $pdo->query('SELECT COUNT(*) FROM visitors')->fetchColumn();
            $vid = 'V-' . ($cnt + 1);
            $pdo->prepare('INSERT IGNORE INTO visitors (visitor_code,ip_hash,ip,device,first_seen,last_seen,total_views) VALUES (?,?,?,?,?,?,1)')
                ->execute([$vid, $hash, $ip, $dev, $now, $now]);
        } else {
            $ex = $pdo->prepare('SELECT 1 FROM visitors WHERE visitor_code = ?');
            $ex->execute([$vid]);
            if ($ex->fetchColumn()) {
                $pdo->prepare('UPDATE visitors SET ip = ?, last_seen = ?, total_views = total_views + 1 WHERE visitor_code = ?')
                    ->execute([$ip, $now, $vid]);
            } else {
                $pdo->prepare('INSERT IGNORE INTO visitors (visitor_code,ip_hash,ip,device,first_seen,last_seen,total_views) VALUES (?,?,?,?,?,?,1)')
                    ->execute([$vid, $hash, $ip, $dev, $now, $now]);
            }
        }
        $pdo->prepare('INSERT INTO page_views (visitor_code, page, viewed_at) VALUES (?, ?, ?)')->execute([$vid, $page, $now]);
        $unique = (int) $pdo->query('SELECT COUNT(*) FROM visitors')->fetchColumn();
        $totalViews = (int) $pdo->query('SELECT COUNT(*) FROM page_views')->fetchColumn();

        if ($cookieVid !== $vid) {
            setcookie('fitz_vid', $vid, ['expires' => time() + 60 * 60 * 24 * 30, 'path' => '/', 'samesite' => 'Lax']);
        }
        log_event($vid, 'Page Visit', $page);
        echo json_encode(['unique_visitors' => $unique, 'total_views' => $totalViews, 'vid' => $vid]);
        exit;
    } catch (Throwable $e) {
        // fallback to JSON below
    }
}

// JSON fallback
$dir = __DIR__ . DIRECTORY_SEPARATOR . 'data';
if (!is_dir($dir)) mkdir($dir, 0755, true);
$fp = fopen($dir . DIRECTORY_SEPARATOR . 'visitors.json', 'c+');
if (!$fp) { echo json_encode(['unique_visitors' => 0]); exit; }
flock($fp, LOCK_EX);
$data = json_decode(stream_get_contents($fp) ?: '', true);
if (!is_array($data) || !isset($data['hashes'])) {
    $data = ['count' => 0, 'views' => 0, 'hashes' => [], 'pages' => [], 'devices' => ['Mobile' => 0, 'Desktop' => 0], 'profiles' => []];
}
$data['views'] = (int) ($data['views'] ?? 0) + 1;
$data['pages'][$page] = (int) ($data['pages'][$page] ?? 0) + 1;
$vid = preg_match('/^V-\d+$/', $cookieVid) ? $cookieVid : '';
if ($vid === '' && !in_array($hash, $data['hashes'], true)) {
    $data['hashes'][] = $hash;
    $data['count'] = count($data['hashes']);
    $data['devices'][$dev] = (int) ($data['devices'][$dev] ?? 0) + 1;
    $vid = 'V-' . $data['count'];
} elseif ($vid === '') {
    $idx = array_search($hash, $data['hashes'], true);
    $vid = 'V-' . (($idx !== false ? $idx : 0) + 1);
}
if (!isset($data['profiles'][$vid])) {
    $data['profiles'][$vid] = ['id' => $vid, 'ip' => $ip, 'device' => $dev, 'first_seen' => $now, 'last_seen' => $now, 'total_views' => 0, 'pages' => []];
}
$data['profiles'][$vid]['ip'] = $ip;
$data['profiles'][$vid]['last_seen'] = $now;
$data['profiles'][$vid]['total_views'] = (int) ($data['profiles'][$vid]['total_views'] ?? 0) + 1;
$data['profiles'][$vid]['pages'][$page] = (int) ($data['profiles'][$vid]['pages'][$page] ?? 0) + 1;
ftruncate($fp, 0); rewind($fp); fwrite($fp, json_encode($data));
if ($cookieVid !== $vid) setcookie('fitz_vid', $vid, ['expires' => time() + 60 * 60 * 24 * 30, 'path' => '/', 'samesite' => 'Lax']);
flock($fp, LOCK_UN); fclose($fp);
log_event($vid, 'Page Visit', $page);
echo json_encode(['unique_visitors' => (int) ($data['count'] ?? 0), 'total_views' => (int) ($data['views'] ?? 0), 'vid' => $vid]);
