<?php
// 배출일 전날 알림을 전체 사용자에게 생성한다. (사이트 접속 시에도 생성되지만, cron으로 미리 만들어 두면 확실함)
// crontab 예:  0 17 * * * php /var/www/html/Recycle/cron/notify.php
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
require __DIR__ . '/../inc/bootstrap.php';
$n = 0;
foreach (q('SELECT * FROM users WHERE notify=1') as $u) { ensure_tomorrow_notices($u); $n++; }
echo date('Y-m-d H:i') . " - {$n}명 확인 완료\n";
