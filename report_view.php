<?php
require __DIR__ . '/inc/bootstrap.php';
$title = '신고 상세';
$me = require_login();
$r = q('SELECT r.*, g.name AS region_name, u.name AS user_name FROM reports r JOIN regions g ON g.id=r.region_id JOIN users u ON u.id=r.user_id WHERE r.id=?',
    [(int)($_GET['id'] ?? 0)])->fetch();
if (!$r) { http_response_code(404); exit('신고를 찾을 수 없습니다.'); }
// 누구나 볼 수 있지만, 사진은 신고자 본인과 관리자만
$canSeePhoto = (int)$r['user_id'] === (int)$me['id'] || $me['role'] === 'admin';
$logs = q('SELECT l.*, u.name AS admin_name FROM report_logs l LEFT JOIN users u ON u.id=l.admin_id WHERE l.report_id=? ORDER BY l.id', [$r['id']])->fetchAll();
$order = array_keys(REPORT_STATUS);
$cur = array_search($r['status'], $order, true);
require __DIR__ . '/inc/header.php';
?>
<h1>신고 #<?= $r['id'] ?><?= (int)$r['user_id'] === (int)$me['id'] ? ' <span class="small muted">(내 신고)</span>' : '' ?></h1>
<div class="card">
  <div class="steps">
    <?php foreach (REPORT_STATUS as $k => $label): ?>
      <span class="<?= array_search($k, $order, true) <= $cur ? 'on' : '' ?>"><?= $label ?></span>
    <?php endforeach; ?>
  </div>
  <table class="tbl" style="margin-top:12px">
    <tr><th>지역</th><td><?= e($r['region_name']) ?></td></tr>
    <tr><th>위치</th><td><?= e($r['address']) ?>
      <?php if ($r['lat']): ?> · <a target="_blank" rel="noopener" href="https://www.openstreetmap.org/?mlat=<?= e($r['lat']) ?>&mlon=<?= e($r['lng']) ?>#map=18/<?= e($r['lat']) ?>/<?= e($r['lng']) ?>">지도 보기</a><?php endif; ?></td></tr>
    <tr><th>내용</th><td><?= nl2br(e($r['description'])) ?></td></tr>
    <tr><th>신고일시</th><td><?= e($r['created_at']) ?></td></tr>
    <?php if ($r['admin_memo']): ?><tr><th>처리 결과</th><td><?= nl2br(e($r['admin_memo'])) ?></td></tr><?php endif; ?>
  </table>
  <?php if ($r['photo'] && $canSeePhoto): ?><p><img class="photo" src="<?= url('photo.php?id=' . $r['id']) ?>" alt="신고 사진"></p>
  <?php elseif ($r['photo']): ?><p class="hint">📷 첨부 사진은 신고자와 관리자만 볼 수 있어요.</p><?php endif; ?>
</div>
<div class="card">
  <h2>처리 이력</h2>
  <table class="tbl">
    <tr><th>일시</th><th>상태</th><th>내용</th></tr>
    <?php foreach ($logs as $l): ?>
      <tr><td><?= substr($l['created_at'], 0, 16) ?></td><td><span class="st st-<?= $l['status'] ?>"><?= REPORT_STATUS[$l['status']] ?></span></td>
        <td><?= e($l['memo']) ?></td></tr>
    <?php endforeach; ?>
  </table>
</div>
<p style="margin-top:24px"><a class="btn btn-sm" href="<?= url(is_admin() ? 'admin/reports.php' : 'reports.php') ?>">← 목록으로</a></p>
<?php require __DIR__ . '/inc/footer.php'; ?>
