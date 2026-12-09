<?php
declare(strict_types=1);
require_once __DIR__ . '/db.php';

function rate_ok(string $bucket, int $maxPerMin = 20): bool {
    $ip = $_SERVER['REMOTE_ADDR'] ?? 'local';
    $key = hash('sha256', $bucket . '|' . $ip . '|' . date('YmdHi'));
    $f = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'fitz_rl_' . $key . '.txt';
    $n = file_exists($f) ? (int) file_get_contents($f) : 0;
    if ($n >= $maxPerMin) {
        return false;
    }
    @file_put_contents($f, (string) ($n + 1), LOCK_EX);
    return true;
}

function log_event(string $actor, string $action, string $detail = ''): void {
    $ua = $_SERVER['HTTP_USER_AGENT'] ?? '';
    $dev = preg_match('/mobile|android|iphone|ipad/i', $ua) ? 'Mobile' : 'Desktop';
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    $now = date('Y-m-d H:i:s');
    $a = mb_substr(trim($actor), 0, 50);
    $act = mb_substr(trim($action), 0, 80);
    $det = mb_substr(trim($detail), 0, 255);

    $pdo = db();
    if ($pdo) {
        try {
            $st = $pdo->prepare('INSERT INTO activity_logs (actor, action, detail, ip, device, created_at) VALUES (?, ?, ?, ?, ?, ?)');
            $st->execute([$a, $act, $det, $ip, $dev, $now]);
            return;
        } catch (Throwable $e) {
            // fallback to JSON below
        }
    }

    $dir = __DIR__ . DIRECTORY_SEPARATOR . 'data';
    if (!is_dir($dir)) @mkdir($dir, 0755, true);
    $fp = @fopen($dir . DIRECTORY_SEPARATOR . 'activity.json', 'c+');
    if (!$fp) return;
    flock($fp, LOCK_EX);
    $list = json_decode(stream_get_contents($fp) ?: '', true);
    if (!is_array($list)) $list = [];
    array_unshift($list, ['time' => $now, 'actor' => $a, 'action' => $act, 'detail' => $det, 'ip' => $ip, 'device' => $dev]);
    if (count($list) > 500) $list = array_slice($list, 0, 500);
    ftruncate($fp, 0);
    rewind($fp);
    fwrite($fp, json_encode($list, JSON_UNESCAPED_UNICODE));
    flock($fp, LOCK_UN);
    fclose($fp);
}
