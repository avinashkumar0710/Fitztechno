<?php
declare(strict_types=1);

function admin_db_handle_post(PDO $pdo): ?string {
    $clean = static fn(string $v, int $m = 120): string => mb_substr(trim($v), 0, $m);
    if (isset($_POST['trn_action'])) {
        $ta = $_POST['trn_action'];
        if ($ta === 'add_trn') {
            $id = 't' . bin2hex(random_bytes(4));
            $name = $clean((string) ($_POST['name'] ?? ''), 80);
            $sal = max(0, (int) ($_POST['salary'] ?? 0));
            $jd = $clean((string) ($_POST['join_date'] ?? date('Y-m-d')), 20) ?: date('Y-m-d');
            $nsd = $clean((string) ($_POST['next_salary_date'] ?? ''), 20) ?: date('Y-m-d', strtotime($jd . ' +1 month'));
            $pdo->prepare('INSERT INTO trainers (id,name,role,phone,shift,join_date,next_salary_date,monthly_salary,paid_month) VALUES (?,?,?,?,?,?,?,?,0)')
                ->execute([$id, $name, $clean((string) ($_POST['role'] ?? 'Fitness Trainer'), 80), norm_phone_10((string) ($_POST['phone'] ?? '')) ?: $clean((string) ($_POST['phone'] ?? ''), 30), $clean((string) ($_POST['shift'] ?? 'Both'), 50), $jd, $nsd, $sal]);
            log_event('Admin', 'Add Trainer', "$name · Salary ₹$sal · Next Salary $nsd");
            $_SESSION['flash_msg'] = ['type' => 'ok', 'text' => 'Trainer "' . $name . '" added at ' . date('h:i A') . ' IST.'];
        } elseif ($ta === 'attend_trn' && isset($_POST['tid'])) {
            $today = date('Y-m-d');
            $pdo->prepare('INSERT IGNORE INTO trainer_attendance (trainer_id, attend_date) VALUES (?, ?)')->execute([$_POST['tid'], $today]);
            log_event('Admin', 'Trainer Attendance', $_POST['tid'] . " · $today");
        } elseif ($ta === 'attend_selected_trn' && !empty($_POST['tids']) && is_array($_POST['tids'])) {
            $today = date('Y-m-d');
            $st = $pdo->prepare('INSERT IGNORE INTO trainer_attendance (trainer_id, attend_date) VALUES (?, ?)');
            $marked = 0;
            foreach ($_POST['tids'] as $tid) {
                $st->execute([(string) $tid, $today]);
                $marked += $st->rowCount();
            }
            if ($marked > 0) log_event('Admin', 'Trainer Attendance', "Marked $marked selected trainer(s) present · $today");
        } elseif ($ta === 'attend_all_trn') {
            $today = date('Y-m-d');
            $st = $pdo->prepare('INSERT IGNORE INTO trainer_attendance (trainer_id, attend_date) SELECT id, ? FROM trainers');
            $st->execute([$today]);
            $marked = $st->rowCount();
            if ($marked > 0) log_event('Admin', 'Bulk Trainer Attendance', "Marked $marked trainer(s) present · $today");
        } elseif ($ta === 'edit_trn' && isset($_POST['tid'])) {
            $tName = $clean((string) ($_POST['name'] ?? ''), 80);
            $sal = max(0, (int) ($_POST['salary'] ?? 0));
            $paidM = max(0, (int) ($_POST['paid_month'] ?? 0));
            $tPhone = norm_phone_10((string) ($_POST['phone'] ?? '')) ?: $clean((string) ($_POST['phone'] ?? ''), 30);
            $jd = $clean((string) ($_POST['join_date'] ?? date('Y-m-d')), 20) ?: date('Y-m-d');
            $nsd = $clean((string) ($_POST['next_salary_date'] ?? ''), 20) ?: date('Y-m-d', strtotime($jd . ' +1 month'));
            $pdo->prepare('UPDATE trainers SET name=?, role=?, phone=?, shift=?, join_date=?, next_salary_date=?, monthly_salary=?, paid_month=? WHERE id=?')
                ->execute([$tName, $clean((string) ($_POST['role'] ?? 'Fitness Trainer'), 80), $tPhone, $clean((string) ($_POST['shift'] ?? 'Both'), 50), $jd, $nsd, $sal, $paidM, $_POST['tid']]);
            log_event('Admin', 'Edit Trainer', "$tName · Salary: ₹$sal · Next Salary $nsd");
            $_SESSION['flash_msg'] = ['type' => 'ok', 'text' => 'Trainer "' . $tName . '" updated at ' . date('h:i A') . ' IST.'];
        } elseif ($ta === 'pay_trn' && isset($_POST['tid'])) {
            $amt = max(0, (int) ($_POST['amount'] ?? 0));
            $mode = $clean((string) ($_POST['mode'] ?? 'UPI'), 20);
            if ($amt > 0) {
                $pdo->prepare('UPDATE trainers SET paid_month = paid_month + ? WHERE id = ?')->execute([$amt, $_POST['tid']]);
                $pdo->prepare('INSERT INTO trainer_salaries (trainer_id, amount, mode, paid_at) VALUES (?, ?, ?, ?)')->execute([$_POST['tid'], $amt, $mode, date('Y-m-d H:i')]);
                log_event('Admin', 'Trainer Salary Paid', $_POST['tid'] . " · ₹$amt ($mode)");
            }
        } elseif ($ta === 'reset_sal' && isset($_POST['tid'])) {
            $curRow = $pdo->prepare('SELECT next_salary_date FROM trainers WHERE id = ?');
            $curRow->execute([$_POST['tid']]);
            $tr = $curRow->fetch() ?: [];
            $base = trim((string) ($tr['next_salary_date'] ?? '')) ?: date('Y-m-d');
            $nextNsd = date('Y-m-d', strtotime($base . ' +1 month'));
            $pdo->prepare('UPDATE trainers SET paid_month = 0, next_salary_date = ? WHERE id = ?')->execute([$nextNsd, $_POST['tid']]);
            log_event('Admin', 'Reset Monthly Salary', $_POST['tid'] . " · Next Salary $nextNsd");
            $_SESSION['flash_msg'] = ['type' => 'ok', 'text' => "Monthly salary reset (Next Salary: $nextNsd) at " . date('h:i A') . ' IST.'];
        } elseif ($ta === 'import_trn_csv' && !empty($_FILES['trn_csv']['tmp_name'])) {
            $fh = fopen($_FILES['trn_csv']['tmp_name'], 'r');
            $added = 0;
            if ($fh) {
                $first = fgets($fh);
                $delim = ($first !== false && substr_count($first, "\t") > substr_count($first, ',')) ? "\t" : (($first !== false && substr_count($first, ';') > substr_count($first, ',')) ? ';' : ',');
                rewind($fh);
                $r = 0;
                $st = $pdo->prepare('INSERT INTO trainers (id,name,role,phone,shift,join_date,next_salary_date,monthly_salary,paid_month) VALUES (?,?,?,?,?,?,?,?,?)');
                $stp = $pdo->prepare('INSERT INTO trainer_salaries (trainer_id,amount,mode,paid_at) VALUES (?,?,?,?)');
                while (($row = fgetcsv($fh, 0, $delim)) !== false) {
                    $r++;
                    if ($r === 1 && isset($row[0]) && stripos($row[0], 'name') !== false) continue;
                    $tName = $clean((string) ($row[0] ?? ''), 80);
                    $tPhone = norm_phone_10((string) ($row[2] ?? '')) ?: $clean((string) ($row[2] ?? ''), 30);
                    if ($tName === '' && $tPhone === '') continue;
                    $id = 't' . bin2hex(random_bytes(4));
                    $sal = max(0, (int) preg_replace('/\D/', '', (string) ($row[5] ?? '0')));
                    $sp = max(0, (int) preg_replace('/\D/', '', (string) ($row[6] ?? '0')));
                    $jd = $clean((string) ($row[4] ?? ''), 20) ?: date('Y-m-d');
                    $nsd = date('Y-m-d', strtotime($jd . ' +1 month'));
                    $st->execute([$id, $tName ?: 'Trainer', $clean((string) ($row[1] ?? 'Fitness Trainer'), 80) ?: 'Fitness Trainer', $tPhone, $clean((string) ($row[3] ?? 'Both'), 50) ?: 'Both', $jd, $nsd, $sal, $sp]);
                    if ($sp > 0) $stp->execute([$id, $sp, 'Import', $jd]);
                    $added++;
                }
                fclose($fh);
            }
            log_event('Admin', 'Trainer Excel/CSV Import', "Imported $added trainer(s)");
            $_SESSION['flash_msg'] = ['type' => $added > 0 ? 'ok' : 'err', 'text' => $added > 0 ? "Imported {$added} trainer(s) from CSV." : 'No valid trainer rows found in CSV.'];
        } elseif ($ta === 'edit_trn' && isset($_POST['tid'])) {
            $tName = $clean((string) ($_POST['name'] ?? ''), 80);
            $sal = max(0, (int) ($_POST['salary'] ?? 0));
            $paidM = max(0, (int) ($_POST['paid_month'] ?? 0));
            $tPhone = norm_phone_10((string) ($_POST['phone'] ?? '')) ?: $clean((string) ($_POST['phone'] ?? ''), 30);
            $pdo->prepare('UPDATE trainers SET name=?, role=?, phone=?, shift=?, join_date=?, monthly_salary=?, paid_month=? WHERE id=?')
                ->execute([$tName, $clean((string) ($_POST['role'] ?? 'Fitness Trainer'), 80), $tPhone, $clean((string) ($_POST['shift'] ?? 'Both'), 50), $clean((string) ($_POST['join_date'] ?? date('Y-m-d')), 20), $sal, $paidM, $_POST['tid']]);
            log_event('Admin', 'Edit Trainer', "$tName · Salary: ₹$sal");
            $_SESSION['flash_msg'] = ['type' => 'ok', 'text' => 'Trainer "' . $tName . '" updated at ' . date('h:i A') . ' IST.'];
        } elseif ($ta === 'del_trn' && isset($_POST['tid'])) {
            $pdo->prepare('DELETE FROM trainers WHERE id = ?')->execute([$_POST['tid']]);
            log_event('Admin', 'Delete Trainer', 'Removed trainer ID ' . $_POST['tid']);
        }
        return 'admin.php#trainers';
    }

    if (isset($_POST['mem_action'])) {
        $ma = $_POST['mem_action'];
        if ($ma === 'add_mem') {
            $id = 'm' . bin2hex(random_bytes(4));
            $tot = max(0, (int) ($_POST['total'] ?? 0));
            $paid = max(0, (int) ($_POST['paid'] ?? 0));
            $mode = $clean((string) ($_POST['mode'] ?? 'UPI'), 20);
            $jd = $clean((string) ($_POST['join_date'] ?? date('Y-m-d')), 20) ?: date('Y-m-d');
            $plan = $clean((string) ($_POST['plan'] ?? '1 Month'), 50);
            $mos = preg_match('/(\d+)/', $plan, $mm) ? max(1, (int) $mm[1]) : 1;
            $ed = $clean((string) ($_POST['end_date'] ?? ''), 20) ?: date('Y-m-d', strtotime($jd . " +$mos months"));
            $name = $clean((string) ($_POST['name'] ?? ''), 80);
            $pdo->prepare('INSERT INTO members (id,name,phone,email,plan_name,join_date,end_date,total_fee,paid_total) VALUES (?,?,?,?,?,?,?,?,?)')
                ->execute([$id, $name, $clean((string) ($_POST['phone'] ?? ''), 30), $clean((string) ($_POST['email'] ?? ''), 120), $plan, $jd, $ed, $tot, $paid]);
            if ($paid > 0) {
                $pdo->prepare('INSERT INTO member_payments (member_id,amount,mode,paid_at) VALUES (?,?,?,?)')->execute([$id, $paid, $mode, date('Y-m-d H:i')]);
            }
            log_event('Admin', 'Add Member', "$name · Paid ₹$paid / ₹$tot");
        } elseif ($ma === 'import_csv' && !empty($_FILES['csv']['tmp_name'])) {
            $fh = fopen($_FILES['csv']['tmp_name'], 'r');
            $added = 0;
            if ($fh) {
                $r = 0;
                $st = $pdo->prepare('INSERT INTO members (id,name,phone,email,plan_name,join_date,end_date,total_fee,paid_total) VALUES (?,?,?,?,?,?,?,?,?)');
                $stp = $pdo->prepare('INSERT INTO member_payments (member_id,amount,mode,paid_at) VALUES (?,?,?,?)');
                while (($row = fgetcsv($fh)) !== false) {
                    $r++;
                    if ($r === 1 && isset($row[0]) && stripos($row[0], 'name') !== false) continue;
                    $name = $clean((string) ($row[0] ?? ''), 80);
                    $phone = norm_phone_10((string) ($row[1] ?? '')) ?: $clean((string) ($row[1] ?? ''), 30);
                    if ($name === '' && $phone === '') continue;
                    $id = 'm' . bin2hex(random_bytes(4));
                    $tot = max(0, (int) preg_replace('/\D/', '', (string) ($row[5] ?? '0')));
                    $paid = max(0, (int) preg_replace('/\D/', '', (string) ($row[6] ?? '0')));
                    $mode = $clean((string) ($row[7] ?? 'Cash'), 20) ?: 'Cash';
                    $jd = $clean((string) ($row[4] ?? ''), 20) ?: date('Y-m-d');
                    $pl = $clean((string) ($row[3] ?? '1 Month'), 50) ?: '1 Month';
                    $mos = preg_match('/(\d+)/', $pl, $pm) ? max(1, (int) $pm[1]) : 1;
                    $ed = date('Y-m-d', strtotime($jd . " +{$mos} months"));
                    $st->execute([$id, $name ?: 'Member', $phone, $clean((string) ($row[2] ?? ''), 120), $pl, $jd, $ed, $tot, $paid]);
                    if ($paid > 0) $stp->execute([$id, $paid, $mode, $jd]);
                    $added++;
                }
                fclose($fh);
            }
            log_event('Admin', 'CSV Import', "Imported $added member(s)");
            $_SESSION['flash_msg'] = ['type' => $added > 0 ? 'ok' : 'err', 'text' => $added > 0 ? "Imported {$added} member(s) from CSV." : 'No valid member rows found in CSV.'];
        } elseif ($ma === 'pay_mem' && isset($_POST['mid'])) {
            $amt = max(0, (int) ($_POST['amount'] ?? 0));
            $mode = $clean((string) ($_POST['mode'] ?? 'UPI'), 20);
            if ($amt > 0) {
                $pdo->prepare('UPDATE members SET paid_total = paid_total + ? WHERE id = ?')->execute([$amt, $_POST['mid']]);
                $pdo->prepare('INSERT INTO member_payments (member_id,amount,mode,paid_at) VALUES (?,?,?,?)')->execute([$_POST['mid'], $amt, $mode, date('Y-m-d H:i')]);
                log_event('Admin', 'Payment Recorded', $_POST['mid'] . " · ₹$amt ($mode)");
            }
        } elseif ($ma === 'attend' && isset($_POST['mid'])) {
            $today = date('Y-m-d');
            $pdo->prepare('INSERT IGNORE INTO member_attendance (member_id,attend_date) VALUES (?,?)')->execute([$_POST['mid'], $today]);
            log_event('Admin', 'Attendance Marked', $_POST['mid'] . " · $today");
        } elseif ($ma === 'attend_selected_mem' && !empty($_POST['mids']) && is_array($_POST['mids'])) {
            $today = date('Y-m-d');
            $st = $pdo->prepare('INSERT IGNORE INTO member_attendance (member_id, attend_date) VALUES (?, ?)');
            $marked = 0;
            foreach ($_POST['mids'] as $mid) {
                $st->execute([(string) $mid, $today]);
                $marked += $st->rowCount();
            }
            if ($marked > 0) log_event('Admin', 'Member Attendance', "Marked $marked selected member(s) present · $today");
        } elseif ($ma === 'attend_all_mem') {
            $today = date('Y-m-d');
            $st = $pdo->prepare('INSERT IGNORE INTO member_attendance (member_id, attend_date) SELECT id, ? FROM members');
            $st->execute([$today]);
            $marked = $st->rowCount();
            if ($marked > 0) log_event('Admin', 'Bulk Member Attendance', "Marked $marked member(s) present · $today");
        } elseif ($ma === 'edit_mem' && isset($_POST['mid'])) {
            $mName = $clean((string) ($_POST['name'] ?? ''), 80);
            $mPhone = norm_phone_10((string) ($_POST['phone'] ?? '')) ?: $clean((string) ($_POST['phone'] ?? ''), 30);
            $mPlan = $clean((string) ($_POST['plan'] ?? '1 Month'), 50);
            $ed = $clean((string) ($_POST['end_date'] ?? ''), 20);
            $tot = max(0, (int) ($_POST['total'] ?? 0));
            $paid = max(0, (int) ($_POST['paid'] ?? 0));
            $pdo->prepare('UPDATE members SET name=?, phone=?, email=?, plan_name=?, join_date=?, end_date=?, total_fee=?, paid_total=? WHERE id=?')
                ->execute([$mName, $mPhone, $clean((string) ($_POST['email'] ?? ''), 120), $mPlan, $clean((string) ($_POST['join_date'] ?? date('Y-m-d')), 20), $ed, $tot, $paid, $_POST['mid']]);
            log_event('Admin', 'Edit Member', "$mName · Plan: $mPlan · Next Pay: $ed");
            $_SESSION['flash_msg'] = ['type' => 'ok', 'text' => 'Member "' . $mName . '" updated at ' . date('h:i A') . ' IST.'];
        } elseif ($ma === 'del_mem' && isset($_POST['mid'])) {
            $pdo->prepare('DELETE FROM members WHERE id = ?')->execute([$_POST['mid']]);
            log_event('Admin', 'Delete Member', 'Removed member ID ' . $_POST['mid']);
        }
        return 'admin.php#members';
    }

    if (isset($_POST['plan_action'])) {
        $pa = $_POST['plan_action'];
        if ($pa === 'save' || $pa === 'add') {
            $feats = array_values(array_filter(array_map('trim', preg_split('/\r?\n/', (string) ($_POST['features'] ?? '')))));
            $pid = $pa === 'add' ? ('p' . bin2hex(random_bytes(3))) : $clean((string) ($_POST['pid'] ?? ''), 20);
            $title = $clean((string) ($_POST['title'] ?? ''), 40);
            $price = $clean((string) ($_POST['price'] ?? ''), 30);
            $sub = $clean((string) ($_POST['subtitle'] ?? ''), 80);
            $badge = $clean((string) ($_POST['badge'] ?? ''), 30);
            $best = !empty($_POST['best']) ? 1 : 0;
            $fjson = json_encode($feats, JSON_UNESCAPED_UNICODE);
            if ($pa === 'add' && $title !== '' && $price !== '') {
                $cnt = (int) $pdo->query('SELECT COUNT(*) FROM plans')->fetchColumn();
                $pdo->prepare('INSERT INTO plans (id,title,price,subtitle,badge,is_best,features_json,sort_order) VALUES (?,?,?,?,?,?,?,?)')
                    ->execute([$pid, $title, $price, $sub, $badge, $best, $fjson, $cnt]);
                log_event('Admin', 'Add Plan', "$title ($price)");
            } elseif ($pa === 'save') {
                $pdo->prepare('UPDATE plans SET title=?,price=?,subtitle=?,badge=?,is_best=?,features_json=? WHERE id=?')
                    ->execute([$title, $price, $sub, $badge, $best, $fjson, $pid]);
                log_event('Admin', 'Update Plan', "$title ($price)");
            }
        } elseif ($pa === 'del_plan' && isset($_POST['pid'])) {
            $pdo->prepare('DELETE FROM plans WHERE id = ?')->execute([$_POST['pid']]);
            log_event('Admin', 'Delete Plan', 'Removed plan ' . $_POST['pid']);
        }
        return 'admin.php#rates';
    }

    if (isset($_POST['action'], $_POST['id'])) {
        if ($_POST['action'] === 'done') {
            $pdo->prepare("UPDATE leads SET status = IF(status='Contacted','New','Contacted') WHERE id = ?")->execute([$_POST['id']]);
            log_event('Admin', 'Toggle Lead', $_POST['id']);
        } elseif ($_POST['action'] === 'del') {
            $pdo->prepare('DELETE FROM leads WHERE id = ?')->execute([$_POST['id']]);
            log_event('Admin', 'Delete Lead', $_POST['id']);
        }
        return 'admin.php#leads';
    }
    return null;
}

function admin_db_load(PDO $pdo): array {
    $leads = array_map(fn($r) => [
        'id' => $r['id'], 'type' => $r['type'], 'name' => $r['name'], 'phone' => $r['phone'],
        'email' => $r['email'], 'vid' => $r['visitor_code'], 'goal' => $r['goal'], 'branch' => $r['branch'],
        'date' => $r['preferred_date'], 'shift' => $r['shift'], 'note' => $r['note'], 'page' => $r['page'],
        'device' => $r['device'], 'ip' => $r['ip'], 'status' => $r['status'], 'created_at' => $r['created_at'],
    ], $pdo->query('SELECT * FROM leads ORDER BY created_at DESC LIMIT 500')->fetchAll());

    $plansList = array_map(fn($r) => [
        'id' => $r['id'], 'title' => $r['title'], 'price' => $r['price'], 'subtitle' => $r['subtitle'],
        'badge' => $r['badge'], 'best' => !empty($r['is_best']),
        'features' => json_decode((string) $r['features_json'], true) ?: [],
    ], $pdo->query('SELECT * FROM plans ORDER BY sort_order ASC')->fetchAll());

    $questions = array_map(fn($r) => [
        'id' => $r['id'], 'question' => $r['question'], 'matched' => !empty($r['matched']),
        'page' => $r['page'], 'vid' => $r['visitor_code'], 'ip' => $r['ip'], 'device' => $r['device'], 'asked_at' => $r['asked_at'],
    ], $pdo->query('SELECT * FROM chat_questions ORDER BY asked_at DESC LIMIT 300')->fetchAll());

    $members = [];
    foreach ($pdo->query('SELECT * FROM members ORDER BY created_at ASC')->fetchAll() as $r) {
        $mid = $r['id'];
        $pays = $pdo->prepare('SELECT paid_at AS date, amount, mode FROM member_payments WHERE member_id=? ORDER BY id ASC');
        $pays->execute([$mid]);
        $att = $pdo->prepare('SELECT attend_date FROM member_attendance WHERE member_id=? ORDER BY attend_date DESC');
        $att->execute([$mid]);
        $members[] = [
            'id' => $mid, 'name' => $r['name'], 'phone' => $r['phone'], 'email' => $r['email'],
            'plan' => $r['plan_name'], 'join_date' => $r['join_date'], 'end_date' => $r['end_date'] ?? '',
            'total' => (int) $r['total_fee'], 'paid' => (int) $r['paid_total'],
            'payments' => $pays->fetchAll(), 'attendance' => $att->fetchAll(PDO::FETCH_COLUMN),
        ];
    }

    $trainers = [];
    foreach ($pdo->query('SELECT * FROM trainers')->fetchAll() as $r) {
        $tid = $r['id'];
        $pays = $pdo->prepare('SELECT paid_at AS date, amount, mode FROM trainer_salaries WHERE trainer_id=? ORDER BY id ASC');
        $pays->execute([$tid]);
        $att = $pdo->prepare('SELECT attend_date FROM trainer_attendance WHERE trainer_id=? ORDER BY attend_date DESC');
        $att->execute([$tid]);
        $trainers[] = [
            'id' => $tid, 'name' => $r['name'], 'role' => $r['role'], 'phone' => $r['phone'],
            'shift' => $r['shift'], 'join_date' => $r['join_date'], 'next_salary_date' => $r['next_salary_date'] ?? '',
            'salary' => (int) $r['monthly_salary'], 'paid_month' => (int) $r['paid_month'],
            'payouts' => $pays->fetchAll(), 'attendance' => $att->fetchAll(PDO::FETCH_COLUMN),
        ];
    }

    $actLogs = array_map(fn($r) => [
        'time' => $r['created_at'], 'actor' => $r['actor'], 'action' => $r['action'],
        'detail' => $r['detail'], 'ip' => $r['ip'], 'device' => $r['device'],
    ], $pdo->query('SELECT * FROM activity_logs ORDER BY id DESC LIMIT 500')->fetchAll());

    $unique = (int) $pdo->query('SELECT COUNT(*) FROM visitors')->fetchColumn();
    $views = (int) $pdo->query('SELECT COUNT(*) FROM page_views')->fetchColumn();
    $pages = [];
    foreach ($pdo->query('SELECT page, COUNT(*) AS c FROM page_views GROUP BY page ORDER BY c DESC')->fetchAll() as $pr) {
        $pages[$pr['page']] = (int) $pr['c'];
    }
    $devices = ['Mobile' => 0, 'Desktop' => 0];
    foreach ($pdo->query('SELECT device, COUNT(*) AS c FROM visitors GROUP BY device')->fetchAll() as $dr) {
        $devices[$dr['device']] = (int) $dr['c'];
    }
    $profiles = [];
    foreach ($pdo->query('SELECT * FROM visitors ORDER BY last_seen DESC LIMIT 50')->fetchAll() as $vr) {
        $pv = $pdo->prepare('SELECT page, COUNT(*) AS c FROM page_views WHERE visitor_code=? GROUP BY page');
        $pv->execute([$vr['visitor_code']]);
        $pmap = [];
        foreach ($pv->fetchAll() as $x) $pmap[$x['page']] = (int) $x['c'];
        $profiles[] = [
            'id' => $vr['visitor_code'], 'ip' => $vr['ip'], 'device' => $vr['device'],
            'first_seen' => $vr['first_seen'], 'last_seen' => $vr['last_seen'],
            'total_views' => (int) $vr['total_views'], 'pages' => $pmap,
        ];
    }

    return compact('leads', 'plansList', 'questions', 'members', 'trainers', 'actLogs', 'unique', 'views', 'pages', 'devices', 'profiles');
}
