<?php
require 'app.php';

$find = $db->prepare('SELECT week_date, amount FROM deposits WHERE user_id = ? ORDER BY week_date');
$find->execute([$uid]);
$rows = $find->fetchAll(PDO::FETCH_KEY_PAIR);

// CSV download: opens in Sheets or Excel, and can be restored under Account.
if (isset($_GET['csv'])) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="savings-' . date('Y-m-d') . '.csv"');
    echo "date,amount\n";
    foreach ($rows as $date => $amount) echo "$date,$amount\n";
    exit;
}
$total = array_sum($rows);
$count = count($rows);
$first = new DateTime($firstDate);

page_start('Statement', $user);
?>
<div class="toolbar noprint">
  <p class="label">Your full record of deposits, ready to print or share.</p>
  <div>
    <a class="btn ghost" href="statement.php?csv">Download CSV</a>
    <button onclick="print()">Print / Save as PDF</button>
  </div>
</div>

<section class="card">
  <div class="doc-head">
    <div><h2><?= APP_NAME ?> statement</h2><div class="label">Member</div><div class="value"><?= e(strtoupper($user['username'])) ?></div></div>
    <div class="right"><div class="label">Date</div><strong><?= date('j M Y') ?></strong></div>
  </div>
  <div class="summary">
    <div><div class="label">Total saved</div><div class="value">UGX <?= number_format($total) ?></div></div>
    <div><div class="label">Deposits</div><div class="value"><?= $count ?></div></div>
    <div><div class="label">Average deposit</div><div class="value">UGX <?= number_format($count ? round($total / $count) : 0) ?></div></div>
  </div>
  <table>
    <tr><th>Week</th><th><?= $dayName ?></th><th class="num">Amount (UGX)</th><th class="num">Balance (UGX)</th></tr>
    <?php $balance = 0; foreach ($rows as $date => $amount): $balance += $amount; ?>
      <tr><td><?= $first->diff(new DateTime($date))->days / 7 + 1 ?></td><td><?= nice($date) ?></td><td class="num"><?= number_format($amount) ?></td><td class="num"><?= number_format($balance) ?></td></tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="4" class="label">No deposits recorded yet.</td></tr><?php endif; ?>
    <tr class="total"><td colspan="2">Total</td><td class="num"><?= number_format($total) ?></td><td></td></tr>
  </table>
</section>
<?php page_end(); ?>
