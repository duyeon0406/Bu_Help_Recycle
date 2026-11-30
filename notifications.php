<?php
require __DIR__ . '/inc/bootstrap.php';
$title = '알림';
$me = require_login();
if (is_post()) {
    csrf_check();
    q('UPDATE notifications SET is_read=1 WHERE user_id=?', [$me['id']]);
    redirect('notifications.php');
}
$list = q('SELECT * FROM notifications WHERE user_id=? ORDER BY id DESC LIMIT 50', [$me['id']])->fetchAll();
require __DIR__ . '/inc/header.php';
?>
<div class="row between"><h1>알림</h1>
  <form method="post"><?= csrf_field() ?><button class="btn btn-sm">모두 읽음 처리</button></form></div>
<div class="card">
  <?php if (!$list): ?><p class="empty">알림이 없습니다.</p><?php endif; ?>
  <?php foreach ($list as $n): ?>
    <p style="border-bottom:1px solid var(--line);padding-bottom:10px;<?= $n['is_read'] ? 'opacity:.6' : '' ?>">
      <?= $n['is_read'] ? '' : '<b style="color:var(--danger)">●</b> ' ?>
      <?php if ($n['link']): ?><a href="<?= url($n['link']) ?>"><?= e($n['message']) ?></a><?php else: ?><?= e($n['message']) ?><?php endif; ?>
      <br><span class="muted small"><?= substr($n['created_at'], 0, 16) ?></span>
    </p>
  <?php endforeach; ?>
</div>
<p><button type="button" class="btn" data-ask-notify>브라우저 알림 허용</button></p>
<?php require __DIR__ . '/inc/footer.php'; ?>
