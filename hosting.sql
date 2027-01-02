-- For a web host: select your database in phpMyAdmin, then import this file.
CREATE TABLE IF NOT EXISTS users (
  id INT AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(50) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  target BIGINT UNSIGNED NOT NULL DEFAULT 0,
  weeks SMALLINT UNSIGNED NOT NULL DEFAULT 54,
  save_day TINYINT UNSIGNED NOT NULL DEFAULT 3,   -- 1 Monday ... 7 Sunday
  start_date DATE NULL,   -- NULL uses the default start
  recovery_hash VARCHAR(255) NULL,
  is_admin TINYINT(1) NOT NULL DEFAULT 0,
  last_seen DATETIME NULL,
  left_at DATETIME NULL,
  status VARCHAR(10) NOT NULL DEFAULT 'active',
  created_at DATETIME NULL,
  last_login DATETIME NULL,
  backup_allowed_until DATETIME NULL,
  UNIQUE KEY uq_username (username)
);
CREATE TABLE IF NOT EXISTS deposits (
  user_id INT NOT NULL,
  week_date DATE NOT NULL,
  amount BIGINT UNSIGNED NOT NULL,
  confirmed TINYINT(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (user_id, week_date)
);
CREATE TABLE IF NOT EXISTS login_attempts (
  id INT AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(50) NOT NULL,
  ip VARCHAR(45) NOT NULL,
  tried_at INT UNSIGNED NOT NULL
);
CREATE TABLE IF NOT EXISTS skips (
  user_id INT NOT NULL,
  week_date DATE NOT NULL,
  PRIMARY KEY (user_id, week_date)
);
CREATE TABLE IF NOT EXISTS passkeys (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  credential_id VARCHAR(700) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  public_key TEXT NOT NULL
);
CREATE TABLE IF NOT EXISTS activity (
  id INT AUTO_INCREMENT PRIMARY KEY,
  at DATETIME NOT NULL,
  type VARCHAR(30) NOT NULL,
  actor_id INT NULL,
  actor VARCHAR(50) NOT NULL DEFAULT '',
  member_id INT NULL,
  member VARCHAR(50) NOT NULL DEFAULT '',
  KEY k_at (at),
  KEY k_member (member_id)
);
CREATE TABLE IF NOT EXISTS site_settings (
  name VARCHAR(40) PRIMARY KEY,
  value VARCHAR(255) NOT NULL
);
CREATE TABLE IF NOT EXISTS app_errors (
  id INT AUTO_INCREMENT PRIMARY KEY,
  at DATETIME NOT NULL,
  page VARCHAR(100) NOT NULL,
  message VARCHAR(500) NOT NULL,
  KEY k_at (at)
);
CREATE TABLE IF NOT EXISTS notifications_read (
  admin_id INT NOT NULL,
  ref VARCHAR(100) NOT NULL,
  PRIMARY KEY (admin_id, ref)
);
CREATE TABLE IF NOT EXISTS admin_sessions (
  sid CHAR(64) PRIMARY KEY,
  user_id INT NOT NULL,
  ip VARCHAR(45) NOT NULL,
  agent VARCHAR(200) NOT NULL,
  started DATETIME NOT NULL,
  last_seen DATETIME NOT NULL,
  ended TINYINT(1) NOT NULL DEFAULT 0
);
