<?php
// Optional app lock using the device's fingerprint, face or screen lock (WebAuthn).
// The biometric never leaves the phone: the server only stores a public key.
const IDLE_LOCK_SECONDS = 300;
require_once __DIR__ . '/activity.php';
require_once __DIR__ . '/system_lib.php';

function lock_cookie($id, $days = 365) {
    $secure = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    setcookie('applock', (string)$id, ['expires' => time() + $days * 86400, 'path' => '/',
        'secure' => $secure, 'httponly' => true, 'samesite' => 'Lax']);
}

// The lock registered on this device, or null.
function device_lock(PDO $db) {
    $id = (int)($_COOKIE['applock'] ?? 0);
    if (!$id) return null;
    $q = $db->prepare('SELECT * FROM passkeys WHERE id = ?');
    $q->execute([$id]);
    return $q->fetch() ?: null;
}

function b64url($bytes) { return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '='); }

// Checks what the device sent back. Returns the raw client data and device data, or null.
function check_device_reply($type, $challenge) {
    $client = base64_decode((string)($_POST['client'] ?? ''), true);
    $auth = base64_decode((string)($_POST['auth'] ?? ''), true);
    if (!$challenge || !$client || !$auth || strlen($auth) < 37) return null;
    $data = json_decode($client, true);
    $host = $_SERVER['HTTP_HOST'] ?? '';
    $name = preg_replace('/:\d+$/', '', $host);
    $local = in_array($name, ['localhost', '127.0.0.1'], true);
    $origin = (string)($data['origin'] ?? '');
    if (($data['type'] ?? '') !== $type) return null;
    if (!hash_equals($challenge, (string)($data['challenge'] ?? ''))) return null;
    if ($origin !== "https://$host" && !($local && $origin === "http://$host")) return null;
    if (!hash_equals(hash('sha256', $name, true), substr($auth, 0, 32))) return null;
    if ((ord($auth[32]) & 5) !== 5) return null;   // user present and verified
    return [$client, $auth];
}
