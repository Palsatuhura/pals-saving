<?php
require 'admin_lib.php';

$find = $db->prepare('SELECT * FROM users WHERE id = ?');
$find->execute([(int)($_GET['id'] ?? 0)]);
$member = $find->fetch();
if (!$member) done('admin_members.php', 'That member was not found.', 'error');

$id = (int)$member['id'];
$back = "admin_member.php?id=$id";

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    confirm_password($db, $user, $back);

    if ($action === 'code') {
        $_SESSION['member_code'] = [$id, new_recovery_code($db, $id)];
        // Lift any block from their failed tries.
        $db->prepare('DELETE FROM login_attempts WHERE username = ?')->execute([$member['username']]);
        record($db, 'admin_code', $member, $user);
        done($back, 'Recovery code created.');
    }
    if ($action === 'backup') {
        record($db, 'admin_backup', $member, $user);
        $find = $db->prepare('SELECT week_date, amount FROM deposits WHERE user_id = ? ORDER BY week_date');
        $find->execute([$id]);
        header('Content-Type: text/csv');
        header('Content-Disposition: attachment; filename="backup-' . preg_replace('/[^A-Za-z0-9_-]/', '', $member['username']) . '.csv"');
        echo "date,amount\n";
        foreach ($find as $row) echo $row['week_date'] . ',' . $row['amount'] . "\n";
        exit;
    }
    if ($action === 'suspend' || $action === 'reactivate') {
        if ($member['is_admin']) done($back, 'An administrator cannot be suspended.', 'error');
        $new = $action === 'suspend' ? 'suspended' : 'active';
        $db->prepare('UPDATE users SET status = ?, left_at = NULL WHERE id = ?')->execute([$new, $id]);
        record($db, $new === 'suspended' ? 'suspended' : 'reactivated', $member, $user);
        done($back, $member['username'] . ($new === 'suspended' ? ' is suspended.' : ' is active again.'));
    }
    done($back, 'That action is not available.', 'error');
}

[$codeFor, $newCode] = $_SESSION['member_code'] ?? [null, null];   // shown once
unset($_SESSION['member_code']);

$q = $db->prepare('SELECT COUNT(*) FROM passkeys WHERE user_id = ?');
$q->execute([$id]);
$devices = (int)$q->fetchColumn();
$q = $db->prepare('SELECT * FROM activity WHERE member_id = ? ORDER BY id DESC LIMIT 20');
$q->execute([$id]);
$history = $q->fetchAll();

$facts = [
    'Account created' => when($member['created_at'], 'Before records began'),
    'Last login' => when($member['last_login']),
    'Last active' => when($member['last_seen']),
    'Recovery code' => $member['recovery_hash'] ? 'Set' : 'None',
    'App lock' => $devices ? "On ($devices " . ($devices === 1 ? 'device' : 'devices') . ')' : 'Off',
];

// A dialog that states what will happen and asks for the admin's password.
function confirm_dialog($action, $title, $text, $button, $class = '') { ?>
  <dialog id="ask-<?= $action ?>" aria-labelledby="title-<?= $action ?>">
    <h2 id="title-<?= $action ?>"><?= e($title) ?></h2>
    <p><?= e($text) ?></p>
    <form method="post">
      <?= csrf() ?>
      <label>Your password<span class="password"><input type="password" name="current" autocomplete="current-password" required><button type="button" class="eye">Show</button></span></label>
      <div class="row">
        <button type="button" class="outline" data-close>Cancel</button>
        <button name="action" value="<?= $action ?>"<?= $action === 'backup' ? ' data-download' : '' ?> class="<?= $class ?>"><?= e($button) ?></button>
      </div>
    </form>
  </dialog>
<?php }

$f = group_figures($db)[$id];
$savings = [
    'Total saved' => ugx($f['total']), 'Number of deposits' => $f['paid'], 'Average deposit' => ugx($f['average']),
    'Missed weeks' => $f['missed'], 'Skipped weeks' => $f['skips'], 'Savings target' => $f['target'] ? ugx($f['target']) : 'Not set',
    'Target completion' => $f['percent'] === null ? 'No target' : $f['percent'] . '%',
    'Saving day' => DAYS[(int)$f['save_day']], 'Starting week' => nice($f['first']), 'Weeks in plan' => (int)$f['weeks'],
];
$weekly = $deposits = [];
$balance = 0;
foreach ($f['dates'] as $i => $date) {
    $amount = $f['saved'][$date] ?? null;
    if ($amount !== null) { $balance += $amount; $deposits[] = [nice($date), ugx($amount), ugx($balance)]; }
    $status = week_status($f, $date);
    if ($status !== 'Upcoming') $weekly[] = [$i + 1, nice($date), $status, $amount === null ? '-' : ugx($amount)];
}

page_start('Member', $user);
?>
<p><a href="admin_members.php"><?= icon('back') ?> All members</a></p>

<section class="card person">
  <span class="avatar" aria-hidden="true"><?= e(mb_substr($member['username'], 0, 1)) ?></span>
  <div><strong><?= e($member['username']) ?></strong><?= badges($member) ?></div>
</section>

<?php if ($newCode && $codeFor === $id): ?>
  <section class="card">
    <h2>Recovery code for <?= e($member['username']) ?></h2>
    <p class="code"><?= e($newCode) ?></p>
    <p>Give it to them privately. They tap <em>Forgot password?</em> on the login page. It is shown only this once.</p>
  </section>
<?php endif; ?>

<section class="card">
  <h2>Savings</h2>
  <p class="value big"><?= ugx($f['total']) ?></p>
  <?php if ($f['percent'] !== null): ?><div class="bar"><span style="width:<?= $f['percent'] ?>%;background:var(--brand)"></span></div><?php endif; ?>
  <?php facts($savings); ?>
  <p class="label">View only. Recorded by the member, not independently verified.</p>
  <p><a class="btn" href="admin_reports.php?type=statement&amp;member=<?= $id ?>">Member statement</a></p>
</section>

<details class="card">
  <summary>Deposit history (<?= count($deposits) ?>)</summary>
  <?php data_table(['Date', 'Amount', 'Balance'], array_reverse($deposits), 'No deposits recorded.'); ?>
</details>

<details class="card">
  <summary>Weekly payment record</summary>
  <?php data_table(['Week', 'Date', 'Status', 'Amount'], array_reverse($weekly), 'No weeks have arrived yet.'); ?>
</details>

<div class="admin-cols">
  <section class="card">
    <h2>Account</h2>
    <dl class="facts"><?php foreach ($facts as $k => $v): ?><div><dt><?= $k ?></dt><dd><?= e($v) ?></dd></div><?php endforeach; ?></dl>
  </section>

  <section class="card">
    <h2>Help</h2>
    <div class="stack">
      <button type="button" data-open="ask-code">Create recovery code</button>
      <button type="button" class="outline" data-open="ask-backup">Download backup</button>
    </div>
    <?php if (!$member['is_admin']): ?>
      <h2 style="margin-top:22px">Account access</h2>
      <div class="stack">
        <?php if ($member['status'] !== 'active'): ?>
          <button type="button" data-open="ask-reactivate"><?= $member['status'] === 'left' ? 'Reopen account' : 'Reactivate account' ?></button>
        <?php else: ?>
          <button type="button" class="destroy" data-open="ask-suspend">Suspend account</button>
        <?php endif; ?>
      </div>
    <?php endif; ?>
  </section>
</div>

<section class="card">
  <h2>Account activity</h2>
  <?php timeline($history); ?>
</section>

<?php
confirm_dialog('code', 'Create a recovery code?', 'Check it is really ' . $member['username'] . ' first. Any older code stops working.', 'Create code');
confirm_dialog('backup', 'Download this backup?', 'The file shows their deposit dates and amounts. Send it only to ' . $member['username'] . '. This is logged.', 'Download');
if (!$member['is_admin']) {
    if ($member['status'] !== 'active') confirm_dialog('reactivate', 'Reactivate this account?', $member['username'] . ' will be able to log in again.', 'Reactivate');
    else confirm_dialog('suspend', 'Suspend this account?', $member['username'] . ' will be signed out and cannot log in until you reactivate it. Their records are kept.', 'Suspend', 'destroy');
}
page_end();
