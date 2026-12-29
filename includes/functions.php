<?php
/**
 * Swadista - Common helper functions
 */

function clean($conn, $value) {
    return htmlspecialchars(trim($conn->real_escape_string($value)));
}

function is_logged_in() {
    return isset($_SESSION['user_id']);
}

function is_admin() {
    return isset($_SESSION['admin_id']);
}

function require_login() {
    if (!is_logged_in()) {
        header('Location: login.php');
        exit;
    }
}

function require_admin() {
    if (!is_admin()) {
        header('Location: login.php');
        exit;
    }
}

function csrf_token() {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field() {
    return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars(csrf_token()) . '">';
}

function verify_csrf() {
    $tok = $_POST['csrf_token'] ?? '';
    return is_string($tok) && $tok !== '' && hash_equals(csrf_token(), $tok);
}

/* =========================================================
   Authentication Rate Limiting (5 fails -> 15 min lock)
   ========================================================= */
function login_is_blocked($conn, $email, &$minsLeft = 0) {
    $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    $em = strtolower(trim($email));
    try {
        $st = $conn->prepare("SELECT COUNT(*) c, MAX(attempted_at) last_at FROM login_attempts WHERE (ip_addr=? OR email=?) AND attempted_at > DATE_SUB(NOW(), INTERVAL 15 MINUTE)");
        $st->bind_param('ss', $ip, $em);
        $st->execute();
        $row = $st->get_result()->fetch_assoc();
        $st->close();
        if ($row && (int)$row['c'] >= 5) {
            $minsLeft = max(1, (int)ceil((strtotime($row['last_at']) + 900 - time()) / 60));
            return true;
        }
        return false;
    } catch (Throwable $e) {
        $fails = $_SESSION['auth_fails'][$em] ?? ['c' => 0, 't' => 0];
        if ($fails['c'] >= 5 && (time() - $fails['t']) < 900) {
            $minsLeft = max(1, (int)ceil((900 - (time() - $fails['t'])) / 60));
            return true;
        }
        return false;
    }
}

function login_record_fail($conn, $email) {
    $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    $em = strtolower(trim($email));
    try {
        $st = $conn->prepare("INSERT INTO login_attempts (ip_addr, email) VALUES (?, ?)");
        $st->bind_param('ss', $ip, $em);
        $st->execute();
        $st->close();
    } catch (Throwable $e) {
        $cur = $_SESSION['auth_fails'][$em] ?? ['c' => 0, 't' => 0];
        if ((time() - $cur['t']) >= 900) $cur = ['c' => 0, 't' => time()];
        $cur['c']++; $cur['t'] = time();
        $_SESSION['auth_fails'][$em] = $cur;
    }
}

function login_clear_fails($conn, $email) {
    $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    $em = strtolower(trim($email));
    unset($_SESSION['auth_fails'][$em]);
    try {
        $st = $conn->prepare("DELETE FROM login_attempts WHERE ip_addr=? OR email=?");
        $st->bind_param('ss', $ip, $em);
        $st->execute();
        $st->close();
    } catch (Throwable $e) {}
}

/* =========================================================
   Dynamic Catering Capacity & Availability Settings
   ========================================================= */
function get_catering_settings($conn) {
    $defaults = [
        'max_bookings_per_day'  => '4',
        'max_bookings_per_slot' => '3',
        'max_guests_per_event'  => '5000',
        'min_advance_days'      => '1',
        'max_advance_days'      => '730',
        'blackout_dates'        => '',
        'allowed_pin_prefixes'  => '56,57,58,59,671',
    ];
    try {
        $r = $conn->query("SELECT setting_key, setting_value FROM catering_settings");
        if ($r) {
            while ($row = $r->fetch_assoc()) {
                $defaults[$row['setting_key']] = $row['setting_value'];
            }
        }
    } catch (Throwable $e) {}
    return $defaults;
}

function flash($key, $message = null) {
    if ($message !== null) {
        $_SESSION['flash'][$key] = $message;
        return;
    }
    if (isset($_SESSION['flash'][$key])) {
        $msg = $_SESSION['flash'][$key];
        unset($_SESSION['flash'][$key]);
        return $msg;
    }
    return null;
}

function status_badge_class($status) {
    switch ($status) {
        case 'Pending': return 'badge-pending';
        case 'Confirmed': return 'badge-confirmed';
        case 'Completed': return 'badge-completed';
        case 'Cancelled': return 'badge-cancelled';
        default: return 'badge-secondary';
    }
}

function rupee($amount) {
    return '₹' . number_format((float)$amount, 2);
}


/* =========================================================
   Live order tracking helpers
   ========================================================= */

/** The 9 stages every event passes through, pin to pin. */
function track_stages() {
    return [
        1 => ['Booking Received',         'bi-journal-check',     'We have your request and our team is reviewing it.'],
        2 => ['Advance Paid · Date Locked','bi-shield-check',      'Advance received. Your date is reserved for you.'],
        3 => ['Menu & Headcount Confirmed','bi-clipboard-check',   'Menu, guest count and venue details are finalised.'],
        4 => ['Kitchen Preparation',      'bi-fire',              'Our chefs are cooking your menu fresh.'],
        5 => ['Dispatched to Venue',      'bi-truck',             'Food is packed hot and on its way to your venue.'],
        6 => ['Reached Venue',            'bi-geo-alt-fill',      'Our team has arrived at your event location.'],
        7 => ['Setup Complete',           'bi-columns-gap',       'Counters, tables and serving stations are ready.'],
        8 => ['Serving in Progress',      'bi-people-fill',       'Our service crew is serving your guests.'],
        9 => ['Event Completed',          'bi-patch-check-fill',  'Thank you! We hope every guest enjoyed the meal.'],
    ];
}

function booking_code($b) {
    return 'SW-' . date('Y', strtotime($b['created_at'])) . '-' . str_pad($b['id'], 4, '0', STR_PAD_LEFT);
}

/** Current stage, taking payment and completion into account. */
function effective_stage($b) {
    $s = (int)($b['track_stage'] ?? 1);
    if (($b['payment_status'] ?? 'Pending') !== 'Pending') $s = max($s, 2);
    if (($b['status'] ?? '') === 'Completed') $s = 9;
    return max(1, min(9, $s));
}

function days_to_event($date) {
    return (int)floor((strtotime($date) - strtotime(date('Y-m-d'))) / 86400);
}

function maps_link($address) {
    return 'https://www.google.com/maps/search/?api=1&query=' . urlencode($address);
}

function log_track($conn, $bookingId, $stage, $note = '') {
    $note = $note === '' ? null : $note;
    $st = $conn->prepare("INSERT INTO booking_track (booking_id, stage, note) VALUES (?,?,?)");
    $st->bind_param('iis', $bookingId, $stage, $note);
    $st->execute();
    $st->close();
}


/** Net amount received so far (advance + balance - refunds). Falls back to payment_status if no log rows. */
function booking_paid_total($conn, $b) {
    $id = (int)$b['id'];
    $r  = $conn->query("SELECT COUNT(*) c, COALESCE(SUM(CASE WHEN kind='Refund' THEN -amount ELSE amount END),0) s FROM payment_log WHERE booking_id=$id")->fetch_assoc();
    if ((int)$r['c'] > 0) return (float)$r['s'];
    if (($b['payment_status'] ?? '') === 'Advance Paid') return (float)$b['advance_amount'];
    if (($b['payment_status'] ?? '') === 'Fully Paid')   return (float)$b['total_amount'];
    return 0.0;
}

/** Return the serving time string (e.g. '12:30 PM') if event is today (or past) and serving time has already passed, else null. */
function serving_time_passed($eventDate, $notes) {
    $d = days_to_event($eventDate);
    if ($d > 0) return null;
    if (preg_match('/Serving:\s*([0-9]{1,2}:[0-9]{2}\s*(?:AM|PM)?)/i', (string)$notes, $m)) {
        $srvTs = strtotime($eventDate . ' ' . $m[1]);
        if ($srvTs && time() > $srvTs) return trim($m[1]);
    }
    return $d < 0 ? date('d M Y', strtotime($eventDate)) : null;
}

require_once __DIR__ . '/sms.php';
require_once __DIR__ . '/mailer.php';
