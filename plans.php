<?php
declare(strict_types=1);
require_once __DIR__ . '/db.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function default_plans(): array {
    return [
        ['id' => 'p1', 'title' => 'Monthly', 'price' => '₹1,000–1,500+', 'subtitle' => '/ mo (est.)', 'badge' => 'Flexible', 'best' => false, 'features' => ['Full AC unisex floor access', 'Strength & cardio equipment', 'General floor trainer guidance', 'Morning & evening shift access']],
        ['id' => 'p3', 'title' => 'Quarterly (3 Months)', 'price' => 'Save on Monthly', 'subtitle' => 'rate', 'badge' => 'Popular', 'best' => true, 'features' => ['All Monthly plan benefits', 'Lower effective monthly cost', 'Structured workout split', 'General nutrition guidance']],
        ['id' => 'p6', 'title' => 'Half-Yearly (6 Months)', 'price' => 'Better Value', 'subtitle' => '/ 6 mo', 'badge' => 'Commitment', 'best' => false, 'features' => ['All Quarterly benefits', 'CrossFit, HIIT & boxing access', 'Progress & form check-ins', 'Seasonal offer eligibility']],
        ['id' => 'p12', 'title' => 'Annual (12 Months)', 'price' => 'Lowest Effective', 'subtitle' => 'monthly rate', 'badge' => 'Best Value', 'best' => false, 'features' => ['Full-year uninterrupted access', 'Best per-month savings', 'All floor & functional zones', 'Priority seasonal discounts']],
    ];
}

$pdo = db();
if ($pdo) {
    try {
        $rows = $pdo->query('SELECT * FROM plans ORDER BY sort_order ASC')->fetchAll();
        if (!$rows) {
            $ins = $pdo->prepare('INSERT IGNORE INTO plans (id,title,price,subtitle,badge,is_best,features_json,sort_order) VALUES (?,?,?,?,?,?,?,?)');
            foreach (default_plans() as $i => $p) {
                $ins->execute([$p['id'], $p['title'], $p['price'], $p['subtitle'], $p['badge'], $p['best'] ? 1 : 0, json_encode($p['features'], JSON_UNESCAPED_UNICODE), $i]);
            }
            $rows = $pdo->query('SELECT * FROM plans ORDER BY sort_order ASC')->fetchAll();
        }
        $plans = array_map(fn($r) => [
            'id' => $r['id'], 'title' => $r['title'], 'price' => $r['price'], 'subtitle' => $r['subtitle'],
            'badge' => $r['badge'], 'best' => !empty($r['is_best']),
            'features' => json_decode((string) $r['features_json'], true) ?: [],
        ], $rows);
        echo json_encode(['plans' => $plans], JSON_UNESCAPED_UNICODE);
        exit;
    } catch (Throwable $e) {
        // fallback to JSON
    }
}

$file = __DIR__ . DIRECTORY_SEPARATOR . 'data' . DIRECTORY_SEPARATOR . 'plans.json';
if (!is_dir(dirname($file))) mkdir(dirname($file), 0755, true);
if (!file_exists($file)) file_put_contents($file, json_encode(default_plans(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
$plans = json_decode(file_get_contents($file) ?: '', true);
echo json_encode(['plans' => is_array($plans) ? $plans : default_plans()], JSON_UNESCAPED_UNICODE);
