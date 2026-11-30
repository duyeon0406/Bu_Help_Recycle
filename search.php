<?php
require __DIR__ . '/inc/bootstrap.php';
$title = '분리배출 검색';
$term = trim(mb_substr((string)($_GET['q'] ?? ''), 0, 60));
$catId = (int)($_GET['cat'] ?? 0);
$results = [];
$catName = null;

$base = 'SELECT i.*, c.name AS cat, c.color FROM items i JOIN categories c ON c.id=i.category_id';
if ($term !== '') {
    $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $term) . '%';
    $nospace = '%' . str_replace(['\\', '%', '_', ' '], ['\\\\', '\%', '\_', ''], $term) . '%';
    $results = q("$base
        WHERE i.name LIKE :l1 OR REPLACE(i.name,' ','') LIKE :ns OR i.name_en LIKE :l2 OR i.aliases LIKE :l3 OR c.name LIKE :l4
        ORDER BY (i.name = :t) DESC, (i.name LIKE :p) DESC, (i.name LIKE :l5) DESC, i.name
        LIMIT 30", ['l1' => $like, 'l2' => $like, 'l3' => $like, 'l4' => $like, 'l5' => $like, 'ns' => $nospace, 't' => $term, 'p' => $term . '%'])->fetchAll();

    // 검색 로그 (통계용) — 결과 없음도 기록해 관리자가 품목을 보강할 수 있게 함
    q('INSERT INTO search_logs(term, item_id, user_id, region_id) VALUES(?,?,?,?)', [
        mb_strtolower($term), $results[0]['id'] ?? null, current_user()['id'] ?? null, my_region_id(),
    ]);
} elseif ($catId) {
    $catName = q('SELECT name FROM categories WHERE id=?', [$catId])->fetchColumn();
    $results = q("$base WHERE i.category_id=? ORDER BY i.name", [$catId])->fetchAll();
}

// 오늘 기준 해당 분류의 다음 배출 요일 (내 지역)
$rid = my_region_id();
$nextDay = function (int $categoryId) use ($rid): ?string {
    if (!$rid) return null;
    static $map = null;
    if ($map === null) {
        $map = [];
        foreach (q('SELECT category_id, weekday FROM schedules WHERE region_id=?', [$rid]) as $r) $map[$r['category_id']][] = (int)$r['weekday'];
    }
    if (empty($map[$categoryId])) return null;
    $w = (int)date('w');
    for ($i = 0; $i < 7; $i++) {
        if (in_array(($w + $i) % 7, $map[$categoryId], true)) {
            return $i === 0 ? '오늘' : ($i === 1 ? '내일' : WEEKDAYS[($w + $i) % 7] . '요일');
        }
    }
    return null;
};
require __DIR__ . '/inc/header.php';
?>
<h1>분리배출 검색</h1>
<form class="searchbar" style="margin-bottom:16px">
  <input type="search" name="q" value="<?= e($term) ?>" placeholder="품목 이름 (예: 우유팩, 아이스팩, battery)" style="border:1px solid var(--line)" required>
  <button class="btn">검색</button>
</form>

<?php if ($term !== '' || $catId): ?>
  <p class="muted"><?= $term !== '' ? '“' . e($term) . '” 검색 결과' : e($catName) . ' 분류' ?> <?= count($results) ?>건</p>
  <?php if (!$results): ?>
    <div class="card empty">
      <p>찾는 품목이 없어요. 다른 이름으로 검색해 보세요.</p>
      <p class="hint">검색어는 관리자에게 전달되어 품목 정보 보강에 활용됩니다.</p>
    </div>
  <?php endif; ?>
  <?php foreach ($results as $it): $nd = $nextDay((int)$it['category_id']); ?>
    <article class="card item" style="--c:<?= e($it['color']) ?>">
      <h3><?= e($it['name']) ?> <?php if ($it['name_en']): ?><span class="en"><?= e($it['name_en']) ?></span><?php endif; ?>
        <?= cat_badge($it['cat'], $it['color']) ?></h3>
      <p style="margin:0"><?= $it['recyclable'] ? '<span class="yes">재활용 가능</span>' : '<span class="no">재활용 불가</span>' ?>
        <?php if ($nd): ?> · <span class="muted">우리 지역 다음 배출: <b><?= e($nd) ?></b></span><?php endif; ?></p>
      <p><?= nl2br(e($it['method'])) ?></p>
      <?php if ($it['caution']): ?><div class="caution">⚠ <?= nl2br(e($it['caution'])) ?></div><?php endif; ?>
      <?php if ($it['cat'] === '대형폐기물'): ?><p><a class="btn btn-sm" href="<?= url('bulky.php') ?>">대형폐기물 수거 예약하기</a></p><?php endif; ?>
    </article>
  <?php endforeach; ?>
<?php else: ?>
  <div class="card">
    <h2>분류별로 보기</h2>
    <div class="row">
      <?php foreach (q('SELECT * FROM categories ORDER BY sort') as $c): ?>
        <a href="?cat=<?= $c['id'] ?>" style="text-decoration:none"><?= cat_badge($c['name'], $c['color']) ?></a>
      <?php endforeach; ?>
    </div>
  </div>
<?php endif; ?>
<?php require __DIR__ . '/inc/footer.php'; ?>
