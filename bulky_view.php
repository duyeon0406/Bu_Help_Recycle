<?php
// 대형폐기물 예약 확인: ?id= 가 있으면 예약 상세, 없으면 내 예약 목록
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/bulky.php';
$title = '대형폐기물 예약 확인';
$me = require_login();

if (is_post()) {
    csrf_check();
    $id = (int)($_POST['id'] ?? 0);
    $ok = bulky_cancel($id, (int)$me['id']);
    flash($ok ? 'ok' : 'error', $ok ? '예약을 취소했습니다.' : '취소할 수 없는 예약입니다. (수거일 당일·이후에는 취소 불가)');
    redirect('bulky_view.php?id=' . $id);
}

$id = (int)($_GET['id'] ?? 0);
$canCancel = fn(array $b) => $b['status'] === 'reserved' && $b['pickup_date'] > date('Y-m-d');

// ── 예약 상세
if ($id) {
    $b = q('SELECT b.*, g.name AS region_name FROM bulky_reservations b JOIN regions g ON g.id=b.region_id WHERE b.id=?', [$id])->fetch();
    if (!$b || ((int)$b['user_id'] !== (int)$me['id'] && $me['role'] !== 'admin')) { http_response_code(404); exit('예약을 찾을 수 없습니다.'); }
    $items = q('SELECT * FROM bulky_reservation_items WHERE reservation_id=? ORDER BY id', [$id])->fetchAll();
    $pd = new DateTimeImmutable($b['pickup_date']);
    require __DIR__ . '/inc/header.php'; ?>
    <p style="margin-top:24px"><a class="btn btn-sm" href="<?= url('bulky_view.php') ?>">← 예약 목록으로</a></p>
    <h1 style="margin-top:12px">예약 확인 <span class="st st-<?= $b['status'] ?>"><?= BULKY_STATUS[$b['status']] ?></span></h1>
    <div class="grid-2">
      <div class="card">
        <h2>예약 정보</h2>
        <table class="tbl">
          <tr><th>예약번호</th><td><b style="font-size:1.15rem;letter-spacing:.5px"><?= e($b['code']) ?></b></td></tr>
          <tr><th>수거일</th><td><?= $pd->format('Y년 n월 j일') ?> (<?= WEEKDAYS[(int)$pd->format('w')] ?>)</td></tr>
          <tr><th>지역</th><td><?= e($b['region_name']) ?></td></tr>
          <tr><th>배출 장소</th><td><?= e($b['address']) ?></td></tr>
          <tr><th>연락처</th><td><?= e($b['phone']) ?></td></tr>
          <tr><th>예약일시</th><td><?= substr($b['created_at'], 0, 16) ?></td></tr>
        </table>
        <?php if ($b['status'] === 'reserved'): ?>
          <p class="hint" style="margin-top:12px">수거일 전날 밤~수거일 아침 6시 전까지 배출 장소에 내놓고, <b>예약번호를 적은 종이</b>를 품목마다 붙여 주세요.</p>
        <?php endif; ?>
      </div>
      <div class="card">
        <h2>품목 · 수수료</h2>
        <div class="table-wrap"><table class="tbl">
          <tr><th>품목</th><th class="num">단가</th><th class="num">수량</th><th class="num">소계</th></tr>
          <?php foreach ($items as $i): ?>
            <tr><td><?= e($i['item_name']) ?></td><td class="num"><?= won($i['unit_fee']) ?></td><td class="num"><?= (int)$i['qty'] ?></td><td class="num"><?= won($i['subtotal']) ?></td></tr>
          <?php endforeach; ?>
        </table></div>
        <p class="row between"><b>합계</b> <span class="fee-total"><?= won($b['total_fee']) ?></span></p>
      </div>
    </div>
    <div class="row" style="margin-top:8px">
      <button type="button" class="btn btn-sm" onclick="window.print()">인쇄</button>
      <?php if ((int)$b['user_id'] === (int)$me['id'] && $canCancel($b)): ?>
        <form method="post" class="inline" data-confirm="예약을 취소할까요?"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $b['id'] ?>"><button class="btn btn-sm btn-danger">예약 취소</button></form>
      <?php endif; ?>
    </div>
    <?php require __DIR__ . '/inc/footer.php';
    exit;
}

// ── 내 예약 목록
$total = (int)q('SELECT COUNT(*) FROM bulky_reservations WHERE user_id=?', [$me['id']])->fetchColumn();
[$page, $pages, $off, $per] = paginate($total);
$rows = q("SELECT b.*, g.name AS region_name, GROUP_CONCAT(CONCAT(i.item_name, ' ×', i.qty) SEPARATOR ', ') AS items
           FROM bulky_reservations b JOIN regions g ON g.id=b.region_id JOIN bulky_reservation_items i ON i.reservation_id=b.id
           WHERE b.user_id=? GROUP BY b.id ORDER BY b.pickup_date DESC, b.id DESC LIMIT $per OFFSET $off", [$me['id']])->fetchAll();
require __DIR__ . '/inc/header.php';
?>
<div class="row between"><h1>대형폐기물 예약 확인</h1><a class="btn btn-sm" href="<?= url('bulky.php') ?>">+ 새 예약</a></div>
<div class="card table-wrap">
  <table class="tbl">
    <tr><th>예약번호</th><th>수거일</th><th>품목</th><th class="num">수수료</th><th>상태</th><th></th></tr>
    <?php foreach ($rows as $b): $link = url('bulky_view.php?id=' . $b['id']); ?>
      <tr><td><a href="<?= $link ?>"><?= e($b['code']) ?></a></td><td><?= e($b['pickup_date']) ?></td>
        <td class="small"><?= e($b['items']) ?><br><span class="muted"><?= e($b['address']) ?></span></td>
        <td class="num"><?= won($b['total_fee']) ?></td><td><span class="st st-<?= $b['status'] ?>"><?= BULKY_STATUS[$b['status']] ?></span></td>
        <td><a class="btn btn-sm" href="<?= $link ?>">확인</a></td></tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="6" class="empty">예약 내역이 없습니다.</td></tr><?php endif; ?>
  </table>
  <?= pager($page, $pages) ?>
</div>
<?php require __DIR__ . '/inc/footer.php'; ?>
