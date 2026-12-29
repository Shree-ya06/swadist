<?php
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/functions.php';
header('Content-Type: application/json');

$date = trim($_GET['date'] ?? '');
$slot = trim($_GET['slot'] ?? '');

$cfg       = get_catering_settings($conn);
$minAdv    = max(1, (int)$cfg['min_advance_days']);
$maxAdv    = max($minAdv, (int)$cfg['max_advance_days']);
$maxDay    = max(1, (int)$cfg['max_bookings_per_day']);
$maxSlot   = max(1, (int)$cfg['max_bookings_per_slot']);
$blackouts = array_filter(array_map('trim', explode(',', $cfg['blackout_dates'])));

$minAllowed = date('Y-m-d', strtotime("+$minAdv day"));
$maxAllowed = date('Y-m-d', strtotime("+$maxAdv day"));

if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || $date < $minAllowed || $date > $maxAllowed) {
    echo json_encode(['ok' => false, 'status' => 'invalid', 'msg' => "Please select a valid date between " . date('d M Y', strtotime($minAllowed)) . " and " . date('d M Y', strtotime($maxAllowed)) . "."]);
    exit;
}

if (in_array($date, $blackouts)) {
    echo json_encode(['ok' => false, 'status' => 'full', 'msg' => '⛔ This date is marked as a holiday/blackout date and is unavailable for booking.']);
    exit;
}

$stDay = $conn->prepare("SELECT COUNT(*) c FROM bookings WHERE event_date=? AND status<>'Cancelled'");
$stDay->bind_param('s', $date);
$stDay->execute();
$dayCnt = (int)$stDay->get_result()->fetch_assoc()['c'];
$stDay->close();

if ($dayCnt >= $maxDay) {
    echo json_encode(['ok' => false, 'status' => 'full', 'count' => $dayCnt, 'msg' => '⛔ Daily kitchen capacity is full on this date. Please select another date.']);
    exit;
}

$slotLike = in_array($slot, ['Day', 'Night']) ? '%(' . $slot . ')' : '%';
$st = $conn->prepare("SELECT COUNT(*) c FROM bookings WHERE event_date=? AND event_type LIKE ? AND status<>'Cancelled'");
$st->bind_param('ss', $date, $slotLike);
$st->execute();
$cnt = (int)$st->get_result()->fetch_assoc()['c'];
$st->close();

if ($cnt >= $maxSlot) {
    echo json_encode(['ok' => false, 'status' => 'full', 'count' => $cnt, 'msg' => '⛔ This date & slot is fully booked. Please try another date or switch Day/Night.']);
} elseif ($cnt >= 1 || $dayCnt >= max(1, $maxDay - 1)) {
    echo json_encode(['ok' => true, 'status' => 'limited', 'count' => $cnt, 'msg' => "⚡ Filling fast ($cnt booking(s) on this slot) — book soon to lock your date!"]);
} else {
    echo json_encode(['ok' => true, 'status' => 'open', 'count' => 0, 'msg' => '✅ Available! Our Bantwal kitchen & service crew are free for this slot.']);
}
