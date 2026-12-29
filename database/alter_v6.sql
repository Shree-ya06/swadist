-- =========================================================
-- Swadista v6 — Production Security, Dynamic Capacity, Fleet & Crew
-- Safe additive migration: preserves all existing records.
-- Run in phpMyAdmin -> caterflow -> SQL tab
-- =========================================================

CREATE TABLE IF NOT EXISTS catering_settings (
  setting_key   VARCHAR(60) PRIMARY KEY,
  setting_value TEXT NOT NULL,
  updated_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

INSERT IGNORE INTO catering_settings (setting_key, setting_value) VALUES
('max_bookings_per_day',  '4'),
('max_bookings_per_slot', '3'),
('max_guests_per_event',  '5000'),
('min_advance_days',      '1'),
('max_advance_days',      '730'),
('blackout_dates',        ''),
('allowed_pin_prefixes',  '56,57,58,59,671');

CREATE TABLE IF NOT EXISTS vehicles (
  id              INT AUTO_INCREMENT PRIMARY KEY,
  reg_no          VARCHAR(30) NOT NULL UNIQUE,
  vehicle_type    VARCHAR(60) NOT NULL DEFAULT 'Insulated Catering Van',
  capacity_guests INT NOT NULL DEFAULT 500,
  is_available    TINYINT(1) NOT NULL DEFAULT 1,
  created_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS crew_directory (
  id           INT AUTO_INCREMENT PRIMARY KEY,
  full_name    VARCHAR(100) NOT NULL,
  role         ENUM('Head Chef','Captain','Server','Driver','Helper') NOT NULL DEFAULT 'Server',
  phone        VARCHAR(20) NOT NULL,
  is_available TINYINT(1) NOT NULL DEFAULT 1,
  created_at   TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS login_attempts (
  id           INT AUTO_INCREMENT PRIMARY KEY,
  ip_addr      VARCHAR(45) NOT NULL,
  email        VARCHAR(150) NOT NULL,
  attempted_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX (ip_addr, attempted_at),
  INDEX (email, attempted_at)
);

ALTER TABLE bookings
  ADD COLUMN IF NOT EXISTS rejection_reason  VARCHAR(255) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS modification_note VARCHAR(255) DEFAULT NULL;
