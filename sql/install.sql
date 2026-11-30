-- root 권한으로 1회 실행: sudo mysql < /var/www/html/Recycle/sql/install.sql
CREATE DATABASE IF NOT EXISTS recycle DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER IF NOT EXISTS 'recycle'@'localhost' IDENTIFIED BY 'b53c896abe5982f6f54b5719';
GRANT ALL PRIVILEGES ON recycle.* TO 'recycle'@'localhost';
FLUSH PRIVILEGES;
