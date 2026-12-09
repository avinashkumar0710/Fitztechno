<?php
declare(strict_types=1);
require_once __DIR__ . '/log_helper.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method not allowed']);
    exit;
}
if (!rate_ok('lead', 120)) {
    http_response_code(429);
    echo json_encode(['ok' => false, 'error' => 'Too many requests']);
    exit;
}

$in = json_decode(file_get_contents('php://input') ?: '', true);
if (!is_array($in)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Invalid payload']);
    exit;
}

$clean = static fn(string $v, int $max = 200): string => mb_substr(trim(strip_tags($v)), 0, $max);
$ua = $_SERVER['HTTP_USER_AGENT'] ?? '';
$device = preg_match('/mobile|android|iphone|ipad/i', $ua) ? 'Mobile' : 'Desktop';
$draftId = preg_replace('/[^a-zA-Z0-9_-]/', '', (string) ($in['draft_id'] ?? ''));
$leadId = $draftId !== '' ? mb_substr($draftId, 0, 24) : bin2hex(random_bytes(6));
$status = $clean((string) ($in['status'] ?? 'New'), 24) ?: 'New';
$isDraft = stripos($status, 'Draft') === 0;

$digits = preg_replace('/\D/', '', (string) ($in['phone'] ?? ''));
if (strlen($digits) === 12 && str_starts_with($digits, '91')) {
    $digits = substr($digits, 2);
}
$phone = substr($digits, 0, 10);

if (!$isDraft && strlen($phone) !== 10) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Please enter a valid 10-digit mobile number.']);
    exit;
}

$name = $clean((string) ($in['name'] ?? ''), 80);
if ($isDraft && $name === '' && $phone === '') {
    echo json_encode(['ok' => false, 'ignored' => true]);
    exit;
}

$lead = [
    'id' => $leadId,
    'created_at' => date('Y-m-d H:i:s'),
    'type' => $clean((string) ($in['type'] ?? 'Appointment'), 40),
    'name' => $name,
    'phone' => $phone,
    'email' => $clean((string) ($in['email'] ?? ''), 120),
    'vid' => $clean((string) ($_COOKIE['fitz_vid'] ?? ''), 20),
    'goal' => $clean((string) ($in['goal'] ?? ''), 80),
    'branch' => $clean((string) ($in['branch'] ?? ''), 80),
    'date' => $clean((string) ($in['date'] ?? ''), 30),
    'shift' => $clean((string) ($in['shift'] ?? ''), 50),
    'note' => $clean((string) ($in['note'] ?? ''), 250),
    'page' => $clean((string) ($in['page'] ?? ''), 40),
    'device' => $device,
    'ip' => $_SERVER['REMOTE_ADDR'] ?? '',
    'status' => $status,
];

$pdo = db();
if ($pdo) {
    try {
        $sql = 'INSERT INTO leads (id,type,name,phone,email,visitor_code,goal,branch,preferred_date,shift,note,page,device,ip,status,created_at)
                VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)
                ON DUPLICATE KEY UPDATE type=VALUES(type), name=VALUES(name), phone=VALUES(phone), email=VALUES(email), goal=VALUES(goal), branch=VALUES(branch), shift=VALUES(shift), note=VALUES(note), page=VALUES(page), status=VALUES(status), created_at=VALUES(created_at)';
        $pdo->prepare($sql)->execute([
            $lead['id'], $lead['type'], $lead['name'], $lead['phone'], $lead['email'], $lead['vid'],
            $lead['goal'], $lead['branch'], $lead['date'], $lead['shift'], $lead['note'], $lead['page'],
            $lead['device'], $lead['ip'], $lead['status'], $lead['created_at'],
        ]);
        if (!$isDraft || $draftId === '') {
            log_event($lead['vid'] ?: 'Visitor', 'Lead: ' . $lead['type'], trim(($lead['name'] ?: 'Anonymous') . ' · ' . $lead['goal'], ' ·'));
        }
        echo json_encode(['ok' => true, 'id' => $lead['id']]);
        exit;
    } catch (Throwable $e) {
        // fallback to JSON
    }
}

$dir = __DIR__ . DIRECTORY_SEPARATOR . 'data';
if (!is_dir($dir)) mkdir($dir, 0755, true);
$fp = fopen($dir . DIRECTORY_SEPARATOR . 'leads.json', 'c+');
if (!$fp) { echo json_encode(['ok' => false]); exit; }
flock($fp, LOCK_EX);
$existing = json_decode(stream_get_contents($fp) ?: '', true);
if (!is_array($existing)) $existing = [];
$updated = false;
if ($draftId !== '') {
    foreach ($existing as &$row) {
        if (($row['id'] ?? '') === $leadId) { $row = $lead; $updated = true; break; }
    }
    unset($row);
}
if (!$updated) array_unshift($existing, $lead);
if (count($existing) > 500) $existing = array_slice($existing, 0, 500);
ftruncate($fp, 0); rewind($fp); fwrite($fp, json_encode($existing, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
flock($fp, LOCK_UN); fclose($fp);

if (!$updated || !$isDraft) {
    log_event($lead['vid'] ?: 'Visitor', 'Lead: ' . $lead['type'], trim(($lead['name'] ?: 'Anonymous') . ' · ' . $lead['goal'], ' ·'));
}
echo json_encode(['ok' => true, 'id' => $lead['id']]);
