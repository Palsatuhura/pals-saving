<?php
// Sign-up rules. What the admin sets on the site overrides SIGNUP_CODE in settings.php.
function site_setting(PDO $db, $name) {
    $q = $db->prepare('SELECT value FROM site_settings WHERE name = ?');
    $q->execute([$name]);
    $value = $q->fetchColumn();
    return $value === false ? null : $value;
}
function set_site_setting(PDO $db, $name, $value) {
    $db->prepare('REPLACE INTO site_settings (name, value) VALUES (?, ?)')->execute([$name, $value]);
}
// 'off', 'code' (a code is needed) or 'local' (open, on your own computer only).
function signup_mode(PDO $db) {
    global $isLocal;
    if (site_setting($db, 'signup') === 'off') return 'off';
    if (site_setting($db, 'signup_code') !== null || SIGNUP_CODE !== '') return 'code';
    return $isLocal ? 'local' : 'off';
}
function signup_code_ok(PDO $db, $code) {
    $hash = site_setting($db, 'signup_code');
    return $hash !== null ? password_verify($code, $hash) : hash_equals(SIGNUP_CODE, $code);
}
