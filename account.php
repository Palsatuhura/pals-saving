<?php
require 'app.php';

// Reads a backup file. Every line must be valid or nothing is restored.
function read_backup($path, $day, $start) {
    $first = new DateTime($start);
    $rows = [];
    foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $i => $line) {
        $line = trim($line);
        if ($i === 0 && $line === 'date,amount') continue;
        if (!preg_match('/^(\d{4}-\d{2}-\d{2}),(\d{1,12})$/', $line, $m) || $m[2] == 0) return null;
        $d = DateTime::createFromFormat('!Y-m-d', $m[1]);
        if (!$d || $d->format('Y-m-d') !== $m[1]) return null;
        // A backup made on another saving day keeps its week.
        $date = day_in_week($m[1], $day);
        $d = new DateTime($date);
        if ($d < $first || $first->diff($d)->days / 7 >= 104 || isset($rows[$date])) return null;
        $rows[$date] = (int)$m[2];
    }
    return $rows;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'password') {
        $ip = $_SERVER['REMOTE_ADDR'] ?? '';
        $new = (string)($_POST['new'] ?? '');
        if (too_many_tries($db, $user['username'], $ip)) done('account.php', 'Too many failed tries. Wait ' . LOCK_MINUTES . ' minutes.', 'error');
        if (!password_verify((string)($_POST['current'] ?? ''), $user['password_hash'])) {
            note_failure($db, $user['username'], $ip);
            done('account.php', 'Your current password is wrong.', 'error');
        }
        if (strlen($new) < 8) done('account.php', 'The new password must be at least 8 characters.', 'error');
        if ($new !== (string)($_POST['new2'] ?? '')) done('account.php', 'The new passwords do not match.', 'error');
        $hash = password_hash($new, PASSWORD_DEFAULT);
        $db->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([$hash, $uid]);
        $_SESSION['pw'] = password_mark(['password_hash' => $hash]);
        $db->prepare('DELETE FROM passkeys WHERE user_id = ?')->execute([$uid]);
        session_regenerate_id(true);
        record($db, 'password_changed', $user);
        done('account.php', 'Password changed. Other devices are signed out and app lock is off.');
    }

    if ($action === 'recovery') {
        $ip = $_SERVER['REMOTE_ADDR'] ?? '';
        if (too_many_tries($db, $user['username'], $ip)) done('account.php', 'Too many failed tries. Wait ' . LOCK_MINUTES . ' minutes.', 'error');
        if (!password_verify((string)($_POST['current'] ?? ''), $user['password_hash'])) {
            note_failure($db, $user['username'], $ip);
            done('account.php', 'Your password is wrong.', 'error');
        }
        $_SESSION['new_code'] = new_recovery_code($db, $uid);
        record($db, 'code_created', $user);
        done('account.php', 'Recovery code created. Write it down now.');
    }

    if ($action === 'leave') {
        if ($user['is_admin']) done('account.php', 'An administrator cannot leave from the site.', 'error');
        $ip = $_SERVER['REMOTE_ADDR'] ?? '';
        if (too_many_tries($db, $user['username'], $ip)) done('account.php', 'Too many failed tries. Wait ' . LOCK_MINUTES . ' minutes.', 'error');
        if (!password_verify((string)($_POST['current'] ?? ''), $user['password_hash'])) {
            note_failure($db, $user['username'], $ip);
            done('account.php', 'Your password is wrong. You have not left.', 'error');
        }
        if (strtoupper(trim((string)($_POST['word'] ?? ''))) !== 'LEAVE') done('account.php', 'Type LEAVE to confirm. You have not left.', 'error');
        $db->prepare("UPDATE users SET status = 'left', left_at = ? WHERE id = ?")->execute([date('Y-m-d H:i:s'), $uid]);
        $db->prepare('DELETE FROM passkeys WHERE user_id = ?')->execute([$uid]);
        record($db, 'left', $user);
        lock_cookie(0, -1);
        session_destroy();
        header('Location: login.php?password&left');
        exit;
    }

    if ($action === 'restore') {
        $file = $_FILES['backup'] ?? null;
        if (!$file || $file['error'] !== UPLOAD_ERR_OK || $file['size'] > 100000) done('account.php', 'Choose a backup CSV file.', 'error');
        $rows = read_backup($file['tmp_name'], $saveDay, $firstDate);
        if (!$rows) done('account.php', 'That file is not a valid backup. Nothing was changed.', 'error');
        $save = $db->prepare('INSERT INTO deposits (user_id, week_date, amount) VALUES (?, ?, ?)
                              ON DUPLICATE KEY UPDATE amount = VALUES(amount)');
        $db->beginTransaction();
        $unskip = $db->prepare('DELETE FROM skips WHERE user_id = ? AND week_date = ?');
        foreach ($rows as $date => $amount) {
            $save->execute([$uid, $date, $amount]);
            $unskip->execute([$uid, $date]);
        }
        // Make sure the plan is long enough to show every restored week.
        $needed = (new DateTime($firstDate))->diff(new DateTime(max(array_keys($rows))))->days / 7 + 1;
        $db->prepare('UPDATE users SET weeks = GREATEST(weeks, ?) WHERE id = ?')->execute([$needed, $uid]);
        $db->commit();
        done('account.php', 'Restored ' . count($rows) . ' deposits.');
    }

    done('account.php', 'That action is not available.', 'error');
}

$newCode = $_SESSION['new_code'] ?? null;   // shown once
unset($_SESSION['new_code']);

page_start('Account', $user);
?>

<div class="grid">
  <section class="card">
    <h2>Change password</h2>
    <form method="post">
      <?= csrf() ?>
      <?php foreach (['current' => 'Current password', 'new' => 'New password', 'new2' => 'Repeat new password'] as $name => $label): ?>
        <label><?= $label ?><span class="password"><input type="password" name="<?= $name ?>" required><button type="button" class="eye">Show</button></span></label>
      <?php endforeach; ?>
      <button name="action" value="password">Change password</button>
    </form>
  </section>

  <section class="card">
    <h2>Recovery code</h2>
    <?php if ($newCode): ?>
      <p><strong style="font-size:1.3em;letter-spacing:1px"><?= e($newCode) ?></strong></p>
      <p>Write it down and keep it somewhere safe. It is shown only this once.</p>
    <?php else: ?>
      <p><?= $user['recovery_hash'] ? 'You have a code. Creating a new one cancels the old one.' : 'You have no code yet. Create one to reset your password if you forget it.' ?></p>
      <form method="post">
        <?= csrf() ?>
        <label>Your password<span class="password"><input type="password" name="current" autocomplete="current-password" required><button type="button" class="eye">Show</button></span></label>
        <button name="action" value="recovery">Create recovery code</button>
      </form>
    <?php endif; ?>
  </section>

  <section class="card">
    <h2>App lock (optional)</h2>
    <div class="alert error" id="lock-error" hidden></div>
    <?php if ($locked): ?>
      <p><strong>On for this device.</strong> Your fingerprint, face or screen lock is asked when you open the app.</p>
      <button type="button" id="lock-off" data-csrf="<?= e($_SESSION['csrf']) ?>">Turn off</button>
    <?php else: ?>
      <p>Open the app on this device with your fingerprint, face or screen lock.</p>
      <form id="lock-on" data-csrf="<?= e($_SESSION['csrf']) ?>">
        <label>Your password<span class="password"><input type="password" autocomplete="current-password" required><button type="button" class="eye">Show</button></span></label>
        <button>Turn on</button>
      </form>
    <?php endif; ?>
  </section>

  <section class="card">
    <h2>Backup</h2>
    <p>Download your deposits and keep a copy somewhere safe, such as Google Drive.</p>
    <p class="label">Downloads by the admin are logged.</p>
    <a class="btn" href="statement.php?csv">Download backup</a>
  </section>

  <?php if (empty($user['is_admin'])): ?>
  <section class="card">
    <h2>Leave Pals Saving</h2>
    <p>Your account closes and you cannot log in. Your savings records are kept, and the admin can still see them for the share-out. Only the admin can reopen the account.</p>
    <p class="label">Download a backup first if you want your own copy. Leaving does not pay out any money.</p>
    <form method="post">
      <?= csrf() ?>
      <label>Your password<span class="password"><input type="password" name="current" autocomplete="current-password" required><button type="button" class="eye">Show</button></span></label>
      <label>Type LEAVE to confirm<input type="text" name="word" class="upper" autocomplete="off" required></label>
      <button class="destroy" name="action" value="leave">Leave Pals Saving</button>
    </form>
  </section>
  <?php endif; ?>

  <section class="card">
    <h2>Restore a backup</h2>
    <p class="label">Adds the deposits in the file. A week that already has an amount takes the file's amount.</p>
    <form method="post" enctype="multipart/form-data" onsubmit="return confirm('Weeks that already have an amount will be replaced by the amount in the file. Continue?')">
      <?= csrf() ?>
      <label>Backup file<input type="file" name="backup" accept=".csv" required></label>
      <button name="action" value="restore">Restore</button>
    </form>
  </section>
</div>
<?php page_end(); ?>
