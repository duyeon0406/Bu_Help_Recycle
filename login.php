<?php
require __DIR__ . '/inc/bootstrap.php';
$title = '로그인';
$err = null;
$next = (string)($_GET['next'] ?? $_POST['next'] ?? '');
// 외부 사이트로의 리다이렉트 방지: 우리 경로로 시작하는 상대 경로만 허용
if (!str_starts_with($next, cfg('base') . '/') || str_starts_with($next, '//')) $next = '';

if (is_post()) {
    csrf_check();
    $u = q('SELECT * FROM users WHERE username=?', [trim((string)$_POST['username'])])->fetch();
    if ($u && password_verify((string)$_POST['password'], $u['password_hash'])) {
        session_regenerate_id(true);
        $_SESSION['uid'] = (int)$u['id'];
        if ($next) { header('Location: ' . $next); exit; }
        redirect($u['role'] === 'admin' ? 'admin/index.php' : 'index.php');
    }
    $err = '아이디 또는 비밀번호가 올바르지 않습니다.';
}
require __DIR__ . '/inc/header.php';
?>
<div class="card auth">
  <h1 style="margin-top:0">로그인</h1>
  <?php if ($err): ?><div class="flash flash-error"><?= e($err) ?></div><?php endif; ?>
  <form method="post">
    <?= csrf_field() ?><input type="hidden" name="next" value="<?= e($next) ?>">
    <label>아이디</label><input type="text" name="username" required autofocus value="<?= e($_POST['username'] ?? '') ?>">
    <label>비밀번호</label><input type="password" name="password" required>
    <p><button class="btn" style="width:100%">로그인</button></p>
  </form>
  <p class="hint">계정이 없으신가요? <a href="<?= url('register.php') ?>">회원가입</a></p>
</div>
<?php require __DIR__ . '/inc/footer.php'; ?>
