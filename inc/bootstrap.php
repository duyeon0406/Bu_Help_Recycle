<?php
declare(strict_types=1);
date_default_timezone_set('Asia/Seoul');

$GLOBALS['CFG'] = require __DIR__ . '/../config.php';

if (PHP_SAPI !== 'cli') {
    session_name('RECYCLESESS');
    session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax', 'path' => cfg('base') . '/']);
    session_start();
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
}

const WEEKDAYS = ['일', '월', '화', '수', '목', '금', '토'];
const REPORT_STATUS = ['received' => '접수', 'processing' => '처리 중', 'done' => '완료'];
const BULKY_STATUS = ['reserved' => '예약완료', 'collected' => '수거완료', 'canceled' => '취소'];

function cfg(string $k) { return $GLOBALS['CFG'][$k] ?? null; }

function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $pdo = new PDO(
            sprintf('mysql:host=%s;dbname=%s;charset=utf8mb4', cfg('db_host'), cfg('db_name')),
            cfg('db_user'), cfg('db_pass'),
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
             PDO::ATTR_EMULATE_PREPARES => false]
        );
        $pdo->exec("SET time_zone = '+09:00'");
    }
    return $pdo;
}

/** 한 줄 조회 헬퍼 */
function q(string $sql, array $p = []): PDOStatement { $s = db()->prepare($sql); $s->execute($p); return $s; }

function e($s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function url(string $path = ''): string { return cfg('base') . '/' . ltrim($path, '/'); }
function redirect(string $path): never { header('Location: ' . url($path)); exit; }
function won(int|string $n): string { return number_format((int)$n) . '원'; }
function is_post(): bool { return ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST'; }

// ── CSRF
function csrf_token(): string { return $_SESSION['csrf'] ??= bin2hex(random_bytes(16)); }
function csrf_field(): string { return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">'; }
function csrf_check(): void
{
    if (!hash_equals($_SESSION['csrf'] ?? '', (string)($_POST['csrf'] ?? ''))) {
        http_response_code(400);
        exit('잘못된 요청입니다. 페이지를 새로고침한 뒤 다시 시도하세요.');
    }
}

/** 중복 제출 방지용 1회용 토큰 (새로고침/더블클릭으로 같은 폼이 두 번 처리되는 것을 막음) */
function once_field(): string
{
    $t = bin2hex(random_bytes(8));
    $_SESSION['once'][$t] = time();
    $_SESSION['once'] = array_slice($_SESSION['once'], -20, null, true);
    return '<input type="hidden" name="once" value="' . $t . '">';
}
function once_consume(): bool
{
    $t = (string)($_POST['once'] ?? '');
    if ($t === '' || !isset($_SESSION['once'][$t])) return false;
    unset($_SESSION['once'][$t]);
    return true;
}

// ── 플래시 메시지
function flash(string $type, string $msg): void { $_SESSION['flash'][] = [$type, $msg]; }
function take_flashes(): array { $f = $_SESSION['flash'] ?? []; unset($_SESSION['flash']); return $f; }

// ── 인증
function current_user(): ?array
{
    static $u = false;
    if ($u === false) {
        $u = empty($_SESSION['uid']) ? null
            : (q('SELECT u.*, r.name AS region_name FROM users u LEFT JOIN regions r ON r.id=u.region_id WHERE u.id=?', [$_SESSION['uid']])->fetch() ?: null);
    }
    return $u;
}
function require_login(): array
{
    $u = current_user();
    if (!$u) {
        flash('info', '로그인이 필요합니다.');
        redirect('login.php?next=' . urlencode($_SERVER['REQUEST_URI'] ?? ''));
    }
    return $u;
}
function require_admin(): array
{
    $u = require_login();
    if ($u['role'] !== 'admin') { http_response_code(403); exit('관리자만 접근할 수 있습니다.'); }
    return $u;
}
function is_admin(): bool { return (current_user()['role'] ?? '') === 'admin'; }

// ── 지역
function regions(): array { static $r; return $r ??= q('SELECT id, name FROM regions ORDER BY name')->fetchAll(); }

/** 현재 방문자의 선택 지역 (로그인 사용자 설정 > 쿠키 > 첫 번째 지역) */
function my_region_id(): ?int
{
    $u = current_user();
    if ($u && $u['region_id']) return (int)$u['region_id'];
    $c = (int)($_COOKIE['region'] ?? 0);
    foreach (regions() as $r) if ((int)$r['id'] === $c) return $c;
    return regions() ? (int)regions()[0]['id'] : null;
}

/** 특정 지역·요일 배출 일정 */
function schedule_for(int $regionId, int $weekday): array
{
    return q('SELECT s.*, c.name AS cat, c.color FROM schedules s JOIN categories c ON c.id=s.category_id
              WHERE s.region_id=? AND s.weekday=? ORDER BY c.sort', [$regionId, $weekday])->fetchAll();
}

function cat_badge(string $name, string $color): string
{
    return '<span class="badge" style="--c:' . e($color) . '">' . e($name) . '</span>';
}

// ── 알림
function notify(int $userId, string $refKey, string $message, ?string $link = null): void
{
    q('INSERT IGNORE INTO notifications(user_id, ref_key, message, link) VALUES(?,?,?,?)', [$userId, $refKey, $message, $link]);
}

/**
 * 배출일 전날 알림 생성. (중복 키로 하루 1회만 생성)
 * 사이트 접속 시 해당 사용자에 대해, cron/notify.php 로 전체 사용자에 대해 호출된다.
 */
function ensure_tomorrow_notices(array $user): void
{
    if (!$user['notify']) return;
    $tomorrow = new DateTimeImmutable('tomorrow');
    $d = $tomorrow->format('Y-m-d');
    $label = $tomorrow->format('n/j') . '(' . WEEKDAYS[(int)$tomorrow->format('w')] . ')';

    if ($user['region_id']) {
        $rows = schedule_for((int)$user['region_id'], (int)$tomorrow->format('w'));
        $recycle = array_filter($rows, fn($r) => !in_array($r['cat'], ['일반쓰레기(종량제)', '음식물'], true));
        if ($rows) {
            $names = array_column($recycle ?: $rows, 'cat');
            $msg = "내일 {$label} 배출 품목: " . implode(', ', $names) . ' (' . substr($rows[0]['time_from'], 0, 5) . '부터)';
            notify((int)$user['id'], "schedule:$d", $msg, 'schedule.php');
        }
    }
    $bk = q("SELECT code FROM bulky_reservations WHERE user_id=? AND pickup_date=? AND status='reserved'", [$user['id'], $d])->fetch();
    if ($bk) {
        notify((int)$user['id'], "bulky:$d", "내일 {$label} 대형폐기물 수거일입니다. 예약번호 {$bk['code']} — 전날 밤 지정 장소에 배출해 주세요.", 'bulky.php');
    }
}

function unread_notices(int $userId): array
{
    return q('SELECT * FROM notifications WHERE user_id=? AND is_read=0 ORDER BY id DESC LIMIT 20', [$userId])->fetchAll();
}

// ── 업로드
function save_upload_image(array $f): ?string
{
    if (($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) return null;
    if ($f['error'] !== UPLOAD_ERR_OK) throw new RuntimeException('사진 업로드에 실패했습니다.');
    if ($f['size'] > 5 * 1024 * 1024) throw new RuntimeException('사진은 5MB 이하만 올릴 수 있습니다.');
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
    $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'][$mime] ?? null;
    if (!$ext) throw new RuntimeException('JPG, PNG, WEBP, GIF 이미지만 올릴 수 있습니다.');
    $name = bin2hex(random_bytes(16)) . '.' . $ext;
    if (!move_uploaded_file($f['tmp_name'], cfg('upload_dir') . '/' . $name)) throw new RuntimeException('사진 저장에 실패했습니다.');
    return $name;
}

/** 페이지 번호 처리 */
function paginate(int $total, int $per = 20): array
{
    $pages = max(1, (int)ceil($total / $per));
    $page = min($pages, max(1, (int)($_GET['page'] ?? 1)));
    return [$page, $pages, ($page - 1) * $per, $per];
}
function pager(int $page, int $pages): string
{
    if ($pages <= 1) return '';
    $q = $_GET; $h = '<nav class="pager">';
    for ($i = 1; $i <= $pages; $i++) {
        $q['page'] = $i;
        $h .= $i === $page ? "<b>$i</b>" : '<a href="?' . e(http_build_query($q)) . "\">$i</a>";
    }
    return $h . '</nav>';
}
