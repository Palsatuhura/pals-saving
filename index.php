<?php
require 'app.php';
extract(load_savings($db, $user));
$max = $saved ? max($saved) : 1;
$recent = array_slice(array_reverse($saved, true), 0, 5, true);

page_start('Dashboard', $user);
?>
<section class="hero">
  <small>Total saved</small>
  <h2>UGX <?= number_format($total) ?></h2>
  <?php if ($target): ?>
    <div class="bar"><span style="width:<?= $percent ?>%"></span></div>
    <small><?= $percent ?>% of your UGX <?= number_format($target) ?> target.
    <?php if (!$needed): ?>Target reached.
    <?php elseif ($left): ?>About UGX <?= number_format(ceil($needed / $left)) ?> a week will get you there.
    <?php else: ?>UGX <?= number_format($needed) ?> short, with no weeks left.
    <?php endif; ?></small>
  <?php else: ?>
    <small><a href="plan.php">Set a target</a> to follow your progress.</small>
  <?php endif; ?>
  <p><a class="btn light" href="deposits.php">Record a deposit</a></p>
</section>

<section class="stats">
  <div class="card"><div class="label">Weeks paid</div><div class="value"><?= $paid ?> / <?= count($dates) ?></div></div>
  <div class="card"><div class="label">Missed weeks</div><div class="value <?= $missed ? 'danger' : '' ?>"><?= $missed ?></div></div>
  <div class="card"><div class="label">Average deposit</div><div class="value">UGX <?= number_format($paid ? round($total / $paid) : 0) ?></div></div>
  <div class="card"><div class="label">Next <?= $dayName ?></div><div class="value"><?= $due ? nice($due) : 'Plan ended' ?></div></div>
</section>

<section class="card">
  <h2>Weekly deposits</h2>
  <div class="chart">
    <?php foreach ($dates as $date): ?>
      <?php if (isset($saved[$date])): ?>
        <i style="height:<?= max(5, round($saved[$date] * 100 / $max)) ?>%" title="<?= nice($date) ?>: UGX <?= number_format($saved[$date]) ?>"></i>
      <?php else: ?><i class="empty" title="<?= nice($date) ?>"></i><?php endif; ?>
    <?php endforeach; ?>
  </div>
</section>

<section class="card">
  <h2>Recent deposits</h2>
  <?php if (!$recent): ?><p class="label">Nothing recorded yet.</p><?php else: ?>
    <table>
      <?php foreach ($recent as $date => $amount): ?>
        <tr><td><?= nice($date) ?></td><td class="num">UGX <?= number_format($amount) ?></td></tr>
      <?php endforeach; ?>
    </table>
  <?php endif; ?>
</section>
<?php page_end(); ?>
