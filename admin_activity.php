<?php
require 'admin_lib.php';

$groups = ['' => 'Everything', 'security' => 'Security', 'admin' => 'Administrator actions', 'accounts' => 'Accounts'];
$show = isset($groups[$_GET['show'] ?? '']) ? (string)($_GET['show'] ?? '') : '';
$search = strtoupper(trim((string)($_GET['q'] ?? '')));
$type = isset(ACTIVITY[$_GET['type'] ?? '']) ? (string)$_GET['type'] : '';
$day = function ($name) {
    $v = (string)($_GET[$name] ?? '');
    return preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) && strtotime($v) ? $v : '';
};
$from = $day('from');
$to = $day('to');
$page = max(1, (int)($_GET['page'] ?? 1));
$size = 30;

$where = [];
$args = [];
if ($show !== '') {
    $types = array_keys(array_filter(ACTIVITY, fn($a) => $a[2] === $show));
    $where[] = 'type IN (' . implode(',', array_fill(0, count($types), '?')) . ')';
    $args = $types;
}
if ($type !== '') { $where[] = 'type = ?'; $args[] = $type; }
if ($search !== '') { $where[] = '(LOCATE(?, member) > 0 OR LOCATE(?, actor) > 0)'; array_push($args, $search, $search); }
if ($from) { $where[] = 'at >= ?'; $args[] = "$from 00:00:00"; }
if ($to) { $where[] = 'at <= ?'; $args[] = "$to 23:59:59"; }
$filter = $where ? ' WHERE ' . implode(' AND ', $where) : '';

if (isset($_GET['csv'])) {
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="activity-' . date('Y-m-d') . '.csv"');
    // A name starting with = + - @ would run as a formula in a spreadsheet.
    $safe = fn($v) => preg_match('/^[=+\-@\t\r]/', (string)$v) ? "'$v" : $v;
    $out = fopen('php://output', 'w');
    fputcsv($out, ['date', 'by', 'action', 'member'], ',', '"', '');
    $q = $db->prepare('SELECT * FROM activity' . $filter . ' ORDER BY id DESC LIMIT 5000');
    $q->execute($args);
    foreach ($q as $row) fputcsv($out, array_map($safe, [$row['at'], $row['actor'], ACTIVITY[$row['type']][0] ?? $row['type'], $row['member']]), ',', '"', '');
    exit;
}

$q = $db->prepare('SELECT * FROM activity' . $filter
    . ' ORDER BY id DESC LIMIT ' . ($size + 1) . ' OFFSET ' . (($page - 1) * $size));
$q->execute($args);
$rows = $q->fetchAll();
$more = count($rows) > $size;
$rows = array_slice($rows, 0, $size);
$query = array_filter(['show' => $show, 'type' => $type, 'q' => $search, 'from' => $from, 'to' => $to], 'strlen');
$link = fn($n) => 'admin_activity.php?' . http_build_query($query + ['page' => $n]);

page_start('Activity log', $user);
?>
<form class="card filters" method="get">
  <label>Search by username<input type="search" name="q" class="upper" value="<?= e($search) ?>"></label>
  <label>Show
    <select name="show">
      <?php foreach ($groups as $value => $label): ?>
        <option value="<?= $value ?>" <?= $show === $value ? 'selected' : '' ?>><?= $label ?></option>
      <?php endforeach; ?>
    </select>
  </label>
  <label>Action
    <select name="type">
      <option value="">Any action</option>
      <?php foreach (ACTIVITY as $value => [$label]): ?>
        <option value="<?= $value ?>" <?= $type === $value ? 'selected' : '' ?>><?= e($label) ?></option>
      <?php endforeach; ?>
    </select>
  </label>
  <label>From<input type="date" name="from" value="<?= e($from) ?>"></label>
  <label>To<input type="date" name="to" value="<?= e($to) ?>"></label>
  <button>Show</button>
</form>
<p><a href="admin_activity.php">Clear filters</a> &middot; <a href="<?= e('admin_activity.php?' . http_build_query($query + ['csv' => 1])) ?>">Export to CSV</a></p>
<section class="card">
  <?php timeline($rows); ?>
  <div class="pager">
    <span><?php if ($page > 1): ?><a href="<?= e($link($page - 1)) ?>">Newer</a><?php endif; ?></span>
    <span><?php if ($more): ?><a href="<?= e($link($page + 1)) ?>">Older</a><?php endif; ?></span>
  </div>
</section>
<?php page_end(); ?>
