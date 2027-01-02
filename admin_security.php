<?php
require 'admin_lib.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    confirm_password($db, $user, 'admin_security.php');
    $db->prepare('UPDATE admin_sessions SET ended = 1 WHERE sid <> ?')->execute([hash('sha256', session_id())]);
    record($db, 'session_ended', null, $user);
    done('admin_security.php', 'All other administrator sessions are signed out.');
}
$db->prepare('DELETE FROM admin_sessions WHERE last_seen < ?')->execute([date('Y-m-d H:i:s', time() - 86400)]);
$q = $db->prepare('SELECT s.*, u.username FROM admin_sessions s JOIN users u ON u.id = s.user_id WHERE s.ended = 0 AND s.last_seen >= ? ORDER BY s.last_seen DESC');
$q->execute([date('Y-m-d H:i:s', time() - 1800)]);
$sessions = $q->fetchAll();

$day = date('Y-m-d H:i:s', time() - 86400);
// Accounts with repeated failures in a day.
$q = $db->prepare("SELECT member, COUNT(*) AS n, MAX(at) AS last FROM activity
    WHERE type IN ('login_failed', 'recovery_failed', 'signup_failed') AND at >= ? GROUP BY member HAVING COUNT(*) >= 3 ORDER BY n DESC");
$q->execute([$day]);
$suspicious = $q->fetchAll();

$q = $db->prepare('SELECT username FROM login_attempts WHERE tried_at >= ? GROUP BY username HAVING COUNT(*) >= ?');
$q->execute([time() - LOCK_MINUTES * 60, MAX_TRIES]);
$blocked = $q->fetchAll(PDO::FETCH_COLUMN);

$admins = $db->query('SELECT * FROM users WHERE is_admin = 1 ORDER BY username')->fetchAll();
$q = $db->prepare('SELECT COUNT(*) FROM passkeys WHERE user_id = ?');
$q->execute([$uid]);
$https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
$mode = signup_mode($db);
// label => [value, is it fine?]
$checks = [
    'Secure connection (HTTPS)' => [$https ? 'On' : 'Off', $https],
    'Sign-up' => [['off' => 'Closed', 'code' => 'Code needed', 'local' => 'Open'][$mode], $mode !== 'local' || $isLocal],
    'Your recovery code' => [$user['recovery_hash'] ? 'Set' : 'None', (bool)$user['recovery_hash']],
    'Your app lock' => [$q->fetchColumn() ? 'On' : 'Off', null],
    'Administrators' => [(string)count($admins), count($admins) === 1],
];
if ($checks['Your app lock'][0] === 'Off') $checks['Your app lock'][1] = false;
else $checks['Your app lock'][1] = true;

page_start('Security Centre', $user);
?>
<div class="admin-cols">
  <section class="card">
    <h2>Security status</h2>
    <dl class="facts">
      <?php foreach ($checks as $label => [$value, $fine]): ?>
        <div><dt><?= $label ?></dt><dd><span class="badge <?= $fine ? 'ok' : 'warn' ?>"><?= e($value) ?> &middot; <?= $fine ? 'Good' : 'Check' ?></span></dd></div>
      <?php endforeach; ?>
    </dl>
  </section>
  <section class="card">
    <h2>Suspicious activity</h2>
    <?php if (!$suspicious && !$blocked): ?><p class="label">Nothing unusual in the last 24 hours.</p><?php endif; ?>
    <?php if ($suspicious) { facts(array_combine(array_column($suspicious, 'member'), array_map(fn($r) => $r['n'] . ' failed, last ' . when($r['last']), $suspicious))); } ?>
    <?php if ($blocked): ?><p><span class="badge bad">Blocked now</span> <?= e(implode(', ', $blocked)) ?></p><?php endif; ?>
  </section>
  <section class="card">
    <h2>Active admin sessions</h2>
    <?php data_table(['Admin', 'Device', 'Address', 'Last used'], array_map(fn($s) => [
        $s['username'] . ($s['sid'] === hash('sha256', session_id()) ? ' (this one)' : ''), mb_substr($s['agent'], 0, 70), $s['ip'], when($s['last_seen'])], $sessions)); ?>
    <form method="post">
      <?= csrf() ?><?= password_input() ?>
      <button class="wide outline">Sign out other sessions</button>
    </form>
  </section>
  <section class="card">
    <h2>Administrators</h2>
    <?php facts(array_combine(array_column($admins, 'username'), array_map(fn($a) => is_online($a) ? 'Online now' : 'Last active ' . when($a['last_seen']), $admins))); ?>
    <p class="label">If you see an administrator you don't know, remove them in the database and change your password.</p>
  </section>
  <section class="card">
    <h2>Failed attempts</h2>
    <?php timeline(recent_activity($db, ['login_failed', 'recovery_failed', 'signup_failed'])); ?>
  </section>
  <section class="card">
    <h2>Recovery and passwords</h2>
    <?php timeline(recent_activity($db, ['admin_code', 'code_created', 'password_recovered', 'password_changed'])); ?>
  </section>
  <section class="card">
    <h2>Administrator logins</h2>
    <?php timeline(recent_activity($db, ['admin_login'])); ?>
  </section>
</div>
<?php page_end(); ?>
