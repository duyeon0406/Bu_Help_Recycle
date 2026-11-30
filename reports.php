<?php
// 전체 신고 현황 (로그인한 사용자 누구나). 신고자 정보와 사진은 공개하지 않는다.
require __DIR__ . '/inc/bootstrap.php';
$title = '신고 현황';
$me = require_login();

$where = []; $p = [];
if (isset(REPORT_STATUS[$_GET['status'] ?? ''])) { $where[] = 'r.status=?'; $p[] = $_GET['status']; }
if (!empty($_GET['region'])) { $where[] = 'r.region_id=?'; $p[] = (int)$_GET['region']; }
if (($kw = trim((string)($_GET['kw'] ?? ''))) !== '') { $where[] = '(r.address LIKE ? OR r.description LIKE ?)'; $p[] = "%$kw%"; $p[] = "%$kw%"; }
$mineOnly = !empty($_GET['mine']);
if ($mineOnly) { $where[] = 'r.user_id=?'; $p[] = $me['id']; }
$w = $where ? 'WHERE ' . implode(' AND ', $where) : '';
$total = (int)q("SELECT COUNT(*) FROM reports r $w", $p)->fetchColumn();
[$page, $pages, $off, $per] = paginate($total);
$rows = q("SELECT r.id, r.user_id, r.status, r.address, r.description, r.photo, r.created_at, g.name AS region_name
           FROM reports r JOIN regions g ON g.id=r.region_id $w ORDER BY r.id DESC LIMIT $per OFFSET $off", $p)->fetchAll();
require __DIR__ . '/inc/header.php';
?>
<div class="row between"><h1>신고 현황</h1><a class="btn btn-sm" href="<?= url('report.php') ?>">+ 신고하기</a></div>
<form class="card row">
  <select name="status" style="width:auto"><option value="">전체 상태</option>
    <?php foreach (REPORT_STATUS as $k => $v): ?><option value="<?= $k ?>" <?= ($_GET['status'] ?? '') === $k ? 'selected' : '' ?>><?= $v ?></option><?php endforeach; ?></select>
  <select name="region" style="width:auto"><option value="">전체 지역</option>
    <?php foreach (regions() as $g): ?><option value="<?= $g['id'] ?>" <?= (int)($_GET['region'] ?? 0) === (int)$g['id'] ? 'selected' : '' ?>><?= e($g['name']) ?></option><?php endforeach; ?></select>
  <input type="search" name="kw" value="<?= e($kw) ?>" placeholder="위치·내용 검색" style="width:200px">
  <label style="display:inline;margin:0;font-weight:400"><input type="checkbox" name="mine" value="1" <?= $mineOnly ? 'checked' : '' ?>> 내 신고만</label>
  <button class="btn">조회</button> <span class="muted"><?= $total ?>건</span>
</form>
<div class="card table-wrap">
  <table class="tbl">
    <tr><th>번호</th><th>상태</th><th>지역</th><th>위치</th><th>내용</th><th>접수일시</th></tr>
    <?php foreach ($rows as $r): $link = url('report_view.php?id=' . $r['id']); ?>
      <tr><td><a href="<?= $link ?>">#<?= $r['id'] ?></a><?= (int)$r['user_id'] === (int)$me['id'] ? ' <span class="small muted">(내 신고)</span>' : '' ?></td>
        <td><span class="st st-<?= $r['status'] ?>"><?= REPORT_STATUS[$r['status']] ?></span></td>
        <td class="small"><?= e($r['region_name']) ?></td><td><a href="<?= $link ?>"><?= e($r['address']) ?></a></td>
        <td class="small"><?= e(mb_strimwidth($r['description'], 0, 50, '…')) ?><?= $r['photo'] ? ' 📷' : '' ?></td>
        <td class="small"><?= substr($r['created_at'], 0, 16) ?></td></tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="6" class="empty">신고가 없습니다.</td></tr><?php endif; ?>
  </table>
  <?= pager($page, $pages) ?>
</div>
<p class="hint">신고자 정보와 신고 사진은 신고자 본인과 관리자만 볼 수 있어요.</p>
<?php require __DIR__ . '/inc/footer.php'; ?>
