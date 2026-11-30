<?php
require __DIR__ . '/../inc/bootstrap.php';
$title = '신고 처리';
$admin = require_admin();

if (is_post()) {
    csrf_check();
    $id = (int)$_POST['id'];
    $status = (string)$_POST['status'];
    $memo = trim(mb_substr((string)($_POST['memo'] ?? ''), 0, 500));
    $r = q('SELECT * FROM reports WHERE id=?', [$id])->fetch();
    if ($r && isset(REPORT_STATUS[$status])) {
        db()->beginTransaction();
        q('UPDATE reports SET status=?, admin_memo=COALESCE(NULLIF(?, \'\'), admin_memo), done_at=IF(?=\'done\', COALESCE(done_at, NOW()), NULL) WHERE id=?',
            [$status, $memo, $status, $id]);
        q('INSERT INTO report_logs(report_id, status, memo, admin_id) VALUES(?,?,?,?)', [$id, $status, $memo ?: '상태 변경', $admin['id']]);
        $logId = (int)db()->lastInsertId();
        db()->commit();
        // 처리 중·완료로 바뀌면 신고자에게 알림 (이력 id 를 키로 써서 같은 상태로 다시 바뀌어도 매번 알림)
        if ($status !== $r['status'] && in_array($status, ['processing', 'done'], true)) {
            $msg = "신고 #$id 상태가 '" . REPORT_STATUS[$status] . "'(으)로 변경되었습니다." . ($memo ? " — $memo" : '');
            notify((int)$r['user_id'], "report:$id:log$logId", mb_strlen($msg) > 300 ? mb_substr($msg, 0, 299) . '…' : $msg, 'report_view.php?id=' . $id);
        }
        flash('ok', "신고 #$id 를 업데이트했습니다.");
    }
    redirect('admin/reports.php?id=' . $id);
}

// 상세
if (!empty($_GET['id'])) {
    $r = q('SELECT r.*, g.name AS region_name, u.name AS user_name, u.username FROM reports r JOIN regions g ON g.id=r.region_id JOIN users u ON u.id=r.user_id WHERE r.id=?', [(int)$_GET['id']])->fetch();
    if (!$r) { http_response_code(404); exit('없음'); }
    $logs = q('SELECT l.*, u.name AS admin_name FROM report_logs l LEFT JOIN users u ON u.id=l.admin_id WHERE l.report_id=? ORDER BY l.id', [$r['id']])->fetchAll();
    // 같은 지점(약 100m) 반복 신고
    $near = $r['lat'] ? q('SELECT id, created_at, status FROM reports WHERE id<>? AND ROUND(lat,3)=ROUND(?,3) AND ROUND(lng,3)=ROUND(?,3) ORDER BY id DESC LIMIT 10',
        [$r['id'], $r['lat'], $r['lng']])->fetchAll() : [];
    require __DIR__ . '/../inc/header.php'; ?>
    <p style="margin-top:24px"><a class="btn btn-sm" href="reports.php">← 목록으로</a></p>
    <h1>신고 #<?= $r['id'] ?> <span class="st st-<?= $r['status'] ?>"><?= REPORT_STATUS[$r['status']] ?></span></h1>
    <div class="grid-2">
      <div class="card">
        <table class="tbl">
          <tr><th>신고자</th><td><?= e($r['user_name']) ?> (<?= e($r['username']) ?>)</td></tr>
          <tr><th>지역</th><td><?= e($r['region_name']) ?></td></tr>
          <tr><th>위치</th><td><?= e($r['address']) ?><?php if ($r['lat']): ?><br><a target="_blank" rel="noopener" href="https://www.openstreetmap.org/?mlat=<?= e($r['lat']) ?>&mlon=<?= e($r['lng']) ?>#map=18/<?= e($r['lat']) ?>/<?= e($r['lng']) ?>">지도에서 보기 (<?= e($r['lat']) ?>, <?= e($r['lng']) ?>)</a><?php endif; ?></td></tr>
          <tr><th>내용</th><td><?= nl2br(e($r['description'])) ?></td></tr>
          <tr><th>접수</th><td><?= e($r['created_at']) ?></td></tr>
        </table>
        <?php if ($r['photo']): ?><p><img class="photo" src="<?= url('photo.php?id=' . $r['id']) ?>" alt="신고 사진"></p><?php endif; ?>
        <?php if ($near): ?><div class="caution" style="background:#fef2f2;border-radius:8px;padding:8px 12px">⚠ 같은 지점(약 100m 이내) 신고 <?= count($near) ?>건:
          <?php foreach ($near as $n): ?><a href="?id=<?= $n['id'] ?>">#<?= $n['id'] ?></a> <?php endforeach; ?> — 상습 투기 지역일 수 있습니다.</div><?php endif; ?>
      </div>
      <div class="card">
        <h2>처리</h2>
        <form method="post">
          <?= csrf_field() ?><input type="hidden" name="id" value="<?= $r['id'] ?>">
          <label>상태</label>
          <select name="status"><?php foreach (REPORT_STATUS as $k => $v): ?><option value="<?= $k ?>" <?= $k === $r['status'] ? 'selected' : '' ?>><?= $v ?></option><?php endforeach; ?></select>
          <label>처리 메모 (신고자에게 표시)</label>
          <textarea name="memo" maxlength="500" placeholder="예: 현장 확인 후 수거 완료, 계도 안내문 부착"></textarea>
          <p><button class="btn">저장</button></p>
        </form>
        <h2>이력</h2>
        <?php foreach ($logs as $l): ?>
          <p class="small"><span class="st st-<?= $l['status'] ?>"><?= REPORT_STATUS[$l['status']] ?></span> <?= e($l['memo']) ?><br>
            <span class="muted"><?= substr($l['created_at'], 0, 16) ?> <?= e($l['admin_name'] ?? '') ?></span></p>
        <?php endforeach; ?>
      </div>
    </div>
    <?php require __DIR__ . '/../inc/footer.php';
    exit;
}

// 목록
$where = []; $p = [];
if (isset(REPORT_STATUS[$_GET['status'] ?? ''])) { $where[] = 'r.status=?'; $p[] = $_GET['status']; }
if (!empty($_GET['region'])) { $where[] = 'r.region_id=?'; $p[] = (int)$_GET['region']; }
if (($kw = trim((string)($_GET['kw'] ?? ''))) !== '') { $where[] = '(r.address LIKE ? OR r.description LIKE ?)'; $p[] = "%$kw%"; $p[] = "%$kw%"; }
$w = $where ? 'WHERE ' . implode(' AND ', $where) : '';
$total = (int)q("SELECT COUNT(*) FROM reports r $w", $p)->fetchColumn();
[$page, $pages, $off, $per] = paginate($total);
$rows = q("SELECT r.*, g.name AS region_name, u.name AS user_name FROM reports r JOIN regions g ON g.id=r.region_id JOIN users u ON u.id=r.user_id
           $w ORDER BY FIELD(r.status,'received','processing','done'), r.id DESC LIMIT $per OFFSET $off", $p)->fetchAll();
require __DIR__ . '/../inc/header.php';
?>
<h1>무단투기 신고 처리</h1>
<form class="card row">
  <select name="status" style="width:auto"><option value="">전체 상태</option>
    <?php foreach (REPORT_STATUS as $k => $v): ?><option value="<?= $k ?>" <?= ($_GET['status'] ?? '') === $k ? 'selected' : '' ?>><?= $v ?></option><?php endforeach; ?></select>
  <select name="region" style="width:auto"><option value="">전체 지역</option>
    <?php foreach (regions() as $g): ?><option value="<?= $g['id'] ?>" <?= (int)($_GET['region'] ?? 0) === (int)$g['id'] ? 'selected' : '' ?>><?= e($g['name']) ?></option><?php endforeach; ?></select>
  <input type="search" name="kw" value="<?= e($kw) ?>" placeholder="위치·내용 검색" style="width:200px">
  <button class="btn">조회</button> <span class="muted"><?= $total ?>건</span>
</form>
<div class="card table-wrap">
  <table class="tbl">
    <tr><th>번호</th><th>상태</th><th>지역</th><th>위치</th><th>내용</th><th>신고자</th><th>접수일시</th></tr>
    <?php foreach ($rows as $r): ?>
      <tr><td><a href="?id=<?= $r['id'] ?>">#<?= $r['id'] ?></a></td><td><span class="st st-<?= $r['status'] ?>"><?= REPORT_STATUS[$r['status']] ?></span></td>
        <td class="small"><?= e($r['region_name']) ?></td><td><a href="?id=<?= $r['id'] ?>"><?= e($r['address']) ?></a></td>
        <td class="small"><?= e(mb_strimwidth($r['description'], 0, 50, '…')) ?></td><td class="small"><?= e($r['user_name']) ?></td>
        <td class="small"><?= substr($r['created_at'], 0, 16) ?></td></tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="7" class="empty">신고가 없습니다.</td></tr><?php endif; ?>
  </table>
  <?= pager($page, $pages) ?>
</div>
<?php require __DIR__ . '/../inc/footer.php'; ?>
