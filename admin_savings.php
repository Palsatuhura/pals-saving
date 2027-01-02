<?php
require 'admin_lib.php';

$members = group_figures($db);
$t = group_totals($members);
$weeks = recent_weeks($members);
$money = $count = $performance = [];
foreach ($weeks as $w) {
    $label = date('j M', strtotime($w['monday']));
    $money[$label] = $w['total'];
    $count[$label] = $w['paid'];
    $performance[$label] = $w['expected'] ? (int)round($w['paid'] * 100 / $w['expected']) : 0;
}
$compare = array_column($members, 'total', 'username');
arsort($compare);

page_start('Group savings', $user);
?>
<p class="label">Worked out from what members recorded. It does not prove money was received.</p>
<div class="tiles money-tiles">
  <?php foreach (['Total savings' => ugx($t['total']), 'Average per member' => ugx($t['average']), 'Highest' => ugx($t['highest']),
                  'Lowest' => ugx($t['lowest']), 'Deposits recorded' => number_format($t['deposits']), 'Behind schedule' => count($t['behind'])] as $label => $value): ?>
    <div class="card tile"><span class="value big"><?= e($value) ?></span><span class="label"><?= $label ?></span></div>
  <?php endforeach; ?>
</div>

<section class="card">
  <h2>Overall progress</h2>
  <?php if ($t['progress'] === null): ?><p class="label">No member has set a target yet.</p><?php else: ?>
    <p class="value big"><?= $t['progress'] ?>%</p>
    <div class="bar"><span style="width:<?= $t['progress'] ?>%;background:var(--brand)"></span></div>
    <p class="label">Toward targets totalling <?= ugx($t['target']) ?>.</p>
  <?php endif; ?>
</section>

<div class="admin-cols">
  <section class="card"><h2>Weekly savings</h2><?php bar_chart($money, 'Amount recorded each week', 'ugx'); ?></section>
  <section class="card"><h2>Deposit activity</h2><?php bar_chart($count, 'Number of deposits each week'); ?></section>
  <section class="card"><h2>Weekly collection performance</h2><?php bar_chart($performance, 'Share of expected deposits recorded', fn($v) => "$v%"); ?></section>
  <section class="card"><h2>Progress distribution</h2><?php bar_chart(progress_bands($members), 'Members by share of target saved'); ?></section>
  <section class="card"><h2>Savings by member</h2><?php bar_chart($compare, 'Total recorded by each member', 'ugx'); ?></section>
  <section class="card">
    <h2>Behind schedule</h2>
    <?php data_table(['Member', 'Missed weeks', 'Latest missed'], array_map(fn($m) => [$m['username'], $m['missed'], nice($m['last_missed'])], array_values($t['behind'])), 'Nobody is behind.'); ?>
  </section>
</div>
<?php page_end(); ?>
