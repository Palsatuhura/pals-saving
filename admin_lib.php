<?php
// Shared by the admin pages. Admin rights are given in the database, never from the site.
require 'app.php';
require_once 'finance_lib.php';

if (empty($user['is_admin'])) {
    header('Location: index.php');
    exit;
}

const ONLINE_SECONDS = 300;

// Sensitive actions ask for the admin's password, with the same limit as logging in.
function confirm_password(PDO $db, array $admin, $back) {
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    if (too_many_tries($db, $admin['username'], $ip)) done($back, 'Too many failed tries. Wait ' . LOCK_MINUTES . ' minutes.', 'error');
    if (!password_verify((string)($_POST['current'] ?? ''), $admin['password_hash'])) {
        note_failure($db, $admin['username'], $ip);
        record($db, 'login_failed', $admin);
        done($back, 'Your password is wrong. Nothing was changed.', 'error');
    }
}

function password_input() {
    return '<label>Your password<span class="password"><input type="password" name="current" autocomplete="current-password" required><button type="button" class="eye">Show</button></span></label>';
}

function facts(array $rows) {
    echo '<dl class="facts">';
    foreach ($rows as $k => $v) echo '<div><dt>' . e($k) . '</dt><dd>' . e($v) . '</dd></div>';
    echo '</dl>';
}

// The newest activity of the given types.
function recent_activity(PDO $db, array $types, $limit = 8) {
    $q = $db->prepare('SELECT * FROM activity WHERE type IN (' . implode(',', array_fill(0, count($types), '?')) . ') ORDER BY id DESC LIMIT ' . (int)$limit);
    $q->execute($types);
    return $q->fetchAll();
}

function when($time, $none = 'Not yet') {
    return $time ? date('j M Y, H:i', strtotime($time)) : $none;
}

function is_online(array $member) {
    return $member['status'] === 'active' && $member['last_seen'] && time() - strtotime($member['last_seen']) < ONLINE_SECONDS;
}

function badges(array $member) {
    $out = ['suspended' => '<span class="badge bad">Suspended</span>', 'left' => '<span class="badge warn">Left</span>'][$member['status']] ?? '<span class="badge ok">Active</span>';
    if (is_online($member)) $out .= '<span class="badge ok">Online now</span>';
    if ($member['is_admin']) $out .= '<span class="badge">Admin</span>';
    return "<div class=\"badges\">$out</div>";
}

function person_card(array $m) {
    $f = group_figures($GLOBALS['db'])[$m['id']] ?? null; ?>
    <a class="card person" href="admin_member.php?id=<?= (int)$m['id'] ?>">
      <span class="avatar" aria-hidden="true"><?= e(mb_substr($m['username'], 0, 1)) ?></span>
      <div>
        <strong><?= e($m['username']) ?></strong>
        <small>Joined <?= $m['created_at'] ? date('j M Y', strtotime($m['created_at'])) : 'before records began' ?></small>
        <small>Last active <?= when($m['last_seen']) ?></small>
        <?php if ($f): ?>
          <strong class="money"><?= ugx($f['total']) ?></strong>
          <?php if ($f['percent'] !== null): ?>
            <span class="bar" aria-hidden="true"><span style="width:<?= $f['percent'] ?>%;background:var(--brand)"></span></span>
            <small><?= $f['percent'] ?>% of target<?= $f['missed'] ? ' &middot; ' . $f['missed'] . ' missed' : '' ?></small>
          <?php else: ?><small>No target set<?= $f['missed'] ? ' &middot; ' . $f['missed'] . ' missed' : '' ?></small><?php endif; ?>
        <?php endif; ?>
        <?= badges($m) ?>
      </div>
    </a>
<?php }

function timeline(array $rows) {
    if (!$rows) { echo '<p class="label">Nothing to show yet.</p>'; return; }
    echo '<ul class="timeline">';
    foreach ($rows as $row) {
        [$text, $pic, $group] = ACTIVITY[$row['type']] ?? [$row['type'], 'activity', 'accounts'];
        $byAdmin = $row['actor_id'] != $row['member_id'];
        echo "<li class=\"$group\"><span>" . icon($pic) . '</span><div><strong>' . e($byAdmin ? $row['actor'] : $row['member']) . '</strong> '
           . '<div>' . e($text) . ($byAdmin ? ' ' . e($row['member']) : '') . '</div>'
           . '<small>' . when($row['at']) . ($group === 'security' ? ' &middot; Security' : '') . '</small></div></li>';
    }
    echo '</ul>';
}

function site_group_name(PDO $db) { return site_setting($db, 'group_name') ?? 'Pals Saving'; }

function csv_download($name, array $rows) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $name . '-' . date('Y-m-d') . '.csv"');
    $out = fopen('php://output', 'w');
    // A value starting with = + - @ would run as a formula in a spreadsheet.
    foreach ($rows as $row) fputcsv($out, array_map(fn($v) => preg_match('/^[=+\-@\t\r]/', (string)$v) ? "'$v" : $v, $row), ',', '"', '');
    exit;
}

// A table that turns into cards on a phone.
function data_table(array $head, array $rows, $empty = 'No records for this choice.') {
    if (!$rows) { echo '<p class="label">' . e($empty) . '</p>'; return; }
    echo '<table class="stacked"><thead><tr>';
    foreach ($head as $h) echo '<th>' . e($h) . '</th>';
    echo '</tr></thead><tbody>';
    foreach ($rows as $row) {
        echo '<tr>';
        foreach (array_values($row) as $i => $cell) echo '<td data-label="' . e($head[$i]) . '">' . e($cell) . '</td>';
        echo '</tr>';
    }
    echo '</tbody></table>';
}
