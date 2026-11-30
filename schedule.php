<?php
require __DIR__ . '/inc/bootstrap.php';
$title = '배출 일정';
$me = current_user();

if (is_post()) {
    csrf_check();
    $rid = (int)($_POST['region_id'] ?? 0);
    $valid = in_array($rid, array_map('intval', array_column(regions(), 'id')), true);
    if ($valid) {
        setcookie('region', (string)$rid, ['expires' => time() + 86400 * 365, 'path' => cfg('base') . '/', 'samesite' => 'Lax']);
        if ($me) {
            $notify = isset($_POST['notify']) ? 1 : 0;
            q('UPDATE users SET region_id=?, notify=? WHERE id=?', [$rid, $notify, $me['id']]);
            // 지역/설정이 바뀌었으면 오늘 생성된 '내일 일정' 알림을 다시 만들 수 있도록 삭제
            q("DELETE FROM notifications WHERE user_id=? AND ref_key LIKE 'schedule:%' AND is_read=0", [$me['id']]);
        }
        flash('ok', '지역 설정을 저장했습니다.');
    }
    redirect('schedule.php');
}

$rid = (int)($_GET['region'] ?? 0) ?: my_region_id();
$regionName = '';
foreach (regions() as $r) if ((int)$r['id'] === $rid) $regionName = $r['name'];

$week = array_fill(0, 7, []);
foreach (q('SELECT s.*, c.name AS cat, c.color FROM schedules s JOIN categories c ON c.id=s.category_id
            WHERE s.region_id=? ORDER BY c.sort', [$rid]) as $s) $week[(int)$s['weekday']][] = $s;
$todayW = (int)date('w');
$tomorrowW = ($todayW + 1) % 7;
require __DIR__ . '/inc/header.php';
?>
<h1>지역별 배출 일정</h1>

<div class="card">
  <form method="post" class="row">
    <?= csrf_field() ?>
    <label for="region" style="margin:0">내 지역</label>
    <select name="region_id" id="region" style="width:auto" onchange="location.href='?region=' + encodeURIComponent(this.value)">
      <?php foreach (regions() as $r): ?>
        <option value="<?= $r['id'] ?>" <?= (int)$r['id'] === $rid ? 'selected' : '' ?>><?= e($r['name']) ?></option>
      <?php endforeach; ?>
    </select>
    <?php if ($me): ?>
      <label style="margin:0;font-weight:400"><input type="checkbox" name="notify" <?= $me['notify'] ? 'checked' : '' ?>> 배출일 전날 알림 받기</label>
    <?php endif; ?>
    <button class="btn">저장</button>
    <button type="button" class="btn" data-ask-notify>브라우저 알림 허용</button>
  </form>
  <p class="hint">지역을 고르면 해당 지역 일정이 바로 표시됩니다. <b>저장</b>을 누르면 내 지역으로 기억해 다음에도 이 지역이 먼저 보입니다.</p>
  <p class="hint"><?= $me ? '알림은 배출일 전날 사이트 상단 🔔 및 브라우저 알림으로 전달됩니다.' : '<a href="' . url('login.php') . '">로그인</a>하면 배출일 전날 알림을 받을 수 있어요.' ?></p>
</div>

<?php if ($week[$tomorrowW]): ?>
  <div class="banner">
    <b>내일(<?= WEEKDAYS[$tomorrowW] ?>) 배출 품목</b>
    <div class="row" style="margin-top:6px"><?php foreach ($week[$tomorrowW] as $s) echo cat_badge($s['cat'], $s['color']); ?></div>
    <p class="hint">배출 시간: <b><?= substr($week[$tomorrowW][0]['time_from'], 0, 5) ?> ~ <?= substr($week[$tomorrowW][0]['time_to'], 0, 5) ?></b>에 내놓아 주세요.</p>
  </div>
<?php endif; ?>

<h2><?= e($regionName) ?> 주간 일정</h2>
<div class="week">
  <?php for ($i = 0; $i < 7; $i++): $w = ($todayW + $i) % 7; ?>
    <div class="day <?= $i === 0 ? 'today' : ($i === 1 ? 'tomorrow' : '') ?>">
      <h4><?= WEEKDAYS[$w] ?>요일 <?= $i === 0 ? '<span class="muted small">오늘</span>' : ($i === 1 ? '<span class="muted small">내일</span>' : '') ?></h4>
      <?php if (!$week[$w]): ?><span class="muted small">수거 없음</span><?php endif; ?>
      <?php foreach ($week[$w] as $s): ?>
        <span title="<?= e(substr($s['time_from'], 0, 5) . '~' . substr($s['time_to'], 0, 5) . ($s['note'] ? ' · ' . $s['note'] : '')) ?>"><?= cat_badge($s['cat'], $s['color']) ?></span>
      <?php endforeach; ?>
    </div>
  <?php endfor; ?>
</div>
<p class="hint">배지에 마우스를 올리면 배출 시간과 참고사항을 볼 수 있습니다. 명절·공휴일에는 일정이 바뀔 수 있습니다.</p>
<?php require __DIR__ . '/inc/footer.php'; ?>
