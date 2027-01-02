f<?php
require 'config.php';
require 'settings.php';
require 'lock_lib.php';

// A device with the app lock goes to the lock screen, unless the password is chosen.
if ($_SERVER['REQUEST_METHOD'] === 'GET' && !isset($_GET['password']) && !isset($_GET['signup']) && device_lock($db)) {
    header('Location: lock.php');
    exit;
}

$signup = isset($_GET['signup']);
$error = '';
$name = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $name = strtoupper(trim((string)($_POST['username'] ?? '')));
    $pass = (string)($_POST['password'] ?? '');
    $find = $db->prepare('SELECT * FROM users WHERE username = ?');
    $find->execute([$name]);
    $user = $find->fetch();
    $id = null;
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    $code = (string)($_POST['code'] ?? '');

    if (too_many_tries($db, $name, $ip)) {
        $error = 'Too many failed tries. Wait ' . LOCK_MINUTES . ' minutes.';
    } elseif ($signup && maintenance_on($db)) {
        $error = MAINTENANCE_MESSAGE;
    } elseif ($signup && signup_mode($db) === 'off') {
        $error = 'Sign-up is closed.';
    } elseif ($signup && signup_mode($db) === 'code' && !signup_code_ok($db, $code)) {
        note_failure($db, $name, $ip);
        record($db, 'signup_failed', ['id' => null, 'username' => '(new visitor)']);
        $error = 'Wrong sign-up code.';
    } elseif ($signup) {
        if (strlen($name) < 3 || strlen($name) > 50) $error = 'Username must be 3 to 50 characters.';
        elseif (strlen($pass) < 8) $error = 'Password must be at least 8 characters.';
        elseif ($pass !== (string)($_POST['password2'] ?? '')) $error = 'The passwords do not match.';
        elseif ($user) $error = 'That username is taken.';
        else {
            $db->prepare('INSERT INTO users (username, password_hash, created_at) VALUES (?, ?, ?)')
               ->execute([$name, password_hash($pass, PASSWORD_DEFAULT), date('Y-m-d H:i:s')]);
            $id = $db->lastInsertId();
            record($db, 'signup', ['id' => $id, 'username' => $name]);
        }
    } elseif ($user && password_verify($pass, $user['password_hash'])) {
        if ($user['status'] === 'suspended') $error = 'This account is suspended. Contact the site owner.';
        elseif ($user['status'] === 'left') $error = 'This account is closed. Ask the site owner to reopen it.';
        elseif (!$user['is_admin'] && maintenance_on($db)) $error = MAINTENANCE_MESSAGE;
        else $id = $user['id'];
    } else {
        note_failure($db, $name, $ip);
        // An unknown name is not stored: it could be a password typed in the wrong box.
        record($db, 'login_failed', $user ?: ['id' => null, 'username' => '(unknown username)']);
        $error = 'Wrong username or password.';
    }

    if ($id) {
        $find->execute([$name]);
        $signedIn = $find->fetch();
        record_login($db, $signedIn);
        session_regenerate_id(true);
        $_SESSION['pw'] = password_mark($signedIn);
        $_SESSION['user_id'] = (int)$id;
        $_SESSION['seen'] = time();
        header('Location: index.php');
        exit;
    }
}

function password_field($name, $label, $hint) {
    echo "<label>$label<span class=\"password\"><input type=\"password\" name=\"$name\" autocomplete=\"$hint\" required>"
       . '<button type="button" class="eye">Show</button></span></label>';
}
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= $signup ? 'Sign up' : 'Log in' ?> - Pals Saving</title>
<meta name="theme-color" content="#665df0">
<link rel="manifest" href="manifest.json" crossorigin="use-credentials">
<link rel="icon" href="icon-192.png">
<link rel="apple-touch-icon" href="icon-192.png">
<link rel="stylesheet" href="style.css?v=14">
<script src="app.js?v=14"></script>
</head>
<body>
<div class="auth">
  <div class="art">
    <div class="brand"><span class="logo">P</span> Pals Saving</div>
    <h1>Save every week.<br>See it grow.</h1>
    <p>Record your group deposits, follow your target and know your December total at any time.</p>
  </div>
  <div class="panel">
    <button type="button" class="ghost theme">Light / Dark</button>
    <div class="box">
      <div class="tabs">
        <a href="login.php" class="<?= $signup ? '' : 'on' ?>">Log in</a>
        <a href="login.php?signup" class="<?= $signup ? 'on' : '' ?>">Sign up</a>
      </div>
      <?php if (isset($_GET['reset'])): ?><div class="alert">Password changed. Log in, then create a new recovery code in Account.</div><?php endif; ?>
      <?php if (isset($_GET['left'])): ?><div class="alert">You have left Pals Saving. Your records are kept for the share-out.</div><?php endif; ?>
      <?php if (isset($_GET['closed'])): ?><div class="alert error">This account is closed. Ask the site owner to reopen it.</div><?php endif; ?>
      <?php if (isset($_GET['suspended'])): ?><div class="alert error">This account is suspended. Contact the site owner.</div><?php endif; ?>
      <?php if (isset($_GET['expired'])): ?><div class="alert">You were signed out to keep your account safe. Log in again.</div><?php endif; ?>
      <?php if (!$error && maintenance_on($db)): ?><div class="alert error">Maintenance in progress. Only the administrator can log in.</div><?php endif; ?>
      <?php if ($error): ?><div class="alert error"><?= e($error) ?></div><?php endif; ?>
      <form method="post">
        <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
        <label>Username<input type="text" name="username" class="upper" autocapitalize="characters" value="<?= e($name) ?>" autocomplete="username" required></label>
        <?php password_field('password', 'Password', $signup ? 'new-password' : 'current-password'); ?>
        <?php if ($signup) password_field('password2', 'Repeat password', 'new-password'); ?>
        <?php if ($signup && signup_mode($db) === 'code') password_field('code', 'Sign-up code', 'off'); ?>
        <button class="wide"><?= $signup ? 'Create account' : 'Log in' ?></button>
      </form>
      <?php if (!$signup): ?><p><a href="recover.php">Forgot password?</a></p><?php endif; ?>
    </div>
  </div>
</div>
<footer class="auth-foot">Pals Saving &middot; Save every week &middot; &copy; <?= date('Y') ?></footer>
</body>
</html>
