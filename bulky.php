<?php
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/bulky.php';
$title = '대형폐기물 수거 예약';
$me = require_login();
$err = null;
$old = ['region_id' => (string)$me['region_id'], 'pickup_date' => '', 'address' => '', 'phone' => '', 'qty' => []];

if (is_post()) {
    csrf_check();
    if (($_POST['action'] ?? '') === 'cancel') {
        $ok = bulky_cancel((int)$_POST['id'], (int)$me['id']);
        flash($ok ? 'ok' : 'error', $ok ? '예약을 취소했습니다.' : '취소할 수 없는 예약입니다.');
        redirect('bulky.php');
    }
    $old = array_merge($old, array_intersect_key($_POST, $old));
    $address = trim((string)$old['address']);
    $phone = preg_replace('/[^0-9-]/', '', (string)$old['phone']);
    $rid = (int)$old['region_id'];
    if (!in_array($rid, array_map('intval', array_column(regions(), 'id')), true)) $err = '지역을 선택하세요.';
    elseif (mb_strlen($address) < 3) $err = '배출 장소(주소)를 입력하세요.';
    elseif (!preg_match('/^0\d{1,2}-?\d{3,4}-?\d{4}$/', $phone)) $err = '연락처를 정확히 입력하세요. (예: 010-1234-5678)';
    elseif (!once_consume()) { flash('info', '이미 처리된 요청입니다.'); redirect('bulky.php'); }
    else {
        try {
            $res = bulky_reserve((int)$me['id'], $rid, (string)$old['pickup_date'], $address, $phone, (array)$old['qty']);
            flash('ok', "예약 완료! 예약번호 {$res['code']} · 수수료 " . won($res['total']) . ' · 수거 전날 알림을 보내드립니다.');
            redirect('bulky_view.php?id=' . $res['id']);
        } catch (RuntimeException $ex) {
            $err = $ex->getMessage();
        }
    }
}

$items = bulky_items_active();
$rid = is_post() ? (int)$old['region_id'] : ((int)($_GET['region'] ?? 0) ?: (int)($me['region_id'] ?: my_region_id()));
$from = (new DateTimeImmutable('tomorrow'))->format('Y-m-d');
$to = (new DateTimeImmutable('tomorrow'))->modify('+' . ((int)cfg('bulky_max_days') - 1) . ' days')->format('Y-m-d');
[$remain, $defCap] = bulky_remaining($rid, $from, $to);

$mine = q("SELECT b.*, g.name AS region_name, GROUP_CONCAT(CONCAT(i.item_name, ' ×', i.qty) SEPARATOR ', ') AS items
           FROM bulky_reservations b JOIN regions g ON g.id=b.region_id JOIN bulky_reservation_items i ON i.reservation_id=b.id
           WHERE b.user_id=? GROUP BY b.id ORDER BY b.pickup_date DESC LIMIT 20", [$me['id']])->fetchAll();
require __DIR__ . '/inc/header.php';
?>
<div class="row between"><h1>대형폐기물 수거 예약</h1><a class="btn btn-sm" href="<?= url('bulky_view.php') ?>">예약 확인 ›</a></div>
<?php if ($err): ?><div class="flash flash-error"><?= e($err) ?></div><?php endif; ?>
<form method="post" id="bulky-form" class="grid-2">
  <?= csrf_field() ?><?= once_field() ?>
  <div class="card">
    <h2>1. 품목 선택 · 수수료 계산</h2>
    <div class="table-wrap"><table class="tbl">
      <tr><th>품목</th><th>규격</th><th class="num">수수료</th><th>수량</th><th class="num">소계</th></tr>
      <?php foreach ($items as $b): ?>
        <tr><td><?= e($b['name']) ?></td><td class="small"><?= e($b['spec']) ?></td><td class="num"><?= won($b['fee']) ?></td>
          <td><input type="number" class="qty" name="qty[<?= $b['id'] ?>]" min="0" max="20" value="<?= (int)($old['qty'][$b['id']] ?? 0) ?>" data-fee="<?= (int)$b['fee'] ?>"></td>
          <td class="num sub">-</td></tr>
      <?php endforeach; ?>
    </table></div>
    <p class="row between"><b>예상 수수료</b> <span class="fee-total" id="fee-total">0원</span></p>
    <p class="hint">냉장고·세탁기 등 가전제품은 <a href="<?= url('search.php?q=냉장고') ?>">폐가전 무상방문수거</a>를 이용하면 무료입니다.</p>
  </div>
  <div class="card">
    <h2>2. 수거 정보</h2>
    <label>지역</label>
    <select name="region_id" required onchange="location.href='?region='+this.value" >
      <?php foreach (regions() as $r): ?>
        <option value="<?= $r['id'] ?>" <?= (int)$r['id'] === $rid ? 'selected' : '' ?>><?= e($r['name']) ?></option>
      <?php endforeach; ?>
    </select>
    <label>수거 희망일</label>
    <select name="pickup_date" required>
      <option value="">날짜 선택</option>
      <?php for ($d = new DateTimeImmutable($from); $d->format('Y-m-d') <= $to; $d = $d->modify('+1 day')):
          if ($d->format('w') === '0') continue;
          $ds = $d->format('Y-m-d'); $left = $remain[$ds] ?? $defCap; ?>
        <option value="<?= $ds ?>" <?= $left <= 0 ? 'disabled' : '' ?> <?= $old['pickup_date'] === $ds ? 'selected' : '' ?>>
          <?= $d->format('n/j') ?> (<?= WEEKDAYS[(int)$d->format('w')] ?>) — <?= $left <= 0 ? '마감' : "잔여 {$left}건" ?></option>
      <?php endfor; ?>
    </select>
    <p class="hint">일요일 제외, 내일부터 <?= (int)cfg('bulky_max_days') ?>일 이내. 같은 날짜에는 1건만 예약할 수 있습니다.</p>
    <label>배출 장소</label>
    <input type="text" name="address" value="<?= e($old['address']) ?>" placeholder="예: 안서동 123-4 건물 1층 출입구 옆" required maxlength="200">
    <label>연락처</label>
    <input type="tel" name="phone" value="<?= e($old['phone']) ?>" placeholder="010-1234-5678" required>
    <p style="margin-top:16px"><button type="submit" class="btn">예약하기</button></p>
    <p class="hint">수거일 전날 밤~수거일 아침 6시 전까지 지정 장소에 내놓고, 예약번호를 적은 종이를 붙여 주세요.</p>
  </div>
</form>

<div class="card">
  <div class="row between"><h2>내 예약 내역</h2><a class="small" href="<?= url('bulky_view.php') ?>">전체 보기 ›</a></div>
  <?php if (!$mine): ?><p class="muted">예약 내역이 없습니다.</p><?php else: ?>
  <div class="table-wrap"><table class="tbl">
    <tr><th>예약번호</th><th>수거일</th><th>품목</th><th class="num">수수료</th><th>상태</th><th></th></tr>
    <?php foreach ($mine as $b): ?>
      <tr><td><a href="<?= url('bulky_view.php?id=' . $b['id']) ?>"><?= e($b['code']) ?></a></td><td><?= e($b['pickup_date']) ?></td><td class="small"><?= e($b['items']) ?><br><span class="muted"><?= e($b['address']) ?></span></td>
        <td class="num"><?= won($b['total_fee']) ?></td><td><span class="st st-<?= $b['status'] ?>"><?= BULKY_STATUS[$b['status']] ?></span></td>
        <td><?php if ($b['status'] === 'reserved' && $b['pickup_date'] > date('Y-m-d')): ?>
          <form method="post" data-confirm="예약을 취소할까요?"><?= csrf_field() ?><input type="hidden" name="action" value="cancel"><input type="hidden" name="id" value="<?= $b['id'] ?>"><button class="btn btn-sm btn-danger">취소</button></form>
        <?php endif; ?></td></tr>
    <?php endforeach; ?>
  </table></div>
  <?php endif; ?>
</div>
<?php require __DIR__ . '/inc/footer.php'; ?>
