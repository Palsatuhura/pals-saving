<?php
require 'admin_lib.php';
require 'backup_lib.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $back = 'admin_backups.php';

    if ($action === 'download') {
        confirm_password($db, $user, $back);
        record($db, 'site_backup', null, $user);
        header('Content-Type: application/json');
        header('Content-Disposition: attachment; filename="pals-saving-full-' . date('Y-m-d-Hi') . '.json"');
        echo json_encode(make_backup($db), JSON_PRETTY_PRINT);
        exit;
    }
    if ($action === 'check' || $action === 'restore') {
        if ($action === 'restore') {
            confirm_password($db, $user, $back);
            if (trim((string)($_POST['word'] ?? '')) !== 'RESTORE') done($back, 'Type RESTORE to confirm. Nothing was changed.', 'error');
        }
        $file = $_FILES['backup'] ?? null;
        if (!$file || $file['error'] !== UPLOAD_ERR_OK || $file['size'] > 2000000) done($back, 'Choose a full backup file (.json).', 'error');
        $data = read_site_backup(file_get_contents($file['tmp_name']));
        if (!$data) done($back, 'That file is not a valid full backup. Nothing was changed.', 'error');
        try {
            $n = restore_backup($db, $data, $action === 'restore');
        } catch (PDOException $error) {
            if ($db->inTransaction()) $db->rollBack();
            done($back, 'The restore failed. Nothing was changed.', 'error');
        }
        $summary = $n['accounts'] . ' missing accounts and ' . $n['deposits'] . ' deposits';
        if ($n['conflicts']) $summary .= '; ' . $n['conflicts'] . ' accounts skipped because the name or number is taken';
        if ($action === 'check') {
            $_SESSION['preview'] = [
                'Backup created' => when($data['created'] ?? null, 'Unknown'), 'Members in file' => count($data['users']),
                'Deposits in file' => count($data['deposits']), 'Skipped weeks in file' => count($data['skips']),
                'Total in file' => ugx(array_sum(array_column($data['deposits'], 'amount'))),
                'Already here and the same' => $n['same'], 'Already here but different (kept as they are)' => $n['different'],
                'Repeated inside the file' => $n['repeated'], 'Accounts that clash' => $n['conflicts'],
                'Restore would add' => $n['accounts'] . ' accounts, ' . $n['deposits'] . ' deposits',
            ];
            done($back, 'The file is valid. Nothing was changed.');
        }
        record($db, 'site_restore', null, $user);
        done($back, 'Restored ' . $summary . '.');
    }
    done($back, 'That action is not available.', 'error');
}

$last = $db->query("SELECT MAX(at) FROM activity WHERE type = 'site_backup'")->fetchColumn();
$age = $last ? (int)floor((time() - strtotime($last)) / 86400) : null;

$preview = $_SESSION['preview'] ?? null;
unset($_SESSION['preview']);

page_start('Backups', $user);
?>
<?php if ($preview): ?>
  <section class="card">
    <h2>What is in the file</h2>
    <?php facts($preview); ?>
    <?php if ($preview['Already here but different (kept as they are)']): ?><p class="alert error">Some amounts here differ from the file. Restore never overwrites them.</p><?php endif; ?>
  </section>
<?php endif; ?>
<div class="admin-cols">
  <section class="card">
    <h2>Full backup</h2>
    <p><span class="badge <?= $age !== null && $age <= 7 ? 'ok' : 'warn' ?>"><?= $age === null ? 'No backup yet' : ($age === 0 ? 'Backed up today' : "Last backup $age days ago") ?></span></p>
    <p>All accounts and their savings in one file. It is private: keep it somewhere only you can open.</p>
    <form method="post">
      <?= csrf() ?><?= password_input() ?>
      <button class="wide" name="action" value="download" data-download>Download full backup</button>
    </form>
  </section>
  <section class="card">
    <h2>Check or restore</h2>
    <p class="label">Restoring only adds what is missing. It never changes or deletes existing records.</p>
    <form method="post" enctype="multipart/form-data">
      <?= csrf() ?>
      <label>Full backup file<input type="file" name="backup" accept=".json" required></label>
      <button class="wide outline" name="action" value="check" formnovalidate>Check file only</button>
      <h2 style="margin-top:22px">Restore</h2>
      <?= password_input() ?>
      <label>Type RESTORE to confirm<input type="text" name="word" autocomplete="off"></label>
      <button class="wide destroy" name="action" value="restore">Restore missing data</button>
    </form>
  </section>
</div>
<p class="label">For one member's backup, open their page under <a href="admin_members.php">Members</a>.</p>
<section class="card">
  <h2>Backup history</h2>
  <?php timeline(recent_activity($db, ['site_backup', 'site_restore', 'admin_backup'], 15)); ?>
</section>
<?php page_end(); ?>
