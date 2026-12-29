-- =========================================================
-- Swadista v7 — Real-Time GPS Delivery Tracking
-- Safe additive migration: preserves all existing records.
-- Run in phpMyAdmin -> caterflow -> SQL tab
-- =========================================================

ALTER TABLE crew_directory
  ADD COLUMN IF NOT EXISTS pin_hash VARCHAR(255) DEFAULT NULL;

INSERT IGNORE INTO catering_settings (setting_key, setting_value) VALUES
('gps_retention_days', '7');

CREATE TABLE IF NOT EXISTS delivery_tracking (
  id                  INT AUTO_INCREMENT PRIMARY KEY,
  booking_id          INT NOT NULL UNIQUE,
  driver_id           INT NOT NULL,
  vehicle_id          INT DEFAULT NULL,
  vehicle_no          VARCHAR(30) DEFAULT NULL,
  scheduled_departure DATETIME DEFAULT NULL,
  delivery_status     ENUM('Assigned','Dispatched','On the Way','Paused','Arrived','Completed','Cancelled') NOT NULL DEFAULT 'Assigned',
  tracking_active     TINYINT(1) NOT NULL DEFAULT 0,
  started_at          DATETIME DEFAULT NULL,
  last_update_at      DATETIME DEFAULT NULL,
  arrived_at          DATETIME DEFAULT NULL,
  completed_at        DATETIME DEFAULT NULL,
  last_lat            DECIMAL(10,7) DEFAULT NULL,
  last_lng            DECIMAL(10,7) DEFAULT NULL,
  last_accuracy       DECIMAL(8,2) DEFAULT NULL,
  venue_lat           DECIMAL(10,7) DEFAULT NULL,
  venue_lng           DECIMAL(10,7) DEFAULT NULL,
  eta_minutes         INT DEFAULT NULL,
  eta_text_calc       VARCHAR(80) DEFAULT NULL,
  created_at          TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_driver_status (driver_id, delivery_status),
  INDEX idx_active_upd (tracking_active, last_update_at),
  FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS delivery_locations (
  id          BIGINT AUTO_INCREMENT PRIMARY KEY,
  booking_id  INT NOT NULL,
  driver_id   INT NOT NULL,
  latitude    DECIMAL(10,7) NOT NULL,
  longitude   DECIMAL(10,7) NOT NULL,
  accuracy    DECIMAL(8,2) NOT NULL,
  recorded_at DATETIME NOT NULL,
  received_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_booking_time (booking_id, received_at),
  FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE CASCADE
);
