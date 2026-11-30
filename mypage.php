<?php
require __DIR__ . '/inc/bootstrap.php';
$title = '마이페이지';
$me = require_login();
if (is_post()) {
    csrf_check();
    $u = q('SELECT password_hash FROM users WHERE id=?', [$me['id']])->fetch();
    if (!password_verify((string)$_POST['current'], $u['password_hash'])) flash('error', '현재 비밀번호가 올바르지 않습니다.');
    elseif (strlen((string)$_POST['new']) < 8) flash('error', '새 비밀번호는 8자 이상이어야 합니다.');
    else { q('UPDATE users SET password_hash=? WHERE id=?', [password_hash((string)$_POST['new'], PASSWORD_DEFAULT), $me['id']]); flash('ok', '비밀번호를 변경했습니다.'); }
    redirect('mypage.php');
}
$reports = q('SELECT r.*, g.name AS region_name FROM reports r JOIN regions g ON g.id=r.region_id WHERE r.user_id=? ORDER BY r.id DESC', [$me['id']])->fetchAll();
$bulky = q('SELECT * FROM bulky_reservations WHERE user_id=? ORDER BY pickup_date DESC', [$me['id']])->fetchAll();
require __DIR__ . '/inc/header.php';
?>
<h1>마이페이지</h1>
<div class="grid-2">
  <div class="card">
    <h2>내 정보</h2>
    <p><?= e($me['name']) ?> (<?= e($me['username']) ?>)<br><span class="muted">지역: <?= e($me['region_name'] ?? '미설정') ?> · 전날 알림 <?= $me['notify'] ? '켜짐' : '꺼짐' ?></span>
      <a class="small" href="<?= url('schedule.php') ?>">변경</a></p>
    <form method="post">
      <?= csrf_field() ?>
      <label>현재 비밀번호</label><input type="password" name="current" required>
      <label>새 비밀번호</label><input type="password" name="new" required minlength="8">
      <p><button class="btn">비밀번호 변경</button></p>
    </form>
  </div>
  <div class="card">
    <h2>대형폐기물 예약</h2>
    <?php if (!$bulky): ?><p class="muted">예약 내역이 없습니다.</p><?php endif; ?>
    <?php foreach ($bulky as $b): ?>
      <p><b><?= e($b['code']) ?></b> · <?= e($b['pickup_date']) ?> · <?= won($b['total_fee']) ?> <span class="st st-<?= $b['status'] ?>"><?= BULKY_STATUS[$b['status']] ?></span></p>
    <?php endforeach; ?>
    <a href="<?= url('bulky.php') ?>">예약 관리 ›</a>
  </div>
</div>
<div class="card">
  <h2>무단투기 신고 내역</h2>
  <?php if (!$reports): ?><p class="muted">신고 내역이 없습니다.</p><?php else: ?>
  <div class="table-wrap"><table class="tbl">
    <tr><th>번호</th><th>위치</th><th>지역</th><th>신고일</th><th>상태</th></tr>
    <?php foreach ($reports as $r): ?>
      <tr><td><a href="<?= url('report_view.php?id=' . $r['id']) ?>">#<?= $r['id'] ?></a></td><td><?= e($r['address']) ?></td><td><?= e($r['region_name']) ?></td>
        <td><?= substr($r['created_at'], 0, 10) ?></td><td><span class="st st-<?= $r['status'] ?>"><?= REPORT_STATUS[$r['status']] ?></span></td></tr>
    <?php endforeach; ?>
  </table></div>
  <?php endif; ?>
</div>
<?php require __DIR__ . '/inc/footer.php'; ?>
