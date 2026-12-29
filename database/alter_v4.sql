-- =========================================================
-- Swadista v4 — Live Order Tracking, Payment Log, Crew, Reviews
-- Run in phpMyAdmin -> caterflow database -> SQL tab (after alter_v3.sql)
-- =========================================================

ALTER TABLE bookings
  ADD COLUMN track_stage TINYINT     NOT NULL DEFAULT 1 AFTER status,
  ADD COLUMN vehicle_no  VARCHAR(30) DEFAULT NULL,
  ADD COLUMN eta_text    VARCHAR(60) DEFAULT NULL;

ALTER TABLE feedback
  ADD COLUMN food_rating    TINYINT DEFAULT NULL AFTER rating,
  ADD COLUMN service_rating TINYINT DEFAULT NULL AFTER food_rating,
  ADD COLUMN timing_rating  TINYINT DEFAULT NULL AFTER service_rating;

-- Timeline of every stage change (kitchen -> dispatch -> venue -> serving)
CREATE TABLE booking_track (
  id         INT AUTO_INCREMENT PRIMARY KEY,
  booking_id INT NOT NULL,
  stage      TINYINT NOT NULL,
  note       VARCHAR(255) DEFAULT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX (booking_id),
  FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE CASCADE
);

-- Every rupee received against a booking
CREATE TABLE payment_log (
  id          INT AUTO_INCREMENT PRIMARY KEY,
  booking_id  INT NOT NULL,
  amount      DECIMAL(10,2) NOT NULL,
  kind        ENUM('Advance','Balance','Refund') NOT NULL DEFAULT 'Advance',
  method      VARCHAR(30)  DEFAULT NULL,
  reference   VARCHAR(60)  DEFAULT NULL,
  recorded_by ENUM('Customer','Admin') NOT NULL DEFAULT 'Customer',
  paid_at     TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX (booking_id),
  FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE CASCADE
);

-- Chefs, captains, servers and drivers assigned to an event
CREATE TABLE booking_staff (
  id         INT AUTO_INCREMENT PRIMARY KEY,
  booking_id INT NOT NULL,
  staff_name VARCHAR(100) NOT NULL,
  role       ENUM('Head Chef','Captain','Server','Driver','Helper') NOT NULL DEFAULT 'Server',
  phone      VARCHAR(20) DEFAULT NULL,
  INDEX (booking_id),
  FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE CASCADE
);
