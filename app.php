<?php
// Shared by every signed-in page: login check, savings figures and the layout.
require 'config.php';
require 'settings.php';
require 'lock_lib.php';

const APP_NAME = 'Pals Saving';   // change the name here
const MAX_WEEKS = 104;

$uid = $_SESSION['user_id'] ?? 0;
$find = $db->prepare('SELECT * FROM users WHERE id = ?');
$find->execute([$uid]);
$user = $find->fetch();
if (!$user) {
    header('Location: login.php');
    exit;
}
if ($user['status'] !== 'active') {
    session_destroy();
    header('Location: login.php?' . ($user['status'] === 'left' ? 'closed' : 'suspended'));
    exit;
}

// A changed password ends every other session.
$_SESSION['pw'] ??= password_mark($user);
// Administrators are signed out after 30 minutes of no use.
$idleAdmin = $user['is_admin'] && isset($_SESSION['seen']) && time() - $_SESSION['seen'] > 1800 && !device_lock($db);
if (!hash_equals(password_mark($user), $_SESSION['pw']) || $idleAdmin) {
    session_destroy();
    header('Location: login.php?password&expired');
    exit;
}
// Administrators' sessions are listed in the Security Centre and can be ended there.
if ($user['is_admin']) {
    $sid = hash('sha256', session_id());
    $q = $db->prepare('SELECT ended FROM admin_sessions WHERE sid = ?');
    $q->execute([$sid]);
    if ($q->fetchColumn()) {
        session_destroy();
        header('Location: login.php?password&expired');
        exit;
    }
    $now = date('Y-m-d H:i:s');
    $db->prepare('INSERT INTO admin_sessions (sid, user_id, ip, agent, started, last_seen) VALUES (?, ?, ?, ?, ?, ?)
                  ON DUPLICATE KEY UPDATE last_seen = VALUES(last_seen), ip = VALUES(ip)')
       ->execute([$sid, $user['id'], $_SERVER['REMOTE_ADDR'] ?? '', mb_substr($_SERVER['HTTP_USER_AGENT'] ?? 'Unknown', 0, 200), $now, $now]);
}
if (!$user['is_admin'] && maintenance_on($db) && ($_POST['action'] ?? '') !== 'logout') show_maintenance();

// App lock: ask for the device lock when the app is opened or left idle.
$lock = device_lock($db);
$locked = $lock && (int)$lock['user_id'] === (int)$uid;
if ($locked && (isset($_GET['start']) || time() - ($_SESSION['seen'] ?? 0) > IDLE_LOCK_SECONDS)) {
    header('Location: lock.php');
    exit;
}
$_SESSION['seen'] = time();

// Lets the admin page show who has been using the site.
if (time() - strtotime($user['last_seen'] ?? '2000-01-01') > 60) {
    $db->prepare('UPDATE users SET last_seen = ? WHERE id = ?')->execute([date('Y-m-d H:i:s'), $uid]);
}

function new_recovery_code(PDO $db, $id) {
    // No 0, O, 1, I or L, so the code is easy to copy by hand.
    $letters = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';
    $code = '';
    for ($i = 0; $i < 16; $i++) $code .= $letters[random_int(0, strlen($letters) - 1)];
    $db->prepare('UPDATE users SET recovery_hash = ? WHERE id = ?')->execute([password_hash($code, PASSWORD_DEFAULT), $id]);
    return implode('-', str_split($code, 4));
}

function nice($date) { return date('j M Y', strtotime($date)); }

// Saving days, numbered 1 (Monday) to 7 (Sunday).
const DAYS = [1 => 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];

// The given day in the same Monday-to-Sunday week as $date.
function day_in_week($date, $day) {
    $d = new DateTime($date);
    $d->modify(($day - (int)$d->format('N')) . ' days');
    return $d->format('Y-m-d');
}

$saveDay = (int)$user['save_day'];
$dayName = DAYS[$saveDay];
$firstDate = day_in_week($user['start_date'] ?: FIRST_WEDNESDAY, $saveDay);   // week 1

function csrf() {
    return '<input type="hidden" name="csrf" value="' . e($_SESSION['csrf']) . '">';
}

function done($page, $message, $type = 'ok') {
    $_SESSION['flash'] = [$message, $type];
    header("Location: $page");
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    if (($_POST['action'] ?? '') === 'logout') {
        $db->prepare('DELETE FROM admin_sessions WHERE sid = ?')->execute([hash('sha256', session_id())]);
        session_destroy();
        header('Location: login.php');
        exit;
    }
}

function load_savings(PDO $db, array $user) {
    $today = date('Y-m-d');
    $dates = [];
    for ($i = 0; $i < (int)$user['weeks']; $i++) {
        $dates[] = date('Y-m-d', strtotime(day_in_week($user['start_date'] ?: FIRST_WEDNESDAY, (int)$user['save_day']) . " +$i weeks"));
    }
    $find = $db->prepare('SELECT week_date, amount FROM deposits WHERE user_id = ? ORDER BY week_date');
    $find->execute([$user['id']]);
    $saved = $find->fetchAll(PDO::FETCH_KEY_PAIR);

    $find = $db->prepare('SELECT week_date, 1 FROM skips WHERE user_id = ?');
    $find->execute([$user['id']]);
    $skipped = $find->fetchAll(PDO::FETCH_KEY_PAIR);

    // The next saving day (today counts). Later weeks cannot be recorded yet.
    $due = null;
    foreach ($dates as $date) {
        if ($date >= $today) { $due = $date; break; }
    }
    $latest = $due ?? end($dates);
    $open = array_values(array_filter($dates, fn($d) => $d <= $latest));

    $total = $paid = $missed = $left = 0;
    foreach ($dates as $date) {
        if (isset($saved[$date])) { $total += $saved[$date]; $paid++; }
        elseif (isset($skipped[$date])) continue;
        elseif ($date < $today) $missed++;
        else $left++;
    }
    $target = (int)$user['target'];
    $needed = max(0, $target - $total);
    $percent = $target ? min(100, floor($total * 100 / $target)) : 0;

    return compact('today', 'dates', 'saved', 'skipped', 'due', 'latest', 'open', 'total', 'paid', 'missed', 'left', 'target', 'needed', 'percent');
}

// Icons from Lucide (ISC licence), lucide.dev
function icon($name) {
    $paths = [
        'dashboard' => '<rect width="7" height="9" x="3" y="3" rx="1"/><rect width="7" height="5" x="14" y="3" rx="1"/><rect width="7" height="9" x="14" y="12" rx="1"/><rect width="7" height="5" x="3" y="16" rx="1"/>',
        'deposits' => '<path d="M19 7V4a1 1 0 0 0-1-1H5a2 2 0 0 0 0 4h15a1 1 0 0 1 1 1v4h-3a2 2 0 0 0 0 4h3a1 1 0 0 0 1-1v-2a1 1 0 0 0-1-1"/><path d="M3 5v14a2 2 0 0 0 2 2h15a1 1 0 0 0 1-1v-4"/>',
        'plan' => '<circle cx="12" cy="12" r="10"/><circle cx="12" cy="12" r="6"/><circle cx="12" cy="12" r="2"/>',
        'statement' => '<path d="M6 22a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h8a2.4 2.4 0 0 1 1.704.706l3.588 3.588A2.4 2.4 0 0 1 20 8v12a2 2 0 0 1-2 2z"/><path d="M14 2v5a1 1 0 0 0 1 1h5"/><path d="M10 9H8"/><path d="M16 13H8"/><path d="M16 17H8"/>',
        'account' => '<circle cx="12" cy="8" r="5"/><path d="M20 21a8 8 0 0 0-16 0"/>',
        'logout' => '<path d="m16 17 5-5-5-5"/><path d="M21 12H9"/><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/>',
        'menu' => '<path d="M4 5h16"/><path d="M4 12h16"/><path d="M4 19h16"/>',
        'theme' => '<path d="M20.985 12.486a9 9 0 1 1-9.473-9.472c.405-.022.617.46.402.803a6 6 0 0 0 8.268 8.268c.344-.215.825-.004.803.401"/>',
        'admin' => '<path d="M20 13c0 5-3.5 7.5-7.66 8.95a1 1 0 0 1-.67-.01C7.5 20.5 4 18 4 13V6a1 1 0 0 1 1-1c2 0 4.5-1.2 6.24-2.72a1.17 1.17 0 0 1 1.52 0C14.51 3.81 17 5 19 5a1 1 0 0 1 1 1z"/>',
        'overview' => '<path d="m12 14 4-4"/><path d="M3.34 19a10 10 0 1 1 17.32 0"/>',
        'members' => '<path d="M14 22v-1a3 3 0 0 0-3-3H5a3 3 0 0 0-3 3v1"/><path d="M22 16v-1a3 3 0 0 0-3-3h-4"/><circle cx="16" cy="5" r="3"/><circle cx="8" cy="11" r="3"/>',
        'activity' => '<path d="M3 12a9 9 0 1 0 9-9 9.75 9.75 0 0 0-6.74 2.74L3 8"/><path d="M3 3v5h5"/><path d="M12 7v5l4 2"/>',
        'user-plus' => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><line x1="19" x2="19" y1="8" y2="14"/><line x1="22" x2="16" y1="11" y2="11"/>',
        'log-in' => '<path d="m10 17 5-5-5-5"/><path d="M15 12H3"/><path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4"/>',
        'alert' => '<path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3"/><path d="M12 9v4"/><path d="M12 17h.01"/>',
        'key' => '<path d="M2.586 17.414A2 2 0 0 0 2 18.828V21a1 1 0 0 0 1 1h3a1 1 0 0 0 1-1v-1a1 1 0 0 1 1-1h1a1 1 0 0 0 1-1v-1a1 1 0 0 1 1-1h.172a2 2 0 0 0 1.414-.586l.814-.814a6.5 6.5 0 1 0-4-4z"/><circle cx="16.5" cy="7.5" r=".5" fill="currentColor"/>',
        'lock' => '<rect width="18" height="11" x="3" y="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/>',
        'shield' => '<path d="M20 13c0 5-3.5 7.5-7.66 8.95a1 1 0 0 1-.67-.01C7.5 20.5 4 18 4 13V6a1 1 0 0 1 1-1c2 0 4.5-1.2 6.24-2.72a1.17 1.17 0 0 1 1.52 0C14.51 3.81 17 5 19 5a1 1 0 0 1 1 1z"/><path d="m9 12 2 2 4-4"/>',
        'download' => '<path d="M12 15V3"/><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><path d="m7 10 5 5 5-5"/>',
        'ban' => '<circle cx="12" cy="12" r="10"/><path d="M4.929 4.929 19.07 19.071"/>',
        'check' => '<circle cx="12" cy="12" r="10"/><path d="m16 9-5.5 5.5L8 12"/>',
        'search' => '<path d="m21 21-4.34-4.34"/><circle cx="11" cy="11" r="8"/>',
        'back' => '<path d="m12 19-7-7 7-7"/><path d="M19 12H5"/>',
        'online' => '<path d="M22 12h-2.48a2 2 0 0 0-1.93 1.46l-2.35 8.36a.25.25 0 0 1-.48 0L9.24 2.18a.25.25 0 0 0-.48 0l-2.35 8.36A2 2 0 0 1 4.49 12H2"/>',
    ];
    return '<svg class="icon" viewBox="0 0 24 24" aria-hidden="true">' . $paths[$name] . '</svg>';
}

function page_start($title, array $user) {
    $current = basename($_SERVER['SCRIPT_NAME']);
    $links = ['index.php' => ['Dashboard', 'dashboard'], 'deposits.php' => ['Deposits', 'deposits'], 'plan.php' => ['Plan', 'plan'],
              'statement.php' => ['Statement', 'statement'], 'account.php' => ['Account', 'account']];
    if (!empty($user['is_admin'])) {
        $links += ['admin.php' => ['Overview', 'overview'], 'admin_members.php' => ['Members', 'members'],
                   'admin_savings.php' => ['Group savings', 'deposits'], 'admin_payments.php' => ['Payments', 'check'],
                   'admin_reports.php' => ['Reports', 'statement'], 'admin_notifications.php' => ['Notifications', 'alert'],
                   'admin_activity.php' => ['Activity log', 'activity'], 'admin_backups.php' => ['Backups', 'download'],
                   'admin_security.php' => ['Security', 'shield'], 'admin_registration.php' => ['Settings', 'account'],
                   'admin_system.php' => ['System', 'online']];
        if ($current === 'admin_member.php') $current = 'admin_members.php';
        global $db;
        require_once __DIR__ . '/finance_lib.php';
        $unread = unread_count($db, $user['id']);
    }
    [$message, $type] = $_SESSION['flash'] ?? [null, null];
    unset($_SESSION['flash']);
    ?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= e($title) ?> - <?= APP_NAME ?></title>
<meta name="theme-color" content="#665df0">
<link rel="manifest" href="manifest.json" crossorigin="use-credentials">
<link rel="icon" href="icon-192.png">
<link rel="apple-touch-icon" href="icon-192.png">
<link rel="stylesheet" href="style.css?v=14">
<script src="app.js?v=14"></script>
</head>
<body class="shell"<?php global $locked; if ($locked): ?> data-lock="1"<?php endif; ?>>
<a class="skip" href="#main">Skip to content</a>
<aside class="sidebar">
  <div class="brand"><span class="logo">P</span> <span class="text"><?= APP_NAME ?></span></div>
  <nav>
    <?php foreach ($links as $file => [$label, $pic]): ?>
      <?php if ($file === 'admin.php'): ?><p class="group"><span class="text">Admin</span></p><?php endif; ?>
      <a href="<?= $file ?>" title="<?= $label ?>" class="<?= $file === $current ? 'on' : '' ?>"<?= $file === $current ? ' aria-current="page"' : '' ?>><?= icon($pic) ?><span class="text"><?= $label ?></span><?php if ($file === 'admin_notifications.php' && !empty($unread)): ?><b class="count" aria-label="<?= $unread ?> unread"><?= $unread ?></b><?php endif; ?></a>
    <?php endforeach; ?>
  </nav>
  <button type="button" class="wide install" hidden title="Install app">Install<span class="text">&nbsp;app</span></button>
  <form method="post"><?= csrf() ?><button class="ghost wide" name="action" value="logout" title="Log out"><?= icon('logout') ?><span class="text">Log out</span></button></form>
</aside>
<div class="content">
  <header>
    <button type="button" class="ghost menu" title="Shrink or expand the sidebar" aria-label="Toggle sidebar"><?= icon('menu') ?></button>
    <h1><?= e($title) ?></h1>
    <div class="actions">
      <span class="label"><?= e(strtoupper($user['username'])) ?></span>
      <button type="button" class="ghost theme" title="Light or dark" aria-label="Light or dark"><?= icon('theme') ?></button>
    </div>
  </header>
  <main id="main">
  <?php global $db; if (!empty($user['is_admin']) && maintenance_on($db)): ?><div class="alert error">Maintenance mode is on. Members cannot use the site. <a href="admin_system.php">Change</a></div><?php endif; ?>
  <?php if ($message): ?><div class="alert toast <?= e($type) ?>" role="<?= $type === 'error' ? 'alert' : 'status' ?>"><span><?= e($message) ?></span><button type="button" class="close" aria-label="Dismiss">&times;</button></div><?php endif; ?>
<?php }

function page_end() { global $dayName; ?>
  </main>
  <footer><?= APP_NAME ?> &middot; Save every <?= $dayName ?> &middot; &copy; <?= date('Y') ?></footer>
</div>
</body>
</html>
<?php }
