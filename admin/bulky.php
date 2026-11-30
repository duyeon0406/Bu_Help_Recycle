<?php
require __DIR__ . '/../inc/bootstrap.php';
require __DIR__ . '/../inc/bulky.php';
$title = '대형폐기물 관리';
require_admin();
$date = (string)($_GET['date'] ?? $_POST['date'] ?? date('Y-m-d', strtotime('+1 day')));
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) $date = date('Y-m-d');
$region = (int)($_GET['region'] ?? $_POST['region'] ?? 0);
$back = 'admin/bulky.php?' . http_build_query(['date' => $date, 'region' => $region]);

if (is_post()) {
    csrf_check();
    $a = $_POST['action'] ?? '';
    if ($a === 'collected') {
        q("UPDATE bulky_reservations SET status='collected' WHERE id=? AND status='reserved'", [(int)$_POST['id']]);
        flash('ok', '수거 완료 처리했습니다.');
    } elseif ($a === 'cancel') {
        $r = q('SELECT user_id, code FROM bulky_reservations WHERE id=?', [(int)$_POST['id']])->fetch();
        if ($r && bulky_cancel((int)$_POST['id'])) {
            notify((int)$r['user_id'], 'bulkycancel:' . $r['code'], "대형폐기물 예약 {$r['code']} 이(가) 관리자에 의해 취소되었습니다.", 'bulky.php');
            flash('ok', '예약을 취소했습니다.');
        }
    } elseif ($a === 'capacity') {
        $rid = (int)$_POST['cap_region'];
        $cap = max(0, (int)$_POST['capacity']);
        // 이미 예약된 수보다 줄일 수는 있지만(추가 예약만 막힘), 기존 예약은 유지된다
        q('INSERT INTO bulky_capacity(region_id, pickup_date, capacity, booked) VALUES(?,?,?,0) ON DUPLICATE KEY UPDATE capacity=VALUES(capacity)',
            [$rid, (string)$_POST['cap_date'], $cap]);
        flash('ok', '수거 가능 건수를 변경했습니다. (0 = 해당 날짜 예약 마감)');
    } elseif ($a === 'item_save') {
        $name = trim((string)$_POST['name']); $fee = (int)$_POST['fee'];
        if ($name === '' || $fee < 0) flash('error', '품목명과 수수료를 확인하세요.');
        elseif ((int)($_POST['id'] ?? 0)) q('UPDATE bulky_items SET name=?, spec=?, fee=?, active=? WHERE id=?', [$name, trim((string)$_POST['spec']), $fee, isset($_POST['active']) ? 1 : 0, (int)$_POST['id']]);
        else q('INSERT INTO bulky_items(name, spec, fee) VALUES(?,?,?)', [$name, trim((string)$_POST['spec']), $fee]);
    }
    redirect($back . (($a === 'item_save') ? '#fees' : ''));
}

$p = [$date]; $w = 'b.pickup_date=?';
if ($region) { $w .= ' AND b.region_id=?'; $p[] = $region; }
$rows = q("SELECT b.*, g.name AS region_name, u.name AS user_name,
             GROUP_CONCAT(CONCAT(i.item_name, ' ×', i.qty) SEPARATOR ', ') AS items
           FROM bulky_reservations b JOIN regions g ON g.id=b.region_id JOIN users u ON u.id=b.user_id
           JOIN bulky_reservation_items i ON i.reservation_id=b.id
           WHERE $w GROUP BY b.id ORDER BY g.name, b.id", $p)->fetchAll();
$caps = q('SELECT g.id AS rid, g.name, g.bulky_daily_cap, c.capacity, c.booked FROM regions g LEFT JOIN bulky_capacity c ON c.region_id=g.id AND c.pickup_date=? ORDER BY g.name', [$date])->fetchAll();
$upcoming = q("SELECT pickup_date, COUNT(*) n, SUM(total_fee) fee FROM bulky_reservations WHERE status='reserved' AND pickup_date >= CURDATE()
               GROUP BY pickup_date ORDER BY pickup_date LIMIT 14")->fetchAll();
$items = q('SELECT * FROM bulky_items ORDER BY name, fee')->fetchAll();
require __DIR__ . '/../inc/header.php';
?>
<h1>대형폐기물 수거 관리</h1>
<form class="card row">
  <label style="margin:0">수거일</label><input type="date" name="date" value="<?= e($date) ?>" style="width:auto">
  <select name="region" style="width:auto"><option value="0">전체 지역</option>
    <?php foreach (regions() as $g): ?><option value="<?= $g['id'] ?>" <?= $region === (int)$g['id'] ? 'selected' : '' ?>><?= e($g['name']) ?></option><?php endforeach; ?></select>
  <button class="btn">조회</button>
  <span class="muted small">다가오는 수거:
    <?php foreach ($upcoming as $u): ?><a href="?date=<?= $u['pickup_date'] ?>"><?= date('n/j', strtotime($u['pickup_date'])) ?>(<?= $u['n'] ?>)</a> <?php endforeach; ?>
  </span>
</form>

<div class="card table-wrap">
  <h2><?= e($date) ?> 수거 목록 (<?= count($rows) ?>건)</h2>
  <table class="tbl">
    <tr><th>예약번호</th><th>지역</th><th>배출 장소</th><th>품목</th><th>신청자</th><th class="num">수수료</th><th>상태</th><th></th></tr>
    <?php foreach ($rows as $b): ?>
      <tr><td><?= e($b['code']) ?></td><td class="small"><?= e($b['region_name']) ?></td><td><?= e($b['address']) ?></td>
        <td class="small"><?= e($b['items']) ?></td><td class="small"><?= e($b['user_name']) ?><br><?= e($b['phone']) ?></td>
        <td class="num"><?= won($b['total_fee']) ?></td><td><span class="st st-<?= $b['status'] ?>"><?= BULKY_STATUS[$b['status']] ?></span></td>
        <td class="row"><?php if ($b['status'] === 'reserved'): ?>
          <form method="post"><?= csrf_field() ?><input type="hidden" name="date" value="<?= e($date) ?>"><input type="hidden" name="region" value="<?= $region ?>"><input type="hidden" name="action" value="collected"><input type="hidden" name="id" value="<?= $b['id'] ?>"><button class="btn btn-sm">수거완료</button></form>
          <form method="post" data-confirm="예약을 취소할까요? 신청자에게 알림이 갑니다."><?= csrf_field() ?><input type="hidden" name="date" value="<?= e($date) ?>"><input type="hidden" name="region" value="<?= $region ?>"><input type="hidden" name="action" value="cancel"><input type="hidden" name="id" value="<?= $b['id'] ?>"><button class="btn btn-sm btn-danger">취소</button></form>
        <?php endif; ?></td></tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="8" class="empty">예약이 없습니다.</td></tr><?php endif; ?>
  </table>
</div>

<div class="grid-2">
  <div class="card">
    <h2><?= e($date) ?> 지역별 수거 가능 건수</h2>
    <table class="tbl">
      <tr><th>지역</th><th class="num">예약</th><th>가능 건수</th></tr>
      <?php foreach ($caps as $c): ?>
        <tr><td><?= e($c['name']) ?></td><td class="num"><?= (int)$c['booked'] ?></td>
          <td><form method="post" class="row"><?= csrf_field() ?><input type="hidden" name="action" value="capacity"><input type="hidden" name="date" value="<?= e($date) ?>"><input type="hidden" name="region" value="<?= $region ?>">
            <input type="hidden" name="cap_region" value="<?= $c['rid'] ?>"><input type="hidden" name="cap_date" value="<?= e($date) ?>">
            <input type="number" name="capacity" min="0" value="<?= (int)($c['capacity'] ?? $c['bulky_daily_cap']) ?>" style="width:80px"><button class="btn btn-sm btn-ghost">변경</button></form></td></tr>
      <?php endforeach; ?>
    </table>
    <p class="hint">0으로 설정하면 해당 날짜 예약이 마감됩니다. 기본값은 수거 일정 관리 › 지역 설정에서 변경합니다.</p>
  </div>
  <div class="card" id="fees">
    <h2>품목별 수수료</h2>
    <div class="table-wrap"><table class="tbl">
      <tr><th>품목</th><th>규격</th><th>수수료</th><th>사용</th><th></th></tr>
      <?php foreach ($items as $it): $f = 'fi' . $it['id']; ?>
        <tr><td><input form="<?= $f ?>" type="text" name="name" value="<?= e($it['name']) ?>" required></td><td><input form="<?= $f ?>" type="text" name="spec" value="<?= e($it['spec']) ?>"></td>
          <td><input form="<?= $f ?>" type="number" name="fee" min="0" step="500" value="<?= (int)$it['fee'] ?>" style="width:90px"></td>
          <td><input form="<?= $f ?>" type="checkbox" name="active" <?= $it['active'] ? 'checked' : '' ?>></td>
          <td><form method="post" id="<?= $f ?>"><?= csrf_field() ?><input type="hidden" name="action" value="item_save"><input type="hidden" name="id" value="<?= $it['id'] ?>"><input type="hidden" name="date" value="<?= e($date) ?>"><button class="btn btn-sm btn-ghost">저장</button></form></td></tr>
      <?php endforeach; ?>
      <tr><td><input form="fnew" type="text" name="name" placeholder="새 품목" required></td><td><input form="fnew" type="text" name="spec" placeholder="규격"></td>
        <td><input form="fnew" type="number" name="fee" min="0" step="500" value="3000" style="width:90px"></td><td></td>
        <td><form method="post" id="fnew"><?= csrf_field() ?><input type="hidden" name="action" value="item_save"><input type="hidden" name="date" value="<?= e($date) ?>"><button class="btn btn-sm">추가</button></form></td></tr>
    </table></div>
    <p class="hint">수수료를 바꿔도 이미 접수된 예약 금액은 변하지 않습니다.</p>
  </div>
</div>
<?php require __DIR__ . '/../inc/footer.php'; ?>
