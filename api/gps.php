<?php
/**
 * Swadista — Real-Time GPS Delivery Tracking API
 * Actions: start, update, pause, resume, arrive, complete (POST, driver) | latest, history (GET, owner/admin/driver)
 */
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';
header('Content-Type: application/json');

function gps_out($code, array $data) {
    http_response_code($code);
    echo json_encode($data);
    exit;
}

$action = $_GET['action'] ?? $_POST['action'] ?? '';
$isPost = ($_SERVER['REQUEST_METHOD'] === 'POST');

/* Read JSON body if sent */
$jsonBody = null;
if ($isPost && str_contains($_SERVER['CONTENT_TYPE'] ?? '', 'application/json')) {
    $jsonBody = json_decode(file_get_contents('php://input'), true) ?: [];
}
$in = fn($k, $def = null) => $jsonBody[$k] ?? $_POST[$k] ?? $_GET[$k] ?? $def;

$bookingId = (int)$in('booking_id', 0);
if ($bookingId <= 0) gps_out(400, ['ok' => false, 'error' => 'Invalid booking_id']);

/* ── READ ENDPOINTS (latest / history) ── */
if (!$isPost && in_array($action, ['latest', 'history'])) {
    $uid      = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : 0;
    $adminId  = isset($_SESSION['admin_id']) ? (int)$_SESSION['admin_id'] : 0;
    $driverId = isset($_SESSION['driver_id']) ? (int)$_SESSION['driver_id'] : 0;

    if (!$uid && !$adminId && !$driverId) {
        gps_out(401, ['ok' => false, 'error' => 'Authentication required.']);
    }

    $st = $conn->prepare(
        "SELECT dt.*, b.user_id, b.status AS booking_status, b.track_stage, b.venue_address, b.event_date, b.event_type, b.created_at AS b_created,
                cd.full_name AS driver_name
         FROM delivery_tracking dt
         JOIN bookings b ON dt.booking_id = b.id
         LEFT JOIN crew_directory cd ON dt.driver_id = cd.id
         WHERE dt.booking_id = ? LIMIT 1"
    );
    $st->bind_param('i', $bookingId);
    $st->execute();
    $row = $st->get_result()->fetch_assoc();
    $st->close();

    if (!$row) gps_out(404, ['ok' => false, 'error' => 'No delivery tracking assigned for this booking.']);

    $authorized = ($adminId > 0)
               || ($uid > 0 && (int)$row['user_id'] === $uid)
               || ($driverId > 0 && (int)$row['driver_id'] === $driverId);
    if (!$authorized) gps_out(403, ['ok' => false, 'error' => 'Unauthorized access to this booking.']);

    if ($action === 'history') {
        $pts = [];
        $hr = $conn->prepare("SELECT latitude, longitude, accuracy, recorded_at, received_at FROM delivery_locations WHERE booking_id=? ORDER BY id DESC LIMIT 100");
        $hr->bind_param('i', $bookingId);
        $hr->execute();
        $res = $hr->get_result();
        while ($p = $res->fetch_assoc()) $pts[] = $p;
        $hr->close();
        gps_out(200, ['ok' => true, 'points' => array_reverse($pts)]);
    }

    $secsSince = $row['last_update_at'] ? max(0, time() - strtotime($row['last_update_at'])) : null;
    $freshness = 'offline';
    if ($row['delivery_status'] === 'Paused') {
        $freshness = 'paused';
    } elseif ($row['delivery_status'] === 'Arrived' || $row['delivery_status'] === 'Completed') {
        $freshness = strtolower($row['delivery_status']);
    } elseif ($secsSince !== null) {
        if ($secsSince <= 45) $freshness = 'live';
        elseif ($secsSince <= 180) $freshness = 'delayed';
        else $freshness = 'stale';
    }

    gps_out(200, [
        'ok'                 => true,
        'booking_id'         => $bookingId,
        'booking_code'       => 'SW-' . date('Y', strtotime($row['b_created'])) . '-' . str_pad($bookingId, 4, '0', STR_PAD_LEFT),
        'delivery_status'    => $row['delivery_status'],
        'tracking_active'    => (bool)$row['tracking_active'],
        'driver_name'        => $row['driver_name'] ?: 'Assigned Driver',
        'vehicle_no'         => $row['vehicle_no'],
        'venue_address'      => $row['venue_address'],
        'last_lat'           => $row['last_lat'] !== null ? (float)$row['last_lat'] : null,
        'last_lng'           => $row['last_lng'] !== null ? (float)$row['last_lng'] : null,
        'last_accuracy'      => $row['last_accuracy'] !== null ? (float)$row['last_accuracy'] : null,
        'last_update_at'     => $row['last_update_at'] ? date('d M, h:i:s A', strtotime($row['last_update_at'])) : null,
        'seconds_since'      => $secsSince,
        'freshness'          => $freshness,
        'eta_minutes'        => $row['eta_minutes'] !== null ? (int)$row['eta_minutes'] : null,
        'eta_text'           => $row['eta_text_calc'],
        'arrived_at'         => $row['arrived_at'] ? date('d M, h:i A', strtotime($row['arrived_at'])) : null,
        'completed_at'       => $row['completed_at'] ? date('d M, h:i A', strtotime($row['completed_at'])) : null,
    ]);
}

/* ── WRITE ENDPOINTS (driver actions) ── */
if (!$isPost || !in_array($action, ['start', 'update', 'pause', 'resume', 'arrive', 'complete'])) {
    gps_out(405, ['ok' => false, 'error' => 'Invalid method or action.']);
}

$driverId = isset($_SESSION['driver_id']) ? (int)$_SESSION['driver_id'] : 0;
if ($driverId <= 0) gps_out(401, ['ok' => false, 'error' => 'Driver authentication required.']);

$csrfHdr = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? $in('csrf_token', '');
if (!is_string($csrfHdr) || $csrfHdr === '' || !hash_equals(csrf_token(), $csrfHdr)) {
    gps_out(403, ['ok' => false, 'error' => 'Invalid CSRF token. Please refresh.']);
}

$st = $conn->prepare(
    "SELECT dt.*, b.status AS booking_status, b.track_stage, b.event_date
     FROM delivery_tracking dt
     JOIN bookings b ON dt.booking_id = b.id
     WHERE dt.booking_id = ? AND dt.driver_id = ? LIMIT 1"
);
$st->bind_param('ii', $bookingId, $driverId);
$st->execute();
$dt = $st->get_result()->fetch_assoc();
$st->close();

if (!$dt) gps_out(403, ['ok' => false, 'error' => 'No active delivery assignment found for your account.']);
if (in_array($dt['booking_status'], ['Cancelled', 'Completed']) || in_array($dt['delivery_status'], ['Completed', 'Cancelled'])) {
    gps_out(409, ['ok' => false, 'error' => 'Delivery is already completed or cancelled.']);
}

if ($action === 'start') {
    if (!in_array($dt['delivery_status'], ['Assigned', 'Paused', 'Dispatched'])) {
        gps_out(409, ['ok' => false, 'error' => 'Delivery already in progress.']);
    }
    $days = days_to_event($dt['event_date']);
    if ($days > 0) {
        gps_out(409, ['ok' => false, 'error' => 'Delivery cannot start before Event Day (' . date('d M Y', strtotime($dt['event_date'])) . ').']);
    }
    if ($days < 0) {
        gps_out(409, ['ok' => false, 'error' => 'Cannot start delivery — Event Day (' . date('d M Y', strtotime($dt['event_date'])) . ') has already passed.']);
    }
    if (!empty($dt['scheduled_departure'])) {
        $depTs = strtotime($dt['scheduled_departure']);
        if ($depTs && time() < ($depTs - 900)) {
            gps_out(409, ['ok' => false, 'error' => 'Too early to depart. Scheduled departure is ' . date('d M, h:i A', $depTs) . ' (opens 15 mins prior).']);
        }
    }
    $conn->begin_transaction();
    try {
        $conn->query("UPDATE delivery_tracking SET delivery_status='Dispatched', tracking_active=1, started_at=COALESCE(started_at, NOW()) WHERE booking_id=$bookingId AND driver_id=$driverId");
        $wasStage = (int)$dt['track_stage'];
        $conn->query("UPDATE bookings SET track_stage=GREATEST(track_stage, 5) WHERE id=$bookingId AND status<>'Cancelled'");
        if ($wasStage < 5) {
            log_track($conn, $bookingId, 5, 'Driver started live GPS delivery (' . ($dt['vehicle_no'] ?: 'Vehicle assigned') . ').');
        }
        $conn->commit();
        if ($wasStage < 5) sms_booking_event($conn, $bookingId, 'dispatched');
    } catch (Throwable $e) {
        $conn->rollback();
        gps_out(500, ['ok' => false, 'error' => 'Could not start delivery.']);
    }
    gps_out(200, ['ok' => true, 'delivery_status' => 'Dispatched', 'tracking_active' => true]);
}

if ($action === 'pause') {
    if (!in_array($dt['delivery_status'], ['Dispatched', 'On the Way'])) {
        gps_out(409, ['ok' => false, 'error' => 'Only an active delivery can be paused.']);
    }
    $conn->query("UPDATE delivery_tracking SET delivery_status='Paused', tracking_active=0 WHERE booking_id=$bookingId AND driver_id=$driverId");
    gps_out(200, ['ok' => true, 'delivery_status' => 'Paused', 'tracking_active' => false]);
}

if ($action === 'resume') {
    if ($dt['delivery_status'] !== 'Paused' && $dt['delivery_status'] !== 'Dispatched') {
        gps_out(409, ['ok' => false, 'error' => 'Only a paused delivery can be resumed.']);
    }
    $conn->query("UPDATE delivery_tracking SET delivery_status='On the Way', tracking_active=1 WHERE booking_id=$bookingId AND driver_id=$driverId");
    gps_out(200, ['ok' => true, 'delivery_status' => 'On the Way', 'tracking_active' => true]);
}

if ($action === 'arrive') {
    if (!in_array($dt['delivery_status'], ['Dispatched', 'On the Way', 'Paused'])) {
        gps_out(409, ['ok' => false, 'error' => 'Start delivery first before marking arrival at venue.']);
    }
    $conn->begin_transaction();
    try {
        $conn->query("UPDATE delivery_tracking SET delivery_status='Arrived', tracking_active=0, arrived_at=COALESCE(arrived_at, NOW()) WHERE booking_id=$bookingId AND driver_id=$driverId");
        $wasStage = (int)$dt['track_stage'];
        $conn->query("UPDATE bookings SET track_stage=GREATEST(track_stage, 6) WHERE id=$bookingId AND status<>'Cancelled'");
        if ($wasStage < 6) {
            log_track($conn, $bookingId, 6, 'Delivery vehicle arrived at event venue.');
        }
        $conn->commit();
        if ($wasStage < 6) sms_booking_event($conn, $bookingId, 'reached');
    } catch (Throwable $e) {
        $conn->rollback();
        gps_out(500, ['ok' => false, 'error' => 'Could not mark arrival.']);
    }
    gps_out(200, ['ok' => true, 'delivery_status' => 'Arrived', 'tracking_active' => false]);
}

if ($action === 'complete') {
    if ($dt['delivery_status'] !== 'Arrived') {
        gps_out(409, ['ok' => false, 'error' => 'Please mark "Arrived at Venue" before confirming delivery completion.']);
    }
    $conn->begin_transaction();
    try {
        $conn->query("UPDATE delivery_tracking SET delivery_status='Completed', tracking_active=0, completed_at=NOW(), arrived_at=COALESCE(arrived_at, NOW()) WHERE booking_id=$bookingId AND driver_id=$driverId");
        $conn->query("UPDATE bookings SET track_stage=GREATEST(track_stage, 7) WHERE id=$bookingId AND status<>'Cancelled'");
        log_track($conn, $bookingId, 7, 'Catering delivery & unloading completed at venue.');
        /* Prune expired GPS history per retention policy */
        $cfg = get_catering_settings($conn);
        $retDays = max(1, (int)($cfg['gps_retention_days'] ?? 7));
        $conn->query("DELETE FROM delivery_locations WHERE received_at < DATE_SUB(NOW(), INTERVAL $retDays DAY)");
        $conn->commit();
    } catch (Throwable $e) {
        $conn->rollback();
        gps_out(500, ['ok' => false, 'error' => 'Could not complete delivery.']);
    }
    gps_out(200, ['ok' => true, 'delivery_status' => 'Completed', 'tracking_active' => false]);
}

/* ── GPS COORDINATE UPDATE ── */
if ($action === 'update') {
    if (!in_array($dt['delivery_status'], ['Dispatched', 'On the Way']) || !(int)$dt['tracking_active']) {
        gps_out(409, ['ok' => false, 'error' => 'Tracking is not active for this delivery.']);
    }

    /* Rate limit: minimum 8 seconds between updates */
    if ($dt['last_update_at'] !== null) {
        $diff = time() - strtotime($dt['last_update_at']);
        if ($diff < 8) {
            gps_out(429, ['ok' => false, 'throttled' => true, 'error' => 'Rate limited: wait 8 seconds between GPS updates.']);
        }
    }

    $lat = $in('latitude');
    $lng = $in('longitude');
    $acc = $in('accuracy');
    $rec = $in('recorded_at');

    if (!is_numeric($lat) || !is_numeric($lng) || !is_numeric($acc)) {
        gps_out(422, ['ok' => false, 'error' => 'Invalid numeric GPS coordinates or accuracy.']);
    }
    $lat = (float)$lat;
    $lng = (float)$lng;
    $acc = (float)$acc;

    if ($lat < -90 || $lat > 90 || $lng < -180 || $lng > 180 || (abs($lat) < 0.0001 && abs($lng) < 0.0001)) {
        gps_out(422, ['ok' => false, 'error' => 'Latitude/longitude out of valid range.']);
    }
    if ($acc < 0 || $acc > 300000) {
        gps_out(422, ['ok' => false, 'error' => 'GPS accuracy invalid (>300km).']);
    }

    $recTs = is_numeric($rec) ? (int)($rec > 20000000000 ? $rec / 1000 : $rec) : strtotime((string)$rec);
    if (!$recTs || abs(time() - $recTs) > 600) {
        gps_out(422, ['ok' => false, 'error' => 'Invalid or stale GPS timestamp (>10 min drift).']);
    }
    $recMysql = date('Y-m-d H:i:s', $recTs);

    $etaMins = $in('eta_minutes');
    $etaTxt  = trim((string)$in('eta_text', ''));
    $etaMinsVal = is_numeric($etaMins) && (int)$etaMins >= 0 ? (int)$etaMins : null;
    $etaTxtVal  = $etaTxt !== '' ? mb_substr($etaTxt, 0, 80) : null;

    $conn->begin_transaction();
    try {
        $ins = $conn->prepare("INSERT INTO delivery_locations (booking_id, driver_id, latitude, longitude, accuracy, recorded_at) VALUES (?,?,?,?,?,?)");
        $ins->bind_param('iiddds', $bookingId, $driverId, $lat, $lng, $acc, $recMysql);
        $ins->execute();
        $ins->close();

        $upd = $conn->prepare(
            "UPDATE delivery_tracking
             SET last_lat=?, last_lng=?, last_accuracy=?, last_update_at=NOW(), delivery_status='On the Way',
                 eta_minutes=COALESCE(?, eta_minutes), eta_text_calc=COALESCE(?, eta_text_calc)
             WHERE booking_id=? AND driver_id=?"
        );
        $upd->bind_param('dddisii', $lat, $lng, $acc, $etaMinsVal, $etaTxtVal, $bookingId, $driverId);
        $upd->execute();
        $upd->close();
        $conn->commit();
    } catch (Throwable $e) {
        $conn->rollback();
        gps_out(500, ['ok' => false, 'error' => 'Failed to store GPS update.']);
    }

    gps_out(200, ['ok' => true, 'received_at' => date('h:i:s A'), 'accuracy' => round($acc, 1)]);
}
