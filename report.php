<?php
require __DIR__ . '/inc/bootstrap.php';
$title = '무단투기 신고';
$me = require_login();
$err = null;
$old = ['region_id' => $me['region_id'], 'address' => '', 'description' => '', 'lat' => '', 'lng' => ''];

if (is_post()) {
    csrf_check();
    $old = array_merge($old, array_intersect_key($_POST, $old));
    $rid = (int)$old['region_id'];
    $address = trim((string)$old['address']);
    $desc = trim((string)$old['description']);
    $lat = is_numeric($old['lat']) && abs((float)$old['lat']) <= 90 ? (float)$old['lat'] : null;
    $lng = is_numeric($old['lng']) && abs((float)$old['lng']) <= 180 ? (float)$old['lng'] : null;

    if (!in_array($rid, array_map('intval', array_column(regions(), 'id')), true)) $err = '지역을 선택하세요.';
    elseif (mb_strlen($address) < 3 || mb_strlen($address) > 200) $err = '위치(주소)를 3~200자로 입력하세요.';
    elseif (mb_strlen($desc) < 5 || mb_strlen($desc) > 2000) $err = '신고 내용을 5자 이상 입력하세요.';
    elseif (!once_consume()) { flash('info', '이미 접수된 신고입니다.'); redirect('mypage.php'); }

    if (!$err) {
        try {
            $photo = save_upload_image($_FILES['photo'] ?? []);
            db()->beginTransaction();
            q('INSERT INTO reports(user_id, region_id, address, lat, lng, description, photo) VALUES(?,?,?,?,?,?,?)',
                [$me['id'], $rid, $address, $lat, $lng, $desc, $photo]);
            $id = (int)db()->lastInsertId();
            q("INSERT INTO report_logs(report_id, status, memo) VALUES(?, 'received', '신고 접수')", [$id]);
            db()->commit();
            flash('ok', "신고가 접수되었습니다. (접수번호 #$id) 처리 상태는 이 페이지에서 확인할 수 있습니다.");
            redirect('report_view.php?id=' . $id);
        } catch (RuntimeException $ex) {
            if (db()->inTransaction()) db()->rollBack();
            $err = $ex->getMessage();
        }
    }
}

$mine = q('SELECT r.*, g.name AS region_name FROM reports r JOIN regions g ON g.id=r.region_id WHERE r.user_id=? ORDER BY r.id DESC LIMIT 10', [$me['id']])->fetchAll();
require __DIR__ . '/inc/header.php';
?>
<h1>무단투기 신고</h1>
<div class="grid-2">
  <div class="card">
    <?php if ($err): ?><div class="flash flash-error"><?= e($err) ?></div><?php endif; ?>
    <form method="post" enctype="multipart/form-data">
      <?= csrf_field() ?><?= once_field() ?>
      <label>지역</label>
      <select name="region_id" required>
        <option value="">선택</option>
        <?php foreach (regions() as $r): ?>
          <option value="<?= $r['id'] ?>" <?= (int)$r['id'] === (int)$old['region_id'] ? 'selected' : '' ?>><?= e($r['name']) ?></option>
        <?php endforeach; ?>
      </select>
      <label>위치</label>
      <input type="text" name="address" value="<?= e($old['address']) ?>" placeholder="예: 안서동 123-4 원룸 앞 전봇대" required maxlength="200">
      <div class="row" style="margin-top:6px">
        <button type="button" class="btn btn-sm" data-geo>📍 현재 위치 첨부</button>
        <span id="geo-status" class="hint" style="margin:0"><?= $old['lat'] ? '좌표 입력됨' : '' ?></span>
      </div>
      <input type="hidden" name="lat" value="<?= e($old['lat']) ?>"><input type="hidden" name="lng" value="<?= e($old['lng']) ?>">
      <label>신고 내용</label>
      <textarea name="description" required maxlength="2000" placeholder="무엇이 언제부터 버려져 있는지 적어 주세요. (예: 종량제봉투 없이 쓰레기 5봉지, 3일째 방치)"><?= e($old['description']) ?></textarea>
      <label>사진 (선택, 5MB 이하)</label>
      <input type="file" name="photo" accept="image/*">
      <p class="hint">사진에 사람의 얼굴이나 차량 번호가 나오지 않게 주의해 주세요.</p>
      <p><button class="btn">신고 접수</button></p>
    </form>
  </div>
  <div class="card">
    <div class="row between"><h2>내 신고 내역</h2><a class="small" href="<?= url('reports.php') ?>">전체 신고 현황 ›</a></div>
    <?php if (!$mine): ?><p class="muted">아직 신고 내역이 없습니다.</p><?php endif; ?>
    <?php foreach ($mine as $r): ?>
      <p style="border-bottom:1px solid var(--line);padding-bottom:10px">
        <a href="<?= url('report_view.php?id=' . $r['id']) ?>"><b>#<?= $r['id'] ?></b> <?= e(mb_strimwidth($r['address'], 0, 40, '…')) ?></a><br>
        <span class="st st-<?= $r['status'] ?>"><?= REPORT_STATUS[$r['status']] ?></span>
        <span class="muted small"><?= e($r['region_name']) ?> · <?= substr($r['created_at'], 0, 16) ?></span>
      </p>
    <?php endforeach; ?>
  </div>
</div>
<?php require __DIR__ . '/inc/footer.php'; ?>
