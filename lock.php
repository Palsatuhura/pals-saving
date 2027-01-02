<?php
require 'config.php';
require 'settings.php';
require 'lock_lib.php';

$uid = (int)($_SESSION['user_id'] ?? 0);

function reply($data) {
    header('Content-Type: application/json');
    echo json_encode($data);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'challenge') {
        $_SESSION['challenge'] = b64url(random_bytes(32));
        reply(['challenge' => $_SESSION['challenge']]);
    }
    $challenge = $_SESSION['challenge'] ?? '';

    if ($action === 'unlock') {
        unset($_SESSION['challenge']);
        $lock = device_lock($db);
        $sent = check_device_reply('webauthn.get', $challenge);
        $signature = base64_decode((string)($_POST['signature'] ?? ''), true);
        if (!$lock || !$sent || !$signature || !hash_equals($lock['credential_id'], (string)($_POST['id'] ?? ''))
            || openssl_verify($sent[1] . hash('sha256', $sent[0], true), $signature, $lock['public_key'], OPENSSL_ALGO_SHA256) !== 1) {
            reply(['error' => 'Could not unlock. Try again or use your password.']);
        }
        $find = $db->prepare('SELECT * FROM users WHERE id = ?');
        $find->execute([$lock['user_id']]);
        $owner = $find->fetch();
        if (!$owner || $owner['status'] !== 'active') reply(['error' => 'This account cannot be opened. Contact the site owner.']);
        if (!$owner['is_admin'] && maintenance_on($db)) reply(['error' => MAINTENANCE_MESSAGE]);
        record_login($db, $owner);
        session_regenerate_id(true);
        $_SESSION['user_id'] = (int)$lock['user_id'];
        $_SESSION['pw'] = password_mark($owner);
        $_SESSION['seen'] = time();
        reply(['ok' => true]);
    }

    // Everything below needs a signed-in user.
    $find = $db->prepare('SELECT * FROM users WHERE id = ?');
    $find->execute([$uid]);
    $user = $find->fetch();
    if (!$user || $user['status'] !== 'active') reply(['error' => 'Please log in again.']);
    if (!hash_equals(password_mark($user), $_SESSION['pw'] ?? '')) reply(['error' => 'Please log in again.']);
    if (!$user['is_admin'] && maintenance_on($db)) reply(['error' => MAINTENANCE_MESSAGE]);
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';

    if ($action === 'check') {   // confirm the password before setting up the lock
        if (too_many_tries($db, $user['username'], $ip)) reply(['error' => 'Too many failed tries. Wait ' . LOCK_MINUTES . ' minutes.']);
        if (!password_verify((string)($_POST['password'] ?? ''), $user['password_hash'])) {
            note_failure($db, $user['username'], $ip);
            reply(['error' => 'Your password is wrong.']);
        }
        $_SESSION['may_register'] = time() + 120;
        $_SESSION['challenge'] = b64url(random_bytes(32));
        reply(['challenge' => $_SESSION['challenge'], 'userId' => (int)$user['id'], 'name' => $user['username']]);
    }

    if ($action === 'register') {
        $allowed = ($_SESSION['may_register'] ?? 0) >= time();
        unset($_SESSION['challenge'], $_SESSION['may_register']);
        $sent = check_device_reply('webauthn.create', $challenge);
        $der = base64_decode((string)($_POST['key'] ?? ''), true);
        $pem = $der ? "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($der), 64, "\n") . "-----END PUBLIC KEY-----\n" : '';
        $id = (string)($_POST['id'] ?? '');
        if (!$allowed || !$sent || !$pem || !openssl_pkey_get_public($pem) || !preg_match('/^[\w-]{16,700}$/', $id)) {
            reply(['error' => 'The lock could not be set up. Try again.']);
        }
        if ($old = device_lock($db)) $db->prepare('DELETE FROM passkeys WHERE id = ? AND user_id = ?')->execute([$old['id'], $uid]);
        $db->prepare('INSERT INTO passkeys (user_id, credential_id, public_key) VALUES (?, ?, ?)')->execute([$uid, $id, $pem]);
        lock_cookie($db->lastInsertId());
        record($db, 'lock_on', $user);
        $_SESSION['seen'] = time();
        reply(['ok' => true]);
    }

    if ($action === 'disable') {
        $lock = device_lock($db);
        if ($lock) $db->prepare('DELETE FROM passkeys WHERE id = ? AND user_id = ?')->execute([$lock['id'], $uid]);
        lock_cookie('', -1);
        record($db, 'lock_off', $user);
        reply(['ok' => true]);
    }
    reply(['error' => 'That action is not available.']);
}

// Lock screen. Showing it always signs the session out until the device unlocks it.
unset($_SESSION['user_id'], $_SESSION['seen']);
$lock = device_lock($db);
if (!$lock) {
    lock_cookie('', -1);
    header('Location: login.php?password');
    exit;
}
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Locked - Pals Saving</title>
<meta name="theme-color" content="#665df0">
<link rel="manifest" href="manifest.json" crossorigin="use-credentials">
<link rel="stylesheet" href="style.css?v=14">
<script src="app.js?v=14"></script>
</head>
<body>
<div class="lockscreen"><div class="card">
  <span class="logo">P</span>
  <h2>Pals Saving is locked</h2>
  <p class="label">Use your fingerprint, face or screen lock.</p>
  <div class="alert error" id="lock-error" hidden></div>
  <button type="button" class="wide" id="unlock" data-id="<?= e($lock['credential_id']) ?>" data-csrf="<?= e($_SESSION['csrf']) ?>">Unlock</button>
  <p><a class="btn link" href="login.php?password">Use password instead</a></p>
</div></div>
</body>
</html>
