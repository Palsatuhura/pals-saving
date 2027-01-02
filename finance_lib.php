<?php
// Group figures for the admin pages, worked out from the records members entered.
// Read only: nothing here changes a deposit, skip or target.

function group_figures(PDO $db) {
    static $cache = null;
    if ($cache !== null) return $cache;
    $saved = $skipped = [];
    foreach ($db->query('SELECT user_id, week_date, amount FROM deposits ORDER BY week_date') as $r) $saved[$r['user_id']][$r['week_date']] = (int)$r['amount'];
    foreach ($db->query('SELECT user_id, week_date FROM skips') as $r) $skipped[$r['user_id']][$r['week_date']] = true;
    $today = date('Y-m-d');
    $cache = [];
    foreach ($db->query('SELECT * FROM users ORDER BY username') as $u) {
        $id = (int)$u['id'];
        $first = day_in_week($u['start_date'] ?: FIRST_WEDNESDAY, (int)$u['save_day']);
        $m = $u + ['first' => $first, 'dates' => [], 'saved' => $saved[$id] ?? [], 'skipped' => $skipped[$id] ?? [],
                   'total' => 0, 'paid' => 0, 'missed' => 0, 'skips' => 0, 'last_missed' => null, 'due' => null];
        $d = new DateTime($first);
        for ($i = 0; $i < (int)$u['weeks']; $i++, $d->modify('+7 days')) {
            $date = $d->format('Y-m-d');
            if ($u['status'] === 'left' && $u['left_at'] && $date > substr($u['left_at'], 0, 10) && !isset($m['saved'][$date])) continue;
            $m['dates'][] = $date;
            if ($date >= $today && !$m['due']) $m['due'] = $date;
            if (isset($m['saved'][$date])) { $m['total'] += $m['saved'][$date]; $m['paid']++; }
            elseif (isset($m['skipped'][$date])) $m['skips']++;
            elseif ($date < $today) { $m['missed']++; $m['last_missed'] = $date; }
        }
        $m['average'] = $m['paid'] ? (int)round($m['total'] / $m['paid']) : 0;
        $m['target'] = (int)$u['target'];
        $m['percent'] = $m['target'] ? (int)min(100, floor($m['total'] * 100 / $m['target'])) : null;
        $cache[$id] = $m;
    }
    return $cache;
}

// Paid, Skipped, Missed, Due or Upcoming. Null when the date is not in the member's plan.
function week_status(array $m, $date) {
    if (!in_array($date, $m['dates'], true)) return null;
    if (isset($m['saved'][$date])) return 'Paid';
    if (isset($m['skipped'][$date])) return 'Skipped';
    if ($date < date('Y-m-d')) return 'Missed';
    return $date === $m['due'] ? 'Due' : 'Upcoming';
}

// One calendar week (starting on $monday) across all members.
function collection(array $members, $monday) {
    $week = ['monday' => $monday, 'expected' => 0, 'paid' => 0, 'missed' => 0, 'skipped' => 0, 'waiting' => 0, 'total' => 0, 'rows' => []];
    foreach ($members as $m) {
        $date = day_in_week($monday, (int)$m['save_day']);
        $status = week_status($m, $date);
        if ($status === null) continue;
        $amount = $m['saved'][$date] ?? 0;
        if ($status === 'Skipped') $week['skipped']++;
        else $week['expected']++;
        if ($status === 'Paid') $week['paid']++;
        elseif ($status === 'Missed') $week['missed']++;
        elseif ($status !== 'Skipped') $week['waiting']++;
        $week['total'] += $amount;
        $week['rows'][] = ['member' => $m, 'date' => $date, 'status' => $status, 'amount' => $amount];
    }
    return $week;
}

// The last $count calendar weeks up to this one, leaving out weeks before anyone's plan.
function recent_weeks(array $members, $count = 12) {
    $weeks = [];
    $monday = new DateTime(day_in_week(date('Y-m-d'), 1));
    $monday->modify('-' . ($count - 1) . ' weeks');
    for ($i = 0; $i < $count; $i++, $monday->modify('+1 week')) {
        $week = collection($members, $monday->format('Y-m-d'));
        if ($week['rows']) $weeks[] = $week;
    }
    return $weeks;
}

function group_totals(array $members) {
    $totals = array_column($members, 'total');
    $withTarget = array_filter($members, fn($m) => $m['target'] > 0);
    $target = array_sum(array_column($withTarget, 'target'));
    $toward = array_sum(array_map(fn($m) => min($m['total'], $m['target']), $withTarget));
    return [
        'total' => array_sum($totals),
        'average' => $totals ? (int)round(array_sum($totals) / count($totals)) : 0,
        'highest' => $totals ? max($totals) : 0,
        'lowest' => $totals ? min($totals) : 0,
        'deposits' => array_sum(array_column($members, 'paid')),
        'behind' => array_filter($members, fn($m) => $m['missed'] > 0),
        'completed' => array_filter($withTarget, fn($m) => $m['total'] >= $m['target']),
        'target' => $target,
        'progress' => $target ? (int)floor($toward * 100 / $target) : null,
    ];
}

function progress_bands(array $members) {
    $bands = ['No target' => 0, 'Under 25%' => 0, '25 to 49%' => 0, '50 to 74%' => 0, '75 to 99%' => 0, 'Reached' => 0];
    foreach ($members as $m) {
        $p = $m['percent'];
        $key = $p === null ? 'No target' : ($p >= 100 ? 'Reached' : ($p >= 75 ? '75 to 99%' : ($p >= 50 ? '50 to 74%' : ($p >= 25 ? '25 to 49%' : 'Under 25%'))));
        $bands[$key]++;
    }
    return $bands;
}

function ugx($n) { return 'UGX ' . number_format($n); }

// Horizontal bars: they fit a phone without scrolling sideways. $rows is label => number.
function bar_chart(array $rows, $label, $format = 'number_format') {
    if (!$rows || max($rows) == 0) { echo '<p class="label">No records to chart yet.</p>'; return; }
    $max = max($rows);
    echo '<ul class="bars" aria-label="' . e($label) . '">';
    foreach ($rows as $name => $value) {
        echo '<li><span class="name">' . e($name) . '</span><span class="track" aria-hidden="true"><i style="width:' . round($value * 100 / $max, 1) . '%"></i></span><span class="figure">' . e($format($value)) . '</span></li>';
    }
    echo '</ul>';
}

// Things the admin should know. Each has a fixed reference, so it is raised once.
function notifications(PDO $db) {
    $list = [];
    $since = fn($days) => date('Y-m-d H:i:s', time() - $days * 86400);
    foreach (group_figures($db) as $id => $m) {
        $link = "admin_member.php?id=$id";
        if ($m['status'] === 'left') {
            $list[] = ["left:$id:{$m['left_at']}", 'logout', 'Member left', $m['username'] . ' left. Recorded savings: ' . ugx($m['total']) . '.', $m['left_at'], $link];
            continue;
        }
        if ($m['missed']) $list[] = ["missed:$id:{$m['last_missed']}", 'alert', 'Missed payment', $m['username'] . ' has ' . $m['missed'] . ' missed week(s). Latest: ' . nice($m['last_missed']) . '.', $m['last_missed'] . ' 23:59:59', $link];
        if ($m['percent'] !== null && $m['percent'] >= 80 && $m['percent'] < 100) $list[] = ["near:$id:{$m['target']}", 'plan', 'Close to target', $m['username'] . ' is at ' . $m['percent'] . '% of their target.', null, $link];
        if ($m['created_at'] && $m['created_at'] >= $since(14)) $list[] = ["new:$id", 'user-plus', 'New member', $m['username'] . ' signed up.', $m['created_at'], $link];
    }
    $q = $db->prepare("SELECT member, DATE(at) AS day, COUNT(*) AS n, MAX(at) AS last FROM activity
        WHERE type IN ('login_failed', 'recovery_failed', 'signup_failed') AND at >= ? GROUP BY member, DATE(at)");
    $q->execute([$since(7)]);
    foreach ($q as $r) {
        $unusual = $r['n'] >= 3;
        // The reference changes once when a few failures become unusual activity.
        $list[] = ['failed:' . $r['member'] . ':' . $r['day'] . ($unusual ? ':many' : ''), 'shield', $unusual ? 'Unusual activity' : 'Failed login', $r['member'] . ': ' . $r['n'] . ' failed attempt(s) that day.', $r['last'], 'admin_security.php'];
    }
    $q = $db->prepare("SELECT * FROM activity WHERE type IN ('site_backup', 'site_restore') AND at >= ?");
    $q->execute([$since(14)]);
    foreach ($q as $r) $list[] = ['backup:' . $r['id'], 'download', $r['type'] === 'site_backup' ? 'Full backup made' : 'Restore carried out', 'By ' . $r['actor'] . '.', $r['at'], 'admin_backups.php'];
    usort($list, fn($a, $b) => strcmp($b[4] ?? '9999', $a[4] ?? '9999'));
    return $list;
}

function read_refs(PDO $db, $adminId) {
    $q = $db->prepare('SELECT ref, 1 FROM notifications_read WHERE admin_id = ?');
    $q->execute([$adminId]);
    return $q->fetchAll(PDO::FETCH_KEY_PAIR);
}

function unread_count(PDO $db, $adminId) {
    $read = read_refs($db, $adminId);
    return count(array_filter(notifications($db), fn($n) => !isset($read[$n[0]])));
}
