-- 테이블 스키마 (setup.php 가 실행)
SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS bulky_reservation_items, bulky_reservations, bulky_capacity, bulky_items,
  report_logs, reports, notifications, schedules, search_logs, items, categories, users, regions;
SET FOREIGN_KEY_CHECKS = 1;

CREATE TABLE regions (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL UNIQUE,
  bulky_daily_cap INT NOT NULL DEFAULT 10,          -- 대형폐기물 일일 수거 가능 건수
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE users (
  id INT AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(40) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  name VARCHAR(50) NOT NULL,
  role ENUM('user','admin') NOT NULL DEFAULT 'user',
  region_id INT NULL,
  notify TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (region_id) REFERENCES regions(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE categories (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(40) NOT NULL UNIQUE,
  color VARCHAR(7) NOT NULL DEFAULT '#6b7280',
  sort INT NOT NULL DEFAULT 0
) ENGINE=InnoDB;

CREATE TABLE items (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(80) NOT NULL UNIQUE,
  name_en VARCHAR(80) NULL,
  aliases VARCHAR(255) NULL,                         -- 쉼표 구분 검색 키워드
  category_id INT NOT NULL,
  method TEXT NOT NULL,                              -- 배출 방법
  caution TEXT NULL,                                 -- 주의사항
  recyclable TINYINT(1) NOT NULL DEFAULT 1,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (category_id) REFERENCES categories(id)
) ENGINE=InnoDB;

CREATE TABLE search_logs (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  term VARCHAR(60) NOT NULL,
  item_id INT NULL,                                  -- 검색 결과 1순위 품목 (없으면 NULL)
  user_id INT NULL,
  region_id INT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (created_at), INDEX (term),
  FOREIGN KEY (item_id) REFERENCES items(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE schedules (
  id INT AUTO_INCREMENT PRIMARY KEY,
  region_id INT NOT NULL,
  weekday TINYINT NOT NULL,                          -- 0=일 ... 6=토
  category_id INT NOT NULL,
  time_from TIME NOT NULL DEFAULT '18:00:00',
  time_to TIME NOT NULL DEFAULT '23:59:00',
  note VARCHAR(200) NULL,
  UNIQUE KEY uq_sched (region_id, weekday, category_id),
  FOREIGN KEY (region_id) REFERENCES regions(id) ON DELETE CASCADE,
  FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE notifications (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  ref_key VARCHAR(60) NOT NULL,                      -- 중복 알림 방지 키
  message VARCHAR(300) NOT NULL,
  link VARCHAR(200) NULL,
  is_read TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_notice (user_id, ref_key),
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE reports (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  region_id INT NOT NULL,
  address VARCHAR(200) NOT NULL,
  lat DECIMAL(10,7) NULL,
  lng DECIMAL(10,7) NULL,
  description TEXT NOT NULL,
  photo VARCHAR(80) NULL,
  status ENUM('received','processing','done') NOT NULL DEFAULT 'received',
  admin_memo VARCHAR(500) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  done_at DATETIME NULL,
  INDEX (status), INDEX (created_at),
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  FOREIGN KEY (region_id) REFERENCES regions(id)
) ENGINE=InnoDB;

CREATE TABLE report_logs (
  id INT AUTO_INCREMENT PRIMARY KEY,
  report_id INT NOT NULL,
  status ENUM('received','processing','done') NOT NULL,
  memo VARCHAR(500) NULL,
  admin_id INT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (report_id) REFERENCES reports(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE bulky_items (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(60) NOT NULL,
  spec VARCHAR(100) NULL,
  fee INT NOT NULL,
  active TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB;

-- 지역·날짜별 수거 가능량. 예약 시 이 행을 SELECT ... FOR UPDATE 로 잠가 초과 예약을 막는다.
CREATE TABLE bulky_capacity (
  region_id INT NOT NULL,
  pickup_date DATE NOT NULL,
  capacity INT NOT NULL,
  booked INT NOT NULL DEFAULT 0,
  PRIMARY KEY (region_id, pickup_date),
  FOREIGN KEY (region_id) REFERENCES regions(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE bulky_reservations (
  id INT AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(20) NOT NULL UNIQUE,
  user_id INT NOT NULL,
  region_id INT NOT NULL,
  pickup_date DATE NOT NULL,
  address VARCHAR(200) NOT NULL,
  phone VARCHAR(20) NOT NULL,
  total_fee INT NOT NULL,
  status ENUM('reserved','collected','canceled') NOT NULL DEFAULT 'reserved',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  -- 같은 사용자가 같은 날짜에 유효한 예약을 2건 이상 갖지 못하도록 (취소건은 NULL → 제외)
  active_key VARCHAR(40) AS (IF(status = 'canceled', NULL, CONCAT(user_id, '@', pickup_date))) STORED,
  UNIQUE KEY uq_active (active_key),
  INDEX (pickup_date),
  -- active_key 가 user_id 로 계산되므로 MySQL 은 이 FK 에 CASCADE 를 허용하지 않음
  FOREIGN KEY (user_id) REFERENCES users(id),
  FOREIGN KEY (region_id) REFERENCES regions(id)
) ENGINE=InnoDB;

CREATE TABLE bulky_reservation_items (
  id INT AUTO_INCREMENT PRIMARY KEY,
  reservation_id INT NOT NULL,
  bulky_item_id INT NOT NULL,
  item_name VARCHAR(60) NOT NULL,
  qty INT NOT NULL,
  unit_fee INT NOT NULL,
  subtotal INT NOT NULL,
  FOREIGN KEY (reservation_id) REFERENCES bulky_reservations(id) ON DELETE CASCADE,
  FOREIGN KEY (bulky_item_id) REFERENCES bulky_items(id)
) ENGINE=InnoDB;
