<?php
require 'admin_lib.php';

$count = function ($sql, $args = []) use ($db) {
    $q = $db->prepare($sql);
    $q->execute($args);
    return (int)$q->fetchColumn();
};
$ago = fn($seconds) => date('Y-m-d H:i:s', time() - $seconds);

$tiles = [
    ['Registered', $count('SELECT COUNT(*) FROM users'), 'members', 'admin_members.php'],
    ['Active', $count("SELECT COUNT(*) FROM users WHERE status = 'active'"), 'check', 'admin_members.php?status=active'],
    ['Suspended', $count("SELECT COUNT(*) FROM users WHERE status = 'suspended'"), 'ban', 'admin_members.php?status=suspended'],
    ['Online now', $count("SELECT COUNT(*) FROM users WHERE status = 'active' AND last_seen >= ?", [$ago(ONLINE_SECONDS)]), 'online', 'admin_members.php?sort=active'],
    ['New in 7 days', $count('SELECT COUNT(*) FROM users WHERE created_at >= ?', [$ago(7 * 86400)]), 'user-plus', 'admin_members.php?sort=newest'],
];
$security = [
    'Failed attempts in 24 hours' => $count("SELECT COUNT(*) FROM activity WHERE type IN ('login_failed', 'recovery_failed') AND at >= ?", [$ago(86400)]),
    'Password resets in 7 days' => $count("SELECT COUNT(*) FROM activity WHERE type = 'password_recovered' AND at >= ?", [$ago(7 * 86400)]),
    'Members with no recovery code' => $count('SELECT COUNT(*) FROM users WHERE recovery_hash IS NULL'),
];
$https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
$system = [
    'Database' => 'Connected',
    'Maintenance mode' => maintenance_on($db) ? 'On' : 'Off',
    'Errors in 24 hours' => (string)$count('SELECT COUNT(*) FROM app_errors WHERE at >= ?', [$ago(86400)]),
    'Secure connection (HTTPS)' => $https ? 'On' : 'Off',
    'Sign-up' => ['off' => 'Closed', 'code' => 'Needs the sign-up code', 'local' => 'Open on this computer'][signup_mode($db)],
    'Last full backup' => when($db->query("SELECT MAX(at) FROM activity WHERE type = 'site_backup'")->fetchColumn(), 'Never'),
];
$newest = $db->query('SELECT * FROM users ORDER BY created_at DESC, id DESC LIMIT 3')->fetchAll();
$recent = $db->query('SELECT * FROM activity ORDER BY id DESC LIMIT 8')->fetchAll();

// Old entries are removed so the database stays small.
$db->prepare('DELETE FROM app_errors WHERE at < ?')->execute([$ago(30 * 86400)]);

$members = group_figures($db);
$money = group_totals($members);

page_start('Overview', $user);
?>
<section class="hero">
  <small>Administration</small>
  <h2>Welcome, <?= e($user['username']) ?></h2>
  <small>View the group's records and look after accounts. Only members can change their savings.</small>
</section>

<div class="tiles money-tiles">
  <a class="card tile" href="admin_savings.php"><?= icon('deposits') ?><span class="value big"><?= ugx($money['total']) ?></span><span class="label">Total group savings (recorded, not verified)</span></a>
  <a class="card tile" href="admin_reports.php?type=group"><?= icon('statement') ?><span class="value big"><?= number_format($money['deposits']) ?></span><span class="label">Deposits recorded</span></a>
  <a class="card tile" href="admin_members.php?progress=behind"><?= icon('alert') ?><span class="value big"><?= count($money['behind']) ?></span><span class="label">Members with missed payments</span></a>
  <a class="card tile" href="admin_members.php?progress=reached"><?= icon('plan') ?><span class="value big"><?= count($money['completed']) ?></span><span class="label">Members who reached their target</span></a>
</div>

<div class="tiles">
  <?php foreach ($tiles as [$label, $value, $pic, $link]): ?>
    <a class="card tile" href="<?= $link ?>"><?= icon($pic) ?><span class="value"><?= $value ?></span><span class="label"><?= $label ?></span></a>
  <?php endforeach; ?>
</div>

<div class="shortcuts">
  <a class="btn" href="admin_members.php"><?= icon('search') ?>Find a member</a>
  <a class="btn" href="admin_payments.php"><?= icon('check') ?>This week's payments</a>
  <a class="btn" href="admin_reports.php"><?= icon('statement') ?>Reports</a>
  <a class="btn" href="admin_backups.php"><?= icon('download') ?>Back up</a>
</div>

<div class="admin-cols">
  <section class="card">
    <h2>Security overview</h2>
    <dl class="facts"><?php foreach ($security as $k => $v): ?><div><dt><?= $k ?></dt><dd><?= $v ?></dd></div><?php endforeach; ?></dl>
  </section>
  <section class="card">
    <h2>System status</h2>
    <dl class="facts"><?php foreach ($system as $k => $v): ?><div><dt><?= $k ?></dt><dd><?= $v ?></dd></div><?php endforeach; ?></dl>
  </section>
</div>

<section class="card">
  <h2>Savings progress of members</h2>
  <?php bar_chart(progress_bands($members), 'Members by share of target saved'); ?>
</section>

<section class="card">
  <h2>Recent administrative activity</h2>
  <?php timeline(recent_activity($db, array_keys(array_filter(ACTIVITY, fn($a) => $a[2] === 'admin')), 5)); ?>
</section>

<h2>Newest accounts</h2>
<div class="people" style="margin-bottom:18px"><?php foreach ($newest as $m) person_card($m); ?></div>

<section class="card">
  <h2>Recent activity</h2>
  <?php timeline($recent); ?>
  <p><a href="admin_activity.php">See all activity</a></p>
</section>
<?php page_end(); ?>
