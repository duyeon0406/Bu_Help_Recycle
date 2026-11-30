<?php
// 신고 사진은 신고자 본인과 관리자만 볼 수 있다.
require __DIR__ . '/inc/bootstrap.php';
$me = require_login();
$r = q('SELECT user_id, photo FROM reports WHERE id=?', [(int)($_GET['id'] ?? 0)])->fetch();
if (!$r || !$r['photo'] || ((int)$r['user_id'] !== (int)$me['id'] && $me['role'] !== 'admin')) { http_response_code(404); exit; }
$path = cfg('upload_dir') . '/' . basename($r['photo']);
if (!is_file($path)) { http_response_code(404); exit; }
header('Content-Type: ' . (new finfo(FILEINFO_MIME_TYPE))->file($path));
header('Content-Length: ' . filesize($path));
header('Cache-Control: private, max-age=86400');
readfile($path);
