<?php
require 'app.php';
extract(load_savings($db, $user));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'target') {
        $raw = trim((string)($_POST['target'] ?? ''));
        $new = $raw === '' ? 0 : money($raw);
        if ($new === null) done('plan.php', 'Target must be a whole number.', 'error');
        $db->prepare('UPDATE users SET target = ? WHERE id = ?')->execute([$new, $uid]);
        done('plan.php', 'Target saved.');
    }
    if ($action === 'weeks') {
        $count = filter_var($_POST['weeks'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => MAX_WEEKS]]);
        if (!$count) done('plan.php', 'Weeks must be from 1 to ' . MAX_WEEKS . '.', 'error');
        // Never hide money: the range must still reach the last paid week.
        $end = date('Y-m-d', strtotime($firstDate . ' +' . ($count - 1) . ' weeks'));
        if ($saved && max(array_keys($saved)) > $end) {
            done('plan.php', 'You have a deposit on ' . nice(max(array_keys($saved))) . '. Remove it first or keep more weeks.', 'error');
        }
        $db->prepare('UPDATE users SET weeks = ? WHERE id = ?')->execute([$count, $uid]);
        done('plan.php', "Your plan now has $count weeks.");
    }
    if ($action === 'start') {
        $raw = (string)($_POST['start'] ?? '');
        $d = DateTime::createFromFormat('!Y-m-d', $raw);
        if (!$d || $d->format('Y-m-d') !== $raw || $raw < '2020-01-01' || $raw > date('Y-m-d', strtotime('+2 years'))) {
            done('plan.php', 'Choose a valid starting date.', 'error');
        }
        $first = day_in_week($raw, $saveDay);
        // Never hide money: every deposit must stay inside the plan.
        if ($saved) {
            $end = date('Y-m-d', strtotime($first . ' +' . (count($dates) - 1) . ' weeks'));
            if (min(array_keys($saved)) < $first) done('plan.php', 'You have a deposit on ' . nice(min(array_keys($saved))) . '. Start on or before that week.', 'error');
            if (max(array_keys($saved)) > $end) done('plan.php', 'You have a deposit on ' . nice(max(array_keys($saved))) . '. Add more weeks first.', 'error');
        }
        $db->prepare('UPDATE users SET start_date = ? WHERE id = ?')->execute([$first, $uid]);
        done('plan.php', 'Week 1 is now ' . nice($first) . '.');
    }
    if ($action === 'day') {
        $new = filter_var($_POST['day'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 7]]);
        if (!$new) done('plan.php', 'Choose a day of the week.', 'error');
        // Move records to the new day within the same week, so week numbers and amounts stay.
        $shift = $new - $saveDay;
        if ($shift) {
            $db->beginTransaction();
            foreach (['deposits', 'skips'] as $table) {
                $db->prepare("UPDATE $table SET week_date = DATE_ADD(week_date, INTERVAL ? DAY) WHERE user_id = ?")->execute([$shift, $uid]);
            }
            $db->prepare('UPDATE users SET save_day = ? WHERE id = ?')->execute([$new, $uid]);
            $db->commit();
        }
        done('plan.php', 'Your saving day is now ' . DAYS[$new] . '.');
    }
    done('plan.php', 'That action is not available.', 'error');
}

page_start('Plan', $user);
?>
<div class="stats">
  <div class="card"><div class="label">Current target</div><div class="value"><?= $target ? 'UGX ' . number_format($target) : 'Not set' ?></div></div>
  <div class="card"><div class="label">Still to save</div><div class="value"><?= $target ? 'UGX ' . number_format($needed) : '-' ?></div></div>
  <div class="card"><div class="label">Weeks remaining</div><div class="value"><?= $left ?></div></div>
  <div class="card"><div class="label">Needed per week</div><div class="value"><?= $target && $left ? 'UGX ' . number_format(ceil($needed / $left)) : '-' ?></div></div>
</div>
<div class="grid two">
  <section class="card">
    <h2>Savings target</h2>
    <form method="post">
      <?= csrf() ?>
      <label>Target (UGX)<input type="text" inputmode="numeric" name="target" value="<?= $target ? number_format($target) : '' ?>"></label>
      <button name="action" value="target">Save target</button>
    </form>
  </section>
  <section class="card">
    <h2>Starting week</h2>
    <form method="post">
      <?= csrf() ?>
      <label>Any date in your first week
        <input type="date" name="start" value="<?= $dates[0] ?>" min="2020-01-01" max="<?= date('Y-m-d', strtotime('+2 years')) ?>" required></label>
      <button name="action" value="start">Change start</button>
    </form>
  </section>
  <section class="card">
    <h2>Saving day</h2>
    <form method="post" onsubmit="return confirm('Change your saving day? Recorded weeks move to the new day.')">
      <?= csrf() ?>
      <label>Day of the week
        <select name="day">
          <?php foreach (DAYS as $number => $name): ?>
            <option value="<?= $number ?>" <?= $number === $saveDay ? 'selected' : '' ?>><?= $name ?></option>
          <?php endforeach; ?>
        </select></label>
      <button name="action" value="day">Change day</button>
    </form>
  </section>
  <section class="card">
    <h2>Number of weeks</h2>
    <form method="post">
      <?= csrf() ?>
      <label>Weeks, starting <?= nice($dates[0]) ?> (ends <?= nice(end($dates)) ?>)
        <input type="number" name="weeks" min="1" max="<?= MAX_WEEKS ?>" value="<?= count($dates) ?>" required></label>
      <button name="action" value="weeks">Update weeks</button>
    </form>
  </section>
</div>
<?php page_end(); ?>
