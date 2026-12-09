<?php
declare(strict_types=1);
session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax', 'path' => '/']);
session_start();
require_once __DIR__ . '/log_helper.php';
require_once __DIR__ . '/admin_db.php';
require_once __DIR__ . '/reviews.php';
require_once __DIR__ . '/features.php';
$pdo = db();
$featCfg = features_load($pdo);

// Hashed admin password (default: fitztechno2026)
const ADMIN_PASS_HASH = '$2y$12$MysRXzZLYB.BmGFh/cxsyekxfPFEpRX442vzDqxLx/LqaFQlAmmUy';

$profileFile = __DIR__ . '/data/profile.json';
$defaultProfile = [
    'gym_name' => 'Fitz Techno Gym',
    'owner_name' => 'Coach Shyam',
    'phone' => '7389977223',
    'phone_display' => '+91 73899 77223',
    'whatsapp' => '917389977223',
    'email' => '',
    'address' => '1st Floor, Sangam Complex (Above Sangam Sweets), Shop 201 & 202, Junwani Rd, Near Smriti Nagar Police Station, Bhilai, CG 490020',
    'short_address' => '1st Floor, Sangam Complex, Smriti Nagar, Bhilai',
    'morning_hours' => 'Opens 6:00 AM',
    'evening_hours' => '4:00 PM – 10:00 PM',
    'plus_code' => '6889+73 Bhilai, Chhattisgarh',
    'instagram' => 'https://www.instagram.com/fitztechnogym/',
    'youtube' => 'https://www.youtube.com/@fitztechnogym6702',
    'google_place_id' => '',
    'google_places_api_key' => '',
];
$savedProfile = null;
if ($pdo) {
    try {
        $pRow = $pdo->query('SELECT data_json FROM site_profile WHERE id = 1')->fetch();
        if ($pRow && !empty($pRow['data_json'])) {
            $savedProfile = json_decode((string) $pRow['data_json'], true);
        }
    } catch (Throwable $e) {}
}
if (!is_array($savedProfile)) {
    if (!file_exists($profileFile)) {
        @file_put_contents($profileFile, json_encode($defaultProfile, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    }
    $savedProfile = json_decode(@file_get_contents($profileFile) ?: '', true);
}
$siteProfile = array_merge($defaultProfile, is_array($savedProfile) ? $savedProfile : []);

if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
}
$csrfInput = '<input type="hidden" name="csrf" value="' . htmlspecialchars($_SESSION['csrf'], ENT_QUOTES, 'UTF-8') . '">';

if (isset($_GET['logout'])) {
    log_event('Admin', 'Logout', 'Signed out of dashboard');
    $_SESSION = [];
    session_destroy();
    header('Location: admin.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (empty($_POST) && empty($_FILES) && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        if (!empty($_SESSION['fitz_admin'])) {
            $_SESSION['flash_msg'] = ['type' => 'err', 'text' => 'Upload failed: file exceeds server max size (' . ini_get('upload_max_filesize') . ' / ' . ini_get('post_max_size') . ').'];
            header('Location: admin.php#media');
            exit;
        }
    }
    if (!hash_equals((string) ($_SESSION['csrf'] ?? ''), (string) ($_POST['csrf'] ?? ''))) {
        http_response_code(403);
        exit('Invalid CSRF token. Refresh and try again.');
    }
}

$flashMsg = null;
if (!empty($_SESSION['fitz_admin']) && !empty($_SESSION['flash_msg']) && is_array($_SESSION['flash_msg'])) {
    $flashMsg = $_SESSION['flash_msg'];
    unset($_SESSION['flash_msg']);
}

$loginErr = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['pass'])) {
    $lockUntil = (int) ($_SESSION['lock_until'] ?? 0);
    $activeHash = !empty($siteProfile['pass_hash']) ? (string) $siteProfile['pass_hash'] : ADMIN_PASS_HASH;
    if ($lockUntil > time()) {
        $loginErr = 'Too many failed attempts. Wait ' . ($lockUntil - time()) . 's.';
    } elseif (password_verify((string) $_POST['pass'], $activeHash)) {
        session_regenerate_id(true);
        $_SESSION['fitz_admin'] = true;
        unset($_SESSION['fitz_super_admin']);
        $_SESSION['login_fails'] = 0;
        unset($_SESSION['lock_until']);
        log_event('Admin', 'Login', 'Signed in to dashboard');
        header('Location: admin.php');
        exit;
    } else {
        $_SESSION['login_fails'] = (int) ($_SESSION['login_fails'] ?? 0) + 1;
        if ($_SESSION['login_fails'] >= 5) {
            $_SESSION['lock_until'] = time() + 60;
            $_SESSION['login_fails'] = 0;
        }
        log_event('Unknown', 'Failed Login', 'Incorrect admin password attempt');
        $loginErr = 'Incorrect password.';
    }
}

$authed = !empty($_SESSION['fitz_admin']);
$isSuperAdmin = is_super_admin();
$tabFeatMap = [
    'media' => 'media', 'leads' => 'leads', 'members' => 'members', 'trainers' => 'trainers',
    'visitors' => 'visitors', 'questions' => 'questions', 'rates' => 'rates',
    'analytics' => 'analytics', 'logs' => 'logs', 'profile' => 'profile_edit',
];
$disabledTabs = [];
if ($authed && !$isSuperAdmin) {
    foreach ($tabFeatMap as $tId => $fKey) {
        if (!feature_enabled($fKey, $featCfg, false)) {
            $disabledTabs[] = $tId;
        }
    }
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $postGate = null;
        if (isset($_POST['media_action'])) $postGate = 'media';
        elseif (isset($_POST['trn_action'])) $postGate = 'trainers';
        elseif (isset($_POST['mem_action'])) $postGate = 'members';
        elseif (isset($_POST['plan_action'])) $postGate = 'rates';
        elseif (isset($_POST['profile_action'])) $postGate = 'profile_edit';
        elseif (isset($_POST['review_action'])) $postGate = 'reviews_sync';
        elseif (isset($_POST['action'], $_POST['id'])) $postGate = 'leads';
        if ($postGate !== null && !feature_enabled($postGate, $featCfg, false)) {
            $_SESSION['flash_msg'] = ['type' => 'err', 'text' => (string) ($featCfg['lock_message'] ?? 'This feature is disabled on your plan.')];
            header('Location: admin.php');
            exit;
        }
    }
}
$leadsFile = __DIR__ . '/data/leads.json';
$visFile = __DIR__ . '/data/visitors.json';
$plansFile = __DIR__ . '/data/plans.json';
$qFile = __DIR__ . '/data/questions.json';
$memFile = __DIR__ . '/data/members.json';
$actFile = __DIR__ . '/data/activity.json';
$trnFile = __DIR__ . '/data/trainers.json';

if ($authed && isset($_GET['sample_csv'])) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="fitztechno_members_sample.csv"');
    echo "Name,Phone,Email,Plan,Join Date,Total Fee,Paid,Mode\n";
    echo "Rahul Verma,+91 9876543210,rahul@example.com,3 Months,2026-12-01,1300,1300,UPI\n";
    echo "Priya Sharma,+91 9826100000,,1 Month,2026-12-01,500,300,Cash\n";
    exit;
}

if ($authed && isset($_GET['sample_trn_csv'])) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="fitztechno_trainers_sample.csv"');
    echo "Name,Role,Phone,Shift,Join Date,Monthly Salary,Paid This Month\n";
    echo "Coach Shyam,Head Coach & Nutritionist,+91 73899 77223,Morning & Evening,2019-05-01,25000,25000\n";
    echo "Rohit Verma,Strength Trainer,+91 98765 00000,Evening 4-10 PM,2025-01-10,12000,6000\n";
    exit;
}

if ($authed && isset($_GET['download_backup'])) {
    if (!feature_enabled('backup', $featCfg)) {
        $_SESSION['flash_msg'] = ['type' => 'err', 'text' => (string) ($featCfg['lock_message'] ?? 'Backup feature is disabled on your plan.')];
        header('Location: admin.php');
        exit;
    }
    $bData = $pdo ? admin_db_load($pdo) : [
        'members' => file_exists($memFile) ? (json_decode(file_get_contents($memFile) ?: '', true) ?: []) : [],
        'trainers' => file_exists($trnFile) ? (json_decode(file_get_contents($trnFile) ?: '', true) ?: []) : [],
        'leads' => file_exists($leadsFile) ? (json_decode(file_get_contents($leadsFile) ?: '', true) ?: []) : [],
        'plansList' => file_exists($plansFile) ? (json_decode(file_get_contents($plansFile) ?: '', true) ?: []) : [],
        'questions' => file_exists($qFile) ? (json_decode(file_get_contents($qFile) ?: '', true) ?: []) : [],
        'actLogs' => file_exists($actFile) ? (json_decode(file_get_contents($actFile) ?: '', true) ?: []) : [],
    ];
    $safeProfile = $siteProfile;
    unset($safeProfile['pass_hash']);
    $visBackup = file_exists($visFile) ? (file_get_contents($visFile) ?: '{}') : '{}';
    $dueFile = __DIR__ . '/data/due_notified.json';
    $dueBackup = file_exists($dueFile) ? (file_get_contents($dueFile) ?: '{}') : '{}';
    $stamp = date('Y-m-d_H-i');
    $bFiles = [
        'members.json' => json_encode($bData['members'] ?? [], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE),
        'trainers.json' => json_encode($bData['trainers'] ?? [], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE),
        'leads.json' => json_encode($bData['leads'] ?? [], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE),
        'plans.json' => json_encode($bData['plansList'] ?? [], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE),
        'profile.json' => json_encode($safeProfile, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE),
        'questions.json' => json_encode($bData['questions'] ?? [], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE),
        'activity.json' => json_encode($bData['actLogs'] ?? [], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE),
        'visitors.json' => $visBackup,
        'due_notified.json' => $dueBackup,
        'backup_info.txt' => "Fitz Techno Gym Backup\nGenerated: " . date('Y-m-d H:i:s')
            . "\nSource: " . ($pdo ? 'MySQL' : 'JSON')
            . "\nMembers: " . count($bData['members'] ?? [])
            . "\nTrainers: " . count($bData['trainers'] ?? [])
            . "\nLeads: " . count($bData['leads'] ?? []) . "\n",
    ];
    $zipData = '';
    $cd = '';
    $offset = 0;
    foreach ($bFiles as $name => $content) {
        $crc = crc32($content);
        $len = strlen($content);
        $nLen = strlen($name);
        $lfh = "\x50\x4b\x03\x04\x14\x00\x00\x00\x00\x00\x00\x00\x00\x00" . pack('V3v2', $crc, $len, $len, $nLen, 0) . $name . $content;
        $cd .= "\x50\x4b\x01\x02\x14\x00\x14\x00\x00\x00\x00\x00\x00\x00\x00\x00" . pack('V3v5V2', $crc, $len, $len, $nLen, 0, 0, 0, 0, 0, $offset) . $name;
        $zipData .= $lfh;
        $offset += strlen($lfh);
    }
    $eocd = "\x50\x4b\x05\x06\x00\x00\x00\x00" . pack('v2V2v', count($bFiles), count($bFiles), strlen($cd), $offset, 0);
    $zipBin = $zipData . $cd . $eocd;
    log_event('Admin', 'Download Backup', "Full data backup ($stamp.zip)");
    header('Content-Type: application/zip');
    header('Content-Disposition: attachment; filename="fitztechno_backup_' . $stamp . '.zip"');
    header('Content-Length: ' . strlen($zipBin));
    echo $zipBin;
    exit;
}

if ($authed && isset($_GET['export_full_report'])) {
    if (!feature_enabled('analytics', $featCfg)) {
        $_SESSION['flash_msg'] = ['type' => 'err', 'text' => (string) ($featCfg['lock_message'] ?? 'Analytics export is disabled on your plan.')];
        header('Location: admin.php');
        exit;
    }
    $expData = $pdo ? admin_db_load($pdo) : [
        'members' => file_exists($memFile) ? (json_decode(file_get_contents($memFile) ?: '', true) ?: []) : [],
        'trainers' => file_exists($trnFile) ? (json_decode(file_get_contents($trnFile) ?: '', true) ?: []) : [],
    ];
    $expMem = $expData['members'] ?? [];
    $expTrn = $expData['trainers'] ?? [];
    $todayExp = date('Y-m-d');
    log_event('Admin', 'Export Full Report', 'Downloaded Attendance, Salary & Fees XLSX');

    $xmlEsc = static fn(string $v): string => htmlspecialchars(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $v) ?? '', ENT_XML1 | ENT_QUOTES, 'UTF-8');
    $colName = static function (int $idx): string {
        $s = '';
        for ($i = $idx; $i >= 0; $i = intdiv($i, 26) - 1) {
            $s = chr(65 + ($i % 26)) . $s;
        }
        return $s;
    };
    $buildSheet = static function (array $rows) use ($xmlEsc, $colName): string {
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>';
        foreach ($rows as $rIdx => $row) {
            $rNum = $rIdx + 1;
            $xml .= '<row r="' . $rNum . '">';
            foreach (array_values($row) as $cIdx => $val) {
                $ref = $colName($cIdx) . $rNum;
                $sAttr = $rIdx === 0 ? ' s="1"' : '';
                if (is_int($val) || is_float($val)) {
                    $xml .= '<c r="' . $ref . '"' . $sAttr . '><v>' . $val . '</v></c>';
                } else {
                    $xml .= '<c r="' . $ref . '"' . $sAttr . ' t="inlineStr"><is><t>' . $xmlEsc((string) $val) . '</t></is></c>';
                }
            }
            $xml .= '</row>';
        }
        return $xml . '</sheetData></worksheet>';
    };

    $memCollExp = array_sum(array_map(fn($m) => (int) ($m['paid'] ?? 0), $expMem));
    $memDueExp = array_sum(array_map(fn($m) => max(0, (int) ($m['total'] ?? 0) - (int) ($m['paid'] ?? 0)), $expMem));
    $memPresExp = count(array_filter($expMem, fn($m) => in_array($todayExp, is_array($m['attendance'] ?? null) ? $m['attendance'] : [], true)));
    $trnSalExp = array_sum(array_map(fn($t) => (int) ($t['salary'] ?? 0), $expTrn));
    $trnPaidExp = array_sum(array_map(fn($t) => (int) ($t['paid_month'] ?? 0), $expTrn));
    $trnPresExp = count(array_filter($expTrn, fn($t) => in_array($todayExp, is_array($t['attendance'] ?? null) ? $t['attendance'] : [], true)));

    $summaryRows = [
        ['Fitz Techno Gym - Full Report', $todayExp],
        ['Total Members', count($expMem)],
        ['Members Present Today', $memPresExp],
        ['Member Fees Collected (INR)', $memCollExp],
        ['Member Fees Due (INR)', $memDueExp],
        ['Total Trainers', count($expTrn)],
        ['Trainers Present Today', $trnPresExp],
        ['Trainer Monthly Payroll (INR)', $trnSalExp],
        ['Trainer Salary Paid (INR)', $trnPaidExp],
        ['Trainer Salary Due (INR)', max(0, $trnSalExp - $trnPaidExp)],
        ['Net Cashflow (Collected - Salary Paid)', $memCollExp - $trnPaidExp],
    ];
    $memRows = [['Name', 'Phone', 'Plan', 'Join Date', 'Next Payment Date', 'Total Fee', 'Paid', 'Due', 'Present Today', 'Total Days Present', 'Attendance Dates']];
    foreach ($expMem as $em) {
        $tot = (int) ($em['total'] ?? 0);
        $paid = (int) ($em['paid'] ?? 0);
        $att = is_array($em['attendance'] ?? null) ? $em['attendance'] : [];
        $np = trim((string) ($em['end_date'] ?? ''));
        if ($np === '' && !empty($em['join_date'])) {
            $mos = preg_match('/(\d+)/', (string) ($em['plan'] ?? '1'), $pm) ? max(1, (int) $pm[1]) : 1;
            $np = date('Y-m-d', strtotime($em['join_date'] . " +{$mos} months"));
        }
        $memRows[] = [$em['name'] ?? '', $em['phone'] ?? '', $em['plan'] ?? '', $em['join_date'] ?? '', $np, $tot, $paid, max(0, $tot - $paid), in_array($todayExp, $att, true) ? 'Yes' : 'No', count($att), implode(', ', $att)];
    }
    $trnRows = [['Name', 'Role', 'Phone', 'Shift', 'Join Date', 'Next Salary Date', 'Monthly Salary', 'Paid This Month', 'Salary Due', 'Present Today', 'Total Days Present', 'Attendance Dates']];
    foreach ($expTrn as $et) {
        $sal = (int) ($et['salary'] ?? 0);
        $spaid = (int) ($et['paid_month'] ?? 0);
        $tatt = is_array($et['attendance'] ?? null) ? $et['attendance'] : [];
        $nsd = trim((string) ($et['next_salary_date'] ?? ''));
        if ($nsd === '' && !empty($et['join_date'])) {
            $nsd = date('Y-m-d', strtotime($et['join_date'] . ' +1 month'));
        }
        $trnRows[] = [$et['name'] ?? '', $et['role'] ?? '', $et['phone'] ?? '', $et['shift'] ?? '', $et['join_date'] ?? '', $nsd, $sal, $spaid, max(0, $sal - $spaid), in_array($todayExp, $tatt, true) ? 'Yes' : 'No', count($tatt), implode(', ', $tatt)];
    }

    $files = [
        '[Content_Types].xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.styles+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.worksheet+xml"/><Override PartName="/xl/worksheets/sheet2.xml" ContentType="application/vnd.openxmlformats-officedocument.worksheet+xml"/><Override PartName="/xl/worksheets/sheet3.xml" ContentType="application/vnd.openxmlformats-officedocument.worksheet+xml"/></Types>',
        '_rels/.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>',
        'xl/workbook.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Summary" sheetId="1" r:id="rId1"/><sheet name="Members" sheetId="2" r:id="rId2"/><sheet name="Trainers" sheetId="3" r:id="rId3"/></sheets></workbook>',
        'xl/_rels/workbook.xml.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet2.xml"/><Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet3.xml"/><Relationship Id="rId4" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>',
        'xl/styles.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts><fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills><borders count="1"><border/></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs><cellXfs count="2"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/></cellXfs></styleSheet>',
        'xl/worksheets/sheet1.xml' => $buildSheet($summaryRows),
        'xl/worksheets/sheet2.xml' => $buildSheet($memRows),
        'xl/worksheets/sheet3.xml' => $buildSheet($trnRows),
    ];

    $zipData = '';
    $cd = '';
    $offset = 0;
    foreach ($files as $name => $content) {
        $crc = crc32($content);
        $len = strlen($content);
        $nLen = strlen($name);
        $lfh = "\x50\x4b\x03\x04\x14\x00\x00\x00\x00\x00\x00\x00\x00\x00" . pack('V3v2', $crc, $len, $len, $nLen, 0) . $name . $content;
        $cd .= "\x50\x4b\x01\x02\x14\x00\x14\x00\x00\x00\x00\x00\x00\x00\x00\x00" . pack('V3v5V2', $crc, $len, $len, $nLen, 0, 0, 0, 0, 0, $offset) . $name;
        $zipData .= $lfh;
        $offset += strlen($lfh);
    }
    $eocd = "\x50\x4b\x05\x06\x00\x00\x00\x00" . pack('v2V2v', count($files), count($files), strlen($cd), $offset, 0);
    $xlsxBin = $zipData . $cd . $eocd;

    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="fitztechno_full_report_' . $todayExp . '.xlsx"');
    header('Content-Length: ' . strlen($xlsxBin));
    echo $xlsxBin;
    exit;
}

if ($authed && isset($_GET['export_leads'])) {
    if (!feature_enabled('leads', $featCfg)) {
        $_SESSION['flash_msg'] = ['type' => 'err', 'text' => (string) ($featCfg['lock_message'] ?? 'Leads export is disabled on your plan.')];
        header('Location: admin.php');
        exit;
    }
    $expLeads = $pdo ? (admin_db_load($pdo)['leads']) : (file_exists($leadsFile) ? (json_decode(file_get_contents($leadsFile) ?: '', true) ?: []) : []);
    log_event('Admin', 'Export Leads Report', 'Downloaded CSV (' . count($expLeads) . ' rows)');
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="fitztechno_leads_' . date('Y-m-d') . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['Date/Time', 'Type', 'Name', 'Phone', 'Email', 'Goal', 'Branch', 'Preferred Date', 'Shift', 'Note', 'Page', 'Device', 'IP', 'Visitor ID', 'Status']);
    foreach ($expLeads as $l) {
        fputcsv($out, [
            $l['created_at'] ?? '', $l['type'] ?? '', $l['name'] ?? '', $l['phone'] ?? '',
            $l['email'] ?? '', $l['goal'] ?? '', $l['branch'] ?? '', $l['date'] ?? '',
            $l['shift'] ?? '', $l['note'] ?? '', $l['page'] ?? '', $l['device'] ?? '',
            $l['ip'] ?? '', $l['vid'] ?? '', $l['status'] ?? 'New',
        ]);
    }
    fclose($out);
    exit;
}

if (!is_dir(__DIR__ . '/data')) {
    mkdir(__DIR__ . '/data', 0755, true);
}

function scan_media_files(): array {
    $images = [];
    $imgDir = __DIR__ . '/image';
    if (is_dir($imgDir)) {
        $all = scandir($imgDir) ?: [];
        sort($all);
        $prio = [];
        $rest = [];
        foreach ($all as $f) {
            if ($f === '.' || $f === '..' || !is_file($imgDir . '/' . $f) || str_starts_with($f, 'youtube_channel_')) continue;
            if (str_starts_with($f, 'gmaps_photo_') || str_starts_with($f, 'jd_menu_') || str_starts_with($f, '5bestincity_')) {
                $prio[] = $f;
            } else {
                $rest[] = $f;
            }
        }
        foreach (array_merge($prio, $rest) as $f) {
            $cat = 'workout';
            if (str_starts_with($f, 'gmaps_photo_')) $cat = 'floor';
            elseif (str_starts_with($f, 'jd_menu_') || str_starts_with($f, '5bestincity_')) $cat = 'highlights';
            elseif (str_starts_with($f, 'fitz-techno-gym-bhilai-gyms-') || str_starts_with($f, 'jd-Ott_')) $cat = 'community';
            $fpath = $imgDir . '/' . $f;
            $images[] = ['src' => 'image/' . $f, 'category' => $cat, 'name' => $f, 'size' => (int) filesize($fpath), 'mtime' => (int) (@filemtime($fpath) ?: time())];
        }
    }
    foreach (['womensday' => 'womensday', 'transformation' => 'transformation'] as $folder => $cat) {
        $d = __DIR__ . '/' . $folder;
        if (!is_dir($d)) continue;
        $files = scandir($d) ?: [];
        sort($files);
        foreach ($files as $f) {
            if ($f === '.' || $f === '..' || !is_file($d . '/' . $f)) continue;
            $fpath = $d . '/' . $f;
            $images[] = ['src' => $folder . '/' . $f, 'category' => $cat, 'name' => $f, 'size' => (int) filesize($fpath), 'mtime' => (int) (@filemtime($fpath) ?: time())];
        }
    }

    $videos = [];
    $vidDir = __DIR__ . '/video';
    if (is_dir($vidDir)) {
        $vfiles = scandir($vidDir) ?: [];
        sort($vfiles);
        foreach ($vfiles as $f) {
            if ($f === '.' || $f === '..' || !is_file($vidDir . '/' . $f)) continue;
            if (!preg_match('/\.(mp4|webm|mov)$/i', $f)) continue;
            $title = pathinfo($f, PATHINFO_FILENAME);
            if (str_starts_with($title, 'gmaps_video_')) {
                $parts = explode('_', $title);
                $title = 'Gym Tour & Floor Clip #' . end($parts);
            } elseif (str_contains($title, '[') && str_ends_with($title, ']')) {
                $title = trim(substr($title, 0, strrpos($title, '[')));
            }
            $tl = strtolower($title);
            $cat = str_starts_with($f, 'gmaps_video_') ? 'tour'
                : (preg_match('/cross\s?fit|battle rope|hi intensity|hybrid|snatch|burpee|metabolic/', $tl) ? 'crossfit'
                : (preg_match('/boxing|bee/', $tl) ? 'boxing' : 'strength'));
            $vpath = $vidDir . '/' . $f;
            $videos[] = ['file' => 'video/' . $f, 'title' => $title, 'category' => $cat, 'name' => $f, 'size' => (int) filesize($vpath), 'mtime' => (int) (@filemtime($vpath) ?: time())];
        }
    }
    return [$images, $videos];
}

function rebuild_media_manifest(): void {
    [$images, $videos] = scan_media_files();
    $imgOut = array_map(fn($x) => ['src' => $x['src'], 'category' => $x['category']], $images);
    $vidOut = array_map(fn($x) => ['file' => $x['file'], 'title' => $x['title'], 'category' => $x['category']], $videos);
    $js = "// Auto-generated from local image/, womensday/, transformation/, and video/ folders\n"
        . 'window.FITZ_IMAGES = ' . json_encode($imgOut, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . ";\n\n"
        . 'window.FITZ_VIDEOS = ' . json_encode($vidOut, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . ";\n";
    file_put_contents(__DIR__ . '/media-data.js', $js);
}

$mediaMsg = '';
if ($authed && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['media_action'])) {
    $ma = $_POST['media_action'];
    if ($ma === 'upload_image') {
        $errCode = (int) ($_FILES['media_file']['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($errCode !== UPLOAD_ERR_OK) {
            $_SESSION['flash_msg'] = ['type' => 'err', 'text' => 'Image upload failed (error code ' . $errCode . '). Max size: ' . ini_get('upload_max_filesize') . '.'];
        } else {
            $orig = $_FILES['media_file']['name'];
            $ext = strtolower(pathinfo($orig, PATHINFO_EXTENSION));
            if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
                $cat = (string) ($_POST['img_category'] ?? 'workout');
                $base = preg_replace('/[^a-zA-Z0-9_-]/', '-', pathinfo($orig, PATHINFO_FILENAME));
                $base = trim($base, '-') ?: ('gym-' . date('Ymd-His'));
                $destDir = __DIR__ . '/image';
                $prefix = '';
                if ($cat === 'transformation') {
                    $destDir = __DIR__ . '/transformation';
                } elseif ($cat === 'womensday') {
                    $destDir = __DIR__ . '/womensday';
                } elseif ($cat === 'floor') {
                    $prefix = 'gmaps_photo_';
                } elseif ($cat === 'community') {
                    $prefix = 'fitz-techno-gym-bhilai-gyms-';
                } else {
                    $prefix = 'fitz-techno-gym-';
                }
                if (!is_dir($destDir)) mkdir($destDir, 0755, true);
                $fname = ($prefix && !str_starts_with($base, $prefix) ? $prefix : '') . $base . '.' . $ext;
                if (file_exists($destDir . '/' . $fname)) {
                    $fname = ($prefix && !str_starts_with($base, $prefix) ? $prefix : '') . $base . '-' . substr(bin2hex(random_bytes(3)), 0, 5) . '.' . $ext;
                }
                if (move_uploaded_file($_FILES['media_file']['tmp_name'], $destDir . '/' . $fname)) {
                    rebuild_media_manifest();
                    log_event('Admin', 'Upload Image', $cat . ': ' . $fname);
                    $_SESSION['flash_msg'] = ['type' => 'ok', 'text' => 'Image uploaded: ' . $fname . ' (' . date('h:i A') . ' IST)'];
                } else {
                    $_SESSION['flash_msg'] = ['type' => 'err', 'text' => 'Could not save uploaded image. Check folder permissions.'];
                }
            } else {
                $_SESSION['flash_msg'] = ['type' => 'err', 'text' => 'Unsupported image type. Allowed: .jpg, .jpeg, .png, .webp'];
            }
        }
        header('Location: admin.php#media');
        exit;
    } elseif ($ma === 'upload_video') {
        $errCode = (int) ($_FILES['media_file']['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($errCode !== UPLOAD_ERR_OK) {
            $_SESSION['flash_msg'] = ['type' => 'err', 'text' => 'Video upload failed (error code ' . $errCode . '). Max size: ' . ini_get('upload_max_filesize') . '.'];
        } else {
            $orig = $_FILES['media_file']['name'];
            $ext = strtolower(pathinfo($orig, PATHINFO_EXTENSION));
            if (in_array($ext, ['mp4', 'webm', 'mov'], true)) {
                $titleIn = trim((string) ($_POST['vid_title'] ?? ''));
                $safeTitle = preg_replace('/[^a-zA-Z0-9 _-]/', '', $titleIn ?: pathinfo($orig, PATHINFO_FILENAME));
                $safeTitle = trim($safeTitle) ?: ('Gym Video ' . date('Ymd-His'));
                $destDir = __DIR__ . '/video';
                if (!is_dir($destDir)) mkdir($destDir, 0755, true);
                $fname = $safeTitle . '.' . $ext;
                if (file_exists($destDir . '/' . $fname)) {
                    $fname = $safeTitle . '-' . substr(bin2hex(random_bytes(3)), 0, 5) . '.' . $ext;
                }
                if (move_uploaded_file($_FILES['media_file']['tmp_name'], $destDir . '/' . $fname)) {
                    rebuild_media_manifest();
                    log_event('Admin', 'Upload Video', $fname);
                    $_SESSION['flash_msg'] = ['type' => 'ok', 'text' => 'Video uploaded: ' . $fname . ' (' . date('h:i A') . ' IST)'];
                } else {
                    $_SESSION['flash_msg'] = ['type' => 'err', 'text' => 'Could not save uploaded video. Check folder permissions.'];
                }
            } else {
                $_SESSION['flash_msg'] = ['type' => 'err', 'text' => 'Unsupported video type. Allowed: .mp4, .webm, .mov'];
            }
        }
        header('Location: admin.php#media');
        exit;
    } elseif ($ma === 'delete_media') {
        $rel = str_replace('\\', '/', (string) ($_POST['media_path'] ?? ''));
        if (preg_match('#^(image|womensday|transformation|video)/[^/]+$#', $rel) && !str_contains($rel, '..')) {
            $full = __DIR__ . '/' . $rel;
            if (is_file($full)) {
                unlink($full);
                rebuild_media_manifest();
                log_event('Admin', 'Delete Media', $rel);
                $_SESSION['flash_msg'] = ['type' => 'ok', 'text' => 'Deleted media: ' . $rel];
            }
        }
        header('Location: admin.php#media');
        exit;
    } elseif ($ma === 'delete_media_bulk' && !empty($_POST['media_paths']) && is_array($_POST['media_paths'])) {
        $deleted = 0;
        foreach ($_POST['media_paths'] as $rawPath) {
            $rel = str_replace('\\', '/', (string) $rawPath);
            if (preg_match('#^(image|womensday|transformation|video)/[^/]+$#', $rel) && !str_contains($rel, '..')) {
                $full = __DIR__ . '/' . $rel;
                if (is_file($full) && unlink($full)) {
                    $deleted++;
                }
            }
        }
        if ($deleted > 0) {
            rebuild_media_manifest();
            log_event('Admin', 'Bulk Delete Media', "Deleted {$deleted} file(s)");
            $_SESSION['flash_msg'] = ['type' => 'ok', 'text' => "Deleted {$deleted} selected media file(s)."];
        }
        header('Location: admin.php#media');
        exit;
    }
}
[$mediaImages, $mediaVideos] = scan_media_files();
usort($mediaImages, static fn(array $a, array $b): int => ($b['mtime'] ?? 0) <=> ($a['mtime'] ?? 0));
usort($mediaVideos, static fn(array $a, array $b): int => ($b['mtime'] ?? 0) <=> ($a['mtime'] ?? 0));
$reviewsPayload = $authed ? reviews_sync_if_due($siteProfile, false) : ['reviews' => []];

if ($authed && $pdo && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $redir = admin_db_handle_post($pdo);
    if ($redir !== null) {
        header('Location: ' . $redir);
        exit;
    }
}

if ($authed && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['trn_action'])) {
    $fp = fopen($trnFile, 'c+');
    if ($fp) {
        flock($fp, LOCK_EX);
        $tlist = json_decode(stream_get_contents($fp) ?: '', true);
        if (!is_array($tlist)) $tlist = [];
        $ta = $_POST['trn_action'];
        $clean = static fn(string $v, int $m = 100): string => mb_substr(trim($v), 0, $m);
        if ($ta === 'add_trn') {
            $tName = $clean((string) ($_POST['name'] ?? ''), 80);
            $sal = max(0, (int) ($_POST['salary'] ?? 0));
            $jd = $clean((string) ($_POST['join_date'] ?? date('Y-m-d')), 20) ?: date('Y-m-d');
            $nsd = $clean((string) ($_POST['next_salary_date'] ?? ''), 20) ?: date('Y-m-d', strtotime($jd . ' +1 month'));
            $tlist[] = [
                'id' => 't' . bin2hex(random_bytes(4)),
                'name' => $tName,
                'role' => $clean((string) ($_POST['role'] ?? 'Fitness Trainer'), 80),
                'phone' => norm_phone_10((string) ($_POST['phone'] ?? '')) ?: $clean((string) ($_POST['phone'] ?? ''), 30),
                'shift' => $clean((string) ($_POST['shift'] ?? 'Morning & Evening'), 50),
                'join_date' => $jd,
                'next_salary_date' => $nsd,
                'salary' => $sal,
                'paid_month' => 0,
                'payouts' => [],
                'attendance' => [],
            ];
            log_event('Admin', 'Add Trainer', "$tName · Salary ₹$sal · Next Salary $nsd");
            $_SESSION['flash_msg'] = ['type' => 'ok', 'text' => 'Trainer "' . $tName . '" added at ' . date('h:i A') . ' IST.'];
        } elseif ($ta === 'attend_trn' && isset($_POST['tid'])) {
            $today = date('Y-m-d');
            foreach ($tlist as &$t) {
                if (($t['id'] ?? '') === $_POST['tid']) {
                    $t['attendance'] = is_array($t['attendance'] ?? null) ? $t['attendance'] : [];
                    if (!in_array($today, $t['attendance'], true)) {
                        array_unshift($t['attendance'], $today);
                        log_event('Admin', 'Trainer Attendance', ($t['name'] ?? '') . " · $today");
                    }
                }
            }
            unset($t);
        } elseif ($ta === 'attend_selected_trn' && !empty($_POST['tids']) && is_array($_POST['tids'])) {
            $today = date('Y-m-d');
            $sel = array_map('strval', $_POST['tids']);
            $marked = 0;
            foreach ($tlist as &$t) {
                if (in_array((string) ($t['id'] ?? ''), $sel, true)) {
                    $t['attendance'] = is_array($t['attendance'] ?? null) ? $t['attendance'] : [];
                    if (!in_array($today, $t['attendance'], true)) {
                        array_unshift($t['attendance'], $today);
                        $marked++;
                    }
                }
            }
            unset($t);
            if ($marked > 0) log_event('Admin', 'Trainer Attendance', "Marked $marked selected trainer(s) present · $today");
        } elseif ($ta === 'attend_all_trn') {
            $today = date('Y-m-d');
            $marked = 0;
            foreach ($tlist as &$t) {
                $t['attendance'] = is_array($t['attendance'] ?? null) ? $t['attendance'] : [];
                if (!in_array($today, $t['attendance'], true)) {
                    array_unshift($t['attendance'], $today);
                    $marked++;
                }
            }
            unset($t);
            if ($marked > 0) log_event('Admin', 'Bulk Trainer Attendance', "Marked $marked trainer(s) present · $today");
        } elseif ($ta === 'pay_trn' && isset($_POST['tid'])) {
            $amt = max(0, (int) ($_POST['amount'] ?? 0));
            $mode = $clean((string) ($_POST['mode'] ?? 'UPI'), 20);
            foreach ($tlist as &$t) {
                if (($t['id'] ?? '') === $_POST['tid'] && $amt > 0) {
                    $t['paid_month'] = (int) ($t['paid_month'] ?? 0) + $amt;
                    $t['payouts'][] = ['date' => date('Y-m-d H:i'), 'amount' => $amt, 'mode' => $mode];
                    log_event('Admin', 'Trainer Salary Paid', ($t['name'] ?? '') . " · ₹$amt ($mode)");
                }
            }
            unset($t);
        } elseif ($ta === 'reset_sal' && isset($_POST['tid'])) {
            foreach ($tlist as &$t) {
                if (($t['id'] ?? '') === $_POST['tid']) {
                    $t['paid_month'] = 0;
                    $base = trim((string) ($t['next_salary_date'] ?? '')) ?: date('Y-m-d');
                    $t['next_salary_date'] = date('Y-m-d', strtotime($base . ' +1 month'));
                    log_event('Admin', 'Reset Monthly Salary', ($t['name'] ?? '') . ' · Next Salary ' . $t['next_salary_date']);
                    $_SESSION['flash_msg'] = ['type' => 'ok', 'text' => "Monthly salary reset (Next Salary: {$t['next_salary_date']}) at " . date('h:i A') . ' IST.'];
                }
            }
            unset($t);
        } elseif ($ta === 'import_trn_csv' && !empty($_FILES['trn_csv']['tmp_name'])) {
            $fh = fopen($_FILES['trn_csv']['tmp_name'], 'r');
            $added = 0;
            if ($fh) {
                $first = fgets($fh);
                $delim = ($first !== false && substr_count($first, "\t") > substr_count($first, ',')) ? "\t" : (($first !== false && substr_count($first, ';') > substr_count($first, ',')) ? ';' : ',');
                rewind($fh);
                $rowIdx = 0;
                while (($row = fgetcsv($fh, 0, $delim)) !== false) {
                    $rowIdx++;
                    if ($rowIdx === 1 && isset($row[0]) && stripos($row[0], 'name') !== false) continue;
                    $tName = $clean((string) ($row[0] ?? ''), 80);
                    $tPhone = norm_phone_10((string) ($row[2] ?? '')) ?: $clean((string) ($row[2] ?? ''), 30);
                    if ($tName === '' && $tPhone === '') continue;
                    $sal = max(0, (int) preg_replace('/\D/', '', (string) ($row[5] ?? '0')));
                    $spaid = max(0, (int) preg_replace('/\D/', '', (string) ($row[6] ?? '0')));
                    $jdate = $clean((string) ($row[4] ?? ''), 20) ?: date('Y-m-d');
                    $tlist[] = [
                        'id' => 't' . bin2hex(random_bytes(4)),
                        'name' => $tName ?: 'Trainer',
                        'role' => $clean((string) ($row[1] ?? 'Fitness Trainer'), 80) ?: 'Fitness Trainer',
                        'phone' => $tPhone,
                        'shift' => $clean((string) ($row[3] ?? 'Morning & Evening'), 50) ?: 'Morning & Evening',
                        'join_date' => $jdate,
                        'next_salary_date' => date('Y-m-d', strtotime($jdate . ' +1 month')),
                        'salary' => $sal,
                        'paid_month' => $spaid,
                        'payouts' => $spaid > 0 ? [['date' => $jdate, 'amount' => $spaid, 'mode' => 'Import']] : [],
                        'attendance' => [],
                    ];
                    $added++;
                }
                fclose($fh);
            }
            log_event('Admin', 'Trainer Excel/CSV Import', "Imported $added trainer(s)");
            $_SESSION['flash_msg'] = ['type' => $added > 0 ? 'ok' : 'err', 'text' => $added > 0 ? "Imported {$added} trainer(s) from CSV." : 'No valid trainer rows found in CSV.'];
        } elseif ($ta === 'edit_trn' && isset($_POST['tid'])) {
            foreach ($tlist as &$t) {
                if (($t['id'] ?? '') === $_POST['tid']) {
                    $t['name'] = $clean((string) ($_POST['name'] ?? ($t['name'] ?? '')), 80);
                    $t['role'] = $clean((string) ($_POST['role'] ?? ($t['role'] ?? '')), 80);
                    $t['phone'] = norm_phone_10((string) ($_POST['phone'] ?? '')) ?: $clean((string) ($_POST['phone'] ?? ($t['phone'] ?? '')), 30);
                    $t['shift'] = $clean((string) ($_POST['shift'] ?? ($t['shift'] ?? '')), 50);
                    $t['join_date'] = $clean((string) ($_POST['join_date'] ?? ($t['join_date'] ?? date('Y-m-d'))), 20);
                    $t['next_salary_date'] = $clean((string) ($_POST['next_salary_date'] ?? ''), 20) ?: date('Y-m-d', strtotime($t['join_date'] . ' +1 month'));
                    $t['salary'] = max(0, (int) ($_POST['salary'] ?? ($t['salary'] ?? 0)));
                    $t['paid_month'] = max(0, (int) ($_POST['paid_month'] ?? ($t['paid_month'] ?? 0)));
                    $t['updated_at'] = date('Y-m-d H:i:s');
                    log_event('Admin', 'Edit Trainer', ($t['name'] ?? '') . ' · Salary: ₹' . ($t['salary'] ?? 0));
                    $_SESSION['flash_msg'] = ['type' => 'ok', 'text' => 'Trainer "' . ($t['name'] ?? '') . '" updated at ' . date('h:i A') . ' IST.'];
                }
            }
            unset($t);
        } elseif ($ta === 'del_trn' && isset($_POST['tid'])) {
            $tlist = array_values(array_filter($tlist, fn($t) => ($t['id'] ?? '') !== $_POST['tid']));
            log_event('Admin', 'Delete Trainer', 'Removed trainer ID ' . $_POST['tid']);
        }
        ftruncate($fp, 0);
        rewind($fp);
        fwrite($fp, json_encode($tlist, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        flock($fp, LOCK_UN);
        fclose($fp);
    }
    header('Location: admin.php#trainers');
    exit;
}

if ($authed && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['mem_action'])) {
    $fp = fopen($memFile, 'c+');
    if ($fp) {
        flock($fp, LOCK_EX);
        $mlist = json_decode(stream_get_contents($fp) ?: '', true);
        if (!is_array($mlist)) $mlist = [];
        $ma = $_POST['mem_action'];
        $clean = static fn(string $v, int $m = 100): string => mb_substr(trim($v), 0, $m);
        if ($ma === 'add_mem') {
            $tot = max(0, (int) ($_POST['total'] ?? 0));
            $paid = max(0, (int) ($_POST['paid'] ?? 0));
            $mode = $clean((string) ($_POST['mode'] ?? 'UPI'), 20);
            $jdate = $clean((string) ($_POST['join_date'] ?? date('Y-m-d')), 20) ?: date('Y-m-d');
            $planName = $clean((string) ($_POST['plan'] ?? '1 Month'), 50);
            $months = preg_match('/(\d+)/', $planName, $mm) ? max(1, (int) $mm[1]) : 1;
            $edate = $clean((string) ($_POST['end_date'] ?? ''), 20) ?: date('Y-m-d', strtotime($jdate . " +$months months"));
            $mName = $clean((string) ($_POST['name'] ?? ''), 80);
            $mlist[] = [
                'id' => 'm' . bin2hex(random_bytes(4)),
                'name' => $mName,
                'phone' => $clean((string) ($_POST['phone'] ?? ''), 30),
                'email' => $clean((string) ($_POST['email'] ?? ''), 120),
                'plan' => $planName,
                'join_date' => $jdate,
                'end_date' => $edate,
                'total' => $tot,
                'paid' => $paid,
                'payments' => $paid > 0 ? [['date' => date('Y-m-d H:i'), 'amount' => $paid, 'mode' => $mode]] : [],
                'attendance' => [],
            ];
            log_event('Admin', 'Add Member', "$mName · Paid ₹$paid / ₹$tot");
        } elseif ($ma === 'import_csv' && !empty($_FILES['csv']['tmp_name'])) {
            $fh = fopen($_FILES['csv']['tmp_name'], 'r');
            $added = 0;
            if ($fh) {
                $rowIdx = 0;
                while (($row = fgetcsv($fh)) !== false) {
                    $rowIdx++;
                    if ($rowIdx === 1 && isset($row[0]) && stripos($row[0], 'name') !== false) continue;
                    $mName = $clean((string) ($row[0] ?? ''), 80);
                    $mPhone = norm_phone_10((string) ($row[1] ?? '')) ?: $clean((string) ($row[1] ?? ''), 30);
                    if ($mName === '' && $mPhone === '') continue;
                    $tot = max(0, (int) preg_replace('/\D/', '', (string) ($row[5] ?? '0')));
                    $paid = max(0, (int) preg_replace('/\D/', '', (string) ($row[6] ?? '0')));
                    $mode = $clean((string) ($row[7] ?? 'Cash'), 20) ?: 'Cash';
                    $jdate = $clean((string) ($row[4] ?? ''), 20) ?: date('Y-m-d');
                    $planIn = $clean((string) ($row[3] ?? '1 Month'), 50) ?: '1 Month';
                    $mos = preg_match('/(\d+)/', $planIn, $pm) ? max(1, (int) $pm[1]) : 1;
                    $edate = date('Y-m-d', strtotime($jdate . " +{$mos} months"));
                    $mlist[] = [
                        'id' => 'm' . bin2hex(random_bytes(4)),
                        'name' => $mName ?: 'Member',
                        'phone' => $mPhone,
                        'email' => $clean((string) ($row[2] ?? ''), 120),
                        'plan' => $planIn,
                        'join_date' => $jdate,
                        'end_date' => $edate,
                        'total' => $tot,
                        'paid' => $paid,
                        'payments' => $paid > 0 ? [['date' => $jdate, 'amount' => $paid, 'mode' => $mode]] : [],
                        'attendance' => [],
                    ];
                    $added++;
                }
                fclose($fh);
            }
            log_event('Admin', 'CSV Import', "Imported $added member(s)");
            $_SESSION['flash_msg'] = ['type' => $added > 0 ? 'ok' : 'err', 'text' => $added > 0 ? "Imported {$added} member(s) from CSV." : 'No valid member rows found in CSV.'];
        } elseif ($ma === 'pay_mem' && isset($_POST['mid'])) {
            $amt = max(0, (int) ($_POST['amount'] ?? 0));
            $mode = $clean((string) ($_POST['mode'] ?? 'UPI'), 20);
            foreach ($mlist as &$m) {
                if (($m['id'] ?? '') === $_POST['mid'] && $amt > 0) {
                    $m['paid'] = (int) ($m['paid'] ?? 0) + $amt;
                    $m['payments'][] = ['date' => date('Y-m-d H:i'), 'amount' => $amt, 'mode' => $mode];
                    log_event('Admin', 'Payment Recorded', ($m['name'] ?? '') . " · ₹$amt ($mode)");
                }
            }
            unset($m);
        } elseif ($ma === 'attend' && isset($_POST['mid'])) {
            $today = date('Y-m-d');
            foreach ($mlist as &$m) {
                if (($m['id'] ?? '') === $_POST['mid']) {
                    $m['attendance'] = is_array($m['attendance'] ?? null) ? $m['attendance'] : [];
                    if (!in_array($today, $m['attendance'], true)) {
                        array_unshift($m['attendance'], $today);
                        log_event('Admin', 'Attendance Marked', ($m['name'] ?? '') . " · $today");
                    }
                }
            }
            unset($m);
        } elseif ($ma === 'attend_selected_mem' && !empty($_POST['mids']) && is_array($_POST['mids'])) {
            $today = date('Y-m-d');
            $sel = array_map('strval', $_POST['mids']);
            $marked = 0;
            foreach ($mlist as &$m) {
                if (in_array((string) ($m['id'] ?? ''), $sel, true)) {
                    $m['attendance'] = is_array($m['attendance'] ?? null) ? $m['attendance'] : [];
                    if (!in_array($today, $m['attendance'], true)) {
                        array_unshift($m['attendance'], $today);
                        $marked++;
                    }
                }
            }
            unset($m);
            if ($marked > 0) log_event('Admin', 'Member Attendance', "Marked $marked selected member(s) present · $today");
        } elseif ($ma === 'attend_all_mem') {
            $today = date('Y-m-d');
            $marked = 0;
            foreach ($mlist as &$m) {
                $m['attendance'] = is_array($m['attendance'] ?? null) ? $m['attendance'] : [];
                if (!in_array($today, $m['attendance'], true)) {
                    array_unshift($m['attendance'], $today);
                    $marked++;
                }
            }
            unset($m);
            if ($marked > 0) log_event('Admin', 'Bulk Member Attendance', "Marked $marked member(s) present · $today");
        } elseif ($ma === 'edit_mem' && isset($_POST['mid'])) {
            foreach ($mlist as &$m) {
                if (($m['id'] ?? '') === $_POST['mid']) {
                    $m['name'] = $clean((string) ($_POST['name'] ?? ($m['name'] ?? '')), 80);
                    $m['phone'] = norm_phone_10((string) ($_POST['phone'] ?? '')) ?: $clean((string) ($_POST['phone'] ?? ($m['phone'] ?? '')), 30);
                    $m['email'] = $clean((string) ($_POST['email'] ?? ($m['email'] ?? '')), 120);
                    $m['plan'] = $clean((string) ($_POST['plan'] ?? ($m['plan'] ?? '1 Month')), 50);
                    $m['join_date'] = $clean((string) ($_POST['join_date'] ?? ($m['join_date'] ?? date('Y-m-d'))), 20);
                    $m['end_date'] = $clean((string) ($_POST['end_date'] ?? ($m['end_date'] ?? '')), 20);
                    $m['total'] = max(0, (int) ($_POST['total'] ?? ($m['total'] ?? 0)));
                    $m['paid'] = max(0, (int) ($_POST['paid'] ?? ($m['paid'] ?? 0)));
                    $m['updated_at'] = date('Y-m-d H:i:s');
                    log_event('Admin', 'Edit Member', ($m['name'] ?? '') . ' · Plan: ' . ($m['plan'] ?? '') . ' · Next Pay: ' . ($m['end_date'] ?? ''));
                    $_SESSION['flash_msg'] = ['type' => 'ok', 'text' => 'Member "' . ($m['name'] ?? '') . '" updated at ' . date('h:i A') . ' IST.'];
                }
            }
            unset($m);
        } elseif ($ma === 'del_mem' && isset($_POST['mid'])) {
            $mlist = array_values(array_filter($mlist, fn($m) => ($m['id'] ?? '') !== $_POST['mid']));
            log_event('Admin', 'Delete Member', 'Removed member ID ' . $_POST['mid']);
        }
        ftruncate($fp, 0);
        rewind($fp);
        fwrite($fp, json_encode($mlist, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        flock($fp, LOCK_UN);
        fclose($fp);
    }
    header('Location: admin.php#members');
    exit;
}

if ($authed && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['plan_action'])) {
    $fp = fopen($plansFile, 'c+');
    if ($fp) {
        flock($fp, LOCK_EX);
        $plist = json_decode(stream_get_contents($fp) ?: '', true);
        if (!is_array($plist)) $plist = [];
        $pa = $_POST['plan_action'];
        $clean = static fn(string $v, int $m = 120): string => mb_substr(trim($v), 0, $m);
        if ($pa === 'save' || $pa === 'add') {
            $feats = array_values(array_filter(array_map('trim', preg_split('/\r?\n/', (string) ($_POST['features'] ?? '')))));
            $item = [
                'id' => $pa === 'add' ? ('p' . bin2hex(random_bytes(3))) : $clean((string) ($_POST['pid'] ?? ''), 20),
                'title' => $clean((string) ($_POST['title'] ?? ''), 40),
                'price' => $clean((string) ($_POST['price'] ?? ''), 30),
                'subtitle' => $clean((string) ($_POST['subtitle'] ?? ''), 80),
                'badge' => $clean((string) ($_POST['badge'] ?? ''), 30),
                'best' => !empty($_POST['best']),
                'features' => $feats,
            ];
            if ($pa === 'add' && $item['title'] !== '' && $item['price'] !== '') {
                $plist[] = $item;
                log_event('Admin', 'Add Plan', $item['title'] . ' (' . $item['price'] . ')');
            } elseif ($pa === 'save') {
                foreach ($plist as &$p) {
                    if (($p['id'] ?? '') === $item['id']) { $p = $item; break; }
                }
                unset($p);
                log_event('Admin', 'Update Plan', $item['title'] . ' (' . $item['price'] . ')');
            }
        } elseif ($pa === 'del_plan' && isset($_POST['pid'])) {
            $plist = array_values(array_filter($plist, fn($p) => ($p['id'] ?? '') !== $_POST['pid']));
            log_event('Admin', 'Delete Plan', 'Removed plan ' . $_POST['pid']);
        }
        ftruncate($fp, 0);
        rewind($fp);
        fwrite($fp, json_encode($plist, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        flock($fp, LOCK_UN);
        fclose($fp);
    }
    header('Location: admin.php#rates');
    exit;
}

if ($authed && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['profile_action']) && $_POST['profile_action'] === 'save_profile') {
    $cleanP = static fn(string $v, int $m = 200): string => mb_substr(trim($v), 0, $m);
    $digits = preg_replace('/\D/', '', (string) ($_POST['phone'] ?? ''));
    if (strlen($digits) === 12 && str_starts_with($digits, '91')) $digits = substr($digits, 2);
    $phone10 = strlen($digits) === 10 ? $digits : ($siteProfile['phone'] ?? '7389977223');
    $updatedProfile = [
        'gym_name' => $cleanP((string) ($_POST['gym_name'] ?? 'Fitz Techno Gym'), 80) ?: 'Fitz Techno Gym',
        'owner_name' => $cleanP((string) ($_POST['owner_name'] ?? 'Coach Shyam'), 80) ?: 'Coach Shyam',
        'phone' => $phone10,
        'phone_display' => '+91 ' . substr($phone10, 0, 5) . ' ' . substr($phone10, 5),
        'whatsapp' => '91' . $phone10,
        'email' => $cleanP((string) ($_POST['email'] ?? ''), 120),
        'address' => $cleanP((string) ($_POST['address'] ?? ''), 250) ?: $siteProfile['address'],
        'short_address' => $cleanP((string) ($_POST['short_address'] ?? ''), 140) ?: $siteProfile['short_address'],
        'morning_hours' => $cleanP((string) ($_POST['morning_hours'] ?? ''), 80) ?: $siteProfile['morning_hours'],
        'evening_hours' => $cleanP((string) ($_POST['evening_hours'] ?? ''), 80) ?: $siteProfile['evening_hours'],
        'plus_code' => $cleanP((string) ($_POST['plus_code'] ?? ''), 80) ?: $siteProfile['plus_code'],
        'instagram' => $cleanP((string) ($_POST['instagram'] ?? ''), 200) ?: $siteProfile['instagram'],
        'youtube' => $cleanP((string) ($_POST['youtube'] ?? ''), 200) ?: $siteProfile['youtube'],
        'google_place_id' => $cleanP((string) ($_POST['google_place_id'] ?? ''), 120),
        'google_places_api_key' => trim((string) ($_POST['google_places_api_key'] ?? '')) !== ''
            ? $cleanP((string) $_POST['google_places_api_key'], 160)
            : (string) ($siteProfile['google_places_api_key'] ?? ''),
        'updated_at' => date('Y-m-d H:i:s'),
    ];
    if (!empty($siteProfile['pass_hash'])) {
        $updatedProfile['pass_hash'] = $siteProfile['pass_hash'];
    }
    $newPass = trim((string) ($_POST['new_pass'] ?? ''));
    if ($newPass !== '' && mb_strlen($newPass) >= 6) {
        $updatedProfile['pass_hash'] = password_hash($newPass, PASSWORD_DEFAULT);
    }
    $profJson = json_encode($updatedProfile, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    if ($pdo) {
        try {
            $pdo->prepare('INSERT INTO site_profile (id, data_json) VALUES (1, ?) ON DUPLICATE KEY UPDATE data_json = VALUES(data_json)')->execute([$profJson]);
        } catch (Throwable $e) {}
    }
    @file_put_contents($profileFile, $profJson);
    log_event('Admin', 'Update Profile', $updatedProfile['gym_name'] . ' · ' . $updatedProfile['phone_display']);
    $_SESSION['flash_msg'] = ['type' => 'ok', 'text' => 'Profile updated at ' . date('h:i A') . ' IST. Changes are live on the website.'];
    header('Location: admin.php#profile');
    exit;
}

if ($authed && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['review_action'])) {
    $ra = (string) $_POST['review_action'];
    $cleanR = static fn(string $v, int $m = 500): string => mb_substr(trim($v), 0, $m);
    if ($ra === 'sync_google') {
        $syncErr = null;
        $before = load_reviews_data()['last_updated'] ?? '';
        $synced = reviews_sync_if_due($siteProfile, true, $syncErr);
        if ($syncErr !== null) {
            $_SESSION['flash_msg'] = ['type' => 'err', 'text' => 'Google Reviews sync skipped: ' . $syncErr];
        } else {
            $_SESSION['flash_msg'] = ['type' => 'ok', 'text' => 'Google Reviews synced (' . count($synced['reviews'] ?? []) . ' reviews, ' . ($synced['rating'] ?? 4.8) . '★) at ' . date('h:i A') . ' IST.'];
        }
    } elseif ($ra === 'add_review') {
        $rvData = load_reviews_data();
        $author = $cleanR((string) ($_POST['author'] ?? ''), 80) ?: 'Gym Member';
        $text = $cleanR((string) ($_POST['text'] ?? ''), 500);
        if ($text !== '') {
            array_unshift($rvData['reviews'], [
                'id' => 'rev_' . bin2hex(random_bytes(4)),
                'author' => $author,
                'rating' => max(1, min(5, (int) ($_POST['rating'] ?? 5))),
                'source' => $cleanR((string) ($_POST['source'] ?? 'Google'), 40) ?: 'Google',
                'time_desc' => $cleanR((string) ($_POST['time_desc'] ?? date('d M Y')), 40) ?: date('d M Y'),
                'text' => $text,
            ]);
            $rvData['last_updated'] = date('Y-m-d H:i:s');
            save_reviews_data($rvData);
            log_event('Admin', 'Add Review', $author . ' (' . ($rvData['reviews'][0]['source'] ?? 'Google') . ')');
            $_SESSION['flash_msg'] = ['type' => 'ok', 'text' => 'Real review from "' . $author . '" added to reviews.html at ' . date('h:i A') . ' IST.'];
        }
    } elseif ($ra === 'del_review' && isset($_POST['rid'])) {
        $rvData = load_reviews_data();
        $rvData['reviews'] = array_values(array_filter($rvData['reviews'] ?? [], fn($r) => (string) ($r['id'] ?? '') !== (string) $_POST['rid']));
        $rvData['last_updated'] = date('Y-m-d H:i:s');
        save_reviews_data($rvData);
        log_event('Admin', 'Delete Review', 'Removed review ID ' . $_POST['rid']);
        $_SESSION['flash_msg'] = ['type' => 'ok', 'text' => 'Review removed.'];
    }
    header('Location: admin.php#profile');
    exit;
}

if ($authed && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'], $_POST['id'])) {
    $fp = fopen($leadsFile, 'c+');
    if ($fp) {
        flock($fp, LOCK_EX);
        $list = json_decode(stream_get_contents($fp) ?: '', true);
        if (is_array($list)) {
            if ($_POST['action'] === 'done') {
                foreach ($list as &$item) {
                    if (($item['id'] ?? '') === $_POST['id']) {
                        $curSt = (string) ($item['status'] ?? 'New');
                        $item['status'] = ($curSt === 'Contacted') ? 'New' : 'Contacted';
                    }
                }
                unset($item);
            } elseif ($_POST['action'] === 'del') {
                $list = array_values(array_filter($list, fn($i) => ($i['id'] ?? '') !== $_POST['id']));
            }
            ftruncate($fp, 0);
            rewind($fp);
            fwrite($fp, json_encode($list, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        }
        flock($fp, LOCK_UN);
        fclose($fp);
    }
    header('Location: admin.php#leads');
    exit;
}

$todayDate = date('Y-m-d');
if ($authed && $pdo) {
    extract(admin_db_load($pdo));
} else {
$leads = $authed && file_exists($leadsFile) ? (json_decode(file_get_contents($leadsFile) ?: '', true) ?: []) : [];
$plansList = $authed && file_exists($plansFile) ? (json_decode(file_get_contents($plansFile) ?: '', true) ?: []) : [];
$questions = $authed && file_exists($qFile) ? (json_decode(file_get_contents($qFile) ?: '', true) ?: []) : [];
$members = $authed && file_exists($memFile) ? (json_decode(file_get_contents($memFile) ?: '', true) ?: []) : [];
$actLogs = $authed && file_exists($actFile) ? (json_decode(file_get_contents($actFile) ?: '', true) ?: []) : [];
$trainers = $authed && file_exists($trnFile) ? (json_decode(file_get_contents($trnFile) ?: '', true) ?: []) : [];
$vis = $authed && file_exists($visFile) ? (json_decode(file_get_contents($visFile) ?: '', true) ?: []) : [];

$unique = (int) ($vis['count'] ?? 0);
$views = (int) ($vis['views'] ?? 0);
$pages = is_array($vis['pages'] ?? null) ? $vis['pages'] : [];
arsort($pages);
$devices = is_array($vis['devices'] ?? null) ? $vis['devices'] : ['Mobile' => 0, 'Desktop' => 0];
$profiles = is_array($vis['profiles'] ?? null) ? array_reverse($vis['profiles']) : [];
}
$trnPresent = count(array_filter($trainers, fn($t) => in_array($todayDate, $t['attendance'] ?? [], true)));
$trnSalTotal = array_sum(array_map(fn($t) => (int) ($t['salary'] ?? 0), $trainers));
$trnSalPaid = array_sum(array_map(fn($t) => (int) ($t['paid_month'] ?? 0), $trainers));
$trnSalDue = max(0, $trnSalTotal - $trnSalPaid);
$memCollected = array_sum(array_map(fn($m) => (int) ($m['paid'] ?? 0), $members));
$memDue = array_sum(array_map(fn($m) => max(0, (int) ($m['total'] ?? 0) - (int) ($m['paid'] ?? 0)), $members));
$memPresent = count(array_filter($members, fn($m) => in_array($todayDate, $m['attendance'] ?? [], true)));
$memTotalFee = $memCollected + $memDue;
$collRate = $memTotalFee > 0 ? round($memCollected / $memTotalFee * 100) : 100;
$pagesPerVis = $unique > 0 ? round($views / $unique, 1) : 0;
$qAnswered = count(array_filter($questions, fn($q) => !empty($q['matched'])));
$qRate = count($questions) > 0 ? round($qAnswered / count($questions) * 100) : 100;
$planCounts = [];
foreach ($members as $m) {
    $pl = trim((string) ($m['plan'] ?? 'Other')) ?: 'Other';
    $planCounts[$pl] = ($planCounts[$pl] ?? 0) + 1;
}
arsort($planCounts);
$unmatchedQ = array_filter($questions, fn($q) => empty($q['matched']));
$vidInfo = [];
foreach ($leads as $l) {
    if (!empty($l['vid']) && (!empty($l['name']) || !empty($l['email']) || !empty($l['phone']))) {
        $vidInfo[$l['vid']] = trim(($l['name'] ?? '') . ' · ' . ($l['email'] ?: ($l['phone'] ?? '')), ' ·');
    }
}
$topQ = [];
foreach ($questions as $qItem) {
    $qt = strtolower(trim((string) ($qItem['question'] ?? '')));
    if ($qt !== '') $topQ[$qt] = ($topQ[$qt] ?? 0) + 1;
}
arsort($topQ);
$newLeads = count(array_filter($leads, fn($l) => ($l['status'] ?? 'New') === 'New'));
$dueAlertMembers = [];
foreach ($members as $dm) {
    $np = trim((string) ($dm['end_date'] ?? ''));
    if ($np === '' && !empty($dm['join_date'])) {
        $mos = preg_match('/(\d+)/', (string) ($dm['plan'] ?? '1'), $pm) ? max(1, (int) $pm[1]) : 1;
        $np = date('Y-m-d', strtotime($dm['join_date'] . " +{$mos} months"));
    }
    $dAmt = max(0, (int) ($dm['total'] ?? 0) - (int) ($dm['paid'] ?? 0));
    if ($np !== '' && $np <= $todayDate) {
        $dueAlertMembers[] = ['m' => $dm, 'next' => $np, 'due' => $dAmt];
    }
}
$dueAlertTrainers = [];
$todayMidnightTs = strtotime($todayDate . ' 00:00:00');
foreach ($trainers as $dt) {
    $nsd = trim((string) ($dt['next_salary_date'] ?? ''));
    if ($nsd === '' && !empty($dt['join_date'])) {
        $nsd = date('Y-m-d', strtotime($dt['join_date'] . ' +1 month'));
    }
    $tSal = (int) ($dt['salary'] ?? 0);
    $tPaid = (int) ($dt['paid_month'] ?? 0);
    $tDue = max(0, $tSal - $tPaid);
    $daysLeft = $nsd !== '' ? (int) floor((strtotime($nsd . ' 00:00:00') - $todayMidnightTs) / 86400) : 999;
    if ($tSal > 0 && $daysLeft <= 1) {
        $dueAlertTrainers[] = ['t' => $dt, 'next' => $nsd, 'due' => $tDue, 'days_left' => $daysLeft];
    }
}
$totalDueAlerts = count($dueAlertMembers) + count($dueAlertTrainers);
if ($authed && $totalDueAlerts > 0) {
    $notifiedFile = __DIR__ . '/data/due_notified.json';
    $notifiedMap = file_exists($notifiedFile) ? (json_decode(file_get_contents($notifiedFile) ?: '', true) ?: []) : [];
    $newlyDueNames = [];
    foreach ($dueAlertMembers as $da) {
        $k = ($da['m']['id'] ?? '') . '_' . $todayDate;
        if (empty($notifiedMap[$k])) {
            $notifiedMap[$k] = date('Y-m-d H:i:s');
            $newlyDueNames[] = ($da['m']['name'] ?? 'Member') . ' (' . ($da['m']['phone'] ?? '') . ')';
        }
    }
    foreach ($dueAlertTrainers as $taItem) {
        $k = 'trn_' . ($taItem['t']['id'] ?? '') . '_' . $todayDate;
        if (empty($notifiedMap[$k])) {
            $notifiedMap[$k] = date('Y-m-d H:i:s');
            $newlyDueNames[] = 'Trainer ' . ($taItem['t']['name'] ?? 'Trainer') . ' (Salary: ' . $taItem['next'] . ')';
        }
    }
    if ($newlyDueNames) {
        @file_put_contents($notifiedFile, json_encode($notifiedMap, JSON_PRETTY_PRINT));
        log_event('System', 'Payment Due Alert', 'Due/upcoming alerts: ' . implode(', ', $newlyDueNames));
    }
}
$adminSummaryLines = array_merge(
    array_map(fn($da) => '[Member] ' . ($da['m']['name'] ?? '') . ' (' . ($da['m']['phone'] ?? '') . ') - Next Pay: ' . $da['next'] . ($da['due'] > 0 ? ' · Due ₹' . $da['due'] : ''), $dueAlertMembers),
    array_map(fn($taItem) => '[Trainer Salary] ' . ($taItem['t']['name'] ?? '') . ' (' . ($taItem['t']['phone'] ?? '') . ') - Salary Date: ' . $taItem['next'] . ($taItem['due'] > 0 ? ' · Due ₹' . $taItem['due'] : ''), $dueAlertTrainers)
);
$adminWaMsg = "{$siteProfile['gym_name']} Payment & Salary Due Alert ({$todayDate}):\n" . implode("\n", $adminSummaryLines);
if ($authed && empty($plansList)) {
    $defaultFitzPlans = [
        ['id' => 'p1', 'title' => 'Monthly', 'price' => '₹1,000–1,500+', 'subtitle' => '/ mo (est.)', 'badge' => 'Flexible', 'best' => false, 'features' => ['Full AC unisex floor access', 'Strength & cardio equipment', 'General floor trainer guidance', 'Morning & evening shift access']],
        ['id' => 'p3', 'title' => 'Quarterly (3 Months)', 'price' => 'Save on Monthly', 'subtitle' => 'rate', 'badge' => 'Popular', 'best' => true, 'features' => ['All Monthly plan benefits', 'Lower effective monthly cost', 'Structured workout split', 'General nutrition guidance']],
        ['id' => 'p6', 'title' => 'Half-Yearly (6 Months)', 'price' => 'Better Value', 'subtitle' => '/ 6 mo', 'badge' => 'Commitment', 'best' => false, 'features' => ['All Quarterly benefits', 'CrossFit, HIIT & boxing access', 'Progress & form check-ins', 'Seasonal offer eligibility']],
        ['id' => 'p12', 'title' => 'Annual (12 Months)', 'price' => 'Lowest Effective', 'subtitle' => 'monthly rate', 'badge' => 'Best Value', 'best' => false, 'features' => ['Full-year uninterrupted access', 'Best per-month savings', 'All floor & functional zones', 'Priority seasonal discounts']],
    ];
    if ($pdo) {
        try {
            $insP = $pdo->prepare('INSERT IGNORE INTO plans (id,title,price,subtitle,badge,is_best,features_json,sort_order) VALUES (?,?,?,?,?,?,?,?)');
            foreach ($defaultFitzPlans as $idxP => $dp) {
                $insP->execute([$dp['id'], $dp['title'], $dp['price'], $dp['subtitle'], $dp['badge'], $dp['best'] ? 1 : 0, json_encode($dp['features'], JSON_UNESCAPED_UNICODE), $idxP]);
            }
        } catch (Throwable $ex) {}
    } else {
        @file_put_contents($plansFile, json_encode($defaultFitzPlans, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    }
    $plansList = $defaultFitzPlans;
}
$e = static fn(string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="robots" content="noindex, nofollow">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Owner Dashboard | Fitz Techno Gym Bhilai</title>
<link rel="icon" type="image/jpeg" href="image/fitz-techno-gym-smriti-nagar-bhilai-gyms-6z7p33gr7i.jpg">
<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Space+Grotesk:wght@600;700&display=swap" rel="stylesheet">
<style>
:root{
  --bg:#F1F5F9;--side:linear-gradient(180deg,#1E1B4B 0%,#312E81 100%);
  --card:#FFFFFF;--ink:#0F172A;--mute:#64748B;--line:#E2E8F0;
  --indigo:#e84e1b;--teal:#e84e1b;--orange:#EA580C;--emerald:#059669;--rose:#E11D48;
}
*{box-sizing:border-box;margin:0;padding:0}
body{background:var(--bg);color:var(--ink);font-family:"DM Sans",system-ui,sans-serif;line-height:1.5;min-height:100vh}
h1,h2,h3,.kpi b{font-family:"Space Grotesk",sans-serif;letter-spacing:-.02em}
a{color:var(--indigo);text-decoration:none}

/* login */
.login{max-width:400px;margin:12vh auto;background:var(--card);border:1px solid var(--line);border-radius:20px;padding:34px;display:grid;gap:14px;box-shadow:0 20px 50px rgba(30,27,75,.08)}
.login input{width:100%;background:#F8FAFC;border:1.5px solid var(--line);border-radius:10px;padding:12px 14px;color:var(--ink);font:inherit}
.login input:focus{outline:none;border-color:var(--indigo)}
.err{color:var(--rose);font-size:.88rem}
.btn{display:inline-flex;align-items:center;justify-content:center;gap:6px;padding:10px 18px;border-radius:10px;background:linear-gradient(135deg,#e84e1b,#f97316);color:#FFF;font-weight:600;font-size:.8rem;border:0;cursor:pointer;letter-spacing:.02em;box-shadow:0 6px 18px rgba(232,78,27,.22);transition:transform .2s,box-shadow .2s}
.btn:hover{transform:translateY(-1px);box-shadow:0 8px 22px rgba(232,78,27,.32)}
.btn.ghost{background:#FFF;color:var(--ink);border:1.5px solid var(--line);box-shadow:none}
.btn.ghost:hover{border-color:var(--indigo);color:var(--indigo)}
.live-clock-wrap{display:inline-flex;align-items:center;gap:5px;font-size:.75rem;font-weight:600;margin-top:4px;font-variant-numeric:tabular-nums}
.live-clock-svg{flex:0 0 auto;animation:clockPulse 2s ease-in-out infinite}
.live-clock-hand{transform-origin:12px 12px;animation:clockSpin 8s linear infinite}
@keyframes clockPulse{0%,100%{transform:scale(1)}50%{transform:scale(1.1)}}
@keyframes clockSpin{from{transform:rotate(0deg)}to{transform:rotate(360deg)}}
.wa-notify-btn{border:2.5px solid transparent!important;background:linear-gradient(var(--wa-bg,#FFF),var(--wa-bg,#FFF)) padding-box,conic-gradient(from -90deg,var(--wa-ring,#25D366) calc(var(--wa-pct,100)*1%),#EF4444 0) border-box!important;transition:box-shadow .25s}
.wa-border-calm{--wa-ring:#25D366;animation:waBorderCalm 3s ease-in-out infinite}
.wa-border-soon{--wa-ring:#F59E0B;animation:waBorderSoon 1.6s ease-in-out infinite}
.wa-border-urgent{--wa-ring:#EF4444;animation:waBorderUrgent .9s ease-in-out infinite}
@keyframes waBorderCalm{0%,100%{box-shadow:0 0 0 0 rgba(37,211,102,.3)}50%{box-shadow:0 0 0 4px rgba(37,211,102,.15)}}
@keyframes waBorderSoon{0%,100%{box-shadow:0 0 0 0 rgba(245,158,11,.4)}50%{box-shadow:0 0 0 5px rgba(245,158,11,.2)}}
@keyframes waBorderUrgent{0%,100%{box-shadow:0 0 0 0 rgba(239,68,68,.55)}50%{box-shadow:0 0 0 6px rgba(239,68,68,.25)}}
.multi-dd{position:relative;display:inline-block}
.multi-dd summary{list-style:none;cursor:pointer;padding:7px 12px;border:1.5px solid var(--line);border-radius:10px;background:#FFF;font-size:.82rem;font-weight:600;color:var(--ink);min-width:220px;display:flex;align-items:center;justify-content:space-between;gap:8px}
.multi-dd summary::-webkit-details-marker{display:none}
.multi-dd[open] summary{border-color:var(--indigo)}
.multi-dd-menu{position:absolute;top:calc(100% + 6px);left:0;z-index:60;background:#FFF;border:1.5px solid var(--line);border-radius:12px;box-shadow:0 14px 36px rgba(15,23,42,.14);min-width:260px;max-height:240px;overflow-y:auto;padding:6px;display:grid;gap:2px}
.multi-dd-item{display:flex;align-items:center;gap:8px;padding:6px 8px;border-radius:8px;font-size:.8rem;cursor:pointer}
.multi-dd-item:hover{background:#F8FAFC}
.multi-dd-item.done{opacity:.6;cursor:default}
.att-cal-grid{display:grid;grid-template-columns:repeat(7,1fr);gap:6px;margin-top:10px}
.att-cal-hdr{text-align:center;font-size:.7rem;font-weight:700;color:var(--mute);padding-bottom:4px}
.att-day{border-radius:8px;padding:7px 4px;text-align:center;font-size:.78rem;font-weight:600;border:1px solid var(--line)}
.att-day.present{background:#ECFDF5;color:#047857;border-color:#6EE7B7}
.att-day.absent{background:#FEF2F2;color:#B91C1C;border-color:#FECACA}
.att-day.off{background:#F8FAFC;color:#94A3B8;border-color:#E2E8F0}
.att-day.today{box-shadow:0 0 0 2px #e84e1b}
.subtabs{display:flex;gap:10px;flex-wrap:wrap;margin-bottom:18px;padding-bottom:14px;border-bottom:2px solid var(--line)}
.subtab-btn{display:inline-flex;align-items:center;gap:7px;padding:9px 15px;border-radius:10px;border:1.5px solid transparent;font:600 .8rem "DM Sans",sans-serif;cursor:pointer;transition:transform .2s ease,box-shadow .2s ease,background .2s ease}
.subtab-btn:hover{transform:translateY(-1px)}
.subtab-btn[data-subtab="traffic"]{background:#EEF2FF;color:#4338CA;border-color:#C7D2FE}
.subtab-btn[data-subtab="members_report"]{background:#ECFDF5;color:#047857;border-color:#A7F3D0}
.subtab-btn[data-subtab="trainers_report"]{background:#FFF7ED;color:#C2410C;border-color:#FED7AA}
.subtab-btn[data-subtab="gaps"]{background:#FFF1F2;color:#BE123C;border-color:#FECDD3}
.subtab-btn.on{transform:scale(1.06);color:#FFF!important;border-color:transparent!important;box-shadow:0 8px 20px rgba(15,23,42,.18)}
.subtab-btn[data-subtab="traffic"].on{background:linear-gradient(135deg,#4F46E5,#6366F1)}
.subtab-btn[data-subtab="members_report"].on{background:linear-gradient(135deg,#059669,#10B981)}
.subtab-btn[data-subtab="trainers_report"].on{background:linear-gradient(135deg,#e84e1b,#f97316)}
.subtab-btn[data-subtab="gaps"].on{background:linear-gradient(135deg,#E11D48,#F43F5E)}
.subtab-panel{display:none}
.subtab-panel.on{display:block}
@media print{.subtab-panel{display:block!important}}

/* app shell */
.app{display:grid;grid-template-columns:260px 1fr;min-height:100vh}
.side{background:var(--side);color:#E2E8F0;padding:24px 16px;display:flex;flex-direction:column;gap:22px;position:sticky;top:0;height:100vh}
.brand{display:flex;align-items:center;gap:10px;padding:4px 8px}
.brand img{width:30px;height:30px}
.brand span{font-family:"Space Grotesk",sans-serif;font-weight:700;font-size:1.1rem;color:#FFF}
.brand span i{font-style:normal;color:#38BDF8;margin-left:4px}
.tiles{display:grid;gap:6px}
.tile{display:flex;align-items:center;gap:11px;width:100%;padding:12px 14px;border-radius:12px;border:0;background:transparent;color:#CBD5E1;font:600 .88rem "DM Sans",sans-serif;cursor:pointer;text-align:left;transition:.2s}
.tile svg{flex:0 0 auto;opacity:.85}
.tile:hover{background:rgba(255,255,255,.1);color:#FFF}
.tile.on{background:linear-gradient(135deg,#f97316,#e84e1b);color:#FFF;box-shadow:0 8px 20px rgba(232,78,27,.28)}
.tile .cnt{margin-left:auto;background:rgba(255,255,255,.16);color:#FFF;font-size:.72rem;padding:2px 8px;border-radius:999px}
.tile.on .cnt{background:#FFF;color:#1E1B4B}
.side-foot{margin-top:auto;display:grid;gap:8px;padding-top:16px;border-top:1px solid rgba(255,255,255,.14)}
.side-foot .btn.ghost{background:rgba(255,255,255,.08);color:#FFF;border-color:rgba(255,255,255,.2)}
.side-foot .btn.ghost:hover{background:#FFF;color:#1E1B4B}

/* main workspace */
.main{padding:26px 3vw 50px;min-width:0}
.topbar{display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;margin-bottom:24px;padding-bottom:16px;border-bottom:1px solid var(--line)}
.topbar h1{font-size:1.6rem;color:var(--ink)}
.topbar small{color:var(--mute);display:block;font-size:.84rem}
.tab{display:none}.tab.on{display:block;animation:fade .25s both}
@keyframes fade{from{opacity:0;transform:translateY(6px)}}

.kpis{display:grid;grid-template-columns:repeat(4,1fr);gap:16px;margin-bottom:22px}
.kpi{background:var(--card);border:1px solid var(--line);border-radius:16px;padding:20px;border-top:4px solid var(--indigo);box-shadow:0 6px 20px rgba(15,23,42,.04)}
.kpi:nth-child(2){border-top-color:var(--teal)}.kpi:nth-child(2) b{color:var(--teal)}
.kpi:nth-child(3){border-top-color:var(--orange)}.kpi:nth-child(3) b{color:var(--orange)}
.kpi:nth-child(4){border-top-color:var(--emerald)}.kpi:nth-child(4) b{color:var(--emerald)}
.kpi small{color:var(--mute);font-size:.74rem;font-weight:600;text-transform:uppercase;letter-spacing:.06em;display:block;margin-bottom:6px}
.kpi b{font-size:2.1rem;color:var(--indigo)}

.two-col{display:grid;grid-template-columns:1.5fr 1fr;gap:18px;align-items:start}
.grid2{display:grid;grid-template-columns:1fr 1fr;gap:18px;align-items:start}
.panel,.card{background:var(--card);border:1px solid var(--line);border-radius:16px;padding:22px;overflow-x:auto;margin-bottom:18px;box-shadow:0 6px 20px rgba(15,23,42,.04);min-width:0}
.panel h2,.card h3{font-size:1.15rem;margin-bottom:14px;color:var(--ink)}
table{width:100%;border-collapse:collapse;font-size:.87rem}
th,td{padding:12px 10px;text-align:left;border-bottom:1px solid var(--line);vertical-align:top}
th{color:var(--mute);font-size:.72rem;font-weight:700;text-transform:uppercase;letter-spacing:.06em;background:#F8FAFC}
.pill{display:inline-block;padding:3px 10px;border-radius:999px;font-size:.72rem;font-weight:700}
.pill.new{background:#FFF7ED;color:#C2410C;border:1px solid #FDBA74}
.pill.done{background:#ECFDF5;color:#047857;border:1px solid #6EE7B7}
.acts{display:flex;gap:6px;flex-wrap:wrap}
.acts button,.acts a{padding:5px 10px;border-radius:8px;font-size:.74rem;font-weight:600;border:1px solid var(--line);background:#F8FAFC;color:var(--ink);cursor:pointer}
.acts a:hover,.acts button:hover{border-color:var(--indigo);color:var(--indigo);background:#fff7ed}
.bar-list{display:grid;gap:10px}
.bar-row{display:flex;justify-content:space-between;font-size:.86rem;padding:10px 12px;background:#F8FAFC;border-radius:10px;border:1px solid var(--line)}
.bar-row b{color:var(--indigo)}

.rate-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(250px,1fr));gap:14px;margin-bottom:22px}
.rate-card{background:#F8FAFC;border:1px solid var(--line);border-radius:14px;padding:16px;display:grid;gap:8px}
.rate-card label,.add-form label{font-size:.74rem;font-weight:600;color:var(--mute);display:block}
.rate-card input,.rate-card textarea,.add-form input,.add-form select,.add-form textarea{width:100%;margin-top:4px;background:#FFF;border:1px solid var(--line);border-radius:8px;padding:8px 10px;color:var(--ink);font:inherit;font-size:.88rem}
.add-form{background:#fff7ed;border:1px solid #fed7aa;border-radius:14px;padding:16px;display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:10px;align-items:end}
.prog{height:8px;background:#E2E8F0;border-radius:999px;overflow:hidden;margin-top:6px}
.prog i{display:block;height:100%;background:linear-gradient(90deg,#e84e1b,#f97316);border-radius:999px}
@media print{.side,.topbar .acts,.no-print{display:none!important}.app{display:block}.main{padding:0}.panel,.kpi{box-shadow:none;break-inside:avoid}}

@media(max-width:960px){
  .app{grid-template-columns:minmax(0,1fr)}
  .side{position:static;height:auto;padding:14px;min-width:0;max-width:100%}
  .main{padding:18px 14px 40px;min-width:0;max-width:100%;overflow-x:hidden}
  .tiles{display:flex;flex-wrap:wrap;gap:6px;padding-bottom:4px}
  .tile{flex:0 1 auto;width:auto;padding:8px 11px;font-size:.78rem;white-space:nowrap}
  .side-foot{flex-direction:row;display:flex;padding-top:10px}
  .kpis{grid-template-columns:1fr 1fr}
  .two-col,.grid2{grid-template-columns:1fr}
  .panel,.card{padding:16px}
}
</style>
</head>
<body>
<?php if (!$authed): ?>
  <form class="login" method="post"><?= $csrfInput ?>
    <h2>FITZ TECHNO <span style="color:#e84e1b">ADMIN</span></h2>
    <p style="color:var(--mute);font-size:.88rem">Enter owner password to open your dashboard.</p>
    <input type="password" name="pass" placeholder="Password" required autofocus>
    <?php if ($loginErr): ?><p class="err"><?= $e($loginErr) ?></p><?php endif; ?>
    <button class="btn" type="submit">Unlock Dashboard</button>
    <a href="index.html" style="font-size:.82rem;color:var(--mute);text-align:center">← Back to Website</a>
  </form>
<?php else: ?>
<div class="app">
  <aside class="side">
    <div class="brand">
      <img src="image/fitz-techno-gym-smriti-nagar-bhilai-gyms-6z7p33gr7i.jpg" alt="">
      <span><?= $e(strtoupper($siteProfile['gym_name'])) ?></span>
      <button type="button" id="dueBellBtn" title="Payment Due Notifications" aria-label="Payment Due Notifications" style="margin-left:auto;position:relative;background:rgba(255,255,255,.12);border:1px solid rgba(255,255,255,.18);color:#FFF;border-radius:10px;width:36px;height:36px;display:inline-flex;align-items:center;justify-content:center;cursor:pointer;flex:0 0 auto">
        <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/></svg>
        <span id="dueBellCount" style="position:absolute;top:-5px;right:-5px;min-width:18px;height:18px;padding:0 5px;border-radius:999px;font-size:.66rem;font-weight:700;display:inline-flex;align-items:center;justify-content:center;background:<?= $totalDueAlerts > 0 ? '#e84e1b' : '#475569' ?>;color:#FFF"><?= $totalDueAlerts ?></span>
      </button>
    </div>
    <nav class="tiles" id="sideTabs" aria-label="Dashboard sections">
      <button type="button" class="tile on" data-tab="overview">
        <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/></svg>
        Overview
      </button>
      <button type="button" class="tile" data-tab="media">
        <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><path d="M21 15l-5-5L5 21"/></svg>
        Media Manager <span class="cnt"><?= count($mediaImages) + count($mediaVideos) ?></span>
      </button>
      <button type="button" class="tile" data-tab="leads">
        <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/></svg>
        Leads &amp; Bookings <span class="cnt"><?= count($leads) ?></span>
      </button>
      <button type="button" class="tile" data-tab="members">
        <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="18" height="16" rx="2"/><circle cx="9" cy="10" r="2.5"/><path d="M15 9h3M15 13h3M6 16c.8-1.5 2-2 3-2s2.2.5 3 2"/></svg>
        Members &amp; Payments <span class="cnt"><?= count($members) ?></span>
      </button>
      <button type="button" class="tile" data-tab="trainers">
        <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 11l-3 3-1.5-1.5"/></svg>
        Trainers &amp; Salary <span class="cnt"><?= count($trainers) ?></span>
      </button>
      <button type="button" class="tile" data-tab="visitors">
        <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 3v18h18"/><path d="M18 17V9M13 17V5M8 17v-3"/></svg>
        Visitor Activity <span class="cnt"><?= $unique ?></span>
      </button>
      <button type="button" class="tile" data-tab="questions">
        <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
        Gym Help Questions <span class="cnt"><?= count($questions) ?></span>
      </button>
      <button type="button" class="tile" data-tab="rates">
        <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2"><path d="M6 3h12M6 8h12M6 13l8.5 8M6 13h3a4 4 0 0 0 0-8"/></svg>
        Membership Rates <span class="cnt"><?= count($plansList) ?></span>
      </button>
      <button type="button" class="tile" data-tab="analytics">
        <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2"><path d="M21.21 15.89A10 10 0 1 1 8 2.83"/><path d="M22 12A10 10 0 0 0 12 2v10z"/></svg>
        Analytics Report
      </button>
      <button type="button" class="tile" data-tab="logs">
        <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6M16 13H8M16 17H8M10 9H8"/></svg>
        Activity Logs <span class="cnt"><?= count($actLogs) ?></span>
      </button>
      <button type="button" class="tile" data-tab="profile">
        <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="8" r="4"/><path d="M4 20c1.5-4 5-6 8-6s6.5 2 8 6"/></svg>
        Admin Profile
      </button>
    </nav>
    <div class="side-foot">
      <a class="btn ghost" href="index.html">View Live Site</a>
      <a class="btn ghost" href="admin.php?logout=1">Logout</a>
    </div>
  </aside>

  <main class="main">
    <div class="topbar">
      <div>
        <h1 id="viewTitle">Overview</h1>
        <small><?= $e($siteProfile['gym_name']) ?> · <?= $e($siteProfile['short_address']) ?> · <?= $e($siteProfile['phone_display']) ?> · <span class="pill <?= $pdo ? 'done' : 'new' ?>" style="padding:1px 8px;font-size:.7rem"><?= $pdo ? 'MySQL Connected (fitz_techno_gym)' : 'JSON Fallback (Start MySQL in XAMPP)' ?></span> · <span class="pill" style="padding:1px 8px;font-size:.7rem;background:#EEF2FF;color:#3730A3;border:1px solid #C7D2FE"><?= $e((string) ($featCfg['plan_label'] ?? 'Full Access Plan')) ?></span></small>
      </div>
      <div class="acts">
        <?php if (feature_enabled('site_clock', $featCfg)): ?>
        <div id="adminLiveClock" title="Live Server/Local Time" style="display:inline-flex;align-items:center;gap:6px;padding:7px 12px;border-radius:999px;background:#0F172A;color:#F8FAFC;font-size:.76rem;font-weight:600;font-variant-numeric:tabular-nums">
          <span style="width:7px;height:7px;border-radius:50%;background:#22C55E;box-shadow:0 0 0 3px rgba(34,197,94,.25)"></span>
          <span id="adminClockText"><?= date('D, d M Y · h:i:s A') ?></span>
        </div>
        <?php endif; ?>
        <?php if (feature_enabled('backup', $featCfg)): ?>
        <a class="btn ghost" href="admin.php?download_backup=1" id="backupDataBtn">Backup Data (.zip)</a>
        <?php endif; ?>
        <?php if (feature_enabled('analytics', $featCfg)): ?>
        <button type="button" class="btn" onclick="openTab('analytics')">Analytics Report</button>
        <?php endif; ?>
        <a class="btn ghost" href="plans.html" target="_blank" rel="noopener">Open Pricing Page</a>
      </div>
    </div>
    <?php if ($flashMsg): ?>
      <div id="adminFlash" style="margin-bottom:18px;padding:12px 16px;border-radius:12px;font-size:.86rem;font-weight:600;display:flex;justify-content:space-between;align-items:center;gap:12px;background:<?= ($flashMsg['type'] ?? '') === 'err' ? '#FEF2F2' : '#ECFDF5' ?>;color:<?= ($flashMsg['type'] ?? '') === 'err' ? '#B91C1C' : '#065F46' ?>;border:1.5px solid <?= ($flashMsg['type'] ?? '') === 'err' ? '#FECACA' : '#6EE7B7' ?>">
        <span><?= $e((string) ($flashMsg['text'] ?? '')) ?></span>
        <button type="button" onclick="this.parentElement.remove()" style="background:none;border:0;font-size:1.2rem;line-height:1;cursor:pointer;color:inherit">&times;</button>
      </div>
    <?php endif; ?>

    <!-- OVERVIEW TAB -->
    <section class="tab on" data-panel="overview">
      <div class="kpis">
        <div class="kpi"><small>Unique Visitors</small><b><?= number_format($unique) ?></b></div>
        <div class="kpi"><small>Total Page Views</small><b><?= number_format($views) ?></b></div>
        <div class="kpi"><small>Pending Leads</small><b><?= $newLeads ?></b></div>
        <div class="kpi"><small>Chat Questions</small><b><?= count($questions) ?></b></div>
      </div>
      <div class="two-col">
        <div class="panel">
          <h2>Recent Customer Inquiries</h2>
          <?php if (!$leads): ?>
            <p style="color:var(--mute);font-size:.9rem">No submissions yet.</p>
          <?php else: ?>
            <table>
              <thead><tr><th>Customer</th><th>Goal</th><th>Status</th></tr></thead>
              <tbody>
              <?php foreach (array_slice($leads, 0, 5) as $l): ?>
                <tr>
                  <td><b><?= $e($l['name'] ?: 'Plan Visitor') ?></b><br><small style="color:#e84e1b"><?= $e($l['phone'] ?: '—') ?></small></td>
                  <td><?= $e($l['goal'] ?: $l['type'] ?? '') ?><br><small style="color:var(--mute)"><?= $e($l['created_at'] ?? '') ?></small></td>
                  <td><span class="pill <?= ($l['status'] ?? 'New') === 'New' ? 'new' : 'done' ?>"><?= $e($l['status'] ?? 'New') ?></span></td>
                </tr>
              <?php endforeach; ?>
              </tbody>
            </table>
          <?php endif; ?>
        </div>
        <div class="panel">
          <h2>Top Pages &amp; Devices</h2>
          <div class="bar-list" style="margin-bottom:14px">
            <?php foreach (array_slice($pages, 0, 5, true) as $pg => $cnt): ?>
              <div class="bar-row"><span><?= $e((string) $pg) ?></span><b><?= (int) $cnt ?></b></div>
            <?php endforeach; ?>
          </div>
          <div class="bar-list">
            <div class="bar-row"><span>Mobile Visitors</span><b><?= (int) ($devices['Mobile'] ?? 0) ?></b></div>
            <div class="bar-row"><span>Desktop Visitors</span><b><?= (int) ($devices['Desktop'] ?? 0) ?></b></div>
          </div>
        </div>
      </div>
    </section>

    <!-- LEADS TAB -->
    <section class="tab" data-panel="leads">
      <div class="panel">
        <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;margin-bottom:14px">
          <h2 style="margin:0">All Customer Inquiries &amp; Appointments</h2>
          <div class="acts no-print">
            <a class="btn" href="admin.php?export_leads=csv">Download Excel / CSV Report</a>
            <button type="button" class="btn ghost" onclick="window.print()">Print / Save PDF</button>
          </div>
        </div>
        <?php if (!$leads): ?>
          <p style="color:var(--mute);font-size:.9rem">No customer submissions yet. When someone submits "Book Appointment" or clicks a plan, their details appear here.</p>
        <?php else: ?>
          <table>
            <thead><tr><th>Customer</th><th>Goal &amp; Schedule</th><th>Status</th><th>Actions</th></tr></thead>
            <tbody>
            <?php foreach ($leads as $l): ?>
              <tr>
                <td>
                  <b><?= $e($l['name'] ?: 'Plan Visitor') ?></b><br>
                  <span style="color:#e84e1b"><?= $e($l['phone'] ?: '—') ?></span>
                  <?php if (!empty($l['email'])): ?><br><a href="mailto:<?= $e($l['email']) ?>" style="font-size:.78rem"><?= $e($l['email']) ?></a><?php endif; ?>
                  <br><small style="color:var(--mute)"><?= $e($l['created_at'] ?? '') ?> · <?= $e($l['device'] ?? '') ?><?= !empty($l['vid']) ? ' · ' . $e($l['vid']) : '' ?><?= !empty($l['ip']) ? ' · IP: ' . $e($l['ip']) : '' ?></small>
                </td>
                <td>
                  <?= $e($l['goal'] ?: $l['type'] ?? '') ?><br>
                  <small style="color:var(--mute)"><?= $e($l['branch'] ?? '') ?><?= !empty($l['date']) ? ' · ' . $e($l['date']) : '' ?><?= !empty($l['shift']) ? ' · ' . $e($l['shift']) : '' ?></small>
                  <?php if (!empty($l['note'])): ?><br><small>Note: <?= $e($l['note']) ?></small><?php endif; ?>
                </td>
                <td>
                  <?php
                    $lStatus = (string) ($l['status'] ?? 'New');
                    $isDraftLead = stripos($lStatus, 'Draft') === 0;
                    $lPhoneDigits = preg_replace('/\D/', '', (string) ($l['phone'] ?? ''));
                    if (strlen($lPhoneDigits) === 10) $lPhoneDigits = '91' . $lPhoneDigits;
                  ?>
                  <span class="pill <?= $lStatus === 'Contacted' ? 'done' : 'new' ?>" <?= $isDraftLead ? 'style="background:#FEF3C7;color:#92400E;border-color:#FCD34D"' : '' ?>><?= $e($lStatus) ?></span>
                </td>
                <td>
                  <div class="acts">
                    <?php if (!empty($l['phone'])): ?>
                      <a href="tel:<?= $e($l['phone']) ?>">Call</a>
                      <a href="https://wa.me/<?= $e($lPhoneDigits) ?>" target="_blank" rel="noopener">WhatsApp</a>
                    <?php endif; ?>
                    <form method="post" style="display:inline"><?= $csrfInput ?><input type="hidden" name="id" value="<?= $e($l['id'] ?? '') ?>"><button name="action" value="done">Toggle</button></form>
                    <form method="post" style="display:inline"><?= $csrfInput ?><input type="hidden" name="id" value="<?= $e($l['id'] ?? '') ?>"><button name="action" value="del">Delete</button></form>
                  </div>
                </td>
              </tr>
            <?php endforeach; ?>
            </tbody>
          </table>
        <?php endif; ?>
      </div>
    </section>

    <!-- MEMBERS TAB -->
    <section class="tab" data-panel="members">
      <div class="kpis">
        <div class="kpi"><small>Total Members</small><b><?= count($members) ?></b></div>
        <div class="kpi"><small>Total Collected</small><b>₹<?= number_format($memCollected) ?></b></div>
        <div class="kpi"><small>Total Due</small><b>₹<?= number_format($memDue) ?></b></div>
        <div class="kpi"><small>Present Today</small><b><?= $memPresent ?></b></div>
      </div>

      <div class="panel">
        <h2>First-Time Bulk Upload (CSV)</h2>
        <form method="post" enctype="multipart/form-data" style="display:flex;flex-wrap:wrap;gap:10px;align-items:center"><?= $csrfInput ?>
          <input type="file" name="csv" accept=".csv,text/csv" required style="font-size:.86rem">
          <button class="btn" type="submit" name="mem_action" value="import_csv">Upload &amp; Import CSV</button>
          <a class="btn ghost" href="admin.php?sample_csv=1">Download Sample CSV</a>
        </form>
        <small style="color:var(--mute);display:block;margin-top:8px">Columns: Name, Phone, Email, Plan, Join Date (YYYY-MM-DD), Total Fee, Paid, Mode</small>
      </div>

      <div class="panel">
        <h2>Add Member</h2>
        <form method="post" class="add-form" id="addMemForm"><?= $csrfInput ?>
          <label>Full Name <input name="name" placeholder="Member name" required></label>
          <label>Phone (10-digit) <input name="phone" type="tel" inputmode="numeric" maxlength="10" pattern="[0-9]{10}" title="Enter a valid 10-digit mobile number" placeholder="9876543210" required></label>
          <label>Email (Optional) <input name="email" type="email" placeholder="you@example.com"></label>
          <label>Plan
            <select name="plan" id="memPlan">
              <?php if ($plansList): foreach ($plansList as $pl):
                $pTitle = (string) ($pl['title'] ?? '1 Month');
                $pNum = preg_match('/[\d,]+/', (string) ($pl['price'] ?? '500'), $fm) ? (int) str_replace(',', '', $fm[0]) : 500;
                $pMos = preg_match('/(\d+)/', $pTitle, $pm) ? max(1, (int) $pm[1]) : 1;
              ?>
                <option value="<?= $e($pTitle) ?>" data-months="<?= $pMos ?>" data-fee="<?= $pNum ?>"><?= $e($pTitle) ?> (<?= $e($pl['price'] ?? '') ?>)</option>
              <?php endforeach; else: ?>
                <option value="1 Month" data-months="1" data-fee="500">1 Month (₹500)</option>
                <option value="3 Months" data-months="3" data-fee="1300">3 Months (₹1,300)</option>
                <option value="6 Months" data-months="6" data-fee="2300">6 Months (₹2,300)</option>
                <option value="12 Months" data-months="12" data-fee="4100">12 Months (₹4,100)</option>
              <?php endif; ?>
              <option value="Personal Training (1 Month)" data-months="1" data-fee="5000">Personal Training (1 Month)</option>
            </select>
          </label>
          <label>Join Date <input name="join_date" id="memJoin" type="date" value="<?= $todayDate ?>"></label>
          <label>Next Payment Date <input name="end_date" id="memEnd" type="date"></label>
          <label>Total Fee (₹) <input name="total" id="memTotal" type="number" min="0" value="500" required></label>
          <label>Paid Now (₹) <input name="paid" id="memPaid" type="number" min="0" value="500" required></label>
          <label>Payment Mode
            <select name="mode">
              <option value="UPI">UPI / QR</option>
              <option value="Cash">Cash</option>
              <option value="Card">Card</option>
              <option value="Bank Transfer">Bank Transfer</option>
            </select>
          </label>
          <button class="btn" type="submit" name="mem_action" value="add_mem">Add Member</button>
        </form>
      </div>

      <div class="panel">
        <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;margin-bottom:14px">
          <h2 style="margin:0">Customers · Payment History (Done / Due) &amp; Attendance</h2>
          <?php if ($members): ?>
            <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">
              <form method="post" style="display:flex;gap:8px;flex-wrap:wrap;align-items:center"><?= $csrfInput ?>
                <details class="multi-dd" id="memMultiDd" data-label="Select Members">
                  <summary><span class="multi-dd-text">Select Members (0 selected)</span><span>&#9662;</span></summary>
                  <div class="multi-dd-menu">
                    <?php foreach (array_reverse($members) as $dmOpt):
                      $dmPres = in_array($todayDate, is_array($dmOpt['attendance'] ?? null) ? $dmOpt['attendance'] : [], true);
                    ?>
                      <label class="multi-dd-item<?= $dmPres ? ' done' : '' ?>">
                        <input type="checkbox" name="mids[]" value="<?= $e($dmOpt['id'] ?? '') ?>" <?= $dmPres ? 'disabled' : '' ?>>
                        <span><?= $e($dmOpt['name'] ?? '') ?> <small style="color:var(--mute)">(<?= $e($dmOpt['phone'] ?? '') ?>)</small><?= $dmPres ? ' · ✓ Present' : '' ?></span>
                      </label>
                    <?php endforeach; ?>
                  </div>
                </details>
                <button class="btn" type="submit" name="mem_action" value="attend_selected_mem" style="padding:7px 12px;font-size:.76rem">Submit Attendance</button>
              </form>
              <form method="post" style="display:inline"><?= $csrfInput ?><button class="btn ghost" type="submit" name="mem_action" value="attend_all_mem" onclick="return confirm('Mark all members present today?')" style="padding:7px 12px;font-size:.76rem">Mark All Present</button></form>
            </div>
          <?php endif; ?>
        </div>
        <?php if ($dueAlertMembers): ?>
          <div style="background:#FFF7ED;border:1.5px solid #e84e1b;border-radius:12px;padding:14px 16px;margin-bottom:16px">
            <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;margin-bottom:8px">
              <strong style="color:#9A3412">Payment Due Notifications (<?= count($dueAlertMembers) ?> member<?= count($dueAlertMembers) > 1 ? 's' : '' ?> reached Next Payment Date)</strong>
              <div style="display:flex;gap:8px;flex-wrap:wrap">
                <button type="button" id="sendAllDueWaBtn" class="btn" style="padding:6px 12px;font-size:.76rem;background:#25D366;color:#0B141A">Send All Due Reminders (WhatsApp)</button>
                <a class="btn" href="https://wa.me/<?= $e($siteProfile['whatsapp']) ?>?text=<?= rawurlencode($adminWaMsg) ?>" target="_blank" rel="noopener" style="padding:6px 12px;font-size:.76rem">Notify Admin (<?= $e($siteProfile['phone_display']) ?>)</a>
              </div>
            </div>
            <div style="display:grid;gap:6px;font-size:.82rem">
              <?php foreach ($dueAlertMembers as $da):
                $dm = $da['m'];
                $mDigits = preg_replace('/\D/', '', (string) ($dm['phone'] ?? ''));
                if (strlen($mDigits) === 10) $mDigits = '91' . $mDigits;
                $mMsg = "Hi {$dm['name']}, your {$siteProfile['gym_name']} ({$dm['plan']}) next payment date ({$da['next']}) has arrived." . ($da['due'] > 0 ? " Pending balance: ₹{$da['due']}." : "") . " Please renew at {$siteProfile['short_address']} or call {$siteProfile['phone_display']}.";
              ?>
                <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px;background:#FFF;padding:8px 10px;border-radius:8px;border:1px solid #FED7AA">
                  <span><b><?= $e($dm['name'] ?? '') ?></b> (<?= $e($dm['phone'] ?? '') ?>) &mdash; Next Payment: <b style="color:#B91C1C"><?= $e($da['next']) ?></b></span>
                  <?php if ($mDigits): ?>
                    <a class="btn ghost" href="https://wa.me/<?= $e($mDigits) ?>?text=<?= rawurlencode($mMsg) ?>" target="_blank" rel="noopener" style="padding:4px 10px;font-size:.74rem;border-color:#25D366;color:#15803D">Send Reminder to Member</a>
                  <?php endif; ?>
                </div>
              <?php endforeach; ?>
            </div>
          </div>
        <?php endif; ?>

        <?php if (!$members): ?>
          <p style="color:var(--mute);font-size:.9rem">No members added yet. Add a member above to track their payments and daily attendance.</p>
        <?php else: ?>
          <table id="memTable">
            <thead><tr><th>Customer Details</th><th>Payment Status &amp; History</th><th>Next Payment</th><th>Attendance</th><th>Actions</th></tr></thead>
            <tbody>
            <?php foreach (array_reverse($members) as $m):
              $tot = (int) ($m['total'] ?? 0);
              $paid = (int) ($m['paid'] ?? 0);
              $due = max(0, $tot - $paid);
              $att = is_array($m['attendance'] ?? null) ? $m['attendance'] : [];
              $isPresent = in_array($todayDate, $att, true);
              $pays = is_array($m['payments'] ?? null) ? $m['payments'] : [];
              $nextPayDate = trim((string) ($m['end_date'] ?? ''));
              if ($nextPayDate === '' && !empty($m['join_date'])) {
                  $mos = preg_match('/(\d+)/', (string) ($m['plan'] ?? '1'), $pm) ? max(1, (int) $pm[1]) : 1;
                  $nextPayDate = date('Y-m-d', strtotime($m['join_date'] . " +{$mos} months"));
              }
              $lastPay = $pays ? end($pays) : null;
              $rcptData = [
                  'id' => 'FTG-' . strtoupper(substr((string) ($m['id'] ?? '0000'), -5)),
                  'name' => (string) ($m['name'] ?? ''),
                  'phone' => (string) ($m['phone'] ?? ''),
                  'plan' => (string) ($m['plan'] ?? ''),
                  'join' => (string) ($m['join_date'] ?? ''),
                  'next' => $nextPayDate,
                  'total' => $tot,
                  'paid' => $paid,
                  'due' => $due,
                  'lastAmt' => (int) ($lastPay['amount'] ?? $paid),
                  'lastMode' => (string) ($lastPay['mode'] ?? 'UPI'),
                  'lastDate' => (string) ($lastPay['date'] ?? ($m['join_date'] ?? $todayDate)),
              ];
              $mDigits = preg_replace('/\D/', '', (string) ($m['phone'] ?? ''));
              if (strlen($mDigits) === 10) $mDigits = '91' . $mDigits;
              $rcptWaText = strtoupper($siteProfile['gym_name']) . " - PAYMENT RECEIPT\nReceipt: {$rcptData['id']}\nMember: {$rcptData['name']}\nPlan: {$rcptData['plan']}\nPaid: ₹" . number_format($paid) . " / ₹" . number_format($tot) . "\nDue: ₹" . number_format($due) . "\nNext Payment Date: " . ($nextPayDate ?: 'N/A') . "\nThank you! {$siteProfile['short_address']} ({$siteProfile['phone_display']})";
            ?>
              <tr>
                <td>
                  <b><?= $e($m['name'] ?? '') ?></b><br>
                  <span style="color:#e84e1b;font-weight:600"><?= $e($m['phone'] ?? '') ?></span>
                  <?php if (!empty($m['email'])): ?><br><a href="mailto:<?= $e($m['email']) ?>" style="font-size:.78rem"><?= $e($m['email']) ?></a><?php endif; ?>
                  <br><small style="color:var(--mute)"><?= $e($m['plan'] ?? '') ?> · Joined <?= $e($m['join_date'] ?? '') ?></small>
                  <?php if (!empty($m['updated_at'])): ?>
                    <br><small style="color:var(--mute)">Updated: <?= $e($m['updated_at']) ?></small>
                  <?php endif; ?>
                  <?php if ($nextPayDate !== ''): ?>
                    <br><small style="color:<?= $nextPayDate <= $todayDate ? '#B91C1C' : 'var(--mute)' ?>">Next Payment: <b><?= $e($nextPayDate) ?></b></small>
                  <?php endif; ?>
                  <?php if ($nextPayDate !== '' && $nextPayDate < $todayDate): ?>
                    <br><span class="pill new" style="margin-top:4px;background:#FEF2F2;color:#B91C1C;border-color:#FECACA">Payment Overdue</span>
                  <?php elseif ($nextPayDate === $todayDate): ?>
                    <br><span class="pill new" style="margin-top:4px;background:#FFF7ED;color:#C2410C;border-color:#FDBA74">Due Today</span>
                  <?php endif; ?>
                </td>
                <td>
                  <span class="pill <?= $due === 0 ? 'done' : 'new' ?>"><?= $due === 0 ? 'Done · Paid ₹' . number_format($paid) : 'Due ₹' . number_format($due) ?></span>
                  <div style="font-size:.78rem;color:var(--mute);margin-top:4px">Total: ₹<?= number_format($tot) ?> · Paid: ₹<?= number_format($paid) ?></div>
                  <?php if ($nextPayDate !== ''): ?>
                    <div style="font-size:.78rem;margin-top:3px;color:<?= $nextPayDate <= $todayDate ? '#B91C1C' : '#0F172A' ?>">
                      Next Payment: <b><?= $e($nextPayDate) ?></b>
                    </div>
                  <?php endif; ?>
                  <?php if ($pays): ?>
                    <div style="margin-top:6px;font-size:.74rem;color:var(--mute)">
                      <?php foreach (array_slice(array_reverse($pays), 0, 4) as $py): ?>
                        <div>• <?= $e($py['date'] ?? '') ?> — ₹<?= (int) ($py['amount'] ?? 0) ?> (<?= $e($py['mode'] ?? '') ?>)</div>
                      <?php endforeach; ?>
                    </div>
                  <?php endif; ?>
                  <form method="post" style="display:flex;gap:5px;margin-top:8px;flex-wrap:wrap"><?= $csrfInput ?>
                    <input type="hidden" name="mid" value="<?= $e($m['id'] ?? '') ?>">
                    <input name="amount" type="number" min="1" placeholder="₹ Amt" required style="width:76px;padding:4px 7px;border:1px solid var(--line);border-radius:6px;font-size:.76rem">
                    <select name="mode" style="padding:4px 7px;border:1px solid var(--line);border-radius:6px;font-size:.76rem;background:#FFF">
                      <option value="UPI">UPI</option>
                      <option value="Cash">Cash</option>
                      <option value="Card">Card</option>
                      <option value="Bank Transfer">Bank</option>
                    </select>
                    <button class="btn" type="submit" name="mem_action" value="pay_mem" style="padding:4px 10px;font-size:.7rem">+ Pay</button>
                  </form>
                </td>
                <td>
                  <?php
                    $nextPayWaText = "Hi {$m['name']}, reminder from {$siteProfile['gym_name']} ({$m['plan']}): your next payment date is " . ($nextPayDate ?: 'upcoming') . ($due > 0 ? " (Pending balance: ₹{$due})" : '') . ". Please renew at {$siteProfile['short_address']} or call {$siteProfile['phone_display']}.";
                  ?>
                  <div style="font-size:.84rem"><b><?= $e($nextPayDate ?: 'N/A') ?></b></div>
                  <div class="live-clock-wrap" style="color:var(--mute)">
                    <svg class="live-clock-svg" viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><polyline class="live-clock-hand" points="12 7 12 12 15 14"/></svg>
                    <span class="live-days-left" data-next-date="<?= $e($nextPayDate) ?>">Calculating...</span>
                  </div>
                  <?php if ($mDigits): ?>
                    <a class="btn<?= ($nextPayDate !== '' && $nextPayDate <= $todayDate) ? '' : ' ghost' ?> wa-notify-btn wa-border-calm" data-join-date="<?= $e($m['join_date'] ?? '') ?>" data-next-date="<?= $e($nextPayDate) ?>" href="https://wa.me/<?= $e($mDigits) ?>?text=<?= rawurlencode($nextPayWaText) ?>" target="_blank" rel="noopener" style="margin-top:6px;padding:4px 10px;font-size:.7rem;<?= ($nextPayDate !== '' && $nextPayDate <= $todayDate) ? '--wa-bg:#25D366;color:#0B141A' : '' ?>">Notify WhatsApp</a>
                  <?php endif; ?>
                </td>
                <td>
                  <span class="pill <?= $isPresent ? 'done' : 'new' ?>"><?= $isPresent ? 'Present Today' : 'Not Marked' ?></span>
                  <div style="font-size:.78rem;color:var(--mute);margin-top:4px">Total Days: <b><?= count($att) ?></b></div>
                  <?php if ($att): ?><small style="color:var(--mute)">Last: <?= $e(implode(', ', array_slice($att, 0, 3))) ?></small><?php endif; ?>
                  <div style="margin-top:6px"><button type="button" class="btn ghost" onclick='openAttCalendar(<?= json_encode(["name" => (string) ($m["name"] ?? ""), "role" => "Member · " . (string) ($m["plan"] ?? ""), "join" => (string) ($m["join_date"] ?? ""), "dates" => array_values($att)], JSON_HEX_APOS | JSON_HEX_QUOT) ?>)' style="padding:4px 9px;font-size:.7rem">View Calendar</button></div>
                  <?php if (!$isPresent): ?>
                    <form method="post" style="margin-top:6px"><?= $csrfInput ?>
                      <input type="hidden" name="mid" value="<?= $e($m['id'] ?? '') ?>">
                      <button class="btn" type="submit" name="mem_action" value="attend" style="padding:5px 10px;font-size:.7rem">Mark Present</button>
                    </form>
                  <?php endif; ?>
                </td>
                <td>
                  <div class="acts">
                    <button type="button" onclick='openEditMember(<?= json_encode([
                        "id" => (string) ($m["id"] ?? ""),
                        "name" => (string) ($m["name"] ?? ""),
                        "phone" => (string) ($m["phone"] ?? ""),
                        "email" => (string) ($m["email"] ?? ""),
                        "plan" => (string) ($m["plan"] ?? ""),
                        "join_date" => (string) ($m["join_date"] ?? ""),
                        "end_date" => $nextPayDate,
                        "total" => $tot,
                        "paid" => $paid,
                    ], JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'>Edit</button>
                    <button type="button" onclick='openReceipt(<?= json_encode($rcptData, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'>Receipt</button>
                    <?php if (!empty($m['phone'])): ?>
                      <a href="tel:<?= $e($m['phone']) ?>">Call</a>
                      <a href="https://wa.me/<?= $e($mDigits) ?>?text=<?= rawurlencode($rcptWaText) ?>" target="_blank" rel="noopener">WA Receipt</a>
                    <?php endif; ?>
                    <form method="post" style="display:inline"><?= $csrfInput ?><input type="hidden" name="mid" value="<?= $e($m['id'] ?? '') ?>"><button name="mem_action" value="del_mem" onclick="return confirm('Delete this member?')">Delete</button></form>
                  </div>
                </td>
              </tr>
            <?php endforeach; ?>
            </tbody>
          </table>
        <?php endif; ?>
      </div>
    </section>

    <!-- TRAINERS TAB -->
    <section class="tab" data-panel="trainers">
      <div class="kpis">
        <div class="kpi"><small>Total Trainers</small><b><?= count($trainers) ?></b></div>
        <div class="kpi"><small>Present Today</small><b><?= $trnPresent ?></b></div>
        <div class="kpi"><small>Monthly Payroll</small><b>₹<?= number_format($trnSalTotal) ?></b></div>
        <div class="kpi"><small>Salary Due</small><b>₹<?= number_format($trnSalDue) ?></b></div>
      </div>

      <?php if ($dueAlertTrainers): ?>
        <div class="panel" style="border-left:4px solid #EF4444;background:#FEF2F2;padding:14px 18px">
          <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px">
            <div style="font-size:.88rem;color:#991B1B"><b><?= count($dueAlertTrainers) ?> trainer(s)</b> have salary due within 1 day or overdue!</div>
            <button type="button" class="btn" onclick="document.getElementById('dueBellBtn').click()" style="background:#EF4444">View Salary Notifications</button>
          </div>
        </div>
      <?php endif; ?>

      <div class="panel">
        <h2>Bulk Upload Trainers &amp; Salary (Excel / CSV)</h2>
        <form method="post" enctype="multipart/form-data" style="display:flex;flex-wrap:wrap;gap:10px;align-items:center"><?= $csrfInput ?>
          <input type="file" name="trn_csv" accept=".csv,.txt,text/csv" required style="font-size:.86rem">
          <button class="btn" type="submit" name="trn_action" value="import_trn_csv">Upload &amp; Import Sheet</button>
          <a class="btn ghost" href="admin.php?sample_trn_csv=1">Download Excel/CSV Sample</a>
        </form>
        <small style="color:var(--mute);display:block;margin-top:8px">Save your Excel sheet as CSV (Comma or Tab delimited). Columns: Name, Role, Phone, Shift, Join Date (YYYY-MM-DD), Monthly Salary, Paid This Month</small>
      </div>

      <div class="panel">
        <h2>Add Trainer</h2>
        <form method="post" class="add-form"><?= $csrfInput ?>
          <label>Trainer Name <input name="name" placeholder="e.g. Coach Shyam" required></label>
          <label>Role / Specialty <input name="role" value="Strength & Nutrition Coach" placeholder="Role"></label>
          <label>Phone (10-digit) <input name="phone" type="tel" inputmode="numeric" maxlength="10" pattern="[0-9]{10}" title="Enter a valid 10-digit mobile number" placeholder="9876543210" required></label>
          <label>Shift
            <select name="shift">
              <option value="Morning (5:00 AM – 10:00 AM)">Morning (5:00 AM – 10:00 AM)</option>
              <option value="Evening (4:00 PM – 10:00 PM)">Evening (4:00 PM – 10:00 PM)</option>
              <option value="Both (Morning & Evening)" selected>Both (Morning &amp; Evening)</option>
            </select>
          </label>
          <label>Join Date <input name="join_date" id="trnJoin" type="date" value="<?= $todayDate ?>"></label>
          <label>Next Salary Date <input name="next_salary_date" id="trnNextSal" type="date" value="<?= date('Y-m-d', strtotime($todayDate . ' +1 month')) ?>"></label>
          <label>Monthly Salary (₹) <input name="salary" type="number" min="0" value="15000" required></label>
          <button class="btn" type="submit" name="trn_action" value="add_trn">Add Trainer</button>
        </form>
      </div>

      <div class="panel">
        <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;margin-bottom:14px">
          <h2 style="margin:0">Trainers · Attendance &amp; Salary Details</h2>
          <?php if ($trainers): ?>
            <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">
              <form method="post" style="display:flex;gap:8px;flex-wrap:wrap;align-items:center"><?= $csrfInput ?>
                <details class="multi-dd" id="trnMultiDd" data-label="Select Trainers">
                  <summary><span class="multi-dd-text">Select Trainers (0 selected)</span><span>&#9662;</span></summary>
                  <div class="multi-dd-menu">
                    <?php foreach (array_reverse($trainers) as $dtOpt):
                      $dtPres = in_array($todayDate, is_array($dtOpt['attendance'] ?? null) ? $dtOpt['attendance'] : [], true);
                    ?>
                      <label class="multi-dd-item<?= $dtPres ? ' done' : '' ?>">
                        <input type="checkbox" name="tids[]" value="<?= $e($dtOpt['id'] ?? '') ?>" <?= $dtPres ? 'disabled' : '' ?>>
                        <span><?= $e($dtOpt['name'] ?? '') ?> <small style="color:var(--mute)">(<?= $e($dtOpt['phone'] ?? '') ?>)</small><?= $dtPres ? ' · ✓ Present' : '' ?></span>
                      </label>
                    <?php endforeach; ?>
                  </div>
                </details>
                <button class="btn" type="submit" name="trn_action" value="attend_selected_trn" style="padding:7px 12px;font-size:.76rem">Submit Attendance</button>
              </form>
              <form method="post" style="display:inline"><?= $csrfInput ?><button class="btn ghost" type="submit" name="trn_action" value="attend_all_trn" onclick="return confirm('Mark all trainers present today?')" style="padding:7px 12px;font-size:.76rem">Mark All Present</button></form>
            </div>
          <?php endif; ?>
        </div>
        <?php if (!$trainers): ?>
          <p style="color:var(--mute);font-size:.9rem">No trainers added yet. Add a trainer above to track attendance and monthly salary payouts.</p>
        <?php else: ?>
          <table id="trnTable">
            <thead><tr><th>Trainer Details</th><th>Attendance</th><th>Next Salary Date</th><th>Salary &amp; Payouts</th><th>Actions</th></tr></thead>
            <tbody>
            <?php foreach (array_reverse($trainers) as $t):
              $sal = (int) ($t['salary'] ?? 0);
              $spaid = (int) ($t['paid_month'] ?? 0);
              $sdue = max(0, $sal - $spaid);
              $tatt = is_array($t['attendance'] ?? null) ? $t['attendance'] : [];
              $tPres = in_array($todayDate, $tatt, true);
              $tpays = is_array($t['payouts'] ?? null) ? $t['payouts'] : [];
              $tJoin = (string) ($t['join_date'] ?? $todayDate);
              $tNextSal = trim((string) ($t['next_salary_date'] ?? ''));
              if ($tNextSal === '' && $tJoin !== '') {
                  $tNextSal = date('Y-m-d', strtotime($tJoin . ' +1 month'));
              }
              $tCycleStart = $tNextSal !== '' ? date('Y-m-d', strtotime($tNextSal . ' -1 month')) : $tJoin;
              $tDigits = preg_replace('/\D/', '', (string) ($t['phone'] ?? ''));
              if (strlen($tDigits) === 10) $tDigits = '91' . $tDigits;
              $tSalWaText = "Hi {$t['name']}, salary update from {$siteProfile['gym_name']}: your next salary date is " . ($tNextSal ?: 'upcoming') . " (Monthly: ₹{$sal}, Due: ₹{$sdue}).";
            ?>
              <tr>
                <td>
                  <b><?= $e($t['name'] ?? '') ?></b><br>
                  <small style="color:#e84e1b;font-weight:600"><?= $e($t['role'] ?? '') ?></small><br>
                  <span style="font-size:.82rem"><?= $e($t['phone'] ?? '') ?></span><br>
                  <small style="color:var(--mute)"><?= $e($t['shift'] ?? '') ?> · Joined <?= $e($tJoin) ?></small>
                  <?php if (!empty($t['updated_at'])): ?>
                    <br><small style="color:var(--mute)">Updated: <?= $e($t['updated_at']) ?></small>
                  <?php endif; ?>
                </td>
                <td>
                  <span class="pill <?= $tPres ? 'done' : 'new' ?>"><?= $tPres ? 'Present Today' : 'Not Marked' ?></span>
                  <div style="font-size:.78rem;color:var(--mute);margin-top:4px">Total Days: <b><?= count($tatt) ?></b></div>
                  <?php if ($tatt): ?><small style="color:var(--mute)">Last: <?= $e(implode(', ', array_slice($tatt, 0, 3))) ?></small><?php endif; ?>
                  <div style="margin-top:6px"><button type="button" class="btn ghost" onclick='openAttCalendar(<?= json_encode(["name" => (string) ($t["name"] ?? ""), "role" => "Trainer · " . (string) ($t["role"] ?? ""), "join" => $tJoin, "dates" => array_values($tatt)], JSON_HEX_APOS | JSON_HEX_QUOT) ?>)' style="padding:4px 9px;font-size:.7rem">View Calendar</button></div>
                  <?php if (!$tPres): ?>
                    <form method="post" style="margin-top:6px"><?= $csrfInput ?>
                      <input type="hidden" name="tid" value="<?= $e($t['id'] ?? '') ?>">
                      <button class="btn" type="submit" name="trn_action" value="attend_trn" style="padding:5px 10px;font-size:.7rem">Mark Present</button>
                    </form>
                  <?php endif; ?>
                </td>
                <td>
                  <div style="font-size:.84rem"><b><?= $e($tNextSal ?: 'N/A') ?></b></div>
                  <div class="live-clock-wrap" style="color:var(--mute)">
                    <svg class="live-clock-svg" viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><polyline class="live-clock-hand" points="12 7 12 12 15 14"/></svg>
                    <span class="live-days-left" data-next-date="<?= $e($tNextSal) ?>">Calculating...</span>
                  </div>
                  <?php if ($tDigits): ?>
                    <a class="btn<?= ($tNextSal !== '' && $tNextSal <= date('Y-m-d', strtotime($todayDate . ' +1 day'))) ? '' : ' ghost' ?> wa-notify-btn wa-border-calm" data-join-date="<?= $e($tCycleStart) ?>" data-next-date="<?= $e($tNextSal) ?>" href="https://wa.me/<?= $e($tDigits) ?>?text=<?= rawurlencode($tSalWaText) ?>" target="_blank" rel="noopener" style="margin-top:6px;padding:4px 10px;font-size:.7rem;<?= ($tNextSal !== '' && $tNextSal <= date('Y-m-d', strtotime($todayDate . ' +1 day'))) ? '--wa-bg:#25D366;color:#0B141A' : '' ?>">Notify WhatsApp</a>
                  <?php endif; ?>
                </td>
                <td>
                  <span class="pill <?= $sdue === 0 && $sal > 0 ? 'done' : 'new' ?>"><?= $sdue === 0 && $sal > 0 ? 'Salary Paid' : 'Due ₹' . number_format($sdue) ?></span>
                  <div style="font-size:.78rem;color:var(--mute);margin-top:4px">Monthly: ₹<?= number_format($sal) ?> · Paid: ₹<?= number_format($spaid) ?></div>
                  <?php if ($tpays): ?>
                    <div style="margin-top:6px;font-size:.74rem;color:var(--mute)">
                      <?php foreach (array_slice(array_reverse($tpays), 0, 3) as $py): ?>
                        <div>• <?= $e($py['date'] ?? '') ?> — ₹<?= (int) ($py['amount'] ?? 0) ?> (<?= $e($py['mode'] ?? '') ?>)</div>
                      <?php endforeach; ?>
                    </div>
                  <?php endif; ?>
                  <form method="post" style="display:flex;gap:5px;margin-top:8px;flex-wrap:wrap"><?= $csrfInput ?>
                    <input type="hidden" name="tid" value="<?= $e($t['id'] ?? '') ?>">
                    <input name="amount" type="number" min="1" placeholder="₹ Pay" required style="width:80px;padding:4px 7px;border:1px solid var(--line);border-radius:6px;font-size:.76rem">
                    <select name="mode" style="padding:4px 7px;border:1px solid var(--line);border-radius:6px;font-size:.76rem;background:#FFF">
                      <option value="UPI">UPI</option>
                      <option value="Cash">Cash</option>
                      <option value="Card">Card</option>
                      <option value="Bank Transfer">Bank</option>
                    </select>
                    <button class="btn" type="submit" name="trn_action" value="pay_trn" style="padding:4px 10px;font-size:.7rem">+ Pay Salary</button>
                  </form>
                </td>
                <td>
                  <div class="acts">
                    <button type="button" onclick='openEditTrainer(<?= json_encode([
                        "id" => (string) ($t["id"] ?? ""),
                        "name" => (string) ($t["name"] ?? ""),
                        "role" => (string) ($t["role"] ?? ""),
                        "phone" => (string) ($t["phone"] ?? ""),
                        "shift" => (string) ($t["shift"] ?? ""),
                        "join_date" => $tJoin,
                        "next_salary_date" => $tNextSal,
                        "salary" => $sal,
                        "paid_month" => $spaid,
                    ], JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'>Edit</button>
                    <?php if (!empty($t['phone'])): ?>
                      <a href="tel:<?= $e($t['phone']) ?>">Call</a>
                      <a href="https://wa.me/<?= preg_replace('/\D/', '', $t['phone']) ?>" target="_blank" rel="noopener">WhatsApp</a>
                    <?php endif; ?>
                    <form method="post" style="display:inline"><?= $csrfInput ?><input type="hidden" name="tid" value="<?= $e($t['id'] ?? '') ?>"><button name="trn_action" value="reset_sal" title="Start new month">New Month</button></form>
                    <form method="post" style="display:inline"><?= $csrfInput ?><input type="hidden" name="tid" value="<?= $e($t['id'] ?? '') ?>"><button name="trn_action" value="del_trn" onclick="return confirm('Delete this trainer?')">Delete</button></form>
                  </div>
                </td>
              </tr>
            <?php endforeach; ?>
            </tbody>
          </table>
        <?php endif; ?>
      </div>
    </section>

    <!-- VISITORS TAB -->
    <section class="tab" data-panel="visitors">
      <div class="two-col">
        <div class="panel">
          <h2>Visitor Activity (Who Visits Which Page Most)</h2>
          <?php if (!$profiles): ?>
            <p style="color:var(--mute);font-size:.9rem">No per-visitor page history recorded yet.</p>
          <?php else: ?>
            <table>
              <thead><tr><th>Visitor</th><th>Most Visited</th><th>All Pages Viewed</th><th>Last Seen</th></tr></thead>
              <tbody>
              <?php foreach (array_slice($profiles, 0, 50) as $pr):
                $vp = is_array($pr['pages'] ?? null) ? $pr['pages'] : [];
                arsort($vp);
                $topPg = $vp ? (array_key_first($vp) . ' (' . reset($vp) . ')') : '—';
                $allPg = implode(', ', array_map(fn($k, $v) => "$k ($v)", array_keys($vp), $vp));
                $pid = (string) ($pr['id'] ?? '');
              ?>
                <tr>
                  <td><b><?= $e($pid) ?></b> <?= !empty($vidInfo[$pid]) ? '<span style="color:#e84e1b">(' . $e($vidInfo[$pid]) . ')</span>' : '' ?><br><small style="color:var(--mute)"><?= $e($pr['device'] ?? '') ?> · <?= (int) ($pr['total_views'] ?? 0) ?> views<?= !empty($pr['ip']) ? ' · IP: ' . $e($pr['ip']) : '' ?></small></td>
                  <td style="color:#e84e1b;font-weight:600"><?= $e($topPg) ?></td>
                  <td><small style="color:var(--mute)"><?= $e($allPg) ?></small></td>
                  <td><small style="color:var(--mute)"><?= $e($pr['last_seen'] ?? '') ?></small></td>
                </tr>
              <?php endforeach; ?>
              </tbody>
            </table>
          <?php endif; ?>
        </div>
        <div class="panel">
          <h2>All Pages Ranking</h2>
          <div class="bar-list">
            <?php if (!$pages): ?><p style="color:var(--mute);font-size:.86rem">No page views yet.</p><?php endif; ?>
            <?php foreach ($pages as $pg => $cnt): ?>
              <div class="bar-row"><span><?= $e((string) $pg) ?></span><b><?= (int) $cnt ?></b></div>
            <?php endforeach; ?>
          </div>
        </div>
      </div>
    </section>

    <!-- QUESTIONS TAB -->
    <section class="tab" data-panel="questions">
      <div class="panel">
        <h2>Questions Asked in Fitz Techno Gym Help</h2>
        <?php if (!$questions): ?>
          <p style="color:var(--mute);font-size:.9rem">No chat questions recorded yet. When visitors use the "Ask Gym" chat, their questions appear here.</p>
        <?php else: ?>
          <div class="bar-list" style="margin-bottom:18px;display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:10px">
            <?php foreach (array_slice($topQ, 0, 8, true) as $qt => $qc): ?>
              <div class="bar-row"><span><?= $e((string) $qt) ?></span><b><?= (int) $qc ?>×</b></div>
            <?php endforeach; ?>
          </div>
          <table>
            <thead><tr><th>Question</th><th>Status</th><th>Visitor &amp; Page</th><th>Asked At</th></tr></thead>
            <tbody>
            <?php foreach (array_slice($questions, 0, 50) as $qi):
              $qvid = (string) ($qi['vid'] ?? '');
            ?>
              <tr>
                <td><b><?= $e($qi['question'] ?? '') ?></b></td>
                <td><span class="pill <?= !empty($qi['matched']) ? 'done' : 'new' ?>"><?= !empty($qi['matched']) ? 'Answered' : 'Unmatched' ?></span></td>
                <td><small style="color:var(--mute)"><?= $e($qvid ?: '—') ?><?= !empty($vidInfo[$qvid]) ? ' (' . $e($vidInfo[$qvid]) . ')' : '' ?> · <?= $e($qi['page'] ?? '') ?> · <?= $e($qi['device'] ?? '') ?><?= !empty($qi['ip']) ? ' · IP: ' . $e($qi['ip']) : '' ?></small></td>
                <td><small style="color:var(--mute)"><?= $e($qi['asked_at'] ?? '') ?></small></td>
              </tr>
            <?php endforeach; ?>
            </tbody>
          </table>
        <?php endif; ?>
      </div>
    </section>

    <!-- ANALYTICS REPORT TAB -->
    <section class="tab" data-panel="analytics">
      <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;margin-bottom:16px">
        <p style="color:var(--mute);font-size:.9rem">Complete performance, revenue, attendance, salary, and customer insight report generated on <?= date('d M Y, h:i A') ?>.</p>
        <div style="display:flex;gap:8px;flex-wrap:wrap" class="no-print">
          <a class="btn ghost" href="admin.php?export_full_report=1">Download Excel (.xlsx) Report</a>
          <button type="button" class="btn" onclick="window.print()">Print / Save PDF Report</button>
        </div>
      </div>
      <div class="kpis">
        <div class="kpi"><small>Fee Collection Rate</small><b><?= $collRate ?>%</b></div>
        <div class="kpi"><small>Pages / Visitor</small><b><?= $pagesPerVis ?></b></div>
        <div class="kpi"><small>Bot Answer Rate</small><b><?= $qRate ?>%</b></div>
        <div class="kpi"><small>Attendance Today</small><b><?= $memPresent ?> / <?= count($members) ?></b></div>
      </div>
      <div class="subtabs no-print" id="analyticsSubtabs" role="tablist" aria-label="Analytics report sections">
        <button type="button" class="subtab-btn on" data-subtab="traffic">
          <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 3v18h18"/><path d="M18 17V9M13 17V5M8 17v-3"/></svg>
          Traffic Page
        </button>
        <button type="button" class="subtab-btn" data-subtab="members_report">
          <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/></svg>
          Member Fees &amp; Attendance Report
        </button>
        <button type="button" class="subtab-btn" data-subtab="trainers_report">
          <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2"><path d="M6 3h12M6 8h12M6 13l8.5 8M6 13h3a4 4 0 0 0 0-8"/></svg>
          Trainer Salary &amp; Attendance Report
        </button>
        <button type="button" class="subtab-btn" data-subtab="gaps">
          <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
          Unanswered Chat Questions (Actionable Gaps)
        </button>
      </div>
      <div class="subtab-panel on" data-subpanel="traffic">
      <div class="two-col">
        <div class="panel">
          <h2>Traffic Share by Page</h2>
          <?php if (!$pages): ?>
            <p style="color:var(--mute);font-size:.9rem">No page views recorded yet.</p>
          <?php else: ?>
            <div class="bar-list">
              <?php foreach ($pages as $pg => $cnt): $pct = $views > 0 ? round($cnt / $views * 100) : 0; ?>
                <div class="bar-row" style="display:block">
                  <div style="display:flex;justify-content:space-between"><span><?= $e((string) $pg) ?></span><b><?= (int) $cnt ?> views (<?= $pct ?>%)</b></div>
                  <div class="prog"><i style="width:<?= $pct ?>%"></i></div>
                </div>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        </div>
        <div class="panel">
          <h2>Revenue &amp; Device Breakdown</h2>
          <div class="bar-list" style="margin-bottom:16px">
            <div class="bar-row"><span>Collected Revenue</span><b style="color:var(--emerald)">₹<?= number_format($memCollected) ?></b></div>
            <div class="bar-row"><span>Pending Dues</span><b style="color:var(--orange)">₹<?= number_format($memDue) ?></b></div>
            <div class="bar-row"><span>Contacted Leads</span><b><?= count($leads) - $newLeads ?> / <?= count($leads) ?></b></div>
          </div>
          <h3 style="font-size:.95rem;margin-bottom:10px">Members by Plan</h3>
          <div class="bar-list">
            <?php if (!$planCounts): ?><p style="color:var(--mute);font-size:.85rem">No members added yet.</p><?php endif; ?>
            <?php foreach ($planCounts as $pl => $pc): ?>
              <div class="bar-row"><span><?= $e($pl) ?></span><b><?= (int) $pc ?></b></div>
            <?php endforeach; ?>
          </div>
        </div>
      </div>
      </div>
      <div class="subtab-panel" data-subpanel="members_report">
      <div class="panel">
        <h2>Member Fees &amp; Attendance Report</h2>
        <?php if (!$members): ?>
          <p style="color:var(--mute);font-size:.9rem">No members added yet.</p>
        <?php else: ?>
          <table>
            <thead><tr><th>Member</th><th>Plan &amp; Next Payment</th><th>Total Fee</th><th>Paid</th><th>Due</th><th>Today</th><th>Total Days</th></tr></thead>
            <tbody>
            <?php foreach (array_reverse($members) as $rm):
              $rTot = (int) ($rm['total'] ?? 0);
              $rPaid = (int) ($rm['paid'] ?? 0);
              $rDue = max(0, $rTot - $rPaid);
              $rAtt = is_array($rm['attendance'] ?? null) ? $rm['attendance'] : [];
              $rPres = in_array($todayDate, $rAtt, true);
              $rNp = trim((string) ($rm['end_date'] ?? ''));
              if ($rNp === '' && !empty($rm['join_date'])) {
                  $rMos = preg_match('/(\d+)/', (string) ($rm['plan'] ?? '1'), $rpm) ? max(1, (int) $rpm[1]) : 1;
                  $rNp = date('Y-m-d', strtotime($rm['join_date'] . " +{$rMos} months"));
              }
            ?>
              <tr>
                <td><b><?= $e($rm['name'] ?? '') ?></b><br><small style="color:var(--mute)"><?= $e($rm['phone'] ?? '') ?></small></td>
                <td><?= $e($rm['plan'] ?? '') ?><br><small style="color:var(--mute)">Next: <?= $e($rNp ?: 'N/A') ?></small></td>
                <td>₹<?= number_format($rTot) ?></td>
                <td style="color:var(--emerald);font-weight:600">₹<?= number_format($rPaid) ?></td>
                <td style="color:<?= $rDue > 0 ? '#B91C1C' : 'var(--mute)' ?>;font-weight:600">₹<?= number_format($rDue) ?></td>
                <td><span class="pill <?= $rPres ? 'done' : 'new' ?>"><?= $rPres ? 'Present' : 'Absent' ?></span></td>
                <td><b><?= count($rAtt) ?></b> days <button type="button" class="btn ghost no-print" onclick='openAttCalendar(<?= json_encode(["name" => (string) ($rm["name"] ?? ""), "role" => "Member · " . (string) ($rm["plan"] ?? ""), "join" => (string) ($rm["join_date"] ?? ""), "dates" => array_values($rAtt)], JSON_HEX_APOS | JSON_HEX_QUOT) ?>)' style="padding:3px 8px;font-size:.68rem;margin-left:4px">Calendar</button></td>
              </tr>
            <?php endforeach; ?>
            </tbody>
          </table>
        <?php endif; ?>
      </div>
      </div>

      <div class="subtab-panel" data-subpanel="trainers_report">
      <div class="panel">
        <h2>Trainer Salary &amp; Attendance Report</h2>
        <div class="bar-list" style="margin-bottom:14px">
          <div class="bar-row"><span>Monthly Payroll Total</span><b>₹<?= number_format($trnSalTotal) ?></b></div>
          <div class="bar-row"><span>Salary Paid This Month</span><b style="color:var(--emerald)">₹<?= number_format($trnSalPaid) ?></b></div>
          <div class="bar-row"><span>Salary Pending Due</span><b style="color:var(--orange)">₹<?= number_format($trnSalDue) ?></b></div>
          <div class="bar-row"><span>Trainers Present Today</span><b><?= $trnPresent ?> / <?= count($trainers) ?></b></div>
          <div class="bar-row"><span>Net Cashflow (Fees Collected &minus; Salary Paid)</span><b style="color:<?= ($memCollected - $trnSalPaid) >= 0 ? 'var(--emerald)' : '#B91C1C' ?>">₹<?= number_format($memCollected - $trnSalPaid) ?></b></div>
        </div>
        <?php if (!$trainers): ?>
          <p style="color:var(--mute);font-size:.9rem">No trainers added yet.</p>
        <?php else: ?>
          <table>
            <thead><tr><th>Trainer</th><th>Role &amp; Shift</th><th>Monthly Salary</th><th>Paid</th><th>Due</th><th>Today</th><th>Total Days</th></tr></thead>
            <tbody>
            <?php foreach (array_reverse($trainers) as $rt):
              $rtSal = (int) ($rt['salary'] ?? 0);
              $rtPaid = (int) ($rt['paid_month'] ?? 0);
              $rtDue = max(0, $rtSal - $rtPaid);
              $rtAtt = is_array($rt['attendance'] ?? null) ? $rt['attendance'] : [];
              $rtPres = in_array($todayDate, $rtAtt, true);
            ?>
              <tr>
                <td><b><?= $e($rt['name'] ?? '') ?></b><br><small style="color:var(--mute)"><?= $e($rt['phone'] ?? '') ?></small></td>
                <td><?= $e($rt['role'] ?? '') ?><br><small style="color:var(--mute)"><?= $e($rt['shift'] ?? '') ?></small></td>
                <td>₹<?= number_format($rtSal) ?></td>
                <td style="color:var(--emerald);font-weight:600">₹<?= number_format($rtPaid) ?></td>
                <td style="color:<?= $rtDue > 0 ? '#B91C1C' : 'var(--mute)' ?>;font-weight:600">₹<?= number_format($rtDue) ?></td>
                <td><span class="pill <?= $rtPres ? 'done' : 'new' ?>"><?= $rtPres ? 'Present' : 'Absent' ?></span></td>
                <td><b><?= count($rtAtt) ?></b> days <button type="button" class="btn ghost no-print" onclick='openAttCalendar(<?= json_encode(["name" => (string) ($rt["name"] ?? ""), "role" => "Trainer · " . (string) ($rt["role"] ?? ""), "join" => (string) ($rt["join_date"] ?? ""), "dates" => array_values($rtAtt)], JSON_HEX_APOS | JSON_HEX_QUOT) ?>)' style="padding:3px 8px;font-size:.68rem;margin-left:4px">Calendar</button></td>
              </tr>
            <?php endforeach; ?>
            </tbody>
          </table>
        <?php endif; ?>
      </div>
      </div>

      <div class="subtab-panel" data-subpanel="gaps">
      <div class="panel">
        <h2>Unanswered Chat Questions (Actionable Gaps)</h2>
        <?php if (!$unmatchedQ): ?>
          <p style="color:var(--mute);font-size:.9rem">All asked questions were answered by the gym chat assistant.</p>
        <?php else: ?>
          <div class="bar-list">
            <?php foreach (array_slice($unmatchedQ, 0, 10) as $uq): ?>
              <div class="bar-row"><span><?= $e($uq['question'] ?? '') ?></span><small style="color:var(--mute)"><?= $e($uq['asked_at'] ?? '') ?></small></div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>
      </div>
    </section>

    <!-- ACTIVITY LOGS TAB -->
    <section class="tab" data-panel="logs">
      <div class="panel">
        <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;margin-bottom:14px">
          <h2 style="margin:0">Project Activity Logs (Every Movement)</h2>
          <?php if ($actLogs): ?>
            <button type="button" class="btn" id="openLogsModal">View All Logs (<?= count($actLogs) ?>)</button>
          <?php endif; ?>
        </div>
        <?php if (!$actLogs): ?>
          <p style="color:var(--mute);font-size:.9rem">No activity logged yet.</p>
        <?php else: ?>
          <table>
            <thead><tr><th>Time</th><th>Actor</th><th>Action</th><th>Details</th><th>Device</th></tr></thead>
            <tbody>
            <?php foreach (array_slice($actLogs, 0, 25) as $lg): ?>
              <tr>
                <td><small style="color:var(--mute)"><?= $e($lg['time'] ?? '') ?></small></td>
                <td><span class="pill <?= ($lg['actor'] ?? '') === 'Admin' ? 'done' : 'new' ?>"><?= $e($lg['actor'] ?? '') ?></span></td>
                <td><b><?= $e($lg['action'] ?? '') ?></b></td>
                <td><small style="color:var(--mute)"><?= $e($lg['detail'] ?? '') ?></small></td>
                <td><small style="color:var(--mute)"><?= $e($lg['device'] ?? '') ?></small></td>
              </tr>
            <?php endforeach; ?>
            </tbody>
          </table>
        <?php endif; ?>
      </div>
    </section>

    <!-- ALL LOGS MODAL -->
    <div id="logsModal" role="dialog" aria-modal="true" aria-label="All Activity Logs" hidden style="position:fixed;inset:0;z-index:200;background:rgba(15,23,42,.65);backdrop-filter:blur(6px);display:flex;align-items:center;justify-content:center;padding:18px">
      <div style="background:#FFF;border:1px solid var(--line);border-radius:18px;width:min(960px,100%);max-height:86vh;display:flex;flex-direction:column;overflow:hidden;box-shadow:0 24px 60px rgba(15,23,42,.25)">
        <div style="display:flex;justify-content:space-between;align-items:center;gap:12px;padding:16px 20px;border-bottom:1px solid var(--line);background:#F8FAFC">
          <h2 style="margin:0;font-size:1.15rem">All Activity Logs (<?= count($actLogs) ?>)</h2>
          <input id="logSearch" type="search" placeholder="Filter by actor, action, or detail..." style="margin-left:auto;max-width:260px;width:100%;padding:7px 12px;border:1px solid var(--line);border-radius:8px;font:inherit;font-size:.84rem">
          <button type="button" id="closeLogsModal" aria-label="Close" style="background:none;border:0;font-size:1.7rem;line-height:1;cursor:pointer;color:var(--mute)">×</button>
        </div>
        <div style="overflow:auto;padding:0 20px 20px">
          <table id="allLogsTbl">
            <thead><tr><th>Time</th><th>Actor</th><th>Action</th><th>Details</th><th>IP</th><th>Device</th></tr></thead>
            <tbody>
            <?php foreach ($actLogs as $lg): ?>
              <tr>
                <td><small style="color:var(--mute);white-space:nowrap"><?= $e($lg['time'] ?? '') ?></small></td>
                <td><span class="pill <?= ($lg['actor'] ?? '') === 'Admin' ? 'done' : 'new' ?>"><?= $e($lg['actor'] ?? '') ?></span></td>
                <td><b><?= $e($lg['action'] ?? '') ?></b></td>
                <td><small style="color:var(--mute)"><?= $e($lg['detail'] ?? '') ?></small></td>
                <td><small style="color:var(--mute)"><?= $e($lg['ip'] ?? '') ?></small></td>
                <td><small style="color:var(--mute)"><?= $e($lg['device'] ?? '') ?></small></td>
              </tr>
            <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>

    <!-- RATES TAB -->
    <section class="tab" data-panel="rates">
      <div class="panel">
        <h2>Manage Membership Rates (Live on Pricing Page)</h2>
        <div class="rate-grid">
          <?php foreach ($plansList as $p): ?>
            <form method="post" class="rate-card"><?= $csrfInput ?>
              <input type="hidden" name="pid" value="<?= $e($p['id'] ?? '') ?>">
              <label>Plan Title <input name="title" value="<?= $e($p['title'] ?? '') ?>" required></label>
              <label>Price <input name="price" value="<?= $e($p['price'] ?? '') ?>" required style="color:#e84e1b;font-weight:700"></label>
              <label>Subtitle <input name="subtitle" value="<?= $e($p['subtitle'] ?? '') ?>"></label>
              <label>Badge (optional) <input name="badge" value="<?= $e($p['badge'] ?? '') ?>" placeholder="BEST VALUE"></label>
              <label>Features (one per line)<textarea name="features" rows="4"><?= $e(implode("\n", $p['features'] ?? [])) ?></textarea></label>
              <label style="display:flex;align-items:center;gap:6px;color:var(--text)"><input type="checkbox" name="best" value="1" <?= !empty($p['best']) ? 'checked' : '' ?> style="width:auto;margin:0"> Highlight as Best Value</label>
              <div style="display:flex;gap:8px;margin-top:4px">
                <button class="btn" type="submit" name="plan_action" value="save" style="flex:1">Save</button>
                <button class="btn ghost" type="submit" name="plan_action" value="del_plan" onclick="return confirm('Delete this plan?')">Delete</button>
              </div>
            </form>
          <?php endforeach; ?>
        </div>
        <h3 style="font-size:1rem;margin-bottom:10px;color:#e84e1b">Add New Plan</h3>
        <form method="post" class="add-form"><?= $csrfInput ?>
          <label>Title <input name="title" placeholder="e.g. Couple 3 Months" required></label>
          <label>Price <input name="price" placeholder="e.g. ₹2,200" required></label>
          <label>Subtitle <input name="subtitle" placeholder="2 people · Full access"></label>
          <label>Badge <input name="badge" placeholder="NEW"></label>
          <label style="grid-column:1/-1">Features (one per line)<textarea name="features" rows="2" placeholder="Full floor access&#10;Free diet chart"></textarea></label>
          <label style="display:flex;align-items:center;gap:6px;color:var(--text)"><input type="checkbox" name="best" value="1" style="width:auto;margin:0"> Highlight</label>
          <button class="btn" type="submit" name="plan_action" value="add">Add Plan</button>
        </form>
      </div>
    </section>

    <section class="tab" data-panel="media">
      <div class="grid2" style="margin-bottom:20px">
        <div class="card">
          <h3>Upload Image</h3>
          <form method="post" enctype="multipart/form-data" class="add-form" style="grid-template-columns:1fr">
            <?= $csrfInput ?>
            <input type="hidden" name="media_action" value="upload_image">
            <label>Choose Image (.jpg, .png, .webp)
              <input type="file" name="media_file" accept=".jpg,.jpeg,.png,.webp" required>
            </label>
            <label>Gallery Category
              <select name="img_category">
                <option value="workout">Workout Zone (image/)</option>
                <option value="floor">Gym Floor &amp; Equipment (image/)</option>
                <option value="transformation">Transformation (transformation/)</option>
                <option value="womensday">Women's Day (womensday/)</option>
                <option value="community">Training &amp; Community (image/)</option>
              </select>
            </label>
            <button class="btn" type="submit">Upload Image</button>
            <small style="color:var(--mute);font-size:.74rem">Max file size: <?= $e((string) ini_get('upload_max_filesize')) ?></small>
          </form>
        </div>

        <div class="card">
          <h3>Upload Video</h3>
          <form method="post" enctype="multipart/form-data" class="add-form" style="grid-template-columns:1fr">
            <?= $csrfInput ?>
            <input type="hidden" name="media_action" value="upload_video">
            <label>Choose Video (.mp4, .webm, .mov)
              <input type="file" name="media_file" accept=".mp4,.webm,.mov" required>
            </label>
            <label>Video Title (optional)
              <input type="text" name="vid_title" placeholder="e.g. CrossFit Battle Rope Session">
            </label>
            <button class="btn" type="submit">Upload Video</button>
            <small style="color:var(--mute);font-size:.74rem">Max file size: <?= $e((string) ini_get('upload_max_filesize')) ?></small>
          </form>
        </div>
      </div>

      <div class="card" style="margin-bottom:20px">
        <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;margin-bottom:8px">
          <h3 style="margin:0">Uploaded Images (<?= count($mediaImages) ?>)</h3>
          <?php if ($mediaImages): ?>
            <form id="bulkDeleteImagesForm" method="post" style="display:flex;gap:10px;align-items:center;flex-wrap:wrap" onsubmit="const c=document.querySelectorAll('.img-bulk-cb:checked').length;return c>0&&confirm('Delete '+c+' selected image(s)?');">
              <?= $csrfInput ?>
              <input type="hidden" name="media_action" value="delete_media_bulk">
              <label style="display:inline-flex;align-items:center;gap:5px;font-size:.78rem;font-weight:600;cursor:pointer">
                <input type="checkbox" id="selectAllImgs" style="width:15px;height:15px;accent-color:#e84e1b"> Select All
              </label>
              <button type="submit" id="delSelImgsBtn" class="btn ghost" disabled style="padding:5px 12px;font-size:.75rem;color:#E11D48;border-color:#FECDD3">Delete Selected (0)</button>
            </form>
          <?php endif; ?>
        </div>
        <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(160px,1fr));gap:12px;margin-top:12px">
          <?php foreach ($mediaImages as $img): ?>
            <div style="border:1px solid var(--line);border-radius:10px;padding:8px;background:#FFF;display:flex;flex-direction:column;gap:6px">
              <label style="display:flex;align-items:center;justify-content:space-between;gap:6px;font-size:.72rem;font-weight:600;color:var(--mute);cursor:pointer">
                <span style="display:inline-flex;align-items:center;gap:5px"><input type="checkbox" class="img-bulk-cb" form="bulkDeleteImagesForm" name="media_paths[]" value="<?= $e($img['src']) ?>" style="width:15px;height:15px;accent-color:#e84e1b"> Select</span>
                <span><?= round($img['size'] / 1024, 1) ?> KB</span>
              </label>
              <img src="<?= $e($img['src']) ?>" alt="" style="width:100%;height:100px;object-fit:cover;border-radius:6px">
              <div style="font-size:.72rem;font-weight:600;word-break:break-all"><?= $e($img['name']) ?></div>
              <div style="font-size:.68rem;color:var(--mute)"><?= $e($img['category']) ?></div>
              <div style="font-size:.66rem;color:var(--mute)">Uploaded: <?= $e(date('d M Y, h:i A', (int) ($img['mtime'] ?? time()))) ?></div>
              <form method="post" onsubmit="return confirm('Delete <?= $e($img['name']) ?>?')" style="margin-top:auto">
                <?= $csrfInput ?>
                <input type="hidden" name="media_action" value="delete_media">
                <input type="hidden" name="media_path" value="<?= $e($img['src']) ?>">
                <button type="submit" class="btn ghost" style="width:100%;padding:5px 8px;font-size:.72rem;color:#E11D48;border-color:#FECDD3">Delete</button>
              </form>
            </div>
          <?php endforeach; ?>
        </div>
      </div>

      <div class="card">
        <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;margin-bottom:8px">
          <h3 style="margin:0">Uploaded Videos (<?= count($mediaVideos) ?>)</h3>
          <?php if ($mediaVideos): ?>
            <form id="bulkDeleteVideosForm" method="post" style="display:flex;gap:10px;align-items:center;flex-wrap:wrap" onsubmit="const c=document.querySelectorAll('.vid-bulk-cb:checked').length;return c>0&&confirm('Delete '+c+' selected video(s)?');">
              <?= $csrfInput ?>
              <input type="hidden" name="media_action" value="delete_media_bulk">
              <label style="display:inline-flex;align-items:center;gap:5px;font-size:.78rem;font-weight:600;cursor:pointer">
                <input type="checkbox" id="selectAllVids" style="width:15px;height:15px;accent-color:#e84e1b"> Select All
              </label>
              <button type="submit" id="delSelVidsBtn" class="btn ghost" disabled style="padding:5px 12px;font-size:.75rem;color:#E11D48;border-color:#FECDD3">Delete Selected (0)</button>
            </form>
          <?php endif; ?>
        </div>
        <div style="overflow-x:auto;margin-top:10px">
          <table>
            <thead><tr><th>Select</th><th>Thumbnail</th><th>Title</th><th>File</th><th>Category</th><th>Size</th><th>Uploaded</th><th>Action</th></tr></thead>
            <tbody>
              <?php foreach ($mediaVideos as $vid): $safeVidSrc = str_replace('#', '%23', $vid['file']) . '#t=0.5'; ?>
                <tr>
                  <td><input type="checkbox" class="vid-bulk-cb" form="bulkDeleteVideosForm" name="media_paths[]" value="<?= $e($vid['file']) ?>" aria-label="Select <?= $e($vid['name']) ?>" style="width:16px;height:16px;accent-color:#e84e1b"></td>
                  <td>
                    <video src="<?= $e($safeVidSrc) ?>" preload="metadata" muted playsinline controls style="width:120px;height:68px;object-fit:cover;border-radius:6px;background:#000;display:block"></video>
                  </td>
                  <td><b><?= $e($vid['title']) ?></b></td>
                  <td style="font-size:.76rem;color:var(--mute)"><?= $e($vid['name']) ?></td>
                  <td><span class="pill new"><?= $e($vid['category']) ?></span></td>
                  <td><?= round($vid['size'] / (1024 * 1024), 2) ?> MB</td>
                  <td style="font-size:.74rem;color:var(--mute);white-space:nowrap"><?= $e(date('d M Y, h:i A', (int) ($vid['mtime'] ?? time()))) ?></td>
                  <td>
                    <form method="post" onsubmit="return confirm('Delete <?= $e($vid['name']) ?>?')">
                      <?= $csrfInput ?>
                      <input type="hidden" name="media_action" value="delete_media">
                      <input type="hidden" name="media_path" value="<?= $e($vid['file']) ?>">
                      <button type="submit" class="btn ghost" style="padding:5px 10px;font-size:.75rem;color:#E11D48;border-color:#FECDD3">Delete</button>
                    </form>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>
    </section>

    <!-- ADMIN PROFILE TAB -->
    <section class="tab" data-panel="profile">
      <div class="panel">
        <h2>Admin &amp; Gym Profile (Reflects Live Across Website)</h2>
        <p style="color:var(--mute);font-size:.86rem;margin-bottom:16px">Update your gym phone number, WhatsApp contact, address, timings, or dashboard password. Changes here immediately reflect across the website (Contact, Footer, Trial WhatsApp links, Diet Popup, Plans, Chat Assistant, and Receipts).</p>
        <form method="post" id="profileForm" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:14px">
          <?= $csrfInput ?>
          <label style="display:grid;gap:4px;font-size:.8rem;font-weight:600">Gym Name
            <input name="gym_name" value="<?= $e($siteProfile['gym_name']) ?>" required style="padding:9px 12px;border:1.5px solid var(--line);border-radius:10px;font:inherit">
          </label>
          <label style="display:grid;gap:4px;font-size:.8rem;font-weight:600">Owner / Head Coach Name
            <input name="owner_name" value="<?= $e($siteProfile['owner_name']) ?>" required style="padding:9px 12px;border:1.5px solid var(--line);border-radius:10px;font:inherit">
          </label>
          <label style="display:grid;gap:4px;font-size:.8rem;font-weight:600">Official Phone &amp; WhatsApp (10 Digits Only)
            <input name="phone" id="profPhone" type="tel" inputmode="numeric" maxlength="10" pattern="[0-9]{10}" title="Enter a valid 10-digit mobile number" value="<?= $e($siteProfile['phone']) ?>" placeholder="7389977223" required style="padding:9px 12px;border:1.5px solid var(--line);border-radius:10px;font:inherit">
          </label>
          <label style="display:grid;gap:4px;font-size:.8rem;font-weight:600">Email (Optional)
            <input name="email" type="email" value="<?= $e($siteProfile['email'] ?? '') ?>" placeholder="fitztechnogym@gmail.com" style="padding:9px 12px;border:1.5px solid var(--line);border-radius:10px;font:inherit">
          </label>
          <label style="display:grid;gap:4px;font-size:.8rem;font-weight:600">Morning Shift Hours
            <input name="morning_hours" value="<?= $e($siteProfile['morning_hours']) ?>" required style="padding:9px 12px;border:1.5px solid var(--line);border-radius:10px;font:inherit">
          </label>
          <label style="display:grid;gap:4px;font-size:.8rem;font-weight:600">Evening Shift Hours
            <input name="evening_hours" value="<?= $e($siteProfile['evening_hours']) ?>" required style="padding:9px 12px;border:1.5px solid var(--line);border-radius:10px;font:inherit">
          </label>
          <label style="display:grid;gap:4px;font-size:.8rem;font-weight:600">Short Address (Header / Receipts)
            <input name="short_address" value="<?= $e($siteProfile['short_address']) ?>" required style="padding:9px 12px;border:1.5px solid var(--line);border-radius:10px;font:inherit">
          </label>
          <label style="display:grid;gap:4px;font-size:.8rem;font-weight:600">Google Plus Code
            <input name="plus_code" value="<?= $e($siteProfile['plus_code']) ?>" style="padding:9px 12px;border:1.5px solid var(--line);border-radius:10px;font:inherit">
          </label>
          <label style="grid-column:1/-1;display:grid;gap:4px;font-size:.8rem;font-weight:600">Full Address
            <input name="address" value="<?= $e($siteProfile['address']) ?>" required style="padding:9px 12px;border:1.5px solid var(--line);border-radius:10px;font:inherit">
          </label>
          <label style="display:grid;gap:4px;font-size:.8rem;font-weight:600">Instagram URL
            <input name="instagram" type="url" value="<?= $e($siteProfile['instagram']) ?>" style="padding:9px 12px;border:1.5px solid var(--line);border-radius:10px;font:inherit">
          </label>
          <label style="display:grid;gap:4px;font-size:.8rem;font-weight:600">YouTube URL
            <input name="youtube" type="url" value="<?= $e($siteProfile['youtube']) ?>" style="padding:9px 12px;border:1.5px solid var(--line);border-radius:10px;font:inherit">
          </label>
          <label style="display:grid;gap:4px;font-size:.8rem;font-weight:600">Google Place ID (Optional, for Auto Reviews)
            <input name="google_place_id" value="<?= $e($siteProfile['google_place_id'] ?? '') ?>" placeholder="e.g. ChIJ..." style="padding:9px 12px;border:1.5px solid var(--line);border-radius:10px;font:inherit">
          </label>
          <label style="display:grid;gap:4px;font-size:.8rem;font-weight:600">Google Places API Key (Optional — kept private)
            <input name="google_places_api_key" type="password" value="" placeholder="<?= !empty($siteProfile['google_places_api_key']) ? 'Saved (leave blank to keep)' : 'AIza...' ?>" style="padding:9px 12px;border:1.5px solid var(--line);border-radius:10px;font:inherit">
          </label>
          <label style="grid-column:1/-1;display:grid;gap:4px;font-size:.8rem;font-weight:600">New Admin Password (Leave blank to keep current password)
            <input name="new_pass" type="password" minlength="6" placeholder="Min 6 characters (optional)" style="padding:9px 12px;border:1.5px solid var(--line);border-radius:10px;font:inherit;max-width:340px">
          </label>
          <div style="grid-column:1/-1;display:flex;gap:10px;flex-wrap:wrap;align-items:center">
            <button type="submit" name="profile_action" value="save_profile" class="btn">Save Profile</button>
            <small style="color:var(--mute)">Live Preview: WhatsApp `+<?= $e($siteProfile['whatsapp']) ?>` · Display `<?= $e($siteProfile['phone_display']) ?>`<?= !empty($siteProfile['updated_at']) ? ' · Last updated: ' . $e($siteProfile['updated_at']) . ' IST' : '' ?></small>
          </div>
        </form>
      </div>

      <div class="panel">
        <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;margin-bottom:12px">
          <div>
            <h2 style="margin:0">Real Reviews &amp; Monthly Auto-Sync (Last Day of Every Month)</h2>
            <small style="color:var(--mute)">
              Last updated: <b><?= $e((string) ($reviewsPayload['last_updated'] ?? date('Y-m-d H:i:s'))) ?> IST</b>
              &middot; Next auto-update: <b><?= $e(date('d M Y', strtotime((string) ($reviewsPayload['next_auto_update'] ?? date('Y-m-t'))))) ?></b> (Last day of month)
            </small>
          </div>
          <form method="post" style="display:inline"><?= $csrfInput ?><button type="submit" name="review_action" value="sync_google" class="btn">Sync Google Reviews Now</button></form>
        </div>
        <form method="post" class="add-form" style="margin-bottom:16px">
          <?= $csrfInput ?>
          <label>Reviewer Name <input name="author" placeholder="e.g. Rahul Verma" required></label>
          <label>Source
            <select name="source">
              <option value="Google">Google</option>
              <option value="Justdial">Justdial</option>
              <option value="Verified Member">Verified Member</option>
            </select>
          </label>
          <label>Stars
            <select name="rating">
              <option value="5">5 ★</option>
              <option value="4">4 ★</option>
              <option value="3">3 ★</option>
            </select>
          </label>
          <label>Date / Label <input name="time_desc" value="<?= $e(date('M Y')) ?>" placeholder="e.g. 2 weeks ago"></label>
          <label style="grid-column:1/-1">Review Text <input name="text" placeholder="Paste real review text from Google or Justdial..." required></label>
          <button type="submit" name="review_action" value="add_review" class="btn">Add Real Review</button>
        </form>
        <table>
          <thead><tr><th>Reviewer</th><th>Source &amp; Rating</th><th>Review</th><th>Action</th></tr></thead>
          <tbody>
          <?php foreach (($reviewsPayload['reviews'] ?? []) as $rv): ?>
            <tr>
              <td><b><?= $e((string) ($rv['author'] ?? '')) ?></b><br><small style="color:var(--mute)"><?= $e((string) ($rv['time_desc'] ?? '')) ?></small></td>
              <td><span class="pill done"><?= $e((string) ($rv['source'] ?? 'Google')) ?> · <?= (int) ($rv['rating'] ?? 5) ?>★</span></td>
              <td style="font-size:.82rem;max-width:420px"><?= $e((string) ($rv['text'] ?? '')) ?></td>
              <td>
                <form method="post" style="display:inline"><?= $csrfInput ?><input type="hidden" name="rid" value="<?= $e((string) ($rv['id'] ?? '')) ?>"><button type="submit" name="review_action" value="del_review" onclick="return confirm('Delete this review?')">Delete</button></form>
              </td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </section>
  </main>
</div>

<!-- Edit Member Modal -->
<div id="editMemberModal" hidden style="display:none;position:fixed;inset:0;z-index:999;background:rgba(15,23,42,.65);align-items:center;justify-content:center;padding:20px">
  <div style="background:#FFF;border-radius:16px;max-width:520px;width:100%;padding:24px;box-shadow:0 24px 60px rgba(0,0,0,.35);border-top:4px solid #e84e1b">
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:14px">
      <strong style="font-size:1.05rem;color:#0F172A">Edit Member Entry</strong>
      <button type="button" id="closeEditMemberModal" class="btn ghost" style="padding:4px 10px">&times;</button>
    </div>
    <form method="post" class="add-form" style="display:grid;grid-template-columns:1fr 1fr;gap:10px">
      <?= $csrfInput ?>
      <input type="hidden" name="mid" id="editMemId">
      <label>Full Name <input name="name" id="editMemName" required></label>
      <label>Phone (10-digit) <input name="phone" id="editMemPhone" type="tel" inputmode="numeric" maxlength="10" pattern="[0-9]{10}" title="Enter a valid 10-digit mobile number" required></label>
      <label>Email <input name="email" id="editMemEmail" type="email"></label>
      <label>Plan <input name="plan" id="editMemPlan" required></label>
      <label>Join Date <input name="join_date" id="editMemJoin" type="date"></label>
      <label>Next Payment Date <input name="end_date" id="editMemEnd" type="date"></label>
      <label>Total Fee (₹) <input name="total" id="editMemTotal" type="number" min="0" required></label>
      <label>Paid (₹) <input name="paid" id="editMemPaid" type="number" min="0" required></label>
      <div style="grid-column:1/-1;display:flex;gap:10px;justify-content:flex-end;margin-top:6px">
        <button type="button" id="cancelEditMemberBtn" class="btn ghost">Cancel</button>
        <button type="submit" name="mem_action" value="edit_mem" class="btn">Save Changes</button>
      </div>
    </form>
  </div>
</div>

<!-- Edit Trainer Modal -->
<div id="editTrainerModal" hidden style="display:none;position:fixed;inset:0;z-index:999;background:rgba(15,23,42,.65);align-items:center;justify-content:center;padding:20px">
  <div style="background:#FFF;border-radius:16px;max-width:520px;width:100%;padding:24px;box-shadow:0 24px 60px rgba(0,0,0,.35);border-top:4px solid #e84e1b">
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:14px">
      <strong style="font-size:1.05rem;color:#0F172A">Edit Trainer Entry</strong>
      <button type="button" id="closeEditTrainerModal" class="btn ghost" style="padding:4px 10px">&times;</button>
    </div>
    <form method="post" class="add-form" style="display:grid;grid-template-columns:1fr 1fr;gap:10px">
      <?= $csrfInput ?>
      <input type="hidden" name="tid" id="editTrnId">
      <label>Trainer Name <input name="name" id="editTrnName" required></label>
      <label>Role / Specialty <input name="role" id="editTrnRole" required></label>
      <label>Phone (10-digit) <input name="phone" id="editTrnPhone" type="tel" inputmode="numeric" maxlength="10" pattern="[0-9]{10}" title="Enter a valid 10-digit mobile number" required></label>
      <label>Shift <input name="shift" id="editTrnShift" required></label>
      <label>Join Date <input name="join_date" id="editTrnJoin" type="date"></label>
      <label>Next Salary Date <input name="next_salary_date" id="editTrnNextSal" type="date"></label>
      <label>Monthly Salary (₹) <input name="salary" id="editTrnSalary" type="number" min="0" required></label>
      <label>Paid This Month (₹) <input name="paid_month" id="editTrnPaid" type="number" min="0" required></label>
      <div style="grid-column:1/-1;display:flex;gap:10px;justify-content:flex-end;margin-top:6px">
        <button type="button" id="cancelEditTrainerBtn" class="btn ghost">Cancel</button>
        <button type="submit" name="trn_action" value="edit_trn" class="btn">Save Changes</button>
      </div>
    </form>
  </div>
</div>

<!-- Payment Due Notification Popup Modal -->
<div id="duePopupModal" hidden style="display:none;position:fixed;inset:0;z-index:1000;background:rgba(15,23,42,.65);align-items:center;justify-content:center;padding:20px">
  <div style="background:#FFF;border-radius:16px;max-width:540px;width:100%;padding:24px;box-shadow:0 24px 60px rgba(0,0,0,.35);border-top:4px solid #e84e1b">
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:12px">
      <div>
        <strong style="font-size:1.05rem;color:#9A3412">Payment &amp; Salary Notifications (<?= $totalDueAlerts ?>)</strong>
        <div style="font-size:.76rem;color:#64748B">Members due today/overdue &amp; trainers within 1 day of salary date</div>
      </div>
      <button type="button" id="closeDuePopupModal" class="btn ghost" style="padding:4px 10px">&times;</button>
    </div>
    <?php if ($totalDueAlerts === 0): ?>
      <p style="font-size:.86rem;color:#64748B;padding:12px;background:#F8FAFC;border-radius:10px">No member payments or trainer salaries are due right now.</p>
    <?php else: ?>
      <div style="display:grid;gap:8px;max-height:50vh;overflow-y:auto;margin-bottom:14px">
        <?php foreach ($dueAlertTrainers as $taItem):
          $dt = $taItem['t'];
          $tDigitsPop = preg_replace('/\D/', '', (string) ($dt['phone'] ?? ''));
          if (strlen($tDigitsPop) === 10) $tDigitsPop = '91' . $tDigitsPop;
          $tTag = $taItem['days_left'] < 0 ? ('Overdue ' . abs($taItem['days_left']) . 'd') : ($taItem['days_left'] === 0 ? 'Due Today' : 'Tomorrow (1d left)');
          $tMsgPop = "Hi {$dt['name']}, salary update from {$siteProfile['gym_name']}: your salary date is {$taItem['next']}" . ($taItem['due'] > 0 ? " (Pending: ₹{$taItem['due']})" : '') . ".";
        ?>
          <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px;background:#EEF2FF;padding:10px 12px;border-radius:10px;border:1px solid #C7D2FE;font-size:.82rem">
            <div>
              <span class="pill new" style="margin-right:6px;background:#4F46E5;color:#FFF;border-color:#4F46E5">Trainer Salary</span>
              <b><?= $e($dt['name'] ?? '') ?></b> (<?= $e($dt['phone'] ?? '') ?>)<br>
              <small style="color:#3730A3">Salary Date: <b><?= $e($taItem['next']) ?></b> · <b><?= $e($tTag) ?></b><?= $taItem['due'] > 0 ? ' · Due ₹' . number_format($taItem['due']) : '' ?></small>
            </div>
            <?php if ($tDigitsPop): ?>
              <a class="btn" href="https://wa.me/<?= $e($tDigitsPop) ?>?text=<?= rawurlencode($tMsgPop) ?>" target="_blank" rel="noopener" style="padding:5px 10px;font-size:.74rem;background:#25D366;color:#0B141A">Send WhatsApp</a>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>
        <?php foreach ($dueAlertMembers as $da):
          $dm = $da['m'];
          $mDigitsPop = preg_replace('/\D/', '', (string) ($dm['phone'] ?? ''));
          if (strlen($mDigitsPop) === 10) $mDigitsPop = '91' . $mDigitsPop;
          $mMsgPop = "Hi {$dm['name']}, your {$siteProfile['gym_name']} ({$dm['plan']}) next payment date ({$da['next']}) has arrived." . ($da['due'] > 0 ? " Pending balance: ₹{$da['due']}." : "") . " Please renew at {$siteProfile['short_address']} or call {$siteProfile['phone_display']}.";
        ?>
          <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px;background:#FFF7ED;padding:10px 12px;border-radius:10px;border:1px solid #FED7AA;font-size:.82rem">
            <div>
              <b><?= $e($dm['name'] ?? '') ?></b> (<?= $e($dm['phone'] ?? '') ?>)<br>
              <small style="color:#B91C1C">Next Payment: <b><?= $e($da['next']) ?></b><?= $da['due'] > 0 ? ' · Due ₹' . number_format($da['due']) : '' ?></small>
            </div>
            <?php if ($mDigitsPop): ?>
              <a class="btn" href="https://wa.me/<?= $e($mDigitsPop) ?>?text=<?= rawurlencode($mMsgPop) ?>" target="_blank" rel="noopener" style="padding:5px 10px;font-size:.74rem;background:#25D366;color:#0B141A">Send WhatsApp</a>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>
      </div>
      <div style="display:flex;gap:8px;flex-wrap:wrap;justify-content:flex-end">
        <a class="btn ghost" href="https://wa.me/<?= $e($siteProfile['whatsapp']) ?>?text=<?= rawurlencode($adminWaMsg) ?>" target="_blank" rel="noopener">Notify Admin (<?= $e($siteProfile['phone_display']) ?>)</a>
        <button type="button" id="popupSendAllWaBtn" class="btn" style="background:#25D366;color:#0B141A">Send All Due Reminders</button>
      </div>
    <?php endif; ?>
  </div>
</div>

<!-- Attendance Calendar Modal -->
<div id="attHistoryModal" hidden style="display:none;position:fixed;inset:0;z-index:1001;background:rgba(15,23,42,.65);align-items:center;justify-content:center;padding:20px">
  <div style="background:#FFF;border-radius:16px;max-width:540px;width:100%;padding:24px;box-shadow:0 24px 60px rgba(0,0,0,.35);border-top:4px solid #e84e1b">
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:12px">
      <div>
        <strong id="attCalName" style="font-size:1.05rem;color:#0F172A">Attendance Calendar</strong>
        <div id="attCalSub" style="font-size:.76rem;color:#64748B"></div>
      </div>
      <button type="button" id="closeAttModal" class="btn ghost" style="padding:4px 10px">&times;</button>
    </div>
    <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;margin-bottom:10px">
      <input type="month" id="attMonthPicker" style="padding:6px 10px;border:1.5px solid var(--line);border-radius:8px;font:inherit;font-size:.82rem">
      <div id="attCalStats" style="display:flex;gap:6px;flex-wrap:wrap;font-size:.76rem"></div>
    </div>
    <div id="attCalGridWrap"></div>
    <div style="display:flex;gap:12px;font-size:.74rem;color:var(--mute);margin-top:12px;flex-wrap:wrap">
      <span><b style="color:#047857">&#9632; Present</b> (Came)</span>
      <span><b style="color:#B91C1C">&#9632; Absent</b> (Did not come since Join Date)</span>
      <span><b style="color:#94A3B8">&#9632; Before Join / Future</b></span>
    </div>
  </div>
</div>

<!-- Payment Receipt Modal -->
<div id="receiptModal" hidden style="display:none;position:fixed;inset:0;z-index:999;background:rgba(15,23,42,.65);align-items:center;justify-content:center;padding:20px">
  <div style="background:#FFF;border-radius:16px;max-width:460px;width:100%;padding:24px;box-shadow:0 24px 60px rgba(0,0,0,.35);border-top:4px solid #e84e1b">
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:14px">
      <div>
        <strong style="font-size:1.1rem;color:#0F172A"><?= $e(strtoupper($siteProfile['gym_name'])) ?></strong>
        <div style="font-size:.76rem;color:#64748B"><?= $e($siteProfile['short_address']) ?> · <?= $e($siteProfile['phone_display']) ?></div>
      </div>
      <button type="button" id="closeReceiptModal" class="btn ghost" style="padding:4px 10px">&times;</button>
    </div>
    <div id="receiptBody" style="font-size:.86rem;display:grid;gap:6px;background:#F8FAFC;border:1px solid #E2E8F0;border-radius:10px;padding:14px;margin-bottom:16px"></div>
    <div style="display:flex;gap:10px;flex-wrap:wrap">
      <button type="button" class="btn ghost" onclick="window.print()" style="flex:1">Print / PDF</button>
      <a id="receiptWaBtn" href="#" target="_blank" rel="noopener" class="btn" style="flex:1;background:#25D366;color:#0B141A">Send to WhatsApp</a>
    </div>
  </div>
</div>

<script>
(() => {
  const SITE_PROFILE = <?= json_encode([
    'gym_name' => $siteProfile['gym_name'],
    'short_address' => $siteProfile['short_address'],
    'phone_display' => $siteProfile['phone_display'],
    'whatsapp' => $siteProfile['whatsapp'],
  ], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
  <?php
    $pubProf = $siteProfile;
    unset($pubProf['pass_hash'], $pubProf['google_place_id'], $pubProf['google_places_api_key']);
  ?>
  try {
    localStorage.setItem('fitz_site_profile_cache', <?= json_encode(json_encode($pubProf, JSON_UNESCAPED_UNICODE), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT) ?>);
    localStorage.setItem('fitz_site_plans_cache', <?= json_encode(json_encode(array_values($plansList), JSON_UNESCAPED_UNICODE), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT) ?>);
  } catch (e) {}
  const tiles = [...document.querySelectorAll('.tile[data-tab]')];
  const panels = [...document.querySelectorAll('.tab[data-panel]')];
  const title = document.getElementById('viewTitle');
  const DISABLED_TABS = new Set(<?= json_encode($disabledTabs) ?>);
  const HIDE_DISABLED = <?= !empty($featCfg['hide_disabled_tabs']) && !$isSuperAdmin ? 'true' : 'false' ?>;
  const LOCK_MSG = <?= json_encode((string) ($featCfg['lock_message'] ?? 'This feature is currently disabled on your plan.'), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
  const SUPPORT_PHONE = <?= json_encode((string) ($featCfg['support_contact'] ?? ''), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
  const names = { overview: 'Overview', media: 'Media Manager (Images & Videos)', leads: 'Leads & Bookings', members: 'Members & Payments', trainers: 'Trainers & Salary', visitors: 'Visitor Activity', questions: 'Gym Help Questions', rates: 'Membership Rates', analytics: 'Total Analytics Report', logs: 'Project Activity Logs', profile: 'Admin & Gym Profile' };

  // Mark or hide disabled tabs in sidebar for Client Admin
  tiles.forEach(t => {
    if (!DISABLED_TABS.has(t.dataset.tab)) return;
    if (HIDE_DISABLED) {
      t.style.display = 'none';
    } else {
      t.style.opacity = '0.58';
      t.insertAdjacentHTML('beforeend', '<span class="cnt" style="background:rgba(239,68,68,.25);color:#FCA5A5;margin-left:6px" title="Locked by Super Admin">🔒</span>');
    }
  });

  // Inject locked-feature fallback panel
  let lockedPanel = document.getElementById('lockedTabPanel');
  if (!lockedPanel && DISABLED_TABS.size > 0) {
    const mainEl = document.querySelector('.main');
    if (mainEl) {
      mainEl.insertAdjacentHTML('beforeend', `
        <section class="tab" id="lockedTabPanel" data-panel="__locked">
          <div class="panel" style="max-width:620px;margin:28px auto;text-align:center;padding:38px 28px;border-top:4px solid #EF4444">
            <div style="font-size:2.4rem;margin-bottom:10px">🔒</div>
            <h2 id="lockedTabName" style="font-size:1.35rem;margin-bottom:8px;color:#0F172A">Feature Locked</h2>
            <p style="color:var(--mute);font-size:.92rem;max-width:460px;margin:0 auto 20px">${LOCK_MSG}</p>
            <div style="display:flex;gap:10px;justify-content:center;flex-wrap:wrap">
              ${SUPPORT_PHONE ? `<a class="btn" style="background:#25D366;color:#0B141A" href="https://wa.me/91${SUPPORT_PHONE}?text=${encodeURIComponent('Hi, please activate the locked feature on my Fitz Techno Gym dashboard.')}" target="_blank" rel="noopener">Contact Developer on WhatsApp</a>` : ''}
              <button type="button" class="btn ghost" onclick="openTab('overview')">← Back to Overview</button>
            </div>
          </div>
        </section>`);
      lockedPanel = document.getElementById('lockedTabPanel');
    }
  }

  const open = id => {
    if (!names[id]) id = 'overview';
    if (DISABLED_TABS.has(id) && lockedPanel) {
      tiles.forEach(t => t.classList.toggle('on', t.dataset.tab === id));
      panels.forEach(p => p.classList.remove('on'));
      lockedPanel.classList.add('on');
      const ln = document.getElementById('lockedTabName');
      if (ln) ln.textContent = names[id] + ' — Locked';
      title.textContent = names[id] + ' (Locked)';
      history.replaceState(null, '', '#' + id);
      return;
    }
    if (lockedPanel) lockedPanel.classList.remove('on');
    tiles.forEach(t => t.classList.toggle('on', t.dataset.tab === id));
    panels.forEach(p => p.classList.toggle('on', p.dataset.panel === id));
    title.textContent = names[id];
    history.replaceState(null, '', '#' + id);
  };
  window.openTab = open;
  tiles.forEach(t => t.addEventListener('click', () => open(t.dataset.tab)));
  open((location.hash || '#overview').slice(1));

  const lm = document.getElementById('logsModal');
  const ob = document.getElementById('openLogsModal');
  const cb = document.getElementById('closeLogsModal');
  const ls = document.getElementById('logSearch');
  if (lm && ob) {
    const closeLm = () => { lm.style.display = 'none'; lm.hidden = true; };
    const openLm = () => { lm.hidden = false; lm.style.display = 'flex'; if (ls) ls.focus(); };
    closeLm();
    ob.addEventListener('click', openLm);
    cb.addEventListener('click', closeLm);
    lm.addEventListener('click', e => { if (e.target === lm) closeLm(); });
    addEventListener('keydown', e => { if (e.key === 'Escape' && !lm.hidden) closeLm(); });
    if (ls) ls.addEventListener('input', () => {
      const q = ls.value.toLowerCase();
      document.querySelectorAll('#allLogsTbl tbody tr').forEach(r => {
        r.style.display = r.textContent.toLowerCase().includes(q) ? '' : 'none';
      });
    });
  }

  // auto-calculate Last Date & Fee from Plan + Join Date in Add Member
  const mp = document.getElementById('memPlan');
  const mj = document.getElementById('memJoin');
  const me = document.getElementById('memEnd');
  const mt = document.getElementById('memTotal');
  const mpd = document.getElementById('memPaid');
  if (mp && mj && me) {
    const calcEnd = (updateFee) => {
      const opt = mp.options[mp.selectedIndex];
      const mos = parseInt(opt?.dataset.months || '1', 10) || 1;
      if (mj.value) {
        const dt = new Date(mj.value + 'T00:00:00');
        dt.setMonth(dt.getMonth() + mos);
        me.value = dt.toISOString().slice(0, 10);
      }
      if (updateFee && opt?.dataset.fee) {
        if (mt) mt.value = opt.dataset.fee;
        if (mpd) mpd.value = opt.dataset.fee;
      }
    };
    mp.addEventListener('change', () => calcEnd(true));
    mj.addEventListener('change', () => calcEnd(false));
    calcEnd(true);
  }

  // Payment Receipt Modal
  const rm = document.getElementById('receiptModal');
  const rb = document.getElementById('receiptBody');
  const rw = document.getElementById('receiptWaBtn');
  const rc = document.getElementById('closeReceiptModal');
  if (rm && rb && rw) {
    const closeRm = () => { rm.style.display = 'none'; rm.hidden = true; };
    window.openReceipt = (d) => {
      rb.innerHTML = `
        <div><b>Receipt No:</b> ${d.id}</div>
        <div><b>Member:</b> ${d.name} (${d.phone})</div>
        <div><b>Plan:</b> ${d.plan}</div>
        <div><b>Join Date:</b> ${d.join} &middot; <b>Next Payment:</b> ${d.next || 'N/A'}</div>
        <div><b>Last Payment:</b> ₹${Number(d.lastAmt).toLocaleString()} (${d.lastMode}) on ${d.lastDate}</div>
        <div><b>Total Fee:</b> ₹${Number(d.total).toLocaleString()} &middot; <b>Total Paid:</b> ₹${Number(d.paid).toLocaleString()} &middot; <b>Due:</b> ₹${Number(d.due).toLocaleString()}</div>
      `;
      let digits = String(d.phone || '').replace(/\D/g, '');
      if (digits.length === 10) digits = '91' + digits;
      const msg = `${SITE_PROFILE.gym_name.toUpperCase()} - PAYMENT RECEIPT\nReceipt: ${d.id}\nMember: ${d.name}\nPlan: ${d.plan}\nPaid: ₹${Number(d.paid).toLocaleString()} / ₹${Number(d.total).toLocaleString()}\nDue: ₹${Number(d.due).toLocaleString()}\nNext Payment Date: ${d.next || 'N/A'}\nThank you! ${SITE_PROFILE.short_address} (${SITE_PROFILE.phone_display})`;
      rw.href = `https://wa.me/${digits}?text=${encodeURIComponent(msg)}`;
      rm.hidden = false;
      rm.style.display = 'flex';
    };
    if (rc) rc.addEventListener('click', closeRm);
    rm.addEventListener('click', (e) => { if (e.target === rm) closeRm(); });
    addEventListener('keydown', (e) => { if (e.key === 'Escape' && !rm.hidden) closeRm(); });
  }

  // Edit Member Modal
  const em = document.getElementById('editMemberModal');
  const emc = document.getElementById('closeEditMemberModal');
  const emx = document.getElementById('cancelEditMemberBtn');
  if (em) {
    const closeEm = () => { em.style.display = 'none'; em.hidden = true; };
    window.openEditMember = (d) => {
      document.getElementById('editMemId').value = d.id || '';
      document.getElementById('editMemName').value = d.name || '';
      document.getElementById('editMemPhone').value = d.phone || '';
      document.getElementById('editMemEmail').value = d.email || '';
      document.getElementById('editMemPlan').value = d.plan || '';
      document.getElementById('editMemJoin').value = d.join_date || '';
      document.getElementById('editMemEnd').value = d.end_date || '';
      document.getElementById('editMemTotal').value = d.total ?? 0;
      document.getElementById('editMemPaid').value = d.paid ?? 0;
      em.hidden = false;
      em.style.display = 'flex';
    };
    if (emc) emc.addEventListener('click', closeEm);
    if (emx) emx.addEventListener('click', closeEm);
    em.addEventListener('click', (e) => { if (e.target === em) closeEm(); });
    addEventListener('keydown', (e) => { if (e.key === 'Escape' && !em.hidden) closeEm(); });
  }

  // Edit Trainer Modal
  const et = document.getElementById('editTrainerModal');
  const etc = document.getElementById('closeEditTrainerModal');
  const etx = document.getElementById('cancelEditTrainerBtn');
  if (et) {
    const closeEt = () => { et.style.display = 'none'; et.hidden = true; };
    window.openEditTrainer = (d) => {
      document.getElementById('editTrnId').value = d.id || '';
      document.getElementById('editTrnName').value = d.name || '';
      document.getElementById('editTrnRole').value = d.role || '';
      document.getElementById('editTrnPhone').value = d.phone || '';
      document.getElementById('editTrnShift').value = d.shift || '';
      document.getElementById('editTrnJoin').value = d.join_date || '';
      document.getElementById('editTrnNextSal').value = d.next_salary_date || '';
      document.getElementById('editTrnSalary').value = d.salary ?? 0;
      document.getElementById('editTrnPaid').value = d.paid_month ?? 0;
      et.hidden = false;
      et.style.display = 'flex';
    };
    if (etc) etc.addEventListener('click', closeEt);
    if (etx) etx.addEventListener('click', closeEt);
    et.addEventListener('click', (e) => { if (e.target === et) closeEt(); });
    addEventListener('keydown', (e) => { if (e.key === 'Escape' && !et.hidden) closeEt(); });
  }

  const sendAllBtn = document.getElementById('sendAllDueWaBtn');
  const openAllDueWa = () => {
    document.querySelectorAll('a[href^="https://wa.me/"]').forEach((a) => {
      if (a.textContent.includes('Send Reminder') || a.textContent.includes('Notify Admin')) {
        window.open(a.href, '_blank', 'noopener');
      }
    });
  };
  if (sendAllBtn) sendAllBtn.addEventListener('click', openAllDueWa);

  // Live Next Payment countdown & Due Popup Modal
  const updateLiveDays = () => {
    const now = new Date();
    const todayStart = new Date(now.getFullYear(), now.getMonth(), now.getDate()).getTime();
    const tomorrowStart = todayStart + 86400000;
    const pad2 = (n) => String(n).padStart(2, '0');
    document.querySelectorAll('.live-days-left[data-next-date]').forEach((el) => {
      const ds = el.dataset.nextDate;
      const wrap = el.closest('.live-clock-wrap') || el;
      const waBtn = el.closest('td')?.querySelector('.wa-notify-btn');
      const setWaState = (cls, pct) => {
        if (!waBtn) return;
        waBtn.classList.remove('wa-border-calm', 'wa-border-soon', 'wa-border-urgent');
        if (cls) waBtn.classList.add(cls);
        if (typeof pct === 'number') {
          waBtn.style.setProperty('--wa-pct', Math.max(0, Math.min(100, pct)).toFixed(2));
        }
      };
      if (!ds) { el.textContent = 'No date set'; setWaState('wa-border-calm', 100); return; }
      const parts = ds.split('-').map(Number);
      if (parts.length !== 3) return;
      const target = new Date(parts[0], parts[1] - 1, parts[2]).getTime();
      const jStr = waBtn?.dataset.joinDate || '';
      const jParts = jStr.split('-').map(Number);
      const joinStart = (jParts.length === 3) ? new Date(jParts[0], jParts[1] - 1, jParts[2]).getTime() : (target - 30 * 86400000);
      const totalSpan = (target > joinStart) ? (target - joinStart) : (30 * 86400000);
      const remPct = Math.max(0, Math.min(100, ((target - now.getTime()) / totalSpan) * 100));
      const diffDays = Math.round((target - todayStart) / 86400000);
      if (diffDays < 0) {
        wrap.style.color = '#B91C1C';
        el.textContent = `Overdue by ${Math.abs(diffDays)} day${Math.abs(diffDays) === 1 ? '' : 's'}`;
        setWaState('wa-border-urgent', 100);
      } else if (diffDays === 0) {
        const remMs = Math.max(0, tomorrowStart - now.getTime());
        const hrs = pad2(Math.floor(remMs / 3600000));
        const mins = pad2(Math.floor((remMs % 3600000) / 60000));
        const secs = pad2(Math.floor((remMs % 60000) / 1000));
        wrap.style.color = '#C2410C';
        el.textContent = `Due Today! (${hrs}:${mins}:${secs})`;
        setWaState('wa-border-urgent', (remMs / 86400000) * 100);
      } else {
        const remSecs = Math.max(0, Math.floor((target - now.getTime()) / 1000));
        const d = Math.floor(remSecs / 86400);
        const h = pad2(Math.floor((remSecs % 86400) / 3600));
        const m = pad2(Math.floor((remSecs % 3600) / 60));
        const s = pad2(remSecs % 60);
        wrap.style.color = diffDays <= 3 ? '#C2410C' : '#059669';
        el.textContent = `${d}d ${h}h ${m}m ${s}s remaining`;
        setWaState(diffDays <= 5 ? 'wa-border-soon' : 'wa-border-calm', remPct);
      }
    });
  };
  updateLiveDays();
  setInterval(updateLiveDays, 1000);

  const dp = document.getElementById('duePopupModal');
  const dpb = document.getElementById('dueBellBtn');
  const dpc = document.getElementById('closeDuePopupModal');
  const dps = document.getElementById('popupSendAllWaBtn');
  if (dp) {
    const closeDp = () => { dp.style.display = 'none'; dp.hidden = true; };
    const openDp = () => { dp.hidden = false; dp.style.display = 'flex'; };
    if (dpb) dpb.addEventListener('click', openDp);
    if (dpc) dpc.addEventListener('click', closeDp);
    if (dps) dps.addEventListener('click', openAllDueWa);
    dp.addEventListener('click', (e) => { if (e.target === dp) closeDp(); });
    addEventListener('keydown', (e) => { if (e.key === 'Escape' && !dp.hidden) closeDp(); });
    const dueCount = <?= $totalDueAlerts ?>;
    const seenKey = 'ftg_due_popup_<?= $todayDate ?>_' + dueCount;
    if (dueCount > 0 && !sessionStorage.getItem(seenKey)) {
      sessionStorage.setItem(seenKey, '1');
      openDp();
    }
  }

  // Auto-calculate Next Salary Date (+1 month) in Add Trainer
  const tj = document.getElementById('trnJoin');
  const tn = document.getElementById('trnNextSal');
  if (tj && tn) {
    tj.addEventListener('change', () => {
      if (!tj.value) return;
      const dt = new Date(tj.value + 'T00:00:00');
      dt.setMonth(dt.getMonth() + 1);
      tn.value = dt.toISOString().slice(0, 10);
    });
  }

  document.querySelectorAll('.multi-dd').forEach((dd) => {
    const lbl = dd.dataset.label || 'Select';
    const txt = dd.querySelector('.multi-dd-text');
    const boxes = [...dd.querySelectorAll('input[type="checkbox"]')];
    const upd = () => {
      const n = boxes.filter((b) => b.checked).length;
      if (txt) txt.textContent = `${lbl} (${n} selected)`;
    };
    boxes.forEach((b) => b.addEventListener('change', upd));
    document.addEventListener('click', (e) => {
      if (dd.open && !dd.contains(e.target)) dd.open = false;
    });
  });

  // Day-by-Day Attendance Calendar Modal (Present vs Absent)
  const am = document.getElementById('attHistoryModal');
  const amClose = document.getElementById('closeAttModal');
  const amPicker = document.getElementById('attMonthPicker');
  const amGrid = document.getElementById('attCalGridWrap');
  const amStats = document.getElementById('attCalStats');
  let activeAttData = null;
  const renderAttCalendar = () => {
    if (!activeAttData || !amGrid || !amPicker) return;
    const [yr, mo] = (amPicker.value || '<?= substr($todayDate, 0, 7) ?>').split('-').map(Number);
    const todayStr = '<?= $todayDate ?>';
    const joinStr = activeAttData.join || '';
    const presentSet = new Set(activeAttData.dates || []);
    const firstDay = new Date(yr, mo - 1, 1).getDay();
    const daysInMonth = new Date(yr, mo, 0).getDate();
    let presCnt = 0, absCnt = 0;
    let html = '<div class="att-cal-grid">' + ['Sun','Mon','Tue','Wed','Thu','Fri','Sat'].map(d => `<div class="att-cal-hdr">${d}</div>`).join('');
    for (let i = 0; i < firstDay; i++) html += '<div></div>';
    for (let d = 1; d <= daysInMonth; d++) {
      const ds = `${yr}-${String(mo).padStart(2, '0')}-${String(d).padStart(2, '0')}`;
      const isPres = presentSet.has(ds);
      const inRange = (!joinStr || ds >= joinStr) && ds <= todayStr;
      let cls = 'off';
      if (isPres) { cls = 'present'; presCnt++; }
      else if (inRange) { cls = 'absent'; absCnt++; }
      if (ds === todayStr) cls += ' today';
      html += `<div class="att-day ${cls}" title="${ds}: ${isPres ? 'Present' : (inRange ? 'Absent' : 'N/A')}">${d}</div>`;
    }
    html += '</div>';
    amGrid.innerHTML = html;
    const totTracked = presCnt + absCnt;
    const pct = totTracked > 0 ? Math.round((presCnt / totTracked) * 100) : 0;
    if (amStats) {
      amStats.innerHTML = `<span class="pill done">Present: ${presCnt}</span><span class="pill new" style="background:#FEF2F2;color:#B91C1C">Absent: ${absCnt}</span><span class="pill" style="background:#F1F5F9;color:#0F172A">${pct}%</span>`;
    }
  };
  if (am) {
    const closeAm = () => { am.style.display = 'none'; am.hidden = true; };
    window.openAttCalendar = (d) => {
      activeAttData = d;
      document.getElementById('attCalName').textContent = d.name || 'Attendance Calendar';
      document.getElementById('attCalSub').textContent = `${d.role || ''} · Joined: ${d.join || 'N/A'}`;
      if (amPicker) amPicker.value = '<?= substr($todayDate, 0, 7) ?>';
      renderAttCalendar();
      am.hidden = false;
      am.style.display = 'flex';
    };
    if (amPicker) amPicker.addEventListener('change', renderAttCalendar);
    if (amClose) amClose.addEventListener('click', closeAm);
    am.addEventListener('click', (e) => { if (e.target === am) closeAm(); });
    addEventListener('keydown', (e) => { if (e.key === 'Escape' && !am.hidden) closeAm(); });
  }

  const subBtns = [...document.querySelectorAll('.subtab-btn[data-subtab]')];
  const subPanels = [...document.querySelectorAll('.subtab-panel[data-subpanel]')];
  subBtns.forEach((btn) => {
    btn.addEventListener('click', () => {
      const id = btn.dataset.subtab;
      subBtns.forEach((b) => b.classList.toggle('on', b.dataset.subtab === id));
      subPanels.forEach((p) => p.classList.toggle('on', p.dataset.subpanel === id));
    });
  });

  document.querySelectorAll('input[name="phone"]').forEach((inp) => {
    inp.addEventListener('input', () => {
      let d = inp.value.replace(/\D/g, '');
      if (d.length === 12 && d.startsWith('91')) d = d.slice(2);
      inp.value = d.slice(0, 10);
    });
  });

  const adminClockEl = document.getElementById('adminClockText');
  if (adminClockEl) {
    const tickAdminClock = () => {
      const now = new Date();
      adminClockEl.textContent = now.toLocaleDateString('en-IN', { weekday: 'short', day: '2-digit', month: 'short', year: 'numeric' })
        + ' · ' + now.toLocaleTimeString('en-IN', { hour: '2-digit', minute: '2-digit', second: '2-digit', hour12: true });
    };
    tickAdminClock();
    setInterval(tickAdminClock, 1000);
  }

  const bindBulkMedia = (cbSel, allId, btnId) => {
    const boxes = [...document.querySelectorAll(cbSel)];
    const all = document.getElementById(allId);
    const btn = document.getElementById(btnId);
    if (!boxes.length || !btn) return;
    const upd = () => {
      const checked = boxes.filter((b) => b.checked).length;
      btn.textContent = `Delete Selected (${checked})`;
      btn.disabled = checked === 0;
      if (all) all.checked = checked === boxes.length && boxes.length > 0;
    };
    boxes.forEach((b) => b.addEventListener('change', upd));
    if (all) {
      all.addEventListener('change', () => {
        boxes.forEach((b) => { b.checked = all.checked; });
        upd();
      });
    }
    upd();
  };
  bindBulkMedia('.img-bulk-cb', 'selectAllImgs', 'delSelImgsBtn');
  bindBulkMedia('.vid-bulk-cb', 'selectAllVids', 'delSelVidsBtn');
})();
</script>
<?php endif; ?>
</body>
</html>

