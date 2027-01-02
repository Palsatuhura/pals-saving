<?php
require 'admin_lib.php';

$all = notifications($db);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $ref = (string)($_POST['ref'] ?? '');
    $save = $db->prepare('INSERT IGNORE INTO notifications_read (admin_id, ref) VALUES (?, ?)');
    foreach ($all as $n) if (($_POST['action'] ?? '') === 'all' || $n[0] === $ref) $save->execute([$uid, $n[0]]);
    header('Location: admin_notifications.php' . (isset($_GET['all']) ? '?all' : ''));
    exit;
}
$read = read_refs($db, $uid);
$everything = isset($_GET['all']);
$list = array_filter($all, fn($n) => $everything || !isset($read[$n[0]]));

page_start('Notifications', $user);
?>
<div class="shortcuts">
  <a class="btn" href="admin_notifications.php<?= $everything ? '' : '?all' ?>"><?= $everything ? 'Show unread only' : 'Show all' ?></a>
  <form method="post"><?= csrf() ?><button class="outline" name="action" value="all">Mark all as read</button></form>
</div>
<section class="card">
  <?php if (!$list): ?><p>Nothing new.</p><?php else: ?>
    <ul class="timeline">
      <?php foreach ($list as [$ref, $pic, $title, $text, $time, $link]): $seen = isset($read[$ref]); ?>
        <li class="<?= $seen ? 'seen' : 'security' ?>">
          <span><?= icon($pic) ?></span>
          <div>
            <strong><?= e($title) ?></strong><?= $seen ? '' : ' <span class="badge warn">New</span>' ?>
            <div><a href="<?= e($link) ?>"><?= e($text) ?></a></div>
            <?php if ($time): ?><small><?= nice(substr($time, 0, 10)) ?></small><?php endif; ?>
            <?php if (!$seen): ?><form method="post"><?= csrf() ?><input type="hidden" name="ref" value="<?= e($ref) ?>"><button class="link" name="action" value="one">Mark as read</button></form><?php endif; ?>
          </div>
        </li>
      <?php endforeach; ?>
    </ul>
  <?php endif; ?>
</section>
<?php page_end(); ?>
