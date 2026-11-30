<?php
require __DIR__ . '/../inc/bootstrap.php';
$title = '품목 정보 관리';
require_admin();
$cats = q('SELECT * FROM categories ORDER BY sort')->fetchAll();

if (is_post()) {
    csrf_check();
    $a = $_POST['action'] ?? '';
    try {
        if ($a === 'delete') {
            q('DELETE FROM items WHERE id=?', [(int)$_POST['id']]);
            flash('ok', '품목을 삭제했습니다.');
            redirect('admin/items.php');
        }
        if ($a === 'category') {
            $name = trim((string)$_POST['name']);
            if ($name === '' || !preg_match('/^#[0-9a-fA-F]{6}$/', (string)$_POST['color'])) throw new RuntimeException('분류 이름과 색상을 확인하세요.');
            q('INSERT INTO categories(name, color, sort) VALUES(?,?,?)', [$name, $_POST['color'], count($cats)]);
            flash('ok', '분류를 추가했습니다.');
            redirect('admin/items.php');
        }
        $f = [
            'name' => trim((string)$_POST['name']), 'name_en' => trim((string)$_POST['name_en']) ?: null,
            'aliases' => trim((string)$_POST['aliases']) ?: null, 'category_id' => (int)$_POST['category_id'],
            'method' => trim((string)$_POST['method']), 'caution' => trim((string)$_POST['caution']) ?: null,
            'recyclable' => isset($_POST['recyclable']) ? 1 : 0,
        ];
        if ($f['name'] === '' || $f['method'] === '') throw new RuntimeException('품목 이름과 배출 방법은 필수입니다.');
        if ((int)($_POST['id'] ?? 0)) {
            q('UPDATE items SET name=?, name_en=?, aliases=?, category_id=?, method=?, caution=?, recyclable=? WHERE id=?', [...array_values($f), (int)$_POST['id']]);
            flash('ok', '수정했습니다.');
        } else {
            q('INSERT INTO items(name, name_en, aliases, category_id, method, caution, recyclable) VALUES(?,?,?,?,?,?,?)', array_values($f));
            flash('ok', '품목을 추가했습니다.');
        }
        redirect('admin/items.php');
    } catch (PDOException $e) {
        flash('error', $e->getCode() === '23000' ? '같은 이름의 품목(분류)이 이미 있거나, 사용 중인 분류입니다.' : '저장 중 오류가 발생했습니다.');
    } catch (RuntimeException $e) {
        flash('error', $e->getMessage());
    }
    redirect('admin/items.php' . (!empty($_POST['id']) ? '?edit=' . (int)$_POST['id'] : ''));
}

$edit = !empty($_GET['edit']) ? q('SELECT * FROM items WHERE id=?', [(int)$_GET['edit']])->fetch() : null;
$edit = $edit ?: ['id' => 0, 'name' => (string)($_GET['new'] ?? ''), 'name_en' => '', 'aliases' => '', 'category_id' => 0, 'method' => '', 'caution' => '', 'recyclable' => 1];

$kw = trim((string)($_GET['kw'] ?? ''));
$p = []; $w = '';
if ($kw !== '') { $w = 'WHERE i.name LIKE ? OR i.aliases LIKE ? OR i.name_en LIKE ?'; $p = ["%$kw%", "%$kw%", "%$kw%"]; }
$total = (int)q("SELECT COUNT(*) FROM items i $w", $p)->fetchColumn();
[$page, $pages, $off, $per] = paginate($total, 25);
$rows = q("SELECT i.*, c.name AS cat, c.color,
             (SELECT COUNT(*) FROM search_logs l WHERE l.item_id=i.id AND l.created_at >= NOW() - INTERVAL 30 DAY) AS hits
           FROM items i JOIN categories c ON c.id=i.category_id $w ORDER BY i.name LIMIT $per OFFSET $off", $p)->fetchAll();
require __DIR__ . '/../inc/header.php';
?>
<h1>품목 정보 관리</h1>
<div class="grid-2">
  <div class="card">
    <form class="row" style="margin-bottom:12px"><input type="search" name="kw" value="<?= e($kw) ?>" placeholder="품목 검색" style="flex:1;width:auto"><button class="btn">검색</button></form>
    <div class="table-wrap"><table class="tbl">
      <tr><th>품목</th><th>분류</th><th class="num">30일 검색</th><th></th></tr>
      <?php foreach ($rows as $r): ?>
        <tr><td><a href="?edit=<?= $r['id'] ?>"><?= e($r['name']) ?></a><?= $r['recyclable'] ? '' : ' <span class="no small">불가</span>' ?></td>
          <td><?= cat_badge($r['cat'], $r['color']) ?></td><td class="num"><?= $r['hits'] ?></td>
          <td><form method="post" data-confirm="‘<?= e($r['name']) ?>’ 품목을 삭제할까요?"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= $r['id'] ?>"><button class="btn btn-sm btn-danger">삭제</button></form></td></tr>
      <?php endforeach; ?>
    </table></div>
    <?= pager($page, $pages) ?>
  </div>
  <div>
    <div class="card">
      <h2><?= $edit['id'] ? '품목 수정' : '품목 추가' ?></h2>
      <form method="post">
        <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$edit['id'] ?>"><input type="hidden" name="action" value="save">
        <label>품목 이름 *</label><input type="text" name="name" value="<?= e($edit['name']) ?>" required maxlength="80">
        <label>영문 이름</label><input type="text" name="name_en" value="<?= e($edit['name_en']) ?>" maxlength="80">
        <label>검색 키워드 (쉼표로 구분)</label><input type="text" name="aliases" value="<?= e($edit['aliases']) ?>" maxlength="255" placeholder="예: 생수병,물병">
        <label>분류</label>
        <select name="category_id"><?php foreach ($cats as $c): ?><option value="<?= $c['id'] ?>" <?= (int)$edit['category_id'] === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?></select>
        <label>배출 방법 *</label><textarea name="method" required><?= e($edit['method']) ?></textarea>
        <label>주의사항</label><textarea name="caution" style="min-height:70px"><?= e($edit['caution']) ?></textarea>
        <label style="font-weight:400"><input type="checkbox" name="recyclable" <?= $edit['recyclable'] ? 'checked' : '' ?>> 재활용 가능</label>
        <p><button class="btn">저장</button> <?php if ($edit['id']): ?><a href="items.php" class="btn btn-ghost">새 품목</a><?php endif; ?></p>
      </form>
    </div>
    <div class="card">
      <h2>분류 추가</h2>
      <form method="post" class="row">
        <?= csrf_field() ?><input type="hidden" name="action" value="category">
        <input type="text" name="name" placeholder="분류 이름" required style="flex:1;width:auto"><input type="color" name="color" value="#16a34a">
        <button class="btn btn-ghost">추가</button>
      </form>
    </div>
  </div>
</div>
<?php require __DIR__ . '/../inc/footer.php'; ?>
