<?php
require 'admin_lib.php';

$types = ['group' => 'Group savings report', 'statement' => 'Member statement', 'week' => 'Weekly collection report',
          'missed' => 'Missed payment report', 'activity' => 'Member activity report', 'targets' => 'Savings target report'];
$type = isset($types[$_GET['type'] ?? '']) ? $_GET['type'] : '';
$day = function ($name) {
    $v = (string)($_GET[$name] ?? '');
    return preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) && strtotime($v) ? $v : '';
};
$from = $day('from');
$to = $day('to');
$members = group_figures($db);
$who = (int)($_GET['member'] ?? 0);
$monday = day_in_week($day('week') ?: date('Y-m-d'), 1);
$within = fn($date) => (!$from || $date >= $from) && (!$to || $date <= $to);
$period = $from || $to ? ($from ? nice($from) : 'the start') . ' to ' . ($to ? nice($to) : 'today') : 'All records to date';
$head = $rows = $totals = [];
$title = $types[$type] ?? 'Reports';

if ($type === 'group') {
    $head = ['Member', 'Deposits', 'Amount'];
    $sum = $n = 0;
    foreach ($members as $m) {
        $in = array_filter($m['saved'], fn($d) => in_array($d, $m['dates'], true) && $within($d), ARRAY_FILTER_USE_KEY);
        $rows[] = [$m['username'], count($in), ugx(array_sum($in))];
        $sum += array_sum($in);
        $n += count($in);
    }
    $totals = ['Members' => count($members), 'Deposits' => $n, 'Total recorded' => ugx($sum)];
} elseif ($type === 'statement' && isset($members[$who])) {
    $m = $members[$who];
    $title = 'Statement for ' . $m['username'];
    $head = ['Week', 'Date', 'Status', 'Amount', 'Balance'];
    $balance = $sum = 0;
    foreach ($m['dates'] as $i => $date) {
        $amount = $m['saved'][$date] ?? 0;
        $balance += $amount;
        $status = week_status($m, $date);
        if ($status === 'Upcoming' || !$within($date)) continue;
        $sum += $amount;
        $rows[] = [$i + 1, nice($date), $status, $amount ? ugx($amount) : '-', ugx($balance)];
    }
    $totals = ['Total in this period' => ugx($sum), 'Total saved' => ugx($m['total']), 'Target' => $m['target'] ? ugx($m['target']) : 'Not set', 'Missed weeks' => $m['missed']];
} elseif ($type === 'week') {
    $w = collection($members, $monday);
    $period = 'Week of ' . nice($monday);
    $head = ['Member', 'Saving date', 'Status', 'Amount'];
    foreach ($w['rows'] as $r) $rows[] = [$r['member']['username'], nice($r['date']), $r['status'], $r['amount'] ? ugx($r['amount']) : '-'];
    $totals = ['Expected deposits' => $w['expected'], 'Recorded' => $w['paid'], 'Missed' => $w['missed'], 'Total recorded' => ugx($w['total'])];
} elseif ($type === 'missed') {
    $head = ['Member', 'Missed date', 'Week'];
    $people = [];
    foreach ($members as $m) foreach ($m['dates'] as $i => $date) {
        if (week_status($m, $date) !== 'Missed' || !$within($date)) continue;
        $rows[] = [$m['username'], nice($date), $i + 1];
        $people[$m['id']] = true;
    }
    $totals = ['Missed payments' => count($rows), 'Members affected' => count($people)];
} elseif ($type === 'activity') {
    $head = ['Time', 'By', 'Action', 'Member'];
    $q = $db->prepare('SELECT * FROM activity WHERE at >= ? AND at <= ? ORDER BY id DESC LIMIT 2000');
    $q->execute([($from ?: '2000-01-01') . ' 00:00:00', ($to ?: date('Y-m-d')) . ' 23:59:59']);
    foreach ($q as $r) $rows[] = [when($r['at']), $r['actor'], ACTIVITY[$r['type']][0] ?? $r['type'], $r['member']];
    $totals = ['Entries' => count($rows)];
} elseif ($type === 'targets') {
    $period = 'As at ' . nice(date('Y-m-d'));
    $head = ['Member', 'Target', 'Saved', 'Completed'];
    foreach ($members as $m) $rows[] = [$m['username'], $m['target'] ? ugx($m['target']) : 'Not set', ugx($m['total']), $m['percent'] === null ? '-' : $m['percent'] . '%'];
    $t = group_totals($members);
    $totals = ['Reached target' => count($t['completed']), 'All targets' => ugx($t['target']), 'Total saved' => ugx($t['total'])];
}

$group = site_group_name($db);
if ($head && isset($_GET['csv'])) {
    $out = [[$group], [$title], ['Period', $period], ['Generated', date('j M Y, H:i')], ['Figures are as recorded by members, not independently verified'], [], $head];
    foreach ($rows as $row) $out[] = $row;
    $out[] = [];
    foreach ($totals as $k => $v) $out[] = [$k, $v];
    record($db, 'report_export', $type === 'statement' ? $members[$who] : null, $user);
    csv_download("report-$type", $out);
}

page_start('Reports', $user);
?>
<form class="card filters noprint" method="get">
  <label>Report
    <select name="type" required><option value="">Choose...</option>
      <?php foreach ($types as $value => $label): ?><option value="<?= $value ?>" <?= $type === $value ? 'selected' : '' ?>><?= $label ?></option><?php endforeach; ?>
    </select>
  </label>
  <label>Member (statement)
    <select name="member"><option value="0">Choose...</option>
      <?php foreach ($members as $id => $m): ?><option value="<?= $id ?>" <?= $id === $who ? 'selected' : '' ?>><?= e($m['username']) ?></option><?php endforeach; ?>
    </select>
  </label>
  <label>From<input type="date" name="from" value="<?= e($from) ?>"></label>
  <label>To<input type="date" name="to" value="<?= e($to) ?>"></label>
  <label>Week (collection)<input type="date" name="week" value="<?= $monday ?>"></label>
  <button>Show report</button>
</form>

<?php if (!$head): ?>
  <section class="card"><p><?= $type === 'statement' ? 'Choose a member for the statement.' : 'Choose a report. From and To are optional.' ?></p></section>
<?php else: ?>
  <div class="shortcuts noprint">
    <button type="button" data-print><?= icon('statement') ?> Print / Save as PDF</button>
    <a class="btn" href="<?= e('admin_reports.php?' . http_build_query(['type' => $type, 'member' => $who, 'from' => $from, 'to' => $to, 'week' => $monday, 'csv' => 1])) ?>"><?= icon('download') ?> Download CSV</a>
  </div>
  <section class="card report">
    <h2><?= e($group) ?></h2>
    <p><strong><?= e($title) ?></strong><br>Period: <?= e($period) ?><br>Generated: <?= date('j M Y, H:i') ?> by <?= e($user['username']) ?></p>
    <?php facts($totals); ?>
    <?php data_table($head, $rows); ?>
    <p class="label">Figures are as recorded by members and have not been independently verified.</p>
  </section>
<?php endif; ?>
<?php page_end(); ?>
