<?php
require __DIR__ . '/../inc/bootstrap.php';
$title = '수거 일정 관리';
require_admin();
$rid = (int)($_GET['region'] ?? $_POST['region'] ?? 0) ?: (int)(regions()[0]['id'] ?? 0);

if (is_post()) {
    csrf_check();
    $a = $_POST['action'] ?? '';
    try {
        if ($a === 'add') {
            $days = array_map('intval', (array)($_POST['weekday'] ?? []));
            $cat = (int)$_POST['category_id'];
            $from = (string)$_POST['time_from']; $to = (string)$_POST['time_to'];
            if (!$days || !preg_match('/^\d{2}:\d{2}$/', $from) || !preg_match('/^\d{2}:\d{2}$/', $to)) throw new RuntimeException('요일과 시간을 확인하세요.');
            $st = db()->prepare('INSERT INTO schedules(region_id, weekday, category_id, time_from, time_to, note) VALUES(?,?,?,?,?,?)
                                 ON DUPLICATE KEY UPDATE time_from=VALUES(time_from), time_to=VALUES(time_to), note=VALUES(note)');
            foreach ($days as $d) if ($d >= 0 && $d <= 6) $st->execute([$rid, $d, $cat, $from, $to, trim((string)$_POST['note']) ?: null]);
            flash('ok', '일정을 저장했습니다.');
        } elseif ($a === 'delete') {
            q('DELETE FROM schedules WHERE id=? AND region_id=?', [(int)$_POST['id'], $rid]);
            flash('ok', '삭제했습니다.');
        } elseif ($a === 'region_add') {
            $name = trim((string)$_POST['name']);
            if (mb_strlen($name) < 2) throw new RuntimeException('지역 이름을 입력하세요.');
            q('INSERT INTO regions(name, bulky_daily_cap) VALUES(?,?)', [$name, max(0, (int)$_POST['cap'])]);
            $rid = (int)db()->lastInsertId();
            flash('ok', '지역을 추가했습니다.');
        } elseif ($a === 'region_cap') {
            q('UPDATE regions SET bulky_daily_cap=? WHERE id=?', [max(0, (int)$_POST['cap']), $rid]);
            flash('ok', '대형폐기물 일일 수거 가능 건수를 변경했습니다. (이미 생성된 날짜는 대형폐기물 관리에서 개별 조정)');
        }
    } catch (PDOException $e) {
        flash('error', $e->getCode() === '23000' ? '이미 존재하는 항목입니다.' : '저장 중 오류가 발생했습니다.');
    } catch (RuntimeException $e) {
        flash('error', $e->getMessage());
    }
    redirect('admin/schedules.php?region=' . $rid);
}

$region = q('SELECT * FROM regions WHERE id=?', [$rid])->fetch();
$cats = q('SELECT * FROM categories ORDER BY sort')->fetchAll();
$week = array_fill(0, 7, []);
foreach (q('SELECT s.*, c.name AS cat, c.color FROM schedules s JOIN categories c ON c.id=s.category_id WHERE s.region_id=? ORDER BY c.sort', [$rid]) as $s)
    $week[(int)$s['weekday']][] = $s;
require __DIR__ . '/../inc/header.php';
?>
<h1>수거 일정 관리</h1>
<form class="card row">
  <label style="margin:0">지역</label>
  <select name="region" style="width:auto" onchange="this.form.submit()">
    <?php foreach (regions() as $g): ?><option value="<?= $g['id'] ?>" <?= (int)$g['id'] === $rid ? 'selected' : '' ?>><?= e($g['name']) ?></option><?php endforeach; ?>
  </select>
</form>

<?php if ($region): ?>
<div class="card table-wrap">
  <h2><?= e($region['name']) ?> 요일별 일정</h2>
  <table class="tbl">
    <tr><th>요일</th><th>배출 품목</th></tr>
    <?php foreach ([1, 2, 3, 4, 5, 6, 0] as $d): ?>
      <tr class="<?= (int)date('w') === $d ? 'today' : '' ?>"><th><?= WEEKDAYS[$d] ?></th><td>
        <?php foreach ($week[$d] as $s): ?>
          <form method="post" class="inline" data-confirm="<?= e(WEEKDAYS[$d] . '요일 ' . $s['cat']) ?> 일정을 삭제할까요?">
            <?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="region" value="<?= $rid ?>"><input type="hidden" name="id" value="<?= $s['id'] ?>">
            <span title="<?= e(substr($s['time_from'], 0, 5) . '~' . substr($s['time_to'], 0, 5) . ' ' . $s['note']) ?>"><?= cat_badge($s['cat'], $s['color']) ?></span><button class="btn-sm" style="border:0;background:none;color:var(--danger);cursor:pointer" title="삭제">✕</button>
          </form>
        <?php endforeach; ?>
        <?php if (!$week[$d]): ?><span class="muted small">수거 없음</span><?php endif; ?>
      </td></tr>
    <?php endforeach; ?>
  </table>
</div>

<div class="grid-2">
  <div class="card">
    <h2>일정 추가 / 수정</h2>
    <form method="post">
      <?= csrf_field() ?><input type="hidden" name="action" value="add"><input type="hidden" name="region" value="<?= $rid ?>">
      <label>요일 (여러 개 선택 가능)</label>
      <div class="row"><?php foreach ([1, 2, 3, 4, 5, 6, 0] as $d): ?><label style="font-weight:400;margin:0"><input type="checkbox" name="weekday[]" value="<?= $d ?>"> <?= WEEKDAYS[$d] ?></label><?php endforeach; ?></div>
      <label>분류</label>
      <select name="category_id"><?php foreach ($cats as $c): ?><option value="<?= $c['id'] ?>"><?= e($c['name']) ?></option><?php endforeach; ?></select>
      <div class="row"><div><label>시작</label><input type="time" name="time_from" value="18:00"></div><div><label>종료</label><input type="time" name="time_to" value="23:59"></div></div>
      <label>참고사항</label><input type="text" name="note" maxlength="200" placeholder="예: 투명 봉투에 담아 배출">
      <p class="hint">같은 요일·분류가 이미 있으면 시간과 참고사항이 수정됩니다.</p>
      <p><button class="btn">저장</button></p>
    </form>
  </div>
  <div class="card">
    <h2>지역 설정</h2>
    <form method="post" class="row">
      <?= csrf_field() ?><input type="hidden" name="action" value="region_cap"><input type="hidden" name="region" value="<?= $rid ?>">
      <label style="margin:0">대형폐기물 일일 수거 가능 건수</label>
      <input type="number" name="cap" min="0" value="<?= (int)$region['bulky_daily_cap'] ?>" style="width:90px">
      <button class="btn btn-ghost">변경</button>
    </form>
    <h2 style="margin-top:24px">새 지역 추가</h2>
    <form method="post">
      <?= csrf_field() ?><input type="hidden" name="action" value="region_add">
      <label>지역 이름</label><input type="text" name="name" placeholder="예: 충청남도 천안시 동남구 신방동" required>
      <label>대형폐기물 일일 수거 가능 건수</label><input type="number" name="cap" min="0" value="10">
      <p><button class="btn btn-ghost">지역 추가</button></p>
    </form>
  </div>
</div>
<?php endif; ?>
<?php require __DIR__ . '/../inc/footer.php'; ?>
