<?php
require 'admin_lib.php';

$search = strtoupper(trim((string)($_GET['q'] ?? '')));
$statuses = ['' => 'All', 'online' => 'Online', 'offline' => 'Offline', 'active' => 'Active', 'suspended' => 'Suspended', 'left' => 'Left'];
$levels = ['' => 'Any', 'behind' => 'Has missed weeks', 'under' => 'Under 50% of target', 'over' => '50 to 99%', 'reached' => 'Reached target', 'none' => 'No target'];
$sorts = ['name' => 'Name', 'total' => 'Total saved', 'active' => 'Last active', 'newest' => 'Newest first', 'oldest' => 'Oldest first'];
$pick = fn($name, $options, $default) => isset($options[$_GET[$name] ?? '']) ? (string)($_GET[$name] ?? $default) : $default;
$status = $pick('status', $statuses, '');
$level = $pick('progress', $levels, '');
$sort = $pick('sort', $sorts, 'name');

$members = array_filter(group_figures($db), function ($m) use ($search, $status, $level) {
    $p = $m['percent'];
    return ($search === '' || str_contains(strtoupper($m['username']), $search))
        && match ($status) { 'online' => is_online($m), 'offline' => !is_online($m), 'active', 'suspended', 'left' => $m['status'] === $status, default => true }
        && match ($level) { 'behind' => $m['missed'] > 0, 'under' => $p !== null && $p < 50, 'over' => $p !== null && $p >= 50 && $p < 100,
                            'reached' => $p !== null && $p >= 100, 'none' => $p === null, default => true };
});
usort($members, fn($a, $b) => match ($sort) {
    'total' => $b['total'] <=> $a['total'],
    'active' => strcmp((string)$b['last_seen'], (string)$a['last_seen']),
    'newest' => [$b['created_at'], $b['id']] <=> [$a['created_at'], $a['id']],
    'oldest' => [$a['created_at'], $a['id']] <=> [$b['created_at'], $b['id']],
    default => strcasecmp($a['username'], $b['username']),
});

function choice($name, $label, array $options, $chosen) {
    echo "<label>$label<select name=\"$name\">";
    foreach ($options as $value => $text) echo '<option value="' . e($value) . '"' . ((string)$value === $chosen ? ' selected' : '') . '>' . e($text) . '</option>';
    echo '</select></label>';
}

page_start('Members', $user);
?>
<form class="card filters" method="get">
  <label>Search by username<input type="search" name="q" class="upper" value="<?= e($search) ?>"></label>
  <?php choice('status', 'Status', $statuses, $status); choice('progress', 'Savings progress', $levels, $level); choice('sort', 'Sort by', $sorts, $sort); ?>
  <button>Show</button>
</form>
<p class="label"><?= count($members) ?> <?= count($members) === 1 ? 'member' : 'members' ?></p>
<?php if (!$members): ?>
  <section class="card"><p>No member matches. <a href="admin_members.php">Show everyone</a></p></section>
<?php else: ?>
  <div class="people"><?php foreach ($members as $m) person_card($m); ?></div>
<?php endif; ?>
<?php page_end(); ?>
