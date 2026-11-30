# 우리동네 분리배출 (Recycle)

재활용·분리수거 문제 해결 웹 서비스 — PHP 8 + MySQL + Apache (LAMP)

## 설치

```bash
# 1) DB와 DB 계정 생성 (root 권한 1회)
sudo mysql < /var/www/html/Recycle/sql/install.sql

# 2) 테이블 생성 + 예시 데이터 + 관리자 계정 (비밀번호 생략 시 랜덤 생성·출력)
php /var/www/html/Recycle/setup.php [관리자비밀번호]

# 3) (선택) 배출일 전날 알림을 매일 17시에 미리 생성
crontab -e
0 17 * * * php /var/www/html/Recycle/cron/notify.php
```

접속: `http://서버주소/Recycle/` · 관리자: `admin` / 설치 시 출력된 비밀번호

> `setup.php` 를 다시 실행하면 **모든 데이터가 초기화**됩니다.
> DB 비밀번호는 `config.php` 에 있습니다.

## 기능

| 기능 | 파일 |
|---|---|
| 품목별 분리배출 검색 (한/영, 별칭, 띄어쓰기 무시, 분류별 보기, 내 지역 다음 배출일) | `search.php` |
| 지역별 요일 배출 일정, 내일 배출 배너, 전날 알림(사이트 🔔 + 브라우저 알림) | `schedule.php`, `notifications.php`, `cron/notify.php` |
| 무단투기 신고 (위치·GPS·사진), 접수 → 처리 중 → 완료 상태/이력 확인 | `report.php`, `report_view.php` |
| 대형폐기물 수거 예약 (수수료 자동 계산, 날짜별 잔여 수량, 동시 예약 중복 방지) | `bulky.php`, `inc/bulky.php` |
| 관리자: 신고 처리, 수거 일정·지역, 품목·분류, 대형폐기물 수수료/수거량 관리 | `admin/*.php` |
| 통계: 지역별 신고·처리율·평균 처리시간, 신고 추이·시간대, 자주 찾는 품목, 검색 실패어, 반복 신고 지점 | `admin/stats.php` |

### 동시 예약 중복 방지 방식
1. `bulky_capacity(지역, 날짜)` 행을 `SELECT … FOR UPDATE` 로 잠근 뒤 잔여 수량 확인 → 마지막 1자리에 두 명이 동시에 예약해도 한 명만 성공
2. `bulky_reservations.active_key` UNIQUE 제약 → 같은 사용자의 같은 날짜 중복 예약을 DB가 차단
3. 폼 1회용 토큰 → 더블클릭/새로고침 재전송 차단

### 보안
PDO Prepared Statement, 모든 POST에 CSRF 토큰, `password_hash`, 출력 이스케이프, 업로드 MIME 검사 + 랜덤 파일명,
신고 사진은 본인·관리자만 `photo.php` 로 열람.

## 구조
```
Recycle/
├─ config.php          DB 접속 정보
├─ setup.php           설치 스크립트 (CLI)
├─ inc/                공통 함수, 헤더/푸터, 예약 로직
├─ admin/              관리자 페이지
├─ assets/             CSS, JS
├─ cron/notify.php     전날 알림 생성
├─ sql/                install.sql(DB/계정), schema.sql(테이블)
└─ storage/uploads/    신고 사진 (웹 서버 쓰기 권한 필요)
```

※ 지역·배출 일정·대형폐기물 수수료는 **예시 데이터**입니다. 실제 구청 기준으로 관리자 화면에서 수정하세요.
