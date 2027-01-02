<?php
// Reset a forgotten password with the one-time recovery code from the Account page.
require 'config.php';
require 'settings.php';
require 'lock_lib.php';

$error = '';
$name = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $name = strtoupper(trim((string)($_POST['username'] ?? '')));
    $code = preg_replace('/[^A-Z0-9]/', '', strtoupper((string)($_POST['code'] ?? '')));
    $new = (string)($_POST['new'] ?? '');
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    $find = $db->prepare('SELECT * FROM users WHERE username = ?');
    $find->execute([$name]);
    $user = $find->fetch();

    if (too_many_tries($db, $name, $ip)) $error = 'Too many failed tries. Wait ' . LOCK_MINUTES . ' minutes.';
    elseif (strlen($new) < 8) $error = 'The new password must be at least 8 characters.';
    elseif ($new !== (string)($_POST['new2'] ?? '')) $error = 'The new passwords do not match.';
    elseif (!$user || !$user['recovery_hash'] || !password_verify($code, $user['recovery_hash'])) {
        note_failure($db, $name, $ip);
        record($db, 'recovery_failed', $user ?: ['id' => null, 'username' => '(unknown username)']);
        $error = 'Wrong username or recovery code.';
    } elseif ($user['status'] !== 'active') {
        $error = 'This account is closed or suspended. Contact the site owner.';
    } elseif (!$user['is_admin'] && maintenance_on($db)) {
        $error = MAINTENANCE_MESSAGE;
    } else {
        record($db, 'password_recovered', $user);
        // The code works once. The app lock is turned off on all devices.
        $db->prepare('UPDATE users SET password_hash = ?, recovery_hash = NULL WHERE id = ?')
           ->execute([password_hash($new, PASSWORD_DEFAULT), $user['id']]);
        $db->prepare('DELETE FROM passkeys WHERE user_id = ?')->execute([$user['id']]);
        unset($_SESSION['user_id']);
        lock_cookie(0, -1);
        session_regenerate_id(true);
        header('Location: login.php?password&reset');
        exit;
    }
}
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Reset password - Pals Saving</title>
<meta name="theme-color" content="#665df0">
<link rel="manifest" href="manifest.json" crossorigin="use-credentials">
<link rel="icon" href="icon-192.png">
<link rel="stylesheet" href="style.css?v=14">
<script src="app.js?v=14"></script>
</head>
<body>
<div class="auth">
  <div class="art">
    <div class="brand"><span class="logo">P</span> Pals Saving</div>
    <h1>Forgot your password?</h1>
    <p>Use the recovery code you wrote down to set a new one.</p>
  </div>
  <div class="panel">
    <button type="button" class="ghost theme">Light / Dark</button>
    <div class="box">
      <h2>Reset password</h2>
      <?php if ($error): ?><div class="alert error"><?= e($error) ?></div><?php endif; ?>
      <form method="post">
        <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
        <label>Username<input type="text" name="username" class="upper" autocapitalize="characters" value="<?= e($name) ?>" autocomplete="username" required></label>
        <label>Recovery code<input type="text" name="code" class="upper" autocapitalize="characters" autocomplete="off" required></label>
        <?php foreach (['new' => 'New password', 'new2' => 'Repeat new password'] as $field => $label): ?>
          <label><?= $label ?><span class="password"><input type="password" name="<?= $field ?>" autocomplete="new-password" required><button type="button" class="eye">Show</button></span></label>
        <?php endforeach; ?>
        <button class="wide">Set new password</button>
      </form>
      <p><a href="login.php?password">Back to log in</a></p>
      <p>No code? Ask whoever runs this site for help.</p>
    </div>
  </div>
</div>
<footer class="auth-foot">Pals Saving &middot; Save every week &middot; &copy; <?= date('Y') ?></footer>
</body>
</html>
