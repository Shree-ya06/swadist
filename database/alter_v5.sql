-- =========================================================
-- Swadista v5 — SMS log, OTP codes, event reminders
-- Run in phpMyAdmin -> caterflow database -> SQL tab (after alter_v4.sql)
-- =========================================================

ALTER TABLE bookings
  ADD COLUMN reminder_sent TINYINT(1) NOT NULL DEFAULT 0;

CREATE TABLE otp_codes (
  id         INT AUTO_INCREMENT PRIMARY KEY,
  phone      VARCHAR(15) NOT NULL,
  purpose    ENUM('register','login') NOT NULL,
  code_hash  VARCHAR(255) NOT NULL,
  expires_at DATETIME NOT NULL,
  attempts   TINYINT NOT NULL DEFAULT 0,
  used       TINYINT(1) NOT NULL DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX (phone, purpose)
);

CREATE TABLE sms_log (
  id                INT AUTO_INCREMENT PRIMARY KEY,
  user_id           INT DEFAULT NULL,
  booking_id        INT DEFAULT NULL,
  phone             VARCHAR(20) NOT NULL,
  template_key      VARCHAR(30) NOT NULL,
  message           VARCHAR(500) NOT NULL,
  status            ENUM('Sent','Failed','Demo') NOT NULL,
  provider_response VARCHAR(500) DEFAULT NULL,
  created_at        TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX (booking_id),
  INDEX (created_at)
);
