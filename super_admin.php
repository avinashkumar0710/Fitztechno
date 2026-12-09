<?php
declare(strict_types=1);
session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax', 'path' => '/']);
session_start();
require_once __DIR__ . '/log_helper.php';
require_once __DIR__ . '/features.php';

$pdo = db();
$cfg = features_load($pdo);
$catalog = features_catalog();

if (empty($_SESSION['sa_csrf'])) {
    $_SESSION['sa_csrf'] = bin2hex(random_bytes(32));
}
$csrfInput = '<input type="hidden" name="csrf" value="' . htmlspecialchars($_SESSION['sa_csrf'], ENT_QUOTES, 'UTF-8') . '">';

if (isset($_GET['logout'])) {
    log_event('SuperAdmin', 'Logout', 'Signed out of Super Admin Panel');
    unset($_SESSION['fitz_super_admin']);
    header('Location: super_admin.php');
    exit;
}

if (isset($_GET['preview_client']) && !empty($_SESSION['fitz_super_admin'])) {
    $_SESSION['fitz_admin'] = true;
    unset($_SESSION['fitz_super_admin']);
    header('Location: admin.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals((string) ($_SESSION['sa_csrf'] ?? ''), (string) ($_POST['csrf'] ?? ''))) {
        http_response_code(403);
        exit('Invalid CSRF token. Refresh and try again.');
    }
}

$loginErr = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['super_pass'])) {
    $lockUntil = (int) ($_SESSION['sa_lock_until'] ?? 0);
    if ($lockUntil > time()) {
        $loginErr = 'Too many failed attempts. Wait ' . ($lockUntil - time()) . 's.';
    } elseif (super_admin_verify((string) $_POST['super_pass'], $cfg)) {
        session_regenerate_id(true);
        $_SESSION['fitz_super_admin'] = true;
        $_SESSION['fitz_admin'] = true;
        $_SESSION['sa_login_fails'] = 0;
        unset($_SESSION['sa_lock_until']);
        log_event('SuperAdmin', 'Login', 'Signed in to Super Admin Control Panel');
        header('Location: super_admin.php');
        exit;
    } else {
        $_SESSION['sa_login_fails'] = (int) ($_SESSION['sa_login_fails'] ?? 0) + 1;
        if ($_SESSION['sa_login_fails'] >= 5) {
            $_SESSION['sa_lock_until'] = time() + 60;
            $_SESSION['sa_login_fails'] = 0;
        }
        log_event('Unknown', 'Failed SuperAdmin Login', 'Incorrect Super Admin password attempt');
        $loginErr = 'Incorrect Super Admin password.';
    }
}

$authed = !empty($_SESSION['fitz_super_admin']);
$flash = null;
if ($authed && !empty($_SESSION['sa_flash'])) {
    $flash = $_SESSION['sa_flash'];
    unset($_SESSION['sa_flash']);
}

if ($authed && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['sa_action'])) {
    $act = (string) $_POST['sa_action'];
    $nowLabel = date('d M Y, h:i A') . ' IST';

    if ($act === 'save_features') {
        $newFlags = [];
        $postedFlags = (array) ($_POST['flags'] ?? []);
        foreach (array_keys($catalog) as $k) {
            $newFlags[$k] = !empty($postedFlags[$k]);
        }
        $cfg['flags'] = $newFlags;
        $cfg['hide_disabled_tabs'] = !empty($_POST['hide_disabled_tabs']);
        $cfg['plan_label'] = mb_substr(trim((string) ($_POST['plan_label'] ?? 'Custom Plan')), 0, 80) ?: 'Custom Plan';
        $cfg['lock_message'] = mb_substr(trim((string) ($_POST['lock_message'] ?? '')), 0, 300) ?: features_default_config()['lock_message'];
        $cfg['support_contact'] = norm_phone_10((string) ($_POST['support_contact'] ?? ''));

        $newPass = trim((string) ($_POST['new_super_pass'] ?? ''));
        if ($newPass !== '') {
            if (strlen($newPass) < 6) {
                $_SESSION['sa_flash'] = ['type' => 'err', 'text' => 'Super Admin password must be at least 6 characters.'];
                header('Location: super_admin.php');
                exit;
            }
            $cfg['super_pass_hash'] = password_hash($newPass, PASSWORD_BCRYPT);
        }

        features_save($cfg, $pdo);
        $enCount = count(array_filter($newFlags));
        $totCount = count($newFlags);
        log_event('SuperAdmin', 'Update Feature Controls', "{$cfg['plan_label']} · {$enCount}/{$totCount} enabled");
        $_SESSION['sa_flash'] = ['type' => 'ok', 'text' => "Feature settings saved ({$enCount}/{$totCount} enabled) at {$nowLabel}."];
        header('Location: super_admin.php');
        exit;
    }

    if ($act === 'apply_preset') {
        $preset = (string) ($_POST['preset'] ?? 'full');
        $presets = [
            'full' => [
                'label' => 'Full Access Plan',
                'on' => array_keys($catalog),
            ],
            'standard' => [
                'label' => 'Standard Gym Plan',
                'on' => ['members', 'leads', 'media', 'rates', 'profile_edit', 'site_chat', 'site_booking', 'site_clock', 'site_reviews'],
            ],
            'basic' => [
                'label' => 'Basic Website Plan',
                'on' => ['leads', 'rates', 'profile_edit', 'site_booking', 'site_clock'],
            ],
            'lock_all' => [
                'label' => 'Payment Pending (Locked)',
                'on' => [],
            ],
        ];
        if (isset($presets[$preset])) {
            $onSet = array_flip($presets[$preset]['on']);
            foreach (array_keys($catalog) as $k) {
                $cfg['flags'][$k] = isset($onSet[$k]);
            }
            $cfg['plan_label'] = $presets[$preset]['label'];
            features_save($cfg, $pdo);
            log_event('SuperAdmin', 'Apply Plan Preset', $cfg['plan_label']);
            $_SESSION['sa_flash'] = ['type' => 'ok', 'text' => "Applied preset \"{$cfg['plan_label']}\" at {$nowLabel}."];
        }
        header('Location: super_admin.php');
        exit;
    }
}

$e = static fn(string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
$enabledTotal = count(array_filter($cfg['flags']));
$allTotal = count($catalog);
$disabledTotal = $allTotal - $enabledTotal;
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="robots" content="noindex, nofollow">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Super Admin Control Panel | Fitz Techno Gym</title>
<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Space+Grotesk:wght@600;700&display=swap" rel="stylesheet">
<style>
:root{
  --bg:#0B1120;--panel:#111827;--card:#1E293B;--ink:#F8FAFC;--mute:#94A3B8;--line:#334155;
  --accent:#F59E0B;--accent2:#EA580C;--ok:#22C55E;--err:#EF4444;
}
*{box-sizing:border-box;margin:0;padding:0}
body{background:var(--bg);color:var(--ink);font-family:"DM Sans",system-ui,sans-serif;line-height:1.5;min-height:100vh}
h1,h2,h3,.stat b{font-family:"Space Grotesk",sans-serif;letter-spacing:-.02em}
a{color:inherit;text-decoration:none}

.login{max-width:420px;margin:11vh auto;background:var(--panel);border:1px solid var(--line);border-top:4px solid var(--accent);border-radius:20px;padding:34px;display:grid;gap:14px;box-shadow:0 24px 60px rgba(0,0,0,.45)}
.login input{width:100%;background:#0F172A;border:1.5px solid var(--line);border-radius:10px;padding:12px 14px;color:var(--ink);font:inherit}
.login input:focus{outline:none;border-color:var(--accent)}
.err-txt{color:#FCA5A5;font-size:.86rem}

.wrap{max-width:1160px;margin:0 auto;padding:24px 20px 60px}
.top{display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:14px;padding-bottom:18px;margin-bottom:22px;border-bottom:1px solid var(--line)}
.badge{display:inline-flex;align-items:center;gap:6px;padding:4px 10px;border-radius:999px;background:rgba(245,158,11,.15);color:#FCD34D;border:1px solid rgba(245,158,11,.35);font-size:.72rem;font-weight:700;text-transform:uppercase;letter-spacing:.06em}
.top-acts{display:flex;gap:8px;flex-wrap:wrap}
.btn{display:inline-flex;align-items:center;justify-content:center;gap:6px;padding:10px 16px;border-radius:10px;background:linear-gradient(135deg,#F59E0B,#EA580C);color:#0B1120;font-weight:700;font-size:.8rem;border:0;cursor:pointer;transition:.18s}
.btn:hover{transform:translateY(-1px);filter:brightness(1.06)}
.btn.ghost{background:var(--card);color:var(--ink);border:1px solid var(--line)}
.btn.ghost:hover{border-color:var(--accent);color:#FCD34D}
.btn.danger{background:rgba(239,68,68,.16);color:#FCA5A5;border:1px solid rgba(239,68,68,.4)}
.btn.danger:hover{background:#EF4444;color:#FFF}

.flash{display:flex;justify-content:space-between;align-items:center;padding:12px 16px;border-radius:12px;margin-bottom:18px;font-size:.86rem;font-weight:600}
.flash.ok{background:rgba(34,197,94,.14);color:#86EFAC;border:1px solid rgba(34,197,94,.38)}
.flash.err{background:rgba(239,68,68,.14);color:#FCA5A5;border:1px solid rgba(239,68,68,.38)}

.stats{display:grid;grid-template-columns:repeat(4,1fr);gap:14px;margin-bottom:20px}
.stat{background:var(--panel);border:1px solid var(--line);border-radius:14px;padding:16px 18px}
.stat small{display:block;color:var(--mute);font-size:.72rem;text-transform:uppercase;letter-spacing:.06em;margin-bottom:4px}
.stat b{font-size:1.65rem}

.panel{background:var(--panel);border:1px solid var(--line);border-radius:16px;padding:20px;margin-bottom:18px}
.panel h2{font-size:1.08rem;margin-bottom:12px;display:flex;align-items:center;justify-content:space-between;gap:10px}
.presets{display:flex;flex-wrap:wrap;gap:10px}

.feat-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(310px,1fr));gap:12px}
.feat-card{display:flex;align-items:flex-start;justify-content:space-between;gap:14px;padding:14px 16px;background:var(--card);border:1.5px solid var(--line);border-radius:13px;transition:border-color .2s,background .2s}
.feat-card.is-on{border-color:rgba(34,197,94,.45)}
.feat-card.is-off{border-color:rgba(239,68,68,.35);opacity:.82}
.feat-card b{display:block;font-size:.92rem;margin-bottom:2px}
.feat-card p{font-size:.78rem;color:var(--mute);line-height:1.4}
.feat-state{display:inline-block;margin-top:6px;font-size:.68rem;font-weight:700;padding:2px 8px;border-radius:999px}
.feat-card.is-on .feat-state{background:rgba(34,197,94,.16);color:#86EFAC}
.feat-card.is-off .feat-state{background:rgba(239,68,68,.16);color:#FCA5A5}

/* Toggle Switch */
.sw{position:relative;display:inline-block;width:48px;height:26px;flex:0 0 auto;margin-top:2px}
.sw input{opacity:0;width:0;height:0}
.sw i{position:absolute;inset:0;background:#475569;border-radius:999px;cursor:pointer;transition:.2s}
.sw i::before{content:"";position:absolute;width:20px;height:20px;left:3px;top:3px;background:#FFF;border-radius:50%;transition:.2s}
.sw input:checked + i{background:#22C55E}
.sw input:checked + i::before{transform:translateX(22px)}

.form-grid{display:grid;grid-template-columns:1fr 1fr;gap:12px}
.form-grid label{display:block;font-size:.76rem;font-weight:600;color:var(--mute)}
.form-grid input,.form-grid textarea{width:100%;margin-top:5px;background:#0F172A;border:1px solid var(--line);border-radius:9px;padding:10px 12px;color:var(--ink);font:inherit;font-size:.86rem}
.form-grid input:focus,.form-grid textarea:focus{outline:none;border-color:var(--accent)}

@media(max-width:780px){
  .stats{grid-template-columns:1fr 1fr}
  .form-grid{grid-template-columns:1fr}
}
</style>
</head>
<body>
<?php if (!$authed): ?>
  <form class="login" method="post"><?= $csrfInput ?>
    <div>
      <span class="badge">Super Admin Access</span>
      <h2 style="margin-top:10px;font-size:1.5rem">Feature &amp; License Control</h2>
      <p style="color:var(--mute);font-size:.86rem;margin-top:4px">Enable or disable client dashboard &amp; website modules based on client payment.</p>
    </div>
    <input type="password" name="super_pass" placeholder="Super Admin Password" required autofocus>
    <?php if ($loginErr): ?><p class="err-txt"><?= $e($loginErr) ?></p><?php endif; ?>
    <button class="btn" type="submit">Unlock Super Admin</button>
    <div style="display:flex;justify-content:space-between;font-size:.8rem;color:var(--mute)">
      <a href="admin.php">← Client Admin Login</a>
      <a href="index.html">Website →</a>
    </div>
  </form>
<?php else: ?>
<div class="wrap">
  <header class="top">
    <div>
      <span class="badge">⚡ Super Admin Control Center</span>
      <h1 style="margin-top:6px;font-size:1.65rem">Fitz Techno Gym — Client Feature Control</h1>
      <small style="color:var(--mute)">Toggle any module ON or OFF in real time as per client subscription &amp; payment.</small>
    </div>
    <div class="top-acts">
      <a class="btn" href="admin.php">Open Admin (Super Mode)</a>
      <a class="btn ghost" href="super_admin.php?preview_client=1" title="Switch to Client Admin view to test disabled modules">Preview as Client</a>
      <a class="btn ghost" href="index.html" target="_blank" rel="noopener">View Website</a>
      <a class="btn danger" href="super_admin.php?logout=1">Logout</a>
    </div>
  </header>

  <?php if ($flash): ?>
    <div class="flash <?= ($flash['type'] ?? 'ok') === 'err' ? 'err' : 'ok' ?>">
      <span><?= $e((string) ($flash['text'] ?? '')) ?></span>
      <button type="button" onclick="this.parentElement.remove()" style="background:none;border:0;color:inherit;font-size:1.2rem;cursor:pointer">×</button>
    </div>
  <?php endif; ?>

  <div class="stats">
    <div class="stat"><small>Active Plan Label</small><b style="font-size:1.15rem;color:#FCD34D"><?= $e((string) ($cfg['plan_label'] ?? 'Full Access Plan')) ?></b></div>
    <div class="stat"><small>Enabled Modules</small><b style="color:#4ADE80"><?= $enabledTotal ?> / <?= $allTotal ?></b></div>
    <div class="stat"><small>Disabled / Locked</small><b style="color:<?= $disabledTotal > 0 ? '#F87171' : '#94A3B8' ?>"><?= $disabledTotal ?></b></div>
    <div class="stat"><small>Last Updated</small><b style="font-size:1rem;color:#38BDF8"><?= $e(($cfg['updated_at'] ?? '') ?: 'Default') ?></b></div>
  </div>

  <div class="panel">
    <h2>Quick Client Plan Presets</h2>
    <div class="presets">
      <form method="post" style="display:inline"><?= $csrfInput ?><input type="hidden" name="sa_action" value="apply_preset"><button class="btn" name="preset" value="full">Full Access (All ON)</button></form>
      <form method="post" style="display:inline"><?= $csrfInput ?><input type="hidden" name="sa_action" value="apply_preset"><button class="btn ghost" name="preset" value="standard">Standard Gym Plan</button></form>
      <form method="post" style="display:inline"><?= $csrfInput ?><input type="hidden" name="sa_action" value="apply_preset"><button class="btn ghost" name="preset" value="basic">Basic Website Plan</button></form>
      <form method="post" style="display:inline"><?= $csrfInput ?><input type="hidden" name="sa_action" value="apply_preset"><button class="btn danger" name="preset" value="lock_all" onclick="return confirm('Disable all paid modules for the client?')">Payment Pending (Lock All)</button></form>
    </div>
  </div>

  <form method="post" id="saFeatForm">
    <?= $csrfInput ?>
    <input type="hidden" name="sa_action" value="save_features">

    <?php foreach (['Admin Dashboard', 'Website Frontend'] as $grp): ?>
      <div class="panel">
        <h2>
          <span><?= $e($grp) ?> Modules</span>
          <span style="display:flex;gap:8px">
            <button type="button" class="btn ghost" style="padding:5px 10px;font-size:.72rem" onclick="toggleGroup('<?= $e($grp) ?>', true)">Enable All</button>
            <button type="button" class="btn ghost" style="padding:5px 10px;font-size:.72rem" onclick="toggleGroup('<?= $e($grp) ?>', false)">Disable All</button>
          </span>
        </h2>
        <div class="feat-grid">
          <?php foreach ($catalog as $key => $meta):
            if (($meta['group'] ?? '') !== $grp) continue;
            $isOn = !empty($cfg['flags'][$key]);
          ?>
            <div class="feat-card <?= $isOn ? 'is-on' : 'is-off' ?>" data-group="<?= $e($grp) ?>">
              <div>
                <b><?= $e($meta['label']) ?></b>
                <p><?= $e($meta['desc']) ?></p>
                <span class="feat-state"><?= $isOn ? 'ENABLED' : 'DISABLED' ?></span>
              </div>
              <label class="sw" title="Toggle <?= $e($meta['label']) ?>">
                <input type="checkbox" name="flags[<?= $e($key) ?>]" value="1" <?= $isOn ? 'checked' : '' ?> onchange="syncCard(this)">
                <i></i>
              </label>
            </div>
          <?php endforeach; ?>
        </div>
      </div>
    <?php endforeach; ?>

    <div class="panel">
      <h2>Client Lock Display &amp; Super Admin Security</h2>
      <div class="form-grid">
        <label>Client Plan Label
          <input name="plan_label" value="<?= $e((string) ($cfg['plan_label'] ?? '')) ?>" placeholder="e.g. Pro Plan · Paid">
        </label>
        <label>Your Support WhatsApp (10 digits, shown on locked screen)
          <input name="support_contact" inputmode="numeric" maxlength="10" value="<?= $e((string) ($cfg['support_contact'] ?? '')) ?>" placeholder="9876543210" oninput="this.value=this.value.replace(/\D+/g,'').slice(0,10)">
        </label>
        <label style="grid-column:1/-1">Locked Feature Message (shown to client when a module is disabled)
          <textarea name="lock_message" rows="2"><?= $e((string) ($cfg['lock_message'] ?? '')) ?></textarea>
        </label>
        <label style="display:flex;align-items:center;gap:10px;color:var(--ink);cursor:pointer;padding-top:6px">
          <input type="checkbox" name="hide_disabled_tabs" value="1" <?= !empty($cfg['hide_disabled_tabs']) ? 'checked' : '' ?> style="width:auto;margin:0">
          <span>Completely hide disabled tabs from Client Sidebar (uncheck to show with 🔒 Lock badge)</span>
        </label>
        <label>Change Super Admin Password (optional, min 6 chars)
          <input name="new_super_pass" type="password" placeholder="Leave blank to keep current password">
        </label>
      </div>
      <div style="display:flex;justify-content:flex-end;margin-top:16px">
        <button class="btn" type="submit" style="padding:12px 24px;font-size:.88rem">Save All Feature Controls</button>
      </div>
    </div>
  </form>
</div>
<script>
function syncCard(cb) {
  const card = cb.closest('.feat-card');
  if (!card) return;
  card.classList.toggle('is-on', cb.checked);
  card.classList.toggle('is-off', !cb.checked);
  const st = card.querySelector('.feat-state');
  if (st) st.textContent = cb.checked ? 'ENABLED' : 'DISABLED';
}
function toggleGroup(grp, val) {
  document.querySelectorAll(`.feat-card[data-group="${grp}"] input[type="checkbox"]`).forEach(cb => {
    cb.checked = val;
    syncCard(cb);
  });
}
try {
  localStorage.setItem('ftg_site_features_cache', JSON.stringify(<?= json_encode([
    'flags' => [
      'site_chat' => !empty($cfg['flags']['site_chat']),
      'site_booking' => !empty($cfg['flags']['site_booking']),
      'site_clock' => !empty($cfg['flags']['site_clock']),
      'site_reviews' => !empty($cfg['flags']['site_reviews']),
    ],
  ], JSON_UNESCAPED_UNICODE) ?>));
} catch {}
</script>
<?php endif; ?>
</body>
</html>
