<?php
// Full backup of accounts and savings, and a restore that only adds what is missing.
const USER_FIELDS = ['id', 'username', 'password_hash', 'target', 'weeks', 'save_day', 'start_date', 'recovery_hash', 'status', 'created_at'];

function make_backup(PDO $db) {
    return ['app' => 'pals-saving', 'version' => 1, 'created' => date('Y-m-d H:i:s'),
        'users' => $db->query('SELECT ' . implode(', ', USER_FIELDS) . ', left_at FROM users ORDER BY id')->fetchAll(),
        'deposits' => $db->query('SELECT user_id, week_date, amount FROM deposits ORDER BY user_id, week_date')->fetchAll(),
        'skips' => $db->query('SELECT user_id, week_date FROM skips ORDER BY user_id, week_date')->fetchAll()];
}

// The file's contents, or null if anything in it is not as expected.
function read_site_backup($text) {
    $data = json_decode((string)$text, true);
    if (!is_array($data) || ($data['app'] ?? '') !== 'pals-saving' || ($data['version'] ?? 0) !== 1) return null;
    foreach (['users', 'deposits', 'skips'] as $part) if (!is_array($data[$part] ?? null)) return null;
    $number = fn($v) => (is_int($v) || (is_string($v) && ctype_digit($v))) && strlen((string)$v) <= 12;
    $date = fn($v) => is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) && strtotime($v);
    $time = fn($v) => $v === null || (is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $v));
    foreach ($data['users'] as $u) {
        if (!is_array($u) || array_diff(USER_FIELDS, array_keys($u))) return null;
        if (!$number($u['id']) || !$number($u['target']) || !$number($u['weeks']) || $u['weeks'] > 104) return null;
        if (!is_string($u['username']) || $u['username'] === '' || strlen($u['username']) > 50) return null;
        if (!is_string($u['password_hash']) || strlen($u['password_hash']) > 255) return null;
        if (!in_array((int)$u['save_day'], [1, 2, 3, 4, 5, 6, 7], true) || !in_array($u['status'], ['active', 'suspended', 'left'], true)) return null;
        if (!$time($u['left_at'] ?? null)) return null;
        if (($u['start_date'] !== null && !$date($u['start_date'])) || !$time($u['created_at'])) return null;
        if ($u['recovery_hash'] !== null && (!is_string($u['recovery_hash']) || strlen($u['recovery_hash']) > 255)) return null;
    }
    foreach (['deposits', 'skips'] as $part) {
        foreach ($data[$part] as $row) {
            if (!is_array($row) || !$number($row['user_id'] ?? null) || !$date($row['week_date'] ?? null)) return null;
            if ($part === 'deposits' && !$number($row['amount'] ?? null)) return null;
        }
    }
    return $data;
}

// Adds missing accounts with their records, and returns records to accounts that have none.
// Nothing is changed or deleted. With $apply false it only counts.
function restore_backup(PDO $db, array $data, $apply) {
    $found = ['accounts' => 0, 'deposits' => 0, 'conflicts' => 0, 'same' => 0, 'different' => 0, 'repeated' => 0];
    // What the file repeats, and how it compares with what is already here.
    $here = $db->prepare('SELECT amount FROM deposits WHERE user_id = ? AND week_date = ?');
    $seen = [];
    foreach ($data['deposits'] as $d) {
        $key = (int)$d['user_id'] . ':' . $d['week_date'];
        if (isset($seen[$key])) { $found['repeated']++; continue; }
        $seen[$key] = true;
        $here->execute([$d['user_id'], $d['week_date']]);
        $amount = $here->fetchColumn();
        if ($amount !== false) $found[(int)$amount === (int)$d['amount'] ? 'same' : 'different']++;
    }
    $byId = $db->prepare('SELECT username FROM users WHERE id = ?');
    $byName = $db->prepare('SELECT id FROM users WHERE username = ?');
    $records = $db->prepare('SELECT (SELECT COUNT(*) FROM deposits WHERE user_id = ?) + (SELECT COUNT(*) FROM skips WHERE user_id = ?)');
    $fill = [];
    $db->beginTransaction();
    foreach ($data['users'] as $u) {
        $id = (int)$u['id'];
        $byId->execute([$id]);
        $there = $byId->fetchColumn();
        if ($there !== false) {
            if (strcasecmp($there, $u['username']) !== 0) { $found['conflicts']++; continue; }
            $records->execute([$id, $id]);
            if (!$records->fetchColumn()) $fill[$id] = true;
            continue;
        }
        $byName->execute([$u['username']]);
        if ($byName->fetchColumn() !== false) { $found['conflicts']++; continue; }
        // Admin rights are never restored from a file.
        if ($apply) $db->prepare('INSERT INTO users (' . implode(', ', USER_FIELDS) . ') VALUES (' . implode(', ', array_fill(0, count(USER_FIELDS), '?')) . ')')
            ->execute(array_map(fn($f) => $u[$f], USER_FIELDS));
        if ($apply && isset($u['left_at'])) $db->prepare('UPDATE users SET left_at = ? WHERE id = ?')->execute([$u['left_at'], $id]);
        $found['accounts']++;
        $fill[$id] = true;
    }
    $deposit = $db->prepare('INSERT IGNORE INTO deposits (user_id, week_date, amount) VALUES (?, ?, ?)');
    foreach ($data['deposits'] as $d) {
        if (empty($fill[(int)$d['user_id']])) continue;
        if ($apply) $deposit->execute([$d['user_id'], $d['week_date'], $d['amount']]);
        $found['deposits']++;
    }
    $skip = $db->prepare('INSERT IGNORE INTO skips (user_id, week_date) VALUES (?, ?)');
    foreach ($data['skips'] as $s) {
        if ($apply && !empty($fill[(int)$s['user_id']])) $skip->execute([$s['user_id'], $s['week_date']]);
    }
    $db->commit();
    return $found;
}
