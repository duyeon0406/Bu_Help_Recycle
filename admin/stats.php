<?php
require __DIR__ . '/../inc/bootstrap.php';
$title = '통계 리포트';
require_admin();
$days = in_array((int)($_GET['days'] ?? 30), [7, 30, 90, 365], true) ? (int)$_GET['days'] : 30;
$since = date('Y-m-d 00:00:00', strtotime("-" . ($days - 1) . " days"));

$byRegion = q("SELECT g.name, COUNT(r.id) total,
                 SUM(r.status='received') received, SUM(r.status='processing') processing, SUM(r.status='done') done,
                 ROUND(AVG(CASE WHEN r.status='done' THEN TIMESTAMPDIFF(HOUR, r.created_at, r.done_at) END), 1) avg_hours
               FROM regions g LEFT JOIN reports r ON r.region_id=g.id AND r.created_at >= ?
               GROUP BY g.id ORDER BY total DESC", [$since])->fetchAll();
$totalReports = array_sum(array_column($byRegion, 'total'));
$maxRegion = max(1, ...array_map('intval', array_column($byRegion, 'total')) ?: [1]);

$topItems = q("SELECT i.name, c.name cat, c.color, COUNT(*) n FROM search_logs l JOIN items i ON i.id=l.item_id JOIN categories c ON c.id=i.category_id
               WHERE l.created_at >= ? GROUP BY i.id ORDER BY n DESC LIMIT 15", [$since])->fetchAll();
$maxItem = max(1, (int)($topItems[0]['n'] ?? 1));
$topCats = q("SELECT c.name, c.color, COUNT(*) n FROM search_logs l JOIN items i ON i.id=l.item_id JOIN categories c ON c.id=i.category_id
              WHERE l.created_at >= ? GROUP BY c.id ORDER BY n DESC", [$since])->fetchAll();
$maxCat = max(1, (int)($topCats[0]['n'] ?? 1));
$missing = q("SELECT term, COUNT(*) n FROM search_logs WHERE item_id IS NULL AND created_at >= ? GROUP BY term ORDER BY n DESC LIMIT 10", [$since])->fetchAll();
$searchTotal = (int)q('SELECT COUNT(*) FROM search_logs WHERE created_at >= ?', [$since])->fetchColumn();
$searchMiss = (int)q('SELECT COUNT(*) FROM search_logs WHERE item_id IS NULL AND created_at >= ?', [$since])->fetchColumn();

// 기간별 신고 추이 (90일 이하: 일별/주별, 1년: 월별)
$fmt = $days <= 30 ? '%m/%d' : ($days <= 90 ? '%x-W%v' : '%Y-%m');
$trend = q("SELECT DATE_FORMAT(created_at, '$fmt') k, COUNT(*) n FROM reports WHERE created_at >= ? GROUP BY k ORDER BY MIN(created_at)", [$since])->fetchAll();
$maxTrend = max(1, ...array_map('intval', array_column($trend, 'n')) ?: [1]);

// 반복 신고 지점 (좌표 약 100m 격자)
$hotspots = q("SELECT ROUND(lat,3) la, ROUND(lng,3) lo, COUNT(*) n, MAX(address) addr, MAX(g.name) region
               FROM reports r JOIN regions g ON g.id=r.region_id WHERE lat IS NOT NULL AND r.created_at >= ?
               GROUP BY la, lo HAVING n >= 2 ORDER BY n DESC LIMIT 10", [$since])->fetchAll();
$hourly = q("SELECT HOUR(created_at) h, COUNT(*) n FROM reports WHERE created_at >= ? GROUP BY h", [$since])->fetchAll(PDO::FETCH_KEY_PAIR);
$maxHour = max(1, ...array_values($hourly) ?: [1]);

$bulkyRegion = q("SELECT g.name, COUNT(b.id) n, COALESCE(SUM(b.total_fee),0) fee FROM regions g
                  LEFT JOIN bulky_reservations b ON b.region_id=g.id AND b.status<>'canceled' AND b.created_at >= ?
                  GROUP BY g.id ORDER BY n DESC", [$since])->fetchAll();
require __DIR__ . '/../inc/header.php';
?>
<div class="row between"><h1>통계 리포트</h1>
  <form class="row"><select name="days" onchange="this.form.submit()" style="width:auto">
    <?php foreach ([7 => '최근 7일', 30 => '최근 30일', 90 => '최근 90일', 365 => '최근 1년'] as $k => $v): ?><option value="<?= $k ?>" <?= $k === $days ? 'selected' : '' ?>><?= $v ?></option><?php endforeach; ?>
  </select> <button type="button" class="btn btn-ghost btn-sm" onclick="print()">인쇄</button></form></div>

<div class="kpis">
  <div class="kpi"><b><?= number_format($totalReports) ?></b><span>무단투기 신고</span></div>
  <div class="kpi"><b><?= number_format($searchTotal) ?></b><span>품목 검색</span></div>
  <div class="kpi"><b><?= $searchTotal ? round(100 * $searchMiss / $searchTotal) : 0 ?>%</b><span>검색 실패율 (결과 없음)</span></div>
  <div class="kpi"><b><?= number_format(array_sum(array_column($bulkyRegion, 'n'))) ?></b><span>대형폐기물 예약</span></div>
</div>

<div class="card">
  <h2>지역별 신고 건수</h2>
  <div class="legend"><span><i style="background:#3b82f6"></i>접수</span><span><i style="background:#f59e0b"></i>처리 중</span><span><i style="background:var(--brand)"></i>완료</span></div>
  <div class="bars">
    <?php foreach ($byRegion as $r): ?>
      <div class="bar"><span class="lbl" title="<?= e($r['name']) ?>"><?= e($r['name']) ?></span>
        <div class="track" title="접수 <?= (int)$r['received'] ?> · 처리 중 <?= (int)$r['processing'] ?> · 완료 <?= (int)$r['done'] ?>">
          <div class="fill r" style="width:<?= 100 * (int)$r['received'] / $maxRegion ?>%"></div>
          <div class="fill p" style="width:<?= 100 * (int)$r['processing'] / $maxRegion ?>%"></div>
          <div class="fill" style="width:<?= 100 * (int)$r['done'] / $maxRegion ?>%"></div>
        </div><span class="v"><?= (int)$r['total'] ?></span></div>
    <?php endforeach; ?>
  </div>
  <div class="table-wrap" style="margin-top:12px"><table class="tbl">
    <tr><th>지역</th><th class="num">전체</th><th class="num">접수</th><th class="num">처리 중</th><th class="num">완료</th><th class="num">처리율</th><th class="num">평균 처리시간</th></tr>
    <?php foreach ($byRegion as $r): ?>
      <tr><td><?= e($r['name']) ?></td><td class="num"><?= (int)$r['total'] ?></td><td class="num"><?= (int)$r['received'] ?></td><td class="num"><?= (int)$r['processing'] ?></td>
        <td class="num"><?= (int)$r['done'] ?></td><td class="num"><?= $r['total'] ? round(100 * $r['done'] / $r['total']) . '%' : '-' ?></td>
        <td class="num"><?= $r['avg_hours'] !== null ? e($r['avg_hours']) . '시간' : '-' ?></td></tr>
    <?php endforeach; ?>
  </table></div>
</div>

<div class="grid-2">
  <div class="card">
    <h2>신고 추이</h2>
    <?php if (!$trend): ?><p class="muted">데이터 없음</p><?php else: ?>
    <div class="cols"><?php foreach ($trend as $t): ?>
      <div title="<?= e($t['k']) ?>: <?= $t['n'] ?>건"><span><?= $t['n'] ?></span><div class="c" style="height:<?= 100 * $t['n'] / $maxTrend ?>%"></div><span class="muted"><?= e(preg_replace('/^\d{4}-/', '', $t['k'])) ?></span></div>
    <?php endforeach; ?></div><?php endif; ?>
  </div>
  <div class="card">
    <h2>시간대별 신고</h2>
    <div class="cols"><?php for ($h = 0; $h < 24; $h++): $n = (int)($hourly[$h] ?? 0); ?>
      <div title="<?= $h ?>시: <?= $n ?>건"><div class="c" style="height:<?= 100 * $n / $maxHour ?>%;background:#64748b"></div><span class="muted"><?= $h % 3 === 0 ? $h : '' ?></span></div>
    <?php endfor; ?></div>
  </div>
</div>

<div class="grid-2">
  <div class="card">
    <h2>자주 찾는 품목 TOP 15</h2>
    <?php if (!$topItems): ?><p class="muted">데이터 없음</p><?php endif; ?>
    <div class="bars"><?php foreach ($topItems as $i => $t): ?>
      <div class="bar"><span class="lbl"><?= $i + 1 ?>. <?= e($t['name']) ?></span><div class="track"><div class="fill" style="width:<?= 100 * $t['n'] / $maxItem ?>%;background:<?= e($t['color']) ?>"></div></div><span class="v"><?= $t['n'] ?></span></div>
    <?php endforeach; ?></div>
  </div>
  <div class="card">
    <h2>분류별 검색</h2>
    <div class="bars"><?php foreach ($topCats as $t): ?>
      <div class="bar"><span class="lbl"><?= e($t['name']) ?></span><div class="track"><div class="fill" style="width:<?= 100 * $t['n'] / $maxCat ?>%;background:<?= e($t['color']) ?>"></div></div><span class="v"><?= $t['n'] ?></span></div>
    <?php endforeach; ?></div>
    <h2 style="margin-top:20px">결과 없는 검색어</h2>
    <?php if (!$missing): ?><p class="muted">없음</p><?php endif; ?>
    <div class="chips"><?php foreach ($missing as $m): ?><a class="chip" href="items.php?new=<?= urlencode($m['term']) ?>" title="품목으로 추가"><?= e($m['term']) ?> (<?= $m['n'] ?>)</a><?php endforeach; ?></div>
  </div>
</div>

<div class="grid-2">
  <div class="card">
    <h2>반복 신고 지점 (약 100m 단위)</h2>
    <p class="hint">같은 지점에 2회 이상 신고된 곳 — CCTV·안내판 설치, 집중 단속 후보</p>
    <?php if (!$hotspots): ?><p class="muted">없음</p><?php else: ?>
    <table class="tbl"><tr><th>위치</th><th>지역</th><th class="num">건수</th></tr>
      <?php foreach ($hotspots as $h): ?>
        <tr><td><a target="_blank" rel="noopener" href="https://www.openstreetmap.org/?mlat=<?= e($h['la']) ?>&mlon=<?= e($h['lo']) ?>#map=17/<?= e($h['la']) ?>/<?= e($h['lo']) ?>"><?= e($h['addr']) ?></a></td>
          <td class="small"><?= e($h['region']) ?></td><td class="num"><?= $h['n'] ?></td></tr>
      <?php endforeach; ?></table><?php endif; ?>
  </div>
  <div class="card">
    <h2>지역별 대형폐기물 예약</h2>
    <table class="tbl"><tr><th>지역</th><th class="num">건수</th><th class="num">수수료 합계</th></tr>
      <?php foreach ($bulkyRegion as $b): ?><tr><td><?= e($b['name']) ?></td><td class="num"><?= $b['n'] ?></td><td class="num"><?= won($b['fee']) ?></td></tr><?php endforeach; ?>
    </table>
  </div>
</div>
<?php require __DIR__ . '/../inc/footer.php'; ?>
