<?php
require __DIR__ . '/inc/bootstrap.php';
$title = '회원가입';
$err = null;
if (is_post()) {
    csrf_check();
    $username = trim((string)$_POST['username']);
    $name = trim((string)$_POST['name']);
    $pw = (string)$_POST['password'];
    $rid = (int)($_POST['region_id'] ?? 0);
    if (!preg_match('/^[a-zA-Z0-9_]{4,20}$/', $username)) $err = '아이디는 영문·숫자·_ 4~20자입니다.';
    elseif (mb_strlen($name) < 1 || mb_strlen($name) > 30) $err = '이름(닉네임)을 입력하세요.';
    elseif (strlen($pw) < 8) $err = '비밀번호는 8자 이상이어야 합니다.';
    elseif ($pw !== (string)$_POST['password2']) $err = '비밀번호 확인이 일치하지 않습니다.';
    elseif (!in_array($rid, array_map('intval', array_column(regions(), 'id')), true)) $err = '거주 지역을 선택하세요.';
    elseif (q('SELECT 1 FROM users WHERE username=?', [$username])->fetch()) $err = '이미 사용 중인 아이디입니다.';
    else {
        q('INSERT INTO users(username, password_hash, name, region_id) VALUES(?,?,?,?)', [$username, password_hash($pw, PASSWORD_DEFAULT), $name, $rid]);
        session_regenerate_id(true);
        $_SESSION['uid'] = (int)db()->lastInsertId();
        flash('ok', '가입을 환영합니다! 배출일 전날 알림이 켜져 있습니다.');
        redirect('schedule.php');
    }
}
require __DIR__ . '/inc/header.php';
?>
<div class="card auth">
  <h1 style="margin-top:0">회원가입</h1>
  <?php if ($err): ?><div class="flash flash-error"><?= e($err) ?></div><?php endif; ?>
  <form method="post">
    <?= csrf_field() ?>
    <label>아이디</label><input type="text" name="username" required value="<?= e($_POST['username'] ?? '') ?>" pattern="[a-zA-Z0-9_]{4,20}">
    <label>이름(닉네임)</label><input type="text" name="name" required maxlength="30" value="<?= e($_POST['name'] ?? '') ?>">
    <label>비밀번호 (8자 이상)</label><input type="password" name="password" required minlength="8">
    <label>비밀번호 확인</label><input type="password" name="password2" required minlength="8">
    <label>거주 지역</label>
    <select name="region_id" required>
      <option value="">선택</option>
      <?php foreach (regions() as $r): ?><option value="<?= $r['id'] ?>" <?= (int)($_POST['region_id'] ?? 0) === (int)$r['id'] ? 'selected' : '' ?>><?= e($r['name']) ?></option><?php endforeach; ?>
    </select>
    <p><button class="btn" style="width:100%">가입하기</button></p>
  </form>
</div>
<?php require __DIR__ . '/inc/footer.php'; ?>
