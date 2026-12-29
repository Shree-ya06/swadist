-- =========================================================
-- Swadista v8 — Additive Migration: Kitchen Inventory, Suppliers & Staff Event Tasks
-- Safe to run on existing database; preserves all existing tables & data.
-- =========================================================

CREATE TABLE IF NOT EXISTS suppliers (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL,
  contact_person VARCHAR(100) DEFAULT NULL,
  phone VARCHAR(20) NOT NULL,
  email VARCHAR(120) DEFAULT NULL,
  address VARCHAR(255) DEFAULT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS inventory_items (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL,
  category ENUM('Grains & Rice','Dairy & Paneer','Vegetables & Fresh','Spices & Oils','Meat & Poultry','Packing & Disposables','Beverages') NOT NULL DEFAULT 'Grains & Rice',
  unit VARCHAR(20) NOT NULL DEFAULT 'kg',
  current_qty DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  min_stock_qty DECIMAL(10,2) NOT NULL DEFAULT 10.00,
  unit_cost DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  supplier_id INT DEFAULT NULL,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_inv_sup FOREIGN KEY (supplier_id) REFERENCES suppliers(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS inventory_purchases (
  id INT AUTO_INCREMENT PRIMARY KEY,
  item_id INT NOT NULL,
  supplier_id INT DEFAULT NULL,
  qty_added DECIMAL(10,2) NOT NULL,
  unit_cost DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  total_cost DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  purchase_date DATE NOT NULL,
  note VARCHAR(255) DEFAULT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_pur_item FOREIGN KEY (item_id) REFERENCES inventory_items(id) ON DELETE CASCADE,
  CONSTRAINT fk_pur_sup FOREIGN KEY (supplier_id) REFERENCES suppliers(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS event_tasks (
  id INT AUTO_INCREMENT PRIMARY KEY,
  booking_id INT NOT NULL,
  staff_id INT DEFAULT NULL,
  task_title VARCHAR(150) NOT NULL,
  phase ENUM('Preparation','Packing','Dispatch','Venue Setup','Service') NOT NULL DEFAULT 'Preparation',
  status ENUM('Pending','In Progress','Completed') NOT NULL DEFAULT 'Pending',
  updated_by VARCHAR(100) DEFAULT NULL,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_et_booking (booking_id),
  INDEX idx_et_staff (staff_id),
  CONSTRAINT fk_et_booking FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE CASCADE,
  CONSTRAINT fk_et_staff FOREIGN KEY (staff_id) REFERENCES crew_directory(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
