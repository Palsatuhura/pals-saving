<?php
// The activity log. Never pass passwords, recovery codes or amounts to it.
// type => [description, icon, group]
const ACTIVITY = [
    'signup'             => ['Created an account', 'user-plus', 'accounts'],
    'login'              => ['Logged in', 'log-in', 'accounts'],
    'login_failed'       => ['Failed login attempt', 'alert', 'security'],
    'recovery_failed'    => ['Failed password reset attempt', 'alert', 'security'],
    'password_changed'   => ['Changed password', 'key', 'security'],
    'password_recovered' => ['Reset password with a recovery code', 'key', 'security'],
    'code_created'       => ['Created a recovery code', 'key', 'security'],
    'lock_on'            => ['Turned on app lock', 'lock', 'security'],
    'lock_off'           => ['Turned off app lock', 'lock', 'security'],
    'signup_failed'      => ['Wrong sign-up code', 'alert', 'security'],
    'signup_opened'      => ['Turned sign-up on', 'user-plus', 'admin'],
    'signup_closed'      => ['Turned sign-up off', 'ban', 'admin'],
    'code_changed'       => ['Changed the sign-up code', 'key', 'admin'],
    'site_backup'        => ['Downloaded a full backup', 'download', 'admin'],
    'site_restore'       => ['Restored from a full backup', 'download', 'admin'],
    'maintenance_on'     => ['Turned maintenance mode on', 'ban', 'admin'],
    'maintenance_off'    => ['Turned maintenance mode off', 'check', 'admin'],
    'errors_cleared'     => ['Cleared the error log', 'check', 'admin'],
    'report_export'      => ['Downloaded a report', 'download', 'admin'],
    'session_ended'      => ['Ended another administrator session', 'ban', 'admin'],
    'settings_changed'   => ['Changed the group name', 'check', 'admin'],
    'admin_login'        => ['Administrator logged in', 'shield', 'admin'],
    'admin_code'         => ['Generated a recovery code for', 'key', 'admin'],
    'admin_backup'       => ['Downloaded the backup of', 'download', 'admin'],
    'left'               => ['Left Pals Saving', 'logout', 'accounts'],
    'suspended'          => ['Suspended', 'ban', 'admin'],
    'reactivated'        => ['Reactivated', 'check', 'admin'],
];

// $member is who it happened to. $actor is the administrator, when it is someone else.
function record(PDO $db, $type, $member = null, $actor = null) {
    $actor = $actor ?: $member;
    $db->prepare('INSERT INTO activity (at, type, actor_id, actor, member_id, member) VALUES (?, ?, ?, ?, ?, ?)')
       ->execute([date('Y-m-d H:i:s'), $type, $actor['id'] ?? null, $actor['username'] ?? '',
                  $member['id'] ?? null, $member['username'] ?? '']);
}

// A successful sign-in, by password or app lock.
function record_login(PDO $db, array $user) {
    $db->prepare('UPDATE users SET last_login = ? WHERE id = ?')->execute([date('Y-m-d H:i:s'), $user['id']]);
    record($db, $user['is_admin'] ? 'admin_login' : 'login', $user);
}
