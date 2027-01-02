<?php
require 'admin_lib.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $back = 'admin_registration.php';
    confirm_password($db, $user, $back);
    if ($action === 'open' || $action === 'close') {
        set_site_setting($db, 'signup', $action === 'open' ? 'on' : 'off');
        record($db, $action === 'open' ? 'signup_opened' : 'signup_closed', null, $user);
        done($back, $action === 'open' ? 'Sign-up is on.' : 'Sign-up is off.');
    }
    if ($action === 'name') {
        $name = trim((string)($_POST['name'] ?? ''));
        if ($name === '' || mb_strlen($name) > 80) done($back, 'Enter a group name of up to 80 characters.', 'error');
        set_site_setting($db, 'group_name', $name);
        record($db, 'settings_changed', null, $user);
        done($back, 'Group name saved.');
    }
    if ($action === 'code') {
        $code = (string)($_POST['code'] ?? '');
        if (strlen($code) < 8 || strlen($code) > 60) done($back, 'Use 8 to 60 characters for the code.', 'error');
        set_site_setting($db, 'signup_code', password_hash($code, PASSWORD_DEFAULT));
        record($db, 'code_changed', null, $user);
        done($back, 'New sign-up code saved.');
    }
    done($back, 'That action is not available.', 'error');
}

$off = site_setting($db, 'signup') === 'off';
$mode = signup_mode($db);
$code = site_setting($db, 'signup_code') !== null ? 'Set on this page' : (SIGNUP_CODE !== '' ? 'From settings.php' : 'None');
$newest = $db->query('SELECT * FROM users ORDER BY created_at DESC, id DESC LIMIT 6')->fetchAll();

page_start('Settings', $user);
?>
<div class="admin-cols">
  <section class="card">
    <h2>Group name</h2>
    <form method="post">
      <?= csrf() ?>
      <label>Shown on reports<input type="text" name="name" maxlength="80" value="<?= e(site_group_name($db)) ?>" required></label>
      <?= password_input() ?>
      <button class="wide" name="action" value="name">Save name</button>
    </form>
  </section>
  <section class="card">
    <h2>New accounts</h2>
    <?php facts(['Sign-up' => ['off' => 'Closed', 'code' => 'Open to people with the code', 'local' => 'Open on this computer'][$mode], 'Sign-up code' => $code]); ?>
    <?php if (!$off && $mode === 'off'): ?><p class="label">Set a code to open sign-up online.</p><?php endif; ?>
    <form method="post">
      <?= csrf() ?><?= password_input() ?>
      <button class="wide <?= $off ? '' : 'destroy' ?>" name="action" value="<?= $off ? 'open' : 'close' ?>"><?= $off ? 'Turn sign-up on' : 'Turn sign-up off' ?></button>
    </form>
  </section>
  <section class="card">
    <h2>Change the sign-up code</h2>
    <form method="post">
      <?= csrf() ?>
      <label>New code<input type="text" name="code" minlength="8" maxlength="60" autocomplete="off" required></label>
      <?= password_input() ?>
      <button class="wide" name="action" value="code">Save code</button>
    </form>
    <p class="label">Write it down: the site stores it scrambled and cannot show it again.</p>
  </section>
</div>
<h2>Newest accounts</h2>
<div class="people" style="margin-bottom:18px"><?php foreach ($newest as $m) person_card($m); ?></div>
<section class="card">
  <h2>Failed sign-ups</h2>
  <?php timeline(recent_activity($db, ['signup_failed'])); ?>
</section>
<?php page_end(); ?>
