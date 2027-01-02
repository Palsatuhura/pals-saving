<?php
require 'admin_lib.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $back = 'admin_system.php';
    confirm_password($db, $user, $back);
    if ($action === 'on' || $action === 'off') {
        set_site_setting($db, 'maintenance', $action);
        record($db, 'maintenance_' . $action, null, $user);
        done($back, $action === 'on' ? 'Maintenance mode is on.' : 'Maintenance mode is off.');
    }
    if ($action === 'clear') {
        $db->exec('DELETE FROM app_errors');
        record($db, 'errors_cleared', null, $user);
        done($back, 'Error log cleared.');
    }
    done($back, 'That action is not available.', 'error');
}

// What this version needs in the database.
$needs = [
    'users' => ['id', 'username', 'password_hash', 'target', 'weeks', 'save_day', 'start_date', 'recovery_hash', 'is_admin', 'last_seen', 'status', 'created_at', 'last_login', 'left_at'],
    'deposits' => ['user_id', 'week_date', 'amount'], 'skips' => ['user_id', 'week_date'],
    'login_attempts' => ['username', 'ip', 'tried_at'], 'passkeys' => ['user_id', 'credential_id', 'public_key'],
    'activity' => ['at', 'type', 'actor', 'member'], 'site_settings' => ['name', 'value'], 'app_errors' => ['at', 'page', 'message'],
    'notifications_read' => ['admin_id', 'ref'], 'admin_sessions' => ['sid', 'user_id', 'ended'],
];
$tables = [];
foreach ($needs as $table => $columns) {   // names come from the list above, never from the visitor
    try {
        $db->query('SELECT ' . implode(', ', $columns) . " FROM $table LIMIT 0");
        $tables[$table] = [(int)$db->query("SELECT COUNT(*) FROM $table")->fetchColumn() . ' rows', true];
    } catch (PDOException $error) {
        $tables[$table] = ['Missing or out of date', false];
    }
}
try {
    $size = $db->query('SELECT SUM(data_length + index_length) FROM information_schema.tables WHERE table_schema = DATABASE()')->fetchColumn();
    $size = number_format($size / 1048576, 2) . ' MB';
} catch (PDOException $error) {
    $size = 'Not available on this host';
}
$free = function_exists('disk_free_space') ? @disk_free_space(__DIR__) : false;
$missing = array_filter(['openssl', 'pdo_mysql', 'mbstring'], fn($x) => !extension_loaded($x));
$last = $db->query("SELECT MAX(at) FROM activity WHERE type = 'site_backup'")->fetchColumn();
$errors = $db->query('SELECT * FROM app_errors ORDER BY id DESC LIMIT 20')->fetchAll();
$on = maintenance_on($db);
$healthy = !in_array(false, array_column($tables, 1), true) && !$missing;

page_start('System', $user);
?>
<div class="admin-cols">
  <section class="card">
    <h2>Health</h2>
    <p><span class="badge <?= $healthy ? 'ok' : 'bad' ?>"><?= $healthy ? 'All checks passed' : 'Needs attention' ?></span></p>
    <?php facts([
        'App version' => APP_VERSION,
        'PHP version' => PHP_VERSION,
        'Database' => 'Connected, ' . $db->getAttribute(PDO::ATTR_SERVER_VERSION),
        'Needed PHP parts' => $missing ? 'Missing: ' . implode(', ', $missing) : 'All present',
        'Database size' => $size,
        'Free disk space' => $free ? number_format($free / 1073741824, 1) . ' GB (server)' : 'Not available on this host',
        'Last full backup' => when($last, 'Never'),
    ]); ?>
  </section>

  <section class="card">
    <h2>Maintenance mode</h2>
    <p><span class="badge <?= $on ? 'warn' : 'ok' ?>"><?= $on ? 'On' : 'Off' ?></span></p>
    <p>While on, members see a "Back soon" page and cannot sign up. Administrators can still work.</p>
    <form method="post">
      <?= csrf() ?><?= password_input() ?>
      <button class="wide <?= $on ? '' : 'destroy' ?>" name="action" value="<?= $on ? 'off' : 'on' ?>"><?= $on ? 'Turn maintenance off' : 'Turn maintenance on' ?></button>
    </form>
  </section>

  <section class="card">
    <h2>Database tables</h2>
    <dl class="facts">
      <?php foreach ($tables as $name => [$value, $fine]): ?>
        <div><dt><?= $name ?></dt><dd><?= $fine ? e($value) : '<span class="badge bad">' . e($value) . '</span>' ?></dd></div>
      <?php endforeach; ?>
    </dl>
    <?php if (!$healthy): ?><p class="label">Run update-online.sql in phpMyAdmin.</p><?php endif; ?>
  </section>

  <section class="card">
    <h2>Recent errors</h2>
    <?php if (!$errors): ?><p class="label">No errors recorded.</p><?php else: ?>
      <ul class="timeline">
        <?php foreach ($errors as $row): ?>
          <li class="security"><span><?= icon('alert') ?></span><div><strong><?= e($row['page']) ?></strong><div><?= e($row['message']) ?></div><small><?= when($row['at']) ?></small></div></li>
        <?php endforeach; ?>
      </ul>
      <form method="post">
        <?= csrf() ?><?= password_input() ?>
        <button class="wide outline" name="action" value="clear">Clear error log</button>
      </form>
    <?php endif; ?>
  </section>
</div>
<?php page_end(); ?>
