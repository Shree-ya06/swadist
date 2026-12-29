-- =========================================================
-- Swadista — Optional Realistic Demo Entries (for GitHub / Fresh Setup)
-- Safe to import after caterflow.sql and alter_v3..alter_v7_gps.sql
-- =========================================================

-- 1. Sample Customers (Password for all demo users: Swadista@123)
INSERT IGNORE INTO users (full_name, email, phone, password, is_verified) VALUES
('Priya Suvarna', 'priya.suvarna@example.com', '9845123401', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 1),
('Rahul Kumar', 'rahul.kumar@example.com', '9845123402', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 1),
('Anjali Shetty', 'anjali.shetty@example.com', '9845123403', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 1);

-- 2. Sample Fleet Vehicles
INSERT IGNORE INTO vehicles (reg_no, vehicle_type, capacity_guests, is_available) VALUES
('KA 19 AB 1234', 'Insulated Catering Van', 600, 1),
('KA 19 CD 5678', 'Heavy Banquet Truck', 1500, 1),
('KA 19 EF 9012', 'Mini Express Van', 250, 1);

-- 3. Sample Crew Directory (Driver PIN: 1234)
INSERT IGNORE INTO crew_directory (full_name, role, phone, pin_hash, is_available) VALUES
('Ramesh Shetty', 'Head Chef', '9901657801', NULL, 1),
('Deepak Rao', 'Captain', '9901657802', NULL, 1),
('Suresh Poojary', 'Driver', '9901657803', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 1),
('Mahesh Nayak', 'Driver', '9901657804', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 1);

-- 4. Sample Contact Inquiries
INSERT INTO contact_messages (name, email, phone, subject, message) VALUES
('Kavitha Rai', 'kavitha.rai@example.com', '9845123499', 'Wedding Reception Inquiry (400 Guests)', 'Looking for a Pure Veg + Live Dosa & Chaat counter setup in Bantwal next month.'),
('Vikram Alva', 'vikram.alva@example.com', '9845123488', 'Corporate Annual Lunch Quote', 'Need boxed and buffet lunch options for 180 employees at Adyar.');
