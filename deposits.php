<?php
require 'app.php';
extract(load_savings($db, $user));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $date = $_POST['week'] ?? '';

    if ($action === 'save') {
        if (!in_array($date, $open, true)) done('deposits.php', "Choose a $dayName that has arrived or is next.", 'error');
        $amount = money($_POST['amount'] ?? '');
        if (!$amount) done('deposits.php', 'Enter an amount greater than zero, in whole shillings.', 'error');
        $db->prepare('INSERT INTO deposits (user_id, week_date, amount) VALUES (?, ?, ?)
                      ON DUPLICATE KEY UPDATE amount = VALUES(amount)')->execute([$uid, $date, $amount]);
        $db->prepare('DELETE FROM skips WHERE user_id = ? AND week_date = ?')->execute([$uid, $date]);
        done('deposits.php', 'Saved UGX ' . number_format($amount) . ' for ' . nice($date) . '.');
    }
    if ($action === 'skip' && in_array($date, $dates, true) && !isset($saved[$date])) {
        $db->prepare('INSERT IGNORE INTO skips (user_id, week_date) VALUES (?, ?)')->execute([$uid, $date]);
        done('deposits.php', nice($date) . ' skipped.');
    }
    if ($action === 'unskip' && isset($skipped[$date])) {
        $db->prepare('DELETE FROM skips WHERE user_id = ? AND week_date = ?')->execute([$uid, $date]);
        done('deposits.php', nice($date) . ' is no longer skipped.');
    }
    if ($action === 'delete' && isset($saved[$date])) {
        $db->prepare('DELETE FROM deposits WHERE user_id = ? AND week_date = ?')->execute([$uid, $date]);
        done('deposits.php', 'Deposit for ' . nice($date) . ' removed.');
    }
    done('deposits.php', 'That action is not available.', 'error');
}

$edit = $_GET['edit'] ?? '';
if (!in_array($edit, $open, true)) {
    $unpaid = array_values(array_filter($open, fn($d) => !isset($saved[$d]) && !isset($skipped[$d])));
    $edit = in_array($latest, $unpaid, true) ? $latest : ($unpaid[0] ?? $latest);
}

page_start('Deposits', $user);
?>
<div class="columns">
  <section class="card">
    <h2><?= isset($saved[$edit]) ? 'Edit deposit' : 'Record a deposit' ?></h2>
    <form method="post">
      <?= csrf() ?>
      <label><?= $dayName ?>
        <select name="week" onchange="location='deposits.php?edit='+this.value">
          <?php foreach (array_reverse($open) as $date): ?>
            <option value="<?= $date ?>" <?= $date === $edit ? 'selected' : '' ?>><?= nice($date) ?><?= isset($saved[$date]) ? ' (paid)' : '' ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <label>Amount (UGX)<input type="text" inputmode="numeric" name="amount" required value="<?= isset($saved[$edit]) ? number_format($saved[$edit]) : '' ?>"></label>
      <button class="wide" name="action" value="save">Save deposit</button>
    </form>
  </section>

  <section class="card">
    <h2>Weekly record</h2>
    <div class="scroll"><table>
      <tr><th>Week</th><th><?= $dayName ?></th><th>Status</th><th class="num">Amount</th><th class="num">Balance</th><th></th></tr>
      <?php $balance = 0; foreach ($dates as $i => $date):
          $amount = $saved[$date] ?? null;
          if ($amount) $balance += $amount;
          $status = $amount ? 'Paid' : (isset($skipped[$date]) ? 'Skipped' : ($date < $today ? 'Missed' : ($date === $due ? 'Due' : 'Upcoming')));
      ?>
      <tr>
        <td><?= $i + 1 ?></td>
        <td><?= nice($date) ?></td>
        <td><span class="badge <?= $status ?>"><?= $status ?></span></td>
        <td class="num"><?= $amount ? number_format($amount) : '-' ?></td>
        <td class="num"><?= $amount ? number_format($balance) : '-' ?></td>
        <td class="num">
          <?php if ($date <= $latest): ?><a class="btn link" href="deposits.php?edit=<?= $date ?>"><?= $amount ? 'Edit' : 'Add' ?></a><?php endif; ?>
          <?php if (!$amount): ?>
            <form method="post">
              <?= csrf() ?><input type="hidden" name="week" value="<?= $date ?>">
              <button class="link" name="action" value="<?= isset($skipped[$date]) ? 'unskip' : 'skip' ?>"><?= isset($skipped[$date]) ? 'Undo skip' : 'Skip' ?></button>
            </form>
          <?php else: ?>
            <form method="post" onsubmit="return confirm('Remove this deposit?')">
              <?= csrf() ?><input type="hidden" name="week" value="<?= $date ?>">
              <button class="link danger" name="action" value="delete">Remove</button>
            </form>
          <?php endif; ?>
        </td>
      </tr>
      <?php endforeach; ?>
    </table></div>
  </section>
</div>
<?php page_end(); ?>
