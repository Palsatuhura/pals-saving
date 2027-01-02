<?php
require 'admin_lib.php';

$members = group_figures($db);
$given = (string)($_GET['week'] ?? '');
$monday = day_in_week(preg_match('/^\d{4}-\d{2}-\d{2}$/', $given) && strtotime($given) ? $given : date('Y-m-d'), 1);
$who = (int)($_GET['member'] ?? 0);
$statuses = ['Paid', 'Missed', 'Due', 'Upcoming', 'Skipped'];
$status = in_array($_GET['status'] ?? '', $statuses, true) ? $_GET['status'] : '';

$week = collection(isset($members[$who]) ? [$members[$who]] : $members, $monday);
$rows = array_values(array_filter($week['rows'], fn($r) => $status === '' || $r['status'] === $status));
$shift = fn($n) => 'admin_payments.php?' . http_build_query(['week' => date('Y-m-d', strtotime("$monday $n week")), 'member' => $who, 'status' => $status]);

page_start('Payments', $user);
?>
<form class="card filters" method="get">
  <label>Any date in the week<input type="date" name="week" value="<?= $monday ?>"></label>
  <label>Member
    <select name="member"><option value="0">Everyone</option>
      <?php foreach ($members as $id => $m): ?><option value="<?= $id ?>" <?= $id === $who ? 'selected' : '' ?>><?= e($m['username']) ?></option><?php endforeach; ?>
    </select>
  </label>
  <label>Status
    <select name="status"><option value="">All</option>
      <?php foreach ($statuses as $s): ?><option <?= $s === $status ? 'selected' : '' ?>><?= $s ?></option><?php endforeach; ?>
    </select>
  </label>
  <button>Show</button>
</form>

<div class="pager" style="margin:0 0 14px">
  <a href="<?= e($shift('-1')) ?>">&larr; Week before</a>
  <strong><?= nice($monday) ?> to <?= nice(date('Y-m-d', strtotime("$monday +6 days"))) ?></strong>
  <a href="<?= e($shift('+1')) ?>">Week after &rarr;</a>
</div>

<div class="tiles money-tiles">
  <?php foreach (['Expected deposits' => $week['expected'], 'Recorded deposits' => $week['paid'], 'Members who missed' => $week['missed'],
                  'Still to come' => $week['waiting'], 'Skipped' => $week['skipped'], 'Total recorded' => ugx($week['total'])] as $label => $value): ?>
    <div class="card tile"><span class="value big"><?= e($value) ?></span><span class="label"><?= $label ?></span></div>
  <?php endforeach; ?>
</div>

<section class="card">
  <h2>Members this week</h2>
  <p class="label">"Paid" means the member recorded it in Pals Saving. Check the money itself against the group's own book or account.</p>
  <?php data_table(['Member', 'Saving date', 'Status', 'Amount'],
      array_map(fn($r) => [$r['member']['username'], nice($r['date']), $r['status'], $r['amount'] ? ugx($r['amount']) : '-'], $rows), 'No member has this saving week.'); ?>
  <p><a class="btn" href="admin_reports.php?type=week&amp;week=<?= $monday ?>">Collection report</a></p>
</section>
<?php page_end(); ?>
