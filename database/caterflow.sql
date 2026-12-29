-- =========================================================
-- Swadista v2 — Full Schema with Advance Payment
-- =========================================================
CREATE DATABASE IF NOT EXISTS caterflow CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE caterflow;

DROP TABLE IF EXISTS booking_menu_items;
DROP TABLE IF EXISTS feedback;
DROP TABLE IF EXISTS contact_messages;
DROP TABLE IF EXISTS bookings;
DROP TABLE IF EXISTS menu_items;
DROP TABLE IF EXISTS packages;
DROP TABLE IF EXISTS admins;
DROP TABLE IF EXISTS users;

CREATE TABLE users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    full_name VARCHAR(120) NOT NULL,
    email VARCHAR(150) NOT NULL UNIQUE,
    phone VARCHAR(20) NOT NULL,
    password VARCHAR(255) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE admins (
    id INT AUTO_INCREMENT PRIMARY KEY,
    full_name VARCHAR(120) NOT NULL,
    email VARCHAR(150) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE packages (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(120) NOT NULL,
    description TEXT,
    price_per_guest DECIMAL(10,2) NOT NULL,
    features TEXT DEFAULT NULL,
    badge VARCHAR(50) DEFAULT NULL,
    is_active TINYINT(1) DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE menu_items (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(150) NOT NULL,
    category ENUM('Starter','Main Course','Dessert','Beverage','Live Counter') NOT NULL,
    description VARCHAR(255),
    price DECIMAL(10,2) NOT NULL DEFAULT 0,
    image_url VARCHAR(500) DEFAULT NULL,
    is_veg TINYINT(1) DEFAULT 1,
    is_active TINYINT(1) DEFAULT 1
);

CREATE TABLE bookings (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    package_id INT NOT NULL,
    event_date DATE NOT NULL,
    event_type VARCHAR(100) DEFAULT NULL,
    guest_count INT NOT NULL,
    venue_address VARCHAR(255),
    base_amount DECIMAL(10,2) NOT NULL DEFAULT 0,
    menu_amount DECIMAL(10,2) NOT NULL DEFAULT 0,
    total_amount DECIMAL(10,2) NOT NULL DEFAULT 0,
    advance_amount DECIMAL(10,2) NOT NULL DEFAULT 0,
    balance_amount DECIMAL(10,2) NOT NULL DEFAULT 0,
    advance_percent TINYINT NOT NULL DEFAULT 30,
    payment_status ENUM('Pending','Advance Paid','Fully Paid') DEFAULT 'Pending',
    status ENUM('Pending','Confirmed','Completed','Cancelled') DEFAULT 'Pending',
    notes TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (package_id) REFERENCES packages(id)
);

CREATE TABLE booking_menu_items (
    id INT AUTO_INCREMENT PRIMARY KEY,
    booking_id INT NOT NULL,
    menu_item_id INT NOT NULL,
    price_at_booking DECIMAL(10,2) NOT NULL,
    FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE CASCADE,
    FOREIGN KEY (menu_item_id) REFERENCES menu_items(id)
);

CREATE TABLE feedback (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    booking_id INT DEFAULT NULL,
    rating TINYINT NOT NULL DEFAULT 5,
    message TEXT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

CREATE TABLE contact_messages (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(120) NOT NULL,
    email VARCHAR(150) NOT NULL,
    subject VARCHAR(150),
    message TEXT NOT NULL,
    is_read TINYINT(1) DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- =========================================================
-- SEED DATA
-- =========================================================

INSERT INTO packages (name, description, price_per_guest, features, badge) VALUES
('Classic Service',
 'Ideal for housewarmings, kitty parties, and family get-togethers with wholesome home-style service.',
 199.00,
 'Welcome Drink|2 Veg Mains|Steamed Rice & Dal/Sambar|Papad, Pickle & Salad|1 Traditional Sweet|Serving Staff',
 'Popular'),
('Festive Feast',
 'Our most booked package for birthdays, engagements, and corporate events with rich variety.',
 349.00,
 'Welcome Mocktail|2 Starters|3 Main Course Dishes|Biryani / Pulao & Indian Breads|2 Desserts|Uniformed Buffet Crew',
 'Best Value'),
('Royal Banquet',
 'Grand wedding & reception spread with live counters, chef supervision, and premium presentation.',
 499.00,
 'Premium Welcome Bar|3 Starters|4 Main Course Dishes|Dum Biryani & Assorted Breads|2 Desserts|1 Live Counter|Dedicated Captain & Head Chef',
 'Signature');

INSERT INTO menu_items (name, category, description, price, image_url, is_veg) VALUES
('Paneer Tikka','Starter','Smoky chargrilled cottage cheese with spiced yoghurt marinade.',120.00,'assets/img/dishes/starter-hero.jpg',1),
('Veg Spring Rolls','Starter','Crispy golden rolls packed with julienned fresh vegetables.',90.00,'https://images.unsplash.com/photo-1606502973842-f64bc2785fe5?w=600&h=420&fit=crop&auto=format&q=85',1),
('Hara Bhara Kebab','Starter','Green pea and spinach patties with a hint of chaat masala.',80.00,'https://images.unsplash.com/photo-1601050690597-df0568f70950?w=600&h=420&fit=crop&auto=format&q=85',1),
('Chicken Seekh Kebab','Starter','Juicy minced chicken skewers roasted over a charcoal flame.',150.00,'https://images.unsplash.com/photo-1599487488170-d11ec9c172f0?w=600&h=420&fit=crop&auto=format&q=85',0),
('Fish Fingers','Starter','Golden crispy fish fingers served with a tangy cocktail dip.',160.00,'https://images.unsplash.com/photo-1544943910-4c1dc44aab44?w=600&h=420&fit=crop&auto=format&q=85',0),
('Paneer Butter Masala','Main Course','Rich velvety tomato curry with tender cottage cheese cubes.',180.00,'https://images.unsplash.com/photo-1631452180519-c014fe946bc7?w=600&h=420&fit=crop&auto=format&q=85',1),
('Dal Makhani','Main Course','Slow-cooked black lentils finished with cream and smoked butter.',140.00,'https://images.unsplash.com/photo-1546833999-b9f581a1996d?w=600&h=420&fit=crop&auto=format&q=85',1),
('Shahi Paneer','Main Course','Cottage cheese in a royal cashew and cream gravy.',200.00,'https://images.unsplash.com/photo-1585937421612-70a008356fbe?w=600&h=420&fit=crop&auto=format&q=85',1),
('Veg Biryani','Main Course','Fragrant basmati rice layered with spiced mixed vegetables.',150.00,'assets/img/dishes/veg-biryani.jpg',1),
('Butter Chicken','Main Course','Iconic creamy tomato-based chicken curry. A crowd favourite.',220.00,'https://images.unsplash.com/photo-1603894584373-5ac82b2ae398?w=600&h=420&fit=crop&auto=format&q=85',0),
('Mutton Rogan Josh','Main Course','Slow-braised Kashmiri mutton in aromatic whole spices.',260.00,'https://images.unsplash.com/photo-1574484284002-952d92456975?w=600&h=420&fit=crop&auto=format&q=85',0),
('Chicken Biryani','Main Course','Hyderabadi dum biryani with tender chicken and caramelised onions.',200.00,'assets/img/dishes/biryani-hero.jpg',0),
('Gulab Jamun','Dessert','Soft milk-solid dumplings soaked in cardamom rose syrup.',60.00,'assets/img/dishes/dessert-hero.jpg',1),
('Rasmalai','Dessert','Delicate paneer discs floating in saffron-infused thickened milk.',70.00,'assets/img/dishes/dessert-hero.jpg',1),
('Gajar Halwa','Dessert','Slow-cooked carrot pudding with ghee, milk, and dried fruits.',65.00,'assets/img/dishes/gajar-halwa.jpg',1),
('Ice Cream Sundae','Dessert','Three-scoop sundae with warm chocolate fudge and toppings.',80.00,'https://images.unsplash.com/photo-1563805042-7684c019e1cb?w=600&h=420&fit=crop&auto=format&q=85',1),
('Fresh Lime Soda','Beverage','Sparkling lime soda served sweet, salted, or mixed.',40.00,'https://images.unsplash.com/photo-1513558161293-cdaf765ed2fd?w=600&h=420&fit=crop&auto=format&q=85',1),
('Masala Chai','Beverage','Freshly brewed spiced Indian tea with ginger and cardamom.',30.00,'https://images.unsplash.com/photo-1561336313-0bd5e0b27ec8?w=600&h=420&fit=crop&auto=format&q=85',1),
('Signature Mocktail','Beverage','Seasonal fruit mocktail prepared fresh at your event.',60.00,'https://images.unsplash.com/photo-1536935338788-846bb9981813?w=600&h=420&fit=crop&auto=format&q=85',1),
('Live Pasta Counter','Live Counter','Freshly tossed pasta in your choice of sauce prepared live.',220.00,'https://images.unsplash.com/photo-1555949258-eb67b1ef0ceb?w=600&h=420&fit=crop&auto=format&q=85',1),
('Live Chaat Corner','Live Counter','Classic street-style chaat and pani puri made fresh on demand.',150.00,'https://images.unsplash.com/photo-1606491956689-2ea866880c84?w=600&h=420&fit=crop&auto=format&q=85',1),
('Live Dosa Station','Live Counter','Crispy paper-thin dosas with sambar and four chutneys.',130.00,'assets/img/dishes/masala-dosa.jpg',1);
