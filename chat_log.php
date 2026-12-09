<?php
declare(strict_types=1);
require_once __DIR__ . '/log_helper.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false]);
    exit;
}
if (!rate_ok('chat', 25)) {
    http_response_code(429);
    echo json_encode(['ok' => false]);
    exit;
}

$in = json_decode(file_get_contents('php://input') ?: '', true);
if (!is_array($in) || empty(trim((string) ($in['question'] ?? '')))) {
    http_response_code(400);
    echo json_encode(['ok' => false]);
    exit;
}

$clean = static fn(string $v, int $m = 240): string => mb_substr(trim(strip_tags($v)), 0, $m);
$ua = $_SERVER['HTTP_USER_AGENT'] ?? '';

$entry = [
    'id' => bin2hex(random_bytes(5)),
    'asked_at' => date('Y-m-d H:i:s'),
    'question' => $clean((string) $in['question'], 240),
    'matched' => !empty($in['matched']),
    'page' => $clean((string) ($in['page'] ?? ''), 40),
    'vid' => $clean((string) ($_COOKIE['fitz_vid'] ?? ''), 20),
    'ip' => $_SERVER['REMOTE_ADDR'] ?? '',
    'device' => preg_match('/mobile|android|iphone|ipad/i', $ua) ? 'Mobile' : 'Desktop',
];

$pdo = db();
if ($pdo) {
    try {
        $pdo->prepare('INSERT INTO chat_questions (id,question,matched,page,visitor_code,ip,device,asked_at) VALUES (?,?,?,?,?,?,?,?)')
            ->execute([$entry['id'], $entry['question'], $entry['matched'] ? 1 : 0, $entry['page'], $entry['vid'], $entry['ip'], $entry['device'], $entry['asked_at']]);
        log_event($entry['vid'] ?: 'Visitor', 'Chat Question', $entry['question']);
        echo json_encode(['ok' => true]);
        exit;
    } catch (Throwable $e) {
        // fallback to JSON
    }
}

$dir = __DIR__ . DIRECTORY_SEPARATOR . 'data';
if (!is_dir($dir)) mkdir($dir, 0755, true);
$fp = fopen($dir . DIRECTORY_SEPARATOR . 'questions.json', 'c+');
if (!$fp) { echo json_encode(['ok' => false]); exit; }
flock($fp, LOCK_EX);
$list = json_decode(stream_get_contents($fp) ?: '', true);
if (!is_array($list)) $list = [];
array_unshift($list, $entry);
if (count($list) > 500) $list = array_slice($list, 0, 500);
ftruncate($fp, 0); rewind($fp); fwrite($fp, json_encode($list, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
flock($fp, LOCK_UN); fclose($fp);

log_event($entry['vid'] ?: 'Visitor', 'Chat Question', $entry['question']);
echo json_encode(['ok' => true]);
