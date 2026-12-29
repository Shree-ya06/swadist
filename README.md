# Swadista — Smart Catering Booking & Pin-to-Pin Live GPS Tracking System

**Swadista** is a full-stack commercial catering management platform built with **PHP 8+, MySQL, HTML5, CSS3, JavaScript, Bootstrap 5, Leaflet.js, OpenStreetMap, OSRM, and Chart.js**. It handles everything from customer menu customization and live date capacity checks to 9-stage pin-to-pin order tracking, real-time driver GPS delivery maps, and admin fleet operations.

---

## Key Features

### Customer Experience
- **Smart Menu Explorer:** Filter dishes by category (`Starter`, `Main Course`, `Dessert`, `Beverage`, `Live Counter`), dietary preference (**Pure Veg / Non-Veg**), and instant live search.
- **Instant Catering Estimator & Live Date Checker:** Interactive guest-count slider (`50–1,000+`), package tier & service style selector, crew estimator, and real-time kitchen/slot availability check (`check_availability.php`) before booking.
- **Pin-to-Pin 9-Stage Order Tracker (`track.php`):** Tracks every milestone from Booking & Advance Payment through Kitchen Preparation, Dispatch, Venue Arrival, Setup, Serving, and Event Completion.
- **Live GPS Delivery Map (Leaflet + OpenStreetMap + OSRM):** Appears automatically when an order is dispatched, polling real driver coordinates (`api/gps.php`), geocoding the event venue, and drawing the live driving route and ETA with zero API keys required.
- **Customer Dashboard (`my_bookings.php`):** Summary KPIs, filter tabs (`All`, `Upcoming`, `Live GPS`, `Completed`, `Cancelled`), 1-click **Settle Balance**, printable **Invoice (`invoice.php`)**, self-service cancellation with advance refund logging, and **Free Tasting (`tasting.php`)** booking.
- **Authentication & OTP:** Secure password hashing, session regeneration, CSRF protection, and OTP verification via Gmail SMTP or MSG91 SMS.

### Staff Portal (`staff/`)
- Mobile-friendly **Staff Portal** (`staff/login.php`, `staff/index.php`) for Head Chefs, Captains, Servers, and Helpers using Mobile + hashed Staff PIN.
- Displays **My Work Schedule** (including ordered Kitchen Menu dishes, guest count, venue, and dietary notes) and **My Assigned Tasks & Responsibilities** with date-validated status updates (`Pending` → `In Progress` → `Completed`).

### Driver Console (`driver/`)
- Mobile-friendly **Driver Delivery Console** (`driver/login.php`, `driver/index.php`) authenticated via registered mobile number + hashed Driver PIN.
- Enforces strict step-by-step delivery transitions (**Start Delivery & Share GPS** → **Pause/Resume GPS** → **Mark Arrived at Venue** → **Confirm Delivery Completed**) backed by server-side validation in `api/gps.php`.

### Admin Operations & Dispatch (`admin/`)
- **Dashboard & Analytics (`admin/dashboard.php`):** Live revenue, booking trends, and operational KPIs.
- **Dispatch Board & Live Map (`admin/dispatch.php`, `admin/delivery_map.php`):** Monitor upcoming events, crew assignments, vehicle conflicts, and live GPS freshness (`Live`, `Delayed`, `Disconnected`).
- **Capacity, Fleet & Crew (`admin/operations.php`):** Configure daily/slot booking limits, advance booking windows, blackout dates, serviceable pincode prefixes, vehicle fleet, crew directory, and Razorpay keys.
- **Kitchen / Inventory & Suppliers (`admin/inventory.php`):** Ingredient stock tracking, supplier directory, purchase records, non-negative stock usage, low-stock alerts, and 7-day event ingredient requirement calculation.
- **Business Reports (`admin/reports.php`):** Date-range revenue, collected vs refunded ledger, package performance, and CSV export.
- **Catalog, Logs & Kitchen Sheets (`admin/packages.php`, `admin/menu_items.php`, `admin/print_sheet.php`, `admin/sms_log.php`):** Full CRUD with server-side validation, printable kitchen prep sheets, and SMS/Email delivery logs.

---

## Tech Stack
- **Backend:** PHP 8+ (MySQLi prepared statements, CSRF tokens, `password_hash`)
- **Database:** MySQL / MariaDB
- **Frontend:** HTML5, CSS3, Bootstrap 5, Vanilla JavaScript (`swadista-validate.js`, `swadista-fx.js`)
- **Maps & Routing:** Leaflet 1.9.4 + OpenStreetMap + Nominatim + OSRM (zero API key required)

---

## Local Setup (XAMPP)
1. Clone or copy this repository into `C:\xampp\htdocs\swadist`.
2. Start **Apache** and **MySQL** in XAMPP Control Panel.
3. Open **phpMyAdmin** (`http://localhost/phpmyadmin`), create a database (e.g. `caterflow`), and import:
   - `database/caterflow.sql`
   - `database/alter_v3.sql` through `database/alter_v8_ops_inventory_staff.sql` (and optionally `database/demo_entries.sql` for sample data)
4. Verify database connection settings in `config/db.php`.
5. Open `http://localhost/swadist/` in your browser.

---

## Security Notes
- Sensitive runtime configuration files (`config/*_settings.json` for Gmail SMTP, MSG91, and Razorpay) are excluded via `.gitignore` so credentials are never committed to GitHub.
- All state-changing forms and API endpoints enforce CSRF verification, server-side authorization, and prepared SQL statements.
