<?php
// Error monitoring, security headers and maintenance mode. Loaded by every page after config.php.
const APP_VERSION = '4.0';
require_once __DIR__ . '/registration.php';

if (!headers_sent()) {
    header('X-Frame-Options: DENY');                          // no other site can put this one in a frame
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: same-origin');
    header('Content-Security-Policy: frame-ancestors \'none\'; base-uri \'self\'; form-action \'self\'; object-src \'none\'');
}

// Keeps a short note of a fault for the System page.
function note_error($message, $file, $line) {
    global $db;
    try {
        $db->prepare('INSERT INTO app_errors (at, page, message) VALUES (?, ?, ?)')->execute([date('Y-m-d H:i:s'),
            substr(basename($_SERVER['SCRIPT_NAME'] ?? ''), 0, 100), mb_substr(basename($file) . ':' . $line . ' ' . $message, 0, 500)]);
    } catch (Throwable $ignored) {
        error_log($message);
    }
}

set_error_handler(function ($level, $message, $file, $line) {
    if (error_reporting() & $level) note_error($message, $file, $line);
    return false;   // PHP then carries on as usual
});

set_exception_handler(function (Throwable $error) {
    global $db;
    try { if ($db->inTransaction()) $db->rollBack(); } catch (Throwable $ignored) {}
    note_error(get_class($error) . ': ' . $error->getMessage(), $error->getFile(), $error->getLine());
    if (!headers_sent()) http_response_code(500);
    echo '<p style="font-family:sans-serif;padding:20px">Something went wrong. Go back and try again.</p>';
});

function maintenance_on(PDO $db) { return site_setting($db, 'maintenance') === 'on'; }

const MAINTENANCE_MESSAGE = 'Pals Saving is being updated. Your records are safe. Please try again later.';

function show_maintenance() {
    http_response_code(503);
    ?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Back soon - Pals Saving</title>
<link rel="stylesheet" href="style.css?v=14">
<script src="app.js?v=14"></script>
</head>
<body>
<div class="lockscreen"><div class="card">
  <span class="logo">P</span>
  <h2>Back soon</h2>
  <p><?= MAINTENANCE_MESSAGE ?></p>
  <p><a class="btn" href="index.php">Try again</a></p>
  <p><a class="btn link" href="login.php?password">Administrator log in</a></p>
</div></div>
</body>
</html>
<?php
    exit;
}

// Signs out sessions that started before the latest password change.
function password_mark(array $user) { return hash('sha256', $user['password_hash']); }
