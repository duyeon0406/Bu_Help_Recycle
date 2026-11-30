<?php
/** @var string $title */
$me = current_user();
$notices = [];
if ($me) {
    ensure_tomorrow_notices($me);
    $notices = unread_notices((int)$me['id']);
}
$self = basename($_SERVER['SCRIPT_NAME']);
$inAdmin = str_contains($_SERVER['SCRIPT_NAME'], '/admin/');
$nav = $inAdmin
    ? ['admin/index.php' => '대시보드', 'admin/reports.php' => '신고 처리', 'admin/schedules.php' => '수거 일정', 'admin/items.php' => '품목 관리', 'admin/bulky.php' => '대형폐기물', 'admin/stats.php' => '통계 리포트']
    : ['search.php' => '분리배출 검색', 'schedule.php' => '배출 일정', 'report.php' => '무단투기 신고', 'reports.php' => '신고 현황', 'bulky.php' => '대형폐기물 예약'];
?><!doctype html>
<html lang="ko">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e(($title ?? '') ? $title . ' · ' : '') ?>우리동네 분리배출</title>
<link rel="stylesheet" href="<?= url('assets/style.css') ?>?v=<?= filemtime(__DIR__ . '/../assets/style.css') ?>">
</head>
<body class="<?= $inAdmin ? 'is-admin' : '' ?>">
<header class="top">
  <div class="wrap top-in">
    <a class="logo" href="<?= url($inAdmin ? 'admin/index.php' : 'index.php') ?>">♻ 우리동네 분리배출<?= $inAdmin ? ' <small>관리자</small>' : '' ?></a>
    <button class="menu-btn" type="button" aria-label="메뉴" onclick="document.body.classList.toggle('nav-open')">☰</button>
    <nav class="nav">
      <?php foreach ($nav as $href => $label): ?>
        <a href="<?= url($href) ?>" class="<?= str_ends_with($href, '/' . $self) || $href === $self ? 'on' : '' ?>"><?= e($label) ?></a>
      <?php endforeach; ?>
      <span class="nav-sep"></span>
      <?php if ($me): ?>
        <a href="<?= url('notifications.php') ?>" class="bell" title="알림">🔔<?php if ($notices): ?><i><?= count($notices) ?></i><?php endif; ?></a>
        <?php if ($me['role'] === 'admin'): ?><a href="<?= url($inAdmin ? 'index.php' : 'admin/index.php') ?>"><?= $inAdmin ? '사용자 화면' : '관리자' ?></a><?php endif; ?>
        <a href="<?= url('mypage.php') ?>"><?= e($me['name']) ?>님</a>
        <a href="<?= url('logout.php') ?>">로그아웃</a>
      <?php else: ?>
        <a href="<?= url('login.php') ?>">로그인</a>
        <a href="<?= url('register.php') ?>">회원가입</a>
      <?php endif; ?>
    </nav>
  </div>
</header>
<main class="wrap"
  <?php if ($notices): ?>data-notice-id="<?= (int)$notices[0]['id'] ?>" data-notice-msg="<?= e($notices[0]['message']) ?>"<?php endif; ?>>
<?php foreach (take_flashes() as [$t, $m]): ?>
  <div class="flash flash-<?= e($t) ?>"><?= e($m) ?></div>
<?php endforeach; ?>
