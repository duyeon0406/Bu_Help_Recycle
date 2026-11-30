<?php
// 배포 환경에 맞게 수정하세요.
return [
    'db_host' => '127.0.0.1',
    'db_name' => 'recycle',
    'db_user' => 'recycle',
    'db_pass' => 'b53c896abe5982f6f54b5719',
    'base'    => '/Recycle',          // 웹 경로 (http://서버/Recycle)
    'upload_dir' => __DIR__ . '/storage/uploads',
    'bulky_max_days' => 30,           // 대형폐기물 예약 가능 기간(일)
];
