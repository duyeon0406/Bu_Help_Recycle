<?php
require __DIR__ . '/inc/bootstrap.php';
$title = '';
$rid = my_region_id();
$today = new DateTimeImmutable('today');
$tomorrow = $today->modify('+1 day');
$todayRows = $rid ? schedule_for($rid, (int)$today->format('w')) : [];
$tomorrowRows = $rid ? schedule_for($rid, (int)$tomorrow->format('w')) : [];
$regionName = '';
foreach (regions() as $r) if ((int)$r['id'] === $rid) $regionName = $r['name'];

$popular = q("SELECT i.id, i.name, COUNT(*) n FROM search_logs l JOIN items i ON i.id=l.item_id
              WHERE l.created_at >= NOW() - INTERVAL 30 DAY GROUP BY i.id ORDER BY n DESC LIMIT 8")->fetchAll();
if (!$popular) $popular = q('SELECT id, name FROM items ORDER BY RAND() LIMIT 8')->fetchAll();
$cats = q('SELECT * FROM categories ORDER BY sort')->fetchAll();
require __DIR__ . '/inc/header.php';
?>
<section class="hero">
  <h1>이거, 어디에 버려야 하지?</h1>
  <p>품목 이름을 검색하면 올바른 분리배출 방법을 알려드려요. (영어 검색도 가능 · English supported)</p>
  <form class="searchbar" action="<?= url('search.php') ?>">
    <input type="search" name="q" placeholder="예: 택배 상자, 컵라면 용기, 건전지" required autofocus>
    <button class="btn">검색</button>
  </form>
  <div class="chips">
    <?php foreach ($popular as $p): ?><a class="chip" href="<?= url('search.php?q=' . urlencode($p['name'])) ?>"><?= e($p['name']) ?></a><?php endforeach; ?>
  </div>
</section>

<div class="grid">
  <div class="card">
    <div class="row between"><h2>오늘 배출 (<?= $today->format('n/j') ?> <?= WEEKDAYS[(int)$today->format('w')] ?>)</h2>
      <a class="small" href="<?= url('schedule.php') ?>"><?= e($regionName) ?> ›</a></div>
    <?php if ($todayRows): ?>
      <div class="row"><?php foreach ($todayRows as $s) echo cat_badge($s['cat'], $s['color']); ?></div>
      <p class="hint">배출 시간 <?= substr($todayRows[0]['time_from'], 0, 5) ?> ~ <?= substr($todayRows[0]['time_to'], 0, 5) ?></p>
    <?php else: ?><p class="muted">오늘은 배출일이 아닙니다.</p><?php endif; ?>
  </div>
  <div class="card">
    <h2>내일 배출 (<?= $tomorrow->format('n/j') ?> <?= WEEKDAYS[(int)$tomorrow->format('w')] ?>)</h2>
    <?php if ($tomorrowRows): ?>
      <div class="row"><?php foreach ($tomorrowRows as $s) echo cat_badge($s['cat'], $s['color']); ?></div>
    <?php else: ?><p class="muted">내일은 배출일이 아닙니다.</p><?php endif; ?>
  </div>
  <div class="card">
    <h2>바로가기</h2>
    <p><a class="btn" href="<?= url('report.php') ?>">무단투기 신고</a> <a class="btn btn-ghost" href="<?= url('bulky.php') ?>">대형폐기물 예약</a></p>
    <p class="hint">신고 처리 상태와 예약 내역은 <a href="<?= url('mypage.php') ?>">마이페이지</a>에서 확인할 수 있어요.</p>
  </div>
</div>

<div class="card">
  <h2>분류별로 보기</h2>
  <div class="row">
    <?php foreach ($cats as $c): ?><a href="<?= url('search.php?cat=' . $c['id']) ?>" style="text-decoration:none"><?= cat_badge($c['name'], $c['color']) ?></a><?php endforeach; ?>
  </div>
</div>
<?php require __DIR__ . '/inc/footer.php'; ?>
