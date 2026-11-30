<?php
require __DIR__ . '/../inc/bootstrap.php';
$title = '관리자 대시보드';
require_admin();
$k = q("SELECT
    (SELECT COUNT(*) FROM reports WHERE status='received') AS received,
    (SELECT COUNT(*) FROM reports WHERE status='processing') AS processing,
    (SELECT COUNT(*) FROM reports WHERE status='done' AND done_at >= CURDATE() - INTERVAL 7 DAY) AS done7,
    (SELECT COUNT(*) FROM bulky_reservations WHERE status='reserved' AND pickup_date = CURDATE() + INTERVAL 1 DAY) AS bulky_tomorrow,
    (SELECT COUNT(*) FROM search_logs WHERE created_at >= CURDATE() - INTERVAL 7 DAY) AS search7,
    (SELECT COUNT(*) FROM users) AS users")->fetch();
$latest = q("SELECT r.*, g.name AS region_name FROM reports r JOIN regions g ON g.id=r.region_id
             WHERE r.status <> 'done' ORDER BY r.id ASC LIMIT 8")->fetchAll();
$missing = q("SELECT term, COUNT(*) n FROM search_logs WHERE item_id IS NULL AND created_at >= NOW() - INTERVAL 30 DAY
              GROUP BY term ORDER BY n DESC LIMIT 8")->fetchAll();
require __DIR__ . '/../inc/header.php';
?>
<h1>관리자 대시보드</h1>
<div class="kpis">
  <a class="kpi" href="reports.php?status=received" style="text-decoration:none;color:inherit"><b style="color:#1d4ed8"><?= $k['received'] ?></b><span>미처리 신고 (접수)</span></a>
  <a class="kpi" href="reports.php?status=processing" style="text-decoration:none;color:inherit"><b style="color:#b45309"><?= $k['processing'] ?></b><span>처리 중 신고</span></a>
  <div class="kpi"><b><?= $k['done7'] ?></b><span>최근 7일 처리 완료</span></div>
  <a class="kpi" href="bulky.php?date=<?= date('Y-m-d', strtotime('+1 day')) ?>" style="text-decoration:none;color:inherit"><b><?= $k['bulky_tomorrow'] ?></b><span>내일 대형폐기물 수거</span></a>
  <div class="kpi"><b><?= $k['search7'] ?></b><span>최근 7일 품목 검색</span></div>
  <div class="kpi"><b><?= $k['users'] ?></b><span>가입자</span></div>
</div>
<div class="grid-2">
  <div class="card">
    <h2>처리 대기 신고 (오래된 순)</h2>
    <?php if (!$latest): ?><p class="muted">대기 중인 신고가 없습니다. 👍</p><?php endif; ?>
    <?php foreach ($latest as $r): ?>
      <p><a href="reports.php?id=<?= $r['id'] ?>">#<?= $r['id'] ?> <?= e(mb_strimwidth($r['address'], 0, 36, '…')) ?></a>
        <span class="st st-<?= $r['status'] ?>"><?= REPORT_STATUS[$r['status']] ?></span><br>
        <span class="muted small"><?= e($r['region_name']) ?> · <?= substr($r['created_at'], 0, 16) ?></span></p>
    <?php endforeach; ?>
  </div>
  <div class="card">
    <h2>결과 없는 검색어 (30일)</h2>
    <p class="hint">주민들이 찾았지만 등록되지 않은 품목입니다. 품목을 추가해 주세요.</p>
    <?php if (!$missing): ?><p class="muted">없음</p><?php endif; ?>
    <?php foreach ($missing as $m): ?>
      <p class="row between" style="margin:6px 0"><span>“<?= e($m['term']) ?>” <span class="muted small"><?= $m['n'] ?>회</span></span>
        <a class="btn btn-sm btn-ghost" href="items.php?new=<?= urlencode($m['term']) ?>">품목 추가</a></p>
    <?php endforeach; ?>
  </div>
</div>
<?php require __DIR__ . '/../inc/footer.php'; ?>
