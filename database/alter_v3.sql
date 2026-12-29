-- Run this in phpMyAdmin → caterflow → SQL tab
-- Adds new venue columns to existing bookings table

ALTER TABLE bookings
  ADD COLUMN venue_name    VARCHAR(150) DEFAULT NULL AFTER venue_address,
  ADD COLUMN venue_city    VARCHAR(100) DEFAULT NULL AFTER venue_name,
  ADD COLUMN venue_state   VARCHAR(100) DEFAULT NULL AFTER venue_city,
  ADD COLUMN venue_pincode VARCHAR(10)  DEFAULT NULL AFTER venue_state,
  ADD COLUMN venue_landmark VARCHAR(255) DEFAULT NULL AFTER venue_pincode;
