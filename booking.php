<?php
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/functions.php';
$baseUrl = '';
$pageTitle = 'Book Catering';
require_login();

$errors = [];
$packagesRes = $conn->query("SELECT * FROM packages WHERE is_active=1 ORDER BY price_per_guest ASC");
$menuRes     = $conn->query("SELECT * FROM menu_items WHERE is_active=1 ORDER BY category, name");
$grouped = [];
while ($row = $menuRes->fetch_assoc()) $grouped[$row['category']][] = $row;
$preselect      = isset($_GET['package_id']) ? (int)$_GET['package_id'] : 0;
$preGuests      = isset($_GET['guests']) ? max(50, min(5000, (int)$_GET['guests'])) : '';
$preStyle       = trim($_GET['style'] ?? '');
$rawPreDate     = trim($_GET['event_date'] ?? '');
$preSlot        = in_array($_GET['slot'] ?? '', ['Day', 'Night']) ? $_GET['slot'] : '';
$serviceStyles  = ['Buffet', 'Plated & Served', 'Live Counters', 'Boxed Meals'];
$dietaryOptions = ['Veg & Non-Veg', 'Pure Veg', 'Jain / Satvik'];

$cityStateMap = [
  'Bantwal'=>'Karnataka','Mangaluru'=>'Karnataka','Udupi'=>'Karnataka',
  'Puttur'=>'Karnataka','Moodabidri'=>'Karnataka','Belthangady'=>'Karnataka',
  'Sullia'=>'Karnataka','Kasaragod'=>'Kerala','Bengaluru'=>'Karnataka',
  'Mysuru'=>'Karnataka','Hassan'=>'Karnataka','Shivamogga'=>'Karnataka',
  'Chikkamagaluru'=>'Karnataka','Hubballi'=>'Karnataka','Other'=>'',
];

/* Dynamic business limits from catering_settings */
$cfg            = get_catering_settings($conn);
$minAdvDays     = max(1, (int)$cfg['min_advance_days']);
$maxAdvDays     = max($minAdvDays, (int)$cfg['max_advance_days']);
$maxGuestsCfg   = max(50, (int)$cfg['max_guests_per_event']);
$maxPerDayCfg   = max(1, (int)$cfg['max_bookings_per_day']);
$maxPerSlotCfg  = max(1, (int)$cfg['max_bookings_per_slot']);
$blackoutDates  = array_filter(array_map('trim', explode(',', $cfg['blackout_dates'])));
$allowedPinPref = array_filter(array_map('trim', explode(',', $cfg['allowed_pin_prefixes'])));

$minDate = date('Y-m-d', strtotime("+$minAdvDays day"));
$maxDate = date('Y-m-d', strtotime("+$maxAdvDays day"));
$preEventDate = (preg_match('/^\d{4}-\d{2}-\d{2}$/', $rawPreDate) && $rawPreDate >= $minDate && $rawPreDate <= $maxDate) ? $rawPreDate : '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        $errors[] = 'Session expired. Please refresh and try again.';
    } else {
    $package_id    = (int)($_POST['package_id']    ?? 0);
    $event_date    = trim($_POST['event_date']      ?? '');
    $event_time    = trim($_POST['event_time']      ?? '');   /* Day / Night */
    $serving_time  = trim($_POST['serving_time']    ?? '');   /* HH:MM */
    $event_type    = trim($_POST['event_type']      ?? '');
    $guest_count   = (int)($_POST['guest_count']    ?? 0);
    $venue_name    = trim($_POST['venue_name']      ?? '');
    $venue_address = trim($_POST['venue_address']   ?? '');
    $venue_city    = trim($_POST['venue_city']      ?? '');
    $venue_state   = trim($_POST['venue_state']     ?? '');
    $venue_pincode = trim($_POST['venue_pincode']   ?? '');
    $venue_landmark= trim($_POST['venue_landmark']  ?? '');
    $service_style = trim($_POST['service_style']   ?? 'Buffet');
    $dietary_pref  = trim($_POST['dietary_pref']    ?? 'Veg & Non-Veg');
    $notes         = trim($_POST['notes']           ?? '');
    $menu_ids      = array_values(array_unique(array_filter(array_map('intval', (array)($_POST['menu_items'] ?? [])), fn($v) => $v > 0)));
    $adv_pct       = 30;

    /* ═══ SERVER-SIDE PRICE RECALCULATION (never trust client totals) ═══ */
    $pkgPricePerGuest = 0.0;
    if ($package_id > 0) {
        $ps = $conn->prepare("SELECT price_per_guest FROM packages WHERE id=? AND is_active=1");
        $ps->bind_param('i', $package_id);
        $ps->execute();
        $pkgRow = $ps->get_result()->fetch_assoc();
        $ps->close();
        if ($pkgRow) {
            $pkgPricePerGuest = (float)$pkgRow['price_per_guest'];
        } else {
            $errors[] = 'Selected catering package is invalid or unavailable.';
        }
    }

    $menuPerGuest = 0.0;
    $validMenuIds = [];
    $hasNonVegSelected = false;
    if (!empty($menu_ids)) {
        $inList = implode(',', $menu_ids);
        $mr = $conn->query("SELECT id, price, is_veg FROM menu_items WHERE is_active=1 AND id IN ($inList)");
        while ($mrow = $mr->fetch_assoc()) {
            $validMenuIds[] = (int)$mrow['id'];
            $menuPerGuest  += (float)$mrow['price'];
            if ((int)$mrow['is_veg'] === 0) $hasNonVegSelected = true;
        }
    }

    $base_amount  = round($pkgPricePerGuest * $guest_count, 2);
    $menu_amount  = round($menuPerGuest * $guest_count, 2);
    $total_amount = round($base_amount + $menu_amount, 2);
    $adv_amt      = round($total_amount * $adv_pct / 100, 2);
    $bal_amt      = round($total_amount - $adv_amt, 2);

    /* ═══ SERVER-SIDE VALIDATION ═══ */
    $allowedEvents = ['Wedding','Reception','Office Lunch / Meeting','Corporate Event','Kitty Party','Birthday Party','Anniversary','Baby Shower','Housewarming / Pooja','Conference','Graduation Party','Festival Gathering','Engagement','Retirement Party','Other'];
    if ($package_id <= 0)
        $errors[] = 'Please select a catering package.';
    if ($event_type === '' || !in_array($event_type, $allowedEvents))
        $errors[] = 'Please select a valid event type.';

    /* Date: must satisfy configured advance booking window & not be blackout */
    if ($event_date === '') {
        $errors[] = 'Event date is required.';
    } elseif ($event_date < $minDate) {
        $errors[] = "Booking requires at least $minAdvDays day(s) advance notice (from " . date('d M Y', strtotime($minDate)) . " onwards).";
    } elseif ($event_date > $maxDate) {
        $errors[] = 'Event date exceeds our maximum advance booking window.';
    } elseif (in_array($event_date, $blackoutDates)) {
        $errors[] = 'Selected date is a holiday/blackout date and is unavailable for booking.';
    }

    /* Time slot & serving time validation */
    if ($event_time === '') {
        $errors[] = 'Please select a time slot — Day or Night.';
    } elseif (!in_array($event_time, ['Day', 'Night'])) {
        $errors[] = 'Invalid time slot selected.';
    }

    if ($serving_time === '' || !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $serving_time)) {
        $errors[] = 'Please select a valid serving start time.';
    } elseif ($event_time === 'Day' && ($serving_time < '08:00' || $serving_time > '16:30')) {
        $errors[] = 'For a Day slot, serving time must be between 08:00 AM and 04:30 PM.';
    } elseif ($event_time === 'Night' && ($serving_time < '17:00' || $serving_time > '23:30')) {
        $errors[] = 'For a Night slot, serving time must be between 05:00 PM and 11:30 PM.';
    }

    /* Guest count: min 50 up to configured max */
    if ($guest_count < 50) {
        $errors[] = 'Minimum guest count is 50.';
    } elseif ($guest_count > $maxGuestsCfg) {
        $errors[] = 'Maximum guest count is ' . number_format($maxGuestsCfg) . '. For larger events please contact us directly.';
    }

    if (!in_array($service_style, $serviceStyles))
        $errors[] = 'Please select a valid service style.';
    if (!in_array($dietary_pref, $dietaryOptions))
        $errors[] = 'Please select a valid dietary preference.';

    if (mb_strlen($venue_name) < 3 || mb_strlen($venue_name) > 120 || !preg_match('/[A-Za-z]{3,}/', $venue_name) || preg_match('/^(.)\1{3,}$/i', preg_replace('/\s+/', '', $venue_name)) || preg_match('/^(test|asdf|qwer|abcd|xyz|none|na|null)$/i', $venue_name))
        $errors[] = 'Please enter a real Venue / Hall name (3–120 characters).';
    if (mb_strlen($venue_address) < 10 || mb_strlen($venue_address) > 250 || !preg_match('/[A-Za-z]{3,}/', $venue_address) || preg_match('/^(.)\1{4,}$/i', preg_replace('/\s+/', '', $venue_address)))
        $errors[] = 'Please enter a real, complete street address (10–250 characters).';
    if ($venue_city === '' || !array_key_exists($venue_city, $cityStateMap))
        $errors[] = 'Please select a valid city.';
    if ($venue_state === '' || !preg_match('/^[A-Za-z\s]{2,60}$/', $venue_state))
        $errors[] = 'Please enter a valid State name.';
    if (mb_strlen($venue_landmark) > 120)
        $errors[] = 'Landmark must be under 120 characters.';
    if (mb_strlen($notes) > 500)
        $errors[] = 'Special instructions must be under 500 characters.';

    /* Real Indian Pincode validation (must start 1-8, no repeating/sequential fakes, must match selected state) */
    $pinPrefixMap = [
        '11'=>'Delhi','14'=>'Punjab','15'=>'Punjab','16'=>'Punjab',
        '20'=>'Uttar Pradesh','21'=>'Uttar Pradesh','22'=>'Uttar Pradesh','23'=>'Uttar Pradesh','24'=>'Uttar Pradesh','25'=>'Uttar Pradesh','26'=>'Uttar Pradesh','27'=>'Uttar Pradesh','28'=>'Uttar Pradesh',
        '30'=>'Rajasthan','31'=>'Rajasthan','32'=>'Rajasthan','33'=>'Rajasthan','34'=>'Rajasthan',
        '36'=>'Gujarat','37'=>'Gujarat','38'=>'Gujarat','39'=>'Gujarat',
        '40'=>'Maharashtra','41'=>'Maharashtra','42'=>'Maharashtra','43'=>'Maharashtra','44'=>'Maharashtra',
        '45'=>'Madhya Pradesh','46'=>'Madhya Pradesh','47'=>'Madhya Pradesh','48'=>'Madhya Pradesh',
        '50'=>'Telangana','51'=>'Andhra Pradesh','52'=>'Andhra Pradesh','53'=>'Andhra Pradesh',
        '56'=>'Karnataka','57'=>'Karnataka','58'=>'Karnataka','59'=>'Karnataka',
        '60'=>'Tamil Nadu','61'=>'Tamil Nadu','62'=>'Tamil Nadu','63'=>'Tamil Nadu','64'=>'Tamil Nadu',
        '67'=>'Kerala','68'=>'Kerala','69'=>'Kerala',
        '70'=>'West Bengal','71'=>'West Bengal','72'=>'West Bengal','73'=>'West Bengal','74'=>'West Bengal',
        '78'=>'Assam','80'=>'Bihar','81'=>'Bihar','82'=>'Bihar','83'=>'Jharkhand','84'=>'Bihar','85'=>'Bihar',
    ];
    if ($venue_pincode === '') {
        $errors[] = 'Pincode is required.';
    } elseif (!preg_match('/^[1-8]\d{5}$/', $venue_pincode) || preg_match('/^(\d)\1{5}$/', $venue_pincode) || in_array($venue_pincode, ['123456','654321'])) {
        $errors[] = 'Please enter a real 6-digit Indian pincode (starts with 1–8).';
    } else {
        $p2 = substr($venue_pincode, 0, 2);
        $p3 = substr($venue_pincode, 0, 3);
        if (isset($pinPrefixMap[$p2]) && $venue_city !== 'Other' && $venue_state !== '' && strcasecmp($pinPrefixMap[$p2], $venue_state) !== 0) {
            if (!($p2 === '16' && stripos($venue_state, 'Punjab') !== false)) {
                $errors[] = "Pincode $venue_pincode belongs to {$pinPrefixMap[$p2]}, which does not match {$venue_state}. Please enter the real venue pincode.";
            }
        }
        /* Serviceable delivery radius from configured prefixes */
        $inServiceZone = empty($allowedPinPref) || in_array($p2, $allowedPinPref) || in_array($p3, $allowedPinPref);
        if (!$inServiceZone) {
            $errors[] = "Venue pincode $venue_pincode is outside our delivery range from Bantwal (574211). We currently cater across Karnataka & Kasaragod border. For special destination events, call +91 98765 43210.";
        }
    }
    if (in_array($dietary_pref, ['Pure Veg', 'Jain / Satvik']) && $hasNonVegSelected)
        $errors[] = 'Non-Veg dishes cannot be selected when Pure Veg or Jain / Satvik dietary preference is chosen.';
    if ($total_amount <= 0)
        $errors[] = 'Could not calculate total. Please select a package and enter guest count.';
    if (!isset($_POST['confirm_advance']))
        $errors[] = 'Please tick the advance payment agreement checkbox.';

    if (empty($errors)) {
        /* Duplicate date + slot check for same customer */
        $uid = (int)$_SESSION['user_id'];
        $event_type_full = $event_type . ' (' . $event_time . ')';
        $dupChk = $conn->prepare("SELECT id FROM bookings WHERE user_id=? AND event_date=? AND event_type LIKE ? AND status<>'Cancelled' LIMIT 1");
        $slotLike = '%(' . $event_time . ')';
        $dupChk->bind_param('iss', $uid, $event_date, $slotLike);
        $dupChk->execute();
        if ($dupChk->get_result()->num_rows > 0) {
            $errors[] = "You already have an active booking on $event_date for the $event_time slot.";
        }
        $dupChk->close();
        /* Atomic capacity check with row locking inside transaction */
        $conn->begin_transaction();
        try {
            $dayChk = $conn->prepare("SELECT COUNT(*) c FROM bookings WHERE event_date=? AND status<>'Cancelled' FOR UPDATE");
            $dayChk->bind_param('s', $event_date);
            $dayChk->execute();
            $dayCnt = (int)$dayChk->get_result()->fetch_assoc()['c'];
            $dayChk->close();

            $capChk = $conn->prepare("SELECT COUNT(*) c FROM bookings WHERE event_date=? AND event_type LIKE ? AND status<>'Cancelled' FOR UPDATE");
            $capChk->bind_param('ss', $event_date, $slotLike);
            $capChk->execute();
            $capCnt = (int)$capChk->get_result()->fetch_assoc()['c'];
            $capChk->close();

            if ($dayCnt >= $maxPerDayCfg) {
                $conn->rollback();
                $errors[] = "Daily kitchen capacity is full on $event_date. Please choose another date.";
            } elseif ($capCnt >= $maxPerSlotCfg) {
                $conn->rollback();
                $errors[] = "Sorry, the $event_time slot on $event_date is already fully booked. Please choose another date or time slot.";
            } else {
                $uid = $_SESSION['user_id'];
                $fullVenue = "$venue_name, $venue_address, $venue_city - $venue_pincode" . ($venue_state ? " ($venue_state)" : '') . ($venue_landmark ? " · Landmark: $venue_landmark" : '');
                $servingFmt = date('h:i A', strtotime($serving_time));
                $surplusTag = isset($_POST['surplus_pledge']) ? ' | Zero-Waste NGO Surplus Pack: Yes' : '';
                $structuredNotes = "[Service: $service_style | Diet: $dietary_pref | Serving: $servingFmt$surplusTag]" . ($notes !== '' ? " $notes" : '');

                $stmt = $conn->prepare(
                    "INSERT INTO bookings
                     (user_id,package_id,event_date,event_type,guest_count,
                      venue_address,base_amount,menu_amount,total_amount,
                      advance_amount,balance_amount,advance_percent,
                      payment_status,status,notes)
                     VALUES (?,?,?,?,?,?,?,?,?,?,?,?,'Pending','Pending',?)"
                );
                $stmt->bind_param(
                    'iissisdddddis',
                    $uid, $package_id, $event_date, $event_type_full, $guest_count,
                    $fullVenue, $base_amount, $menu_amount, $total_amount,
                    $adv_amt, $bal_amt, $adv_pct, $structuredNotes
                );
                $stmt->execute();
                $booking_id = $stmt->insert_id;
                $stmt->close();

                if (!empty($validMenuIds)) {
                    $s2 = $conn->prepare(
                        "INSERT INTO booking_menu_items (booking_id,menu_item_id,price_at_booking)
                         SELECT ?,id,price FROM menu_items WHERE id=?"
                    );
                    foreach ($validMenuIds as $mid) {
                        $s2->bind_param('ii', $booking_id, $mid);
                        $s2->execute();
                    }
                    $s2->close();
                }

                log_track($conn, $booking_id, 1, "Booking submitted ($service_style · $dietary_pref). Awaiting 30% advance payment.");
                $conn->commit();

                $bid = 'SW-' . date('Y') . '-' . str_pad($booking_id, 4, '0', STR_PAD_LEFT);
                sms_booking_event($conn, $booking_id, 'booking_received');
                $slotIcon = ($event_time === 'Day') ? '☀️' : '🌙';
                flash('success', "Booking $bid submitted! $slotIcon $event_time slot reserved. Pay 30% advance of ₹" . number_format($adv_amt, 2) . " to lock your event date.");
                header('Location: payment.php?booking_id=' . $booking_id);
                exit;
            }
        } catch (Throwable $ex) {
            $conn->rollback();
            throw $ex;
        }
    }
    }
}
require_once __DIR__ . '/includes/header.php';
?>

<style>
/* Time Slot Cards */
.time-slot-card {
  flex: 1;
  border: 2px solid var(--border);
  border-radius: 14px;
  padding: 18px 10px;
  text-align: center;
  cursor: pointer;
  transition: all 0.2s ease;
  background: var(--surface);
  user-select: none;
}
.time-slot-card:hover {
  border-color: var(--primary);
  background: rgba(24,24,27,0.04);
  transform: translateY(-2px);
}
.time-slot-card.selected {
  border-color: var(--primary);
  background: rgba(24,24,27,0.08);
  box-shadow: 0 0 0 3px rgba(24,24,27,0.1);
}
.time-slot-card .slot-emoji  { font-size: 2rem; margin-bottom: 6px; }
.time-slot-card .slot-name   { font-weight: 700; font-size: 0.95rem; color: var(--text); }
.time-slot-card .slot-time   { font-size: 0.75rem; color: var(--text-muted); margin-top: 3px; }
.time-slot-card.selected .slot-name { color: var(--primary); }
</style>

<section class="section-pad">
  <div class="container">
    <div class="section-header">
      <span class="section-label">New Booking</span>
      <h2 class="section-title">Book Your Catering Event</h2>
      <p class="section-sub">Fill every detail carefully — your booking ID and advance payment info will be shown after submission.</p>
    </div>

    <?php if (!empty($errors)): ?>
    <div class="alert alert-danger border-0 shadow-sm mb-4" style="max-width:860px;margin:0 auto 28px;">
      <strong><i class="bi bi-exclamation-triangle-fill me-2"></i>Please fix the following errors:</strong>
      <ul class="mb-0 mt-2"><?php foreach ($errors as $e): ?><li><?= htmlspecialchars($e) ?></li><?php endforeach; ?></ul>
    </div>
    <?php endif; ?>

    <form method="POST" id="bookingForm" data-validate="booking" data-live-only novalidate>
      <?= csrf_field() ?>
      <div class="row g-4">

        <!-- ═══ LEFT COLUMN ═══ -->
        <div class="col-lg-8">

          <!-- STEP 1: EVENT INFO -->
          <div class="cf-form-card mb-4">
            <div class="d-flex align-items-center gap-3 mb-4">
              <span style="background:var(--primary);color:#fff;width:30px;height:30px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-weight:700;flex-shrink:0;">1</span>
              <div>
                <h5 class="mb-0" style="font-family:Inter,sans-serif;font-weight:700;">Event Information</h5>
                <p class="muted mb-0" style="font-size:0.82rem;">Select your package, event type, date and time slot.</p>
              </div>
            </div>

            <div class="row g-3">

              <!-- Package -->
              <div class="col-md-6">
                <label>Catering Package <span class="text-danger">*</span></label>
                <select name="package_id" id="package_id" class="form-select" required>
                  <option value="">— Select a package —</option>
                  <?php $packagesRes->data_seek(0); while ($p=$packagesRes->fetch_assoc()): ?>
                    <option value="<?= $p['id'] ?>" data-price="<?= $p['price_per_guest'] ?>"
                      <?= ($preselect==$p['id']||($_POST['package_id']??'')==$p['id'])?'selected':'' ?>>
                      <?= htmlspecialchars($p['name']) ?> — ₹<?= number_format($p['price_per_guest'],0) ?>/guest
                    </option>
                  <?php endwhile; ?>
                </select>
              </div>

              <!-- Event Type -->
              <div class="col-md-6">
                <label>Event Type <span class="text-danger">*</span></label>
                <select name="event_type" class="form-select" required>
                  <option value="">— Select type —</option>
                  <?php $selEvent = $_POST['event_type'] ?? ($_GET['event_type'] ?? '');
                  foreach (['Wedding','Reception','Office Lunch / Meeting','Corporate Event','Kitty Party','Birthday Party','Anniversary','Baby Shower','Housewarming / Pooja','Conference','Graduation Party','Festival Gathering','Engagement','Retirement Party','Other'] as $et): ?>
                    <option value="<?= htmlspecialchars($et) ?>" <?= ($selEvent===$et)?'selected':'' ?>><?= htmlspecialchars($et) ?></option>
                  <?php endforeach; ?>
                </select>
                <?php if (!empty($_GET['event_type']) && empty($_POST['event_type'])): ?>
                  <div class="form-text text-success fw-semibold" style="font-size:0.75rem;"><i class="bi bi-check-circle-fill me-1"></i>Auto-filled from your selected occasion</div>
                <?php endif; ?>
              </div>

              <!-- Event Date — tomorrow onwards only -->
              <div class="col-md-6">
                <label>Event Date <span class="text-danger">*</span></label>
                <input type="date" name="event_date" id="eventDate" class="form-control"
                  min="<?= $minDate ?>"
                  max="<?= $maxDate ?>"
                  value="<?= htmlspecialchars($_POST['event_date'] ?? $preEventDate) ?>" required>
                <div id="dateMsg" style="font-size:0.78rem;margin-top:4px;color:var(--text-muted);">
                  <i class="bi bi-info-circle me-1"></i>Booking allowed from tomorrow onwards only.
                </div>
              </div>

              <!-- Guest Count — min 50 -->
              <div class="col-md-6">
                <label>Number of Guests <span class="text-danger">*</span></label>
                <input type="number" name="guest_count" id="guest_count" class="form-control"
                  min="50" max="5000" placeholder="Minimum 50 guests"
                  value="<?= htmlspecialchars($_POST['guest_count'] ?? $preGuests) ?>" required>
                <div class="form-text" style="font-size:0.77rem;">
                  <span style="color:#16a34a;font-weight:600;">Min: 50</span>
                  &nbsp;|&nbsp;
                  <span style="color:#1e40af;font-weight:600;">Max: 5,000</span>
                  &nbsp;|&nbsp;
                  Above 5,000? <a href="contact.php" style="color:var(--primary);">Contact us</a>
                </div>
                <div id="tastingTip" class="small mt-1" style="display:none;color:var(--accent);font-weight:600;">
                  <i class="bi bi-stars me-1"></i>200+ guests? <a href="tasting.php" target="_blank" style="color:var(--primary);text-decoration:underline;">Book a Free Menu Tasting first →</a>
                </div>
              </div>

              <!-- Service Style & Dietary Preference -->
              <div class="col-md-6">
                <label>Service Style <span class="text-danger">*</span></label>
                <select name="service_style" class="form-select" required>
                  <?php $curStyle = $_POST['service_style'] ?? ($preStyle ?: 'Buffet');
                  foreach ($serviceStyles as $ss): ?>
                    <option value="<?= $ss ?>" <?= $curStyle === $ss ? 'selected' : '' ?>><?= $ss ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
              <div class="col-md-6">
                <label>Dietary Preference <span class="text-danger">*</span></label>
                <select name="dietary_pref" id="dietaryPref" class="form-select" required>
                  <?php $curDiet = $_POST['dietary_pref'] ?? 'Veg & Non-Veg';
                  foreach ($dietaryOptions as $do): ?>
                    <option value="<?= $do ?>" <?= $curDiet === $do ? 'selected' : '' ?>><?= $do ?></option>
                  <?php endforeach; ?>
                </select>
              </div>

              <!-- Time Slot — full width row -->
              <div class="col-12">
                <label>Event Time Slot <span class="text-danger">*</span></label>
                <?php $curSlot = $_POST['event_time'] ?? $preSlot; ?>
                <input type="hidden" name="event_time" id="eventTimeInput"
                  value="<?= htmlspecialchars($curSlot) ?>">

                <div class="d-flex gap-3 mt-1" id="timeSlotWrap">

                  <!-- DAY -->
                  <div class="time-slot-card <?= $curSlot==='Day'?'selected':'' ?>"
                    id="slotDay" onclick="selectSlot('Day')">
                    <div class="slot-emoji">☀️</div>
                    <div class="slot-name">Day</div>
                    <div class="slot-time">Morning to Evening</div>
                    <div class="slot-time">Before 5:00 PM</div>
                  </div>

                  <!-- NIGHT -->
                  <div class="time-slot-card <?= $curSlot==='Night'?'selected':'' ?>"
                    id="slotNight" onclick="selectSlot('Night')">
                    <div class="slot-emoji">🌙</div>
                    <div class="slot-name">Night</div>
                    <div class="slot-time">Evening onwards</div>
                    <div class="slot-time">After 5:00 PM</div>
                  </div>

                </div>
                <div id="slotMsg" style="font-size:0.78rem;margin-top:6px;"></div>
              </div>

              <!-- Serving Start Time -->
              <div class="col-md-6">
                <label>Serving Start Time <span class="text-danger">*</span></label>
                <input type="time" name="serving_time" id="servingTime" class="form-control"
                  value="<?= htmlspecialchars($_POST['serving_time'] ?? '12:30') ?>" required>
                <div id="servingTimeMsg" class="form-text" style="font-size:0.76rem;">Day: 08:00 AM–04:30 PM · Night: 05:00 PM–11:30 PM</div>
              </div>

            </div><!-- end row -->
          </div><!-- end step 1 card -->

          <!-- STEP 2: VENUE -->
          <div class="cf-form-card mb-4">
            <div class="d-flex align-items-center gap-3 mb-4">
              <span style="background:var(--primary);color:#fff;width:30px;height:30px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-weight:700;flex-shrink:0;">2</span>
              <div>
                <h5 class="mb-0" style="font-family:Inter,sans-serif;font-weight:700;">Venue Details</h5>
                <p class="muted mb-0" style="font-size:0.82rem;">We need the exact location to plan delivery and setup.</p>
              </div>
            </div>

            <div class="row g-3">
              <div class="col-12">
                <label>Venue / Hall Name <span class="text-danger">*</span></label>
                <input type="text" name="venue_name" class="form-control"
                  placeholder="e.g. Royal Garden Banquet Hall, Taj Hotel Ballroom"
                  value="<?= htmlspecialchars($_POST['venue_name']??'') ?>" required>
                <div class="form-text" style="font-size:0.77rem;">Full name of the hall, hotel, or location.</div>
              </div>
              <div class="col-12">
                <label>Street Address <span class="text-danger">*</span></label>
                <input type="text" name="venue_address" class="form-control"
                  placeholder="e.g. 45, MG Road, Near Brigade Road"
                  value="<?= htmlspecialchars($_POST['venue_address']??'') ?>" required>
              </div>
              <div class="col-md-6">
                <label>City <span class="text-danger">*</span></label>
                <select name="venue_city" id="venue_city" class="form-select" required>
                  <option value="">— Select city —</option>
                  <?php foreach ($cityStateMap as $city => $state): ?>
                    <option value="<?= $city ?>" data-state="<?= $state ?>"
                      <?= (($_POST['venue_city']??'')===$city)?'selected':'' ?>><?= $city ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
              <div class="col-md-6">
                <label>State <span class="text-danger">*</span></label>
                <input type="text" name="venue_state" id="venue_state" class="form-control"
                  placeholder="Auto-filled from city"
                  value="<?= htmlspecialchars($_POST['venue_state']??'') ?>" required>
              </div>
              <div class="col-md-4">
                <label>Pincode <span class="text-danger">*</span></label>
                <input type="text" name="venue_pincode" id="venue_pincode" class="form-control"
                  placeholder="6-digit pincode" maxlength="6"
                  value="<?= htmlspecialchars($_POST['venue_pincode']??'') ?>" required>
                <div id="pincodeMsg" style="font-size:0.77rem;margin-top:3px;"></div>
              </div>
              <div class="col-md-8">
                <label>Landmark / Directions <span style="color:var(--text-muted);font-weight:400;">(optional)</span></label>
                <input type="text" name="venue_landmark" class="form-control"
                  placeholder="e.g. Opposite to City Mall, Near Metro Station"
                  value="<?= htmlspecialchars($_POST['venue_landmark']??'') ?>">
              </div>
              <div class="col-12">
                <label>Special Instructions <span style="color:var(--text-muted);font-weight:400;">(optional)</span></label>
                <textarea name="notes" class="form-control" rows="2"
                  placeholder="Dietary restrictions, parking notes, access instructions..."><?= htmlspecialchars($_POST['notes']??'') ?></textarea>
              </div>
              <div class="col-12">
                <a href="#" id="verifyMapsBtn" target="_blank" rel="noopener" class="small fw-semibold text-decoration-none" style="color:var(--primary);display:none;">
                  <i class="bi bi-geo-alt-fill me-1"></i>Preview &amp; verify this venue on Google Maps →
                </a>
              </div>
            </div>
          </div>

          <!-- STEP 3: MENU -->
          <div class="cf-form-card">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
              <div class="d-flex align-items-center gap-3">
                <span style="background:var(--primary);color:#fff;width:30px;height:30px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-weight:700;flex-shrink:0;">3</span>
                <div>
                  <h5 class="mb-0" style="font-family:Inter,sans-serif;font-weight:700;">Optional Extra Dishes <span id="selectedMenuBadge" class="badge text-bg-success ms-2" style="font-size:.72rem;">0 selected</span></h5>
                  <p class="muted mb-0" style="font-size:0.82rem;">Your chosen package already includes core dishes &amp; staff. Add extra dishes below only if you want them.</p>
                </div>
              </div>
              <div class="d-flex flex-wrap gap-2 align-items-center">
                <input type="text" id="menuSearch" class="form-control form-control-sm" placeholder="Search dishes..." style="width:170px;border-radius:20px;">
                <div class="btn-group btn-group-sm" role="group" id="menuDietFilter">
                  <button type="button" class="btn btn-outline-secondary active" data-diet="all">All</button>
                  <button type="button" class="btn btn-outline-success" data-diet="veg">Veg</button>
                  <button type="button" class="btn btn-outline-danger" data-diet="nonveg">Non-Veg</button>
                </div>
              </div>
            </div>

            <div id="pureVegNotice" class="alert alert-success py-2 px-3 small mb-3" style="display:none;border-radius:10px;">
              <i class="bi bi-shield-check me-1"></i><strong>Pure Veg / Jain Mode Active:</strong> Non-Veg dishes are hidden automatically.
            </div>
            <?php foreach ($grouped as $cat => $items): ?>
              <div class="mb-4">
                <h6 style="color:var(--primary);font-weight:700;padding:8px 0;border-bottom:2px solid var(--border);margin-bottom:14px;">
                  <?= match($cat){'Starter'=>'🥗','Main Course'=>'🍛','Dessert'=>'🍮','Beverage'=>'🥤','Live Counter'=>'👨‍🍳',default=>'🍽️'} ?>
                  <?= htmlspecialchars($cat) ?>
                </h6>
                <div class="row g-2">
                  <?php foreach ($items as $item):
                    $preChecked = in_array($item['id'], $_POST['menu_items'] ?? []) || (isset($_GET['add_dish']) && (int)$_GET['add_dish'] === (int)$item['id']);
                  ?>
                  <div class="col-md-6 menu-item-col" data-name="<?= htmlspecialchars(strtolower($item['name'] . ' ' . $item['description'])) ?>" data-veg="<?= $item['is_veg'] ? '1' : '0' ?>">
                    <label class="d-flex align-items-start gap-3 p-3 border rounded-3 menu-label"
                      style="cursor:pointer;transition:all .15s;<?= $preChecked?'border-color:var(--primary)!important;background:rgba(24,24,27,0.04);':'' ?>">
                      <input type="checkbox" class="form-check-input menu-item-check mt-1 flex-shrink-0"
                        name="menu_items[]" value="<?= $item['id'] ?>"
                        data-price="<?= $item['price'] ?>"
                        data-veg="<?= $item['is_veg'] ? '1' : '0' ?>"
                        <?= $preChecked?'checked':'' ?>
                        style="width:18px;height:18px;">
                      <img src="<?= htmlspecialchars($item['image_url'] ?: 'assets/img/dish-fallback.svg') ?>" alt="<?= htmlspecialchars($item['name']) ?>" class="menu-thumb" loading="lazy" onerror="this.onerror=null;this.src='assets/img/dish-fallback.svg';">
                      <div class="flex-grow-1">
                        <div class="d-flex justify-content-between">
                          <strong style="font-size:0.88rem;"><?= htmlspecialchars($item['name']) ?></strong>
                          <span style="color:var(--primary);font-weight:700;font-size:0.85rem;white-space:nowrap;margin-left:8px;">₹<?= number_format($item['price'],0) ?>/guest</span>
                        </div>
                        <div style="font-size:0.77rem;color:var(--text-muted);margin-top:2px;"><?= htmlspecialchars($item['description']) ?></div>
                        <span style="font-size:0.72rem;background:<?= $item['is_veg']?'#dcfce7':'#fee2e2' ?>;color:<?= $item['is_veg']?'#166534':'#991b1b' ?>;padding:2px 8px;border-radius:20px;margin-top:4px;display:inline-block;">
                          <?= $item['is_veg']?'🟢 Veg':'🔴 Non-Veg' ?>
                        </span>
                      </div>
                    </label>
                  </div>
                  <?php endforeach; ?>
                </div>
              </div>
            <?php endforeach; ?>
          </div>

        </div><!-- end left col -->

        <!-- ═══ RIGHT STICKY COLUMN ═══ -->
        <div class="col-lg-4">
          <div style="position:sticky;top:90px;">

            <!-- Price Summary -->
            <div class="cf-form-card mb-3">
              <h6 style="font-weight:700;margin-bottom:18px;">
                <i class="bi bi-receipt me-2" style="color:var(--primary);"></i>Live Price Summary
              </h6>
              <div class="d-flex justify-content-between py-2 border-bottom">
                <span class="muted" style="font-size:0.87rem;">Per-plate rate</span>
                <strong id="perPlateAmount" style="color:var(--accent);">₹0 / guest</strong>
              </div>
              <div class="d-flex justify-content-between py-2 border-bottom">
                <span class="muted" style="font-size:0.87rem;">Package base</span>
                <strong id="baseAmount">₹0</strong>
              </div>
              <div class="d-flex justify-content-between py-2 border-bottom">
                <span class="muted" style="font-size:0.87rem;">Menu add-ons</span>
                <strong id="menuAmount">₹0</strong>
              </div>
              <div class="d-flex justify-content-between pt-3 mb-3">
                <span style="font-weight:700;">Grand Total</span>
                <span id="totalAmount" style="color:var(--primary);font-size:1.5rem;font-weight:800;">₹0</span>
              </div>
              <div class="payment-box">
                <div style="font-size:0.75rem;color:rgba(255,255,255,0.5);margin-bottom:12px;text-transform:uppercase;letter-spacing:0.5px;">Payment Schedule</div>
                <div class="d-flex justify-content-between mb-2">
                  <span class="lbl">Pay now (30% advance)</span>
                  <span class="advance-val" id="advanceAmount">₹0</span>
                </div>
                <div class="d-flex justify-content-between mb-3">
                  <span class="lbl">Pay on event day (70%)</span>
                  <span class="balance-val" id="balanceAmount">₹0</span>
                </div>
                <div style="border-top:1px solid rgba(255,255,255,0.1);padding-top:12px;font-size:0.78rem;color:rgba(255,255,255,0.55);">
                  <i class="bi bi-info-circle me-1"></i>
                  Advance locks your event date. Balance paid on the day of the event.
                </div>
              </div>
              <input type="hidden" name="base_amount_hidden"  id="base_amount_hidden"  value="0">
              <input type="hidden" name="menu_amount_hidden"  id="menu_amount_hidden"  value="0">
              <input type="hidden" name="total_amount_hidden" id="total_amount_hidden" value="0">
            </div>

            <!-- Guest Guide -->
            <div class="cf-form-card mb-3" style="padding:16px;">
              <h6 style="font-weight:700;font-size:0.87rem;margin-bottom:10px;">
                <i class="bi bi-people me-2" style="color:var(--primary);"></i>Guest Count Guide
              </h6>
              <table style="width:100%;font-size:0.8rem;">
                <tr><td style="padding:4px 0;color:var(--text-muted);">Small event</td>  <td style="font-weight:600;text-align:right;">50 – 100 guests</td></tr>
                <tr><td style="padding:4px 0;color:var(--text-muted);">Medium event</td> <td style="font-weight:600;text-align:right;">101 – 300 guests</td></tr>
                <tr><td style="padding:4px 0;color:var(--text-muted);">Large event</td>  <td style="font-weight:600;text-align:right;">301 – 1,000 guests</td></tr>
                <tr><td style="padding:4px 0;color:var(--text-muted);">Grand event</td>  <td style="font-weight:600;text-align:right;">1,001 – 5,000 guests</td></tr>
                <tr><td style="padding:4px 0;color:var(--primary);font-weight:600;">Above 5,000?</td>
                    <td style="text-align:right;"><a href="contact.php" style="color:var(--primary);font-size:0.78rem;font-weight:600;">Contact us</a></td></tr>
              </table>
            </div>

            <!-- Advance Agreement -->
            <div class="cf-form-card mb-3" style="padding:18px;">
              <div class="form-check mb-3 pb-2 border-bottom">
                <input class="form-check-input" type="checkbox" name="surplus_pledge" id="surplus_pledge" checked>
                <label class="form-check-label" for="surplus_pledge" style="font-size:0.82rem;font-weight:500;color:var(--primary);">
                  <i class="bi bi-heart-fill text-success me-1"></i><strong>Zero-Waste Pledge:</strong> Pack untouched surplus food hygienically for a local Bantwal shelter/NGO.
                </label>
              </div>
              <div class="form-check">
                <input class="form-check-input" type="checkbox" name="confirm_advance" id="confirm_advance">
                <label class="form-check-label" for="confirm_advance" style="font-size:0.84rem;font-weight:400;color:var(--text-muted);">
                  I agree to pay <strong style="color:var(--primary);">30% advance</strong> to confirm my booking. Balance paid on event day. <span class="text-danger">*</span>
                </label>
              </div>
            </div>

            <button type="submit" class="btn-cf-primary w-100" style="justify-content:center;padding:14px;font-size:1rem;">
              <i class="bi bi-calendar-check"></i> Confirm Booking
            </button>
            <p style="font-size:0.77rem;color:var(--text-muted);text-align:center;margin-top:10px;">
              <i class="bi bi-lock-fill me-1"></i>Your booking ID will be shown after submission.
            </p>
          </div>
        </div>

      </div>
    </form>
  </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
<script src="assets/js/script.js"></script>
<script>

/* ═══════════════════════════════════════════
   TIME SLOT SELECTION
   ═══════════════════════════════════════════ */
const slotDayEl   = document.getElementById('slotDay');
const slotNightEl = document.getElementById('slotNight');
const slotInput   = document.getElementById('eventTimeInput');
const slotMsg     = document.getElementById('slotMsg');

function selectSlot(value) {
  /* Remove selected from both */
  slotDayEl.classList.remove('selected');
  slotNightEl.classList.remove('selected');
  /* Add selected to clicked */
  document.getElementById('slot' + value).classList.add('selected');
  slotInput.value = value;
  const stEl = document.getElementById('servingTime');
  if (stEl) {
    if (value === 'Day' && (stEl.value < '08:00' || stEl.value > '16:30')) stEl.value = '12:30';
    if (value === 'Night' && (stEl.value < '17:00' || stEl.value > '23:30')) stEl.value = '19:30';
  }
  /* Clear any error message */
  slotMsg.textContent = '';
  if (dateField && dateField.value) checkDate();
}

/* ═══════════════════════════════════════════
   EVENT DATE VALIDATION — future only
   ═══════════════════════════════════════════ */
const dateField = document.getElementById('eventDate');
const dateMsg   = document.getElementById('dateMsg');
const tomorrow  = new Date();
tomorrow.setDate(tomorrow.getDate() + 1);
const tomorrowStr = tomorrow.toISOString().split('T')[0];

function checkDate() {
  const val = dateField.value;
  if (!val) {
    dateMsg.style.color = 'var(--text-muted)';
    dateMsg.innerHTML   = '<i class="bi bi-info-circle me-1"></i>Booking allowed from tomorrow onwards only.';
    return;
  }
  if (val <= new Date().toISOString().split('T')[0]) {
    /* Today or past — clear and warn */
    dateMsg.style.color = '#dc2626';
    dateMsg.innerHTML   = '⛔ Today\'s date and past dates are not allowed. Please select from tomorrow onwards.';
    dateField.value     = '';
  } else {
    const sl = slotInput?.value || '';
    dateMsg.style.color = 'var(--text-muted)';
    dateMsg.innerHTML   = '<i class="bi bi-hourglass-split me-1"></i>Checking kitchen &amp; crew availability...';
    fetch('check_availability.php?date=' + encodeURIComponent(val) + '&slot=' + encodeURIComponent(sl))
      .then(r => r.json())
      .then(res => {
        if (res.status === 'full') {
          dateMsg.style.color = '#dc2626';
          dateMsg.innerHTML   = res.msg;
        } else if (res.status === 'limited') {
          dateMsg.style.color = '#d97706';
          dateMsg.innerHTML   = res.msg;
        } else {
          dateMsg.style.color = '#16a34a';
          dateMsg.innerHTML   = res.msg;
        }
      })
      .catch(() => {
        dateMsg.style.color = '#16a34a';
        dateMsg.innerHTML   = '✅ Great! Future date selected. Both Day and Night slots are available.';
      });
  }
}

if (dateField) {
  dateField.addEventListener('change', checkDate);
  /* Run once on load if date pre-filled after error */
  if (dateField.value) checkDate();
}

/* ═══════════════════════════════════════════
   CITY → STATE AUTO FILL
   ═══════════════════════════════════════════ */
const citySelect  = document.getElementById('venue_city');
const stateInput  = document.getElementById('venue_state');
const stateMap    = <?= json_encode(array_filter($cityStateMap)) ?>;

if (citySelect) {
  citySelect.addEventListener('change', function() {
    stateInput.value = stateMap[this.value] || '';
  });
}

/* ═══════════════════════════════════════════
   PINCODE — real Indian pincode + India Post lookup + state check
   ═══════════════════════════════════════════ */
const pincodeInput = document.getElementById('venue_pincode');
const pincodeMsg   = document.getElementById('pincodeMsg');
const pinPrefixMap = {
  '11':'Delhi','14':'Punjab','15':'Punjab','16':'Punjab',
  '20':'Uttar Pradesh','21':'Uttar Pradesh','22':'Uttar Pradesh','23':'Uttar Pradesh','24':'Uttar Pradesh','25':'Uttar Pradesh','26':'Uttar Pradesh','27':'Uttar Pradesh','28':'Uttar Pradesh',
  '30':'Rajasthan','31':'Rajasthan','32':'Rajasthan','33':'Rajasthan','34':'Rajasthan',
  '36':'Gujarat','37':'Gujarat','38':'Gujarat','39':'Gujarat',
  '40':'Maharashtra','41':'Maharashtra','42':'Maharashtra','43':'Maharashtra','44':'Maharashtra',
  '45':'Madhya Pradesh','46':'Madhya Pradesh','47':'Madhya Pradesh','48':'Madhya Pradesh',
  '50':'Telangana','51':'Andhra Pradesh','52':'Andhra Pradesh','53':'Andhra Pradesh',
  '56':'Karnataka','57':'Karnataka','58':'Karnataka','59':'Karnataka',
  '60':'Tamil Nadu','61':'Tamil Nadu','62':'Tamil Nadu','63':'Tamil Nadu','64':'Tamil Nadu',
  '67':'Kerala','68':'Kerala','69':'Kerala',
  '70':'West Bengal','71':'West Bengal','72':'West Bengal','73':'West Bengal','74':'West Bengal',
  '78':'Assam','80':'Bihar','81':'Bihar','82':'Bihar','83':'Jharkhand','84':'Bihar','85':'Bihar'
};
let pinApiValid = null; // null = not checked/offline, true = verified, false = invalid

function validatePincodeLocal(pin) {
  if (!/^[1-8]\d{5}$/.test(pin) || /^(\d)\1{5}$/.test(pin) || pin === '123456' || pin === '654321') {
    return '⛔ Enter a real 6-digit Indian pincode (starts with 1–8).';
  }
  const p2 = pin.slice(0, 2), p3 = pin.slice(0, 3);
  const st = (stateInput?.value || '').trim();
  const cty = citySelect?.value || '';
  if (pinPrefixMap[p2] && cty !== 'Other' && st && pinPrefixMap[p2].toLowerCase() !== st.toLowerCase()) {
    return `⛔ Pincode ${pin} belongs to ${pinPrefixMap[p2]}, not ${st}.`;
  }
  if (!['56','57','58','59'].includes(p2) && p3 !== '671') {
    return `⛔ Too far from Bantwal (574211): pincode ${pin} is outside our Karnataka/Kasaragod delivery zone. Call +91 98765 43210 for destination events.`;
  }
  return null;
}

function zoneLabel(pin) {
  const p3 = pin.slice(0, 3);
  if (['574','575','576'].includes(p3)) return ' · Local Zone (Free delivery from Bantwal)';
  return ' · Extended Karnataka Zone (Early dispatch applies)';
}

function updateMapsPreview() {
  const btn = document.getElementById('verifyMapsBtn');
  if (!btn) return;
  const vn = document.querySelector('[name="venue_name"]')?.value.trim() || '';
  const va = document.querySelector('[name="venue_address"]')?.value.trim() || '';
  const vc = citySelect?.value || '';
  const vp = pincodeInput?.value || '';
  if (vn.length >= 3 && va.length >= 6) {
    btn.style.display = 'inline-block';
    btn.href = 'https://www.google.com/maps/search/?api=1&query=' + encodeURIComponent(`${vn}, ${va}, ${vc} ${vp}`);
  } else {
    btn.style.display = 'none';
  }
}

document.querySelector('[name="venue_name"]')?.addEventListener('input', updateMapsPreview);
document.querySelector('[name="venue_address"]')?.addEventListener('input', updateMapsPreview);
citySelect?.addEventListener('change', () => {
  updateMapsPreview();
  if (pincodeInput && pincodeInput.value.length === 6) pincodeInput.dispatchEvent(new Event('input'));
});

if (pincodeInput) {
  pincodeInput.addEventListener('input', function() {
    this.value = this.value.replace(/\D/g,'').slice(0,6);
    pinApiValid = null;
    updateMapsPreview();
    if (this.value.length === 6) {
      const localErr = validatePincodeLocal(this.value);
      if (localErr) {
        pincodeMsg.style.color = '#dc2626';
        pincodeMsg.textContent = localErr;
        pinApiValid = false;
        return;
      }
      pincodeMsg.style.color = 'var(--text-muted)';
      pincodeMsg.textContent = 'Checking Indian postal directory...';
      const pinVal = this.value;
      fetch('https://api.postalpincode.in/pincode/' + pinVal)
        .then(r => r.json())
        .then(data => {
          if (pincodeInput.value !== pinVal) return;
          if (Array.isArray(data) && data[0] && data[0].Status === 'Success' && data[0].PostOffice?.length) {
            const po = data[0].PostOffice[0];
            pinApiValid = true;
            pincodeMsg.style.color = '#16a34a';
            pincodeMsg.textContent = `✓ Verified: ${po.Name}, ${po.District}, ${po.State}` + zoneLabel(pinVal);
            if (stateInput && !stateInput.value.trim()) stateInput.value = po.State;
          } else {
            pinApiValid = false;
            pincodeMsg.style.color = '#dc2626';
            pincodeMsg.textContent = `⛔ Pincode ${pinVal} was not found in India Post.`;
          }
        })
        .catch(() => {
          if (pincodeInput.value !== pinVal) return;
          pinApiValid = null;
          pincodeMsg.style.color = '#16a34a';
          pincodeMsg.textContent = '✓ Valid pincode & in service zone' + zoneLabel(pinVal);
        });
    } else if (this.value.length > 0) {
      pincodeMsg.style.color = '#dc2626';
      pincodeMsg.textContent = `${6 - this.value.length} more digit(s) needed`;
    } else {
      pincodeMsg.textContent = '';
    }
  });
}

/* ═══════════════════════════════════════════
   GUEST COUNT — inline label (min 50)
   ═══════════════════════════════════════════ */
const guestInput = document.getElementById('guest_count');
if (guestInput) {
  guestInput.addEventListener('input', function() {
    const v = parseInt(this.value) || 0;
    let hint = this.parentElement.querySelector('.guest-hint');
    if (!hint) {
      hint = document.createElement('div');
      hint.className = 'guest-hint';
      hint.style.cssText = 'font-size:0.78rem;margin-top:4px;';
      this.insertAdjacentElement('afterend', hint);
    }
    const tTip = document.getElementById('tastingTip');
    if (tTip) tTip.style.display = (v >= 200) ? 'block' : 'none';
    if (v > 0 && v < 50)       { hint.style.color='#dc2626'; hint.textContent='⚠ Minimum is 50 guests.'; }
    else if (v > 5000)         { hint.style.color='#dc2626'; hint.textContent='⚠ Max 5,000. Contact us for larger events.'; }
    else if (v >= 50 && v <= 100)  { hint.style.color='#16a34a'; hint.textContent=`✓ ${v} guests — Small event`; }
    else if (v <= 300)         { hint.style.color='#16a34a'; hint.textContent=`✓ ${v} guests — Medium event`; }
    else if (v <= 1000)        { hint.style.color='#1e40af'; hint.textContent=`✓ ${v} guests — Large event`; }
    else if (v <= 5000)        { hint.style.color='#7c3aed'; hint.textContent=`✓ ${v} guests — Grand event`; }
    else                       { hint.textContent = ''; }
  });
}

/* ═══════════════════════════════════════════
   MENU ITEM LABEL HIGHLIGHT
   ═══════════════════════════════════════════ */
document.querySelectorAll('.menu-item-check').forEach(cb => {
  const lbl = cb.closest('label');
  cb.addEventListener('change', function() {
    lbl.style.borderColor = this.checked ? 'var(--primary)' : '';
    lbl.style.background  = this.checked ? 'rgba(24,24,27,0.04)' : '';
  });
});

/* ═══════════════════════════════════════════
   MENU SEARCH, DIET FILTER & SELECTED COUNT
   ═══════════════════════════════════════════ */
(function () {
  const searchInp = document.getElementById('menuSearch');
  const filterBtns = document.querySelectorAll('#menuDietFilter button');
  const badge = document.getElementById('selectedMenuBadge');
  const cols = document.querySelectorAll('.menu-item-col');
  const dietSelect = document.getElementById('dietaryPref');
  const pureNotice = document.getElementById('pureVegNotice');
  let activeDiet = 'all';

  function isPureVegMode() {
    return dietSelect && (dietSelect.value === 'Pure Veg' || dietSelect.value === 'Jain / Satvik');
  }

  function filterMenu() {
    const q = (searchInp?.value || '').trim().toLowerCase();
    const vegOnly = isPureVegMode();
    cols.forEach(c => {
      const nameMatch = !q || c.dataset.name.includes(q);
      const effectiveDiet = vegOnly ? 'veg' : activeDiet;
      const vegMatch = effectiveDiet === 'all' || (effectiveDiet === 'veg' && c.dataset.veg === '1') || (effectiveDiet === 'nonveg' && c.dataset.veg === '0');
      c.style.display = (nameMatch && vegMatch) ? '' : 'none';
    });
  }

  function applyDietaryMode() {
    const vegOnly = isPureVegMode();
    if (pureNotice) pureNotice.style.display = vegOnly ? 'block' : 'none';
    filterBtns.forEach(b => {
      if (vegOnly) {
        if (b.dataset.diet !== 'veg') {
          b.disabled = true;
          b.style.opacity = '0.4';
          b.classList.remove('active');
        } else {
          b.disabled = false;
          b.style.opacity = '1';
          b.classList.add('active');
        }
      } else {
        b.disabled = false;
        b.style.opacity = '1';
      }
    });
    if (vegOnly) {
      activeDiet = 'veg';
      document.querySelectorAll('.menu-item-check[data-veg="0"]').forEach(cb => {
        if (cb.checked) {
          cb.checked = false;
          cb.dispatchEvent(new Event('change', { bubbles: true }));
        }
      });
    }
    filterMenu();
    updateCount();
  }

  function updateCount() {
    const cnt = document.querySelectorAll('.menu-item-check:checked').length;
    if (badge) badge.textContent = cnt + ' selected';
  }

  searchInp?.addEventListener('input', filterMenu);
  filterBtns.forEach(b => b.addEventListener('click', function () {
    if (this.disabled) return;
    filterBtns.forEach(x => x.classList.remove('active'));
    this.classList.add('active');
    activeDiet = this.dataset.diet;
    filterMenu();
  }));
  dietSelect?.addEventListener('change', applyDietaryMode);
  document.querySelectorAll('.menu-item-check').forEach(cb => cb.addEventListener('change', updateCount));
  applyDietaryMode();
  updateCount();
})();

/* ═══════════════════════════════════════════
   FORM SUBMIT — CLIENT SIDE VALIDATION
   ═══════════════════════════════════════════ */
document.getElementById('bookingForm').addEventListener('submit', function(e) {
  const errs = [];

  if (!document.getElementById('package_id').value)
    errs.push('Please select a catering package.');

  if (!document.querySelector('[name="event_type"]').value)
    errs.push('Please select an event type.');

  const dv = dateField.value;
  if (!dv)
    errs.push('Event date is required.');
  else if (dv <= new Date().toISOString().split('T')[0])
    errs.push('Today\'s date and past dates are not allowed.');

  if (!slotInput.value) {
    errs.push('Please select a time slot — Day ☀️ or Night 🌙.');
    slotMsg.style.color = '#dc2626';
    slotMsg.textContent = '⛔ Please select a time slot.';
  }

  const stVal = document.getElementById('servingTime')?.value || '';
  if (!stVal) {
    errs.push('Please select a serving start time.');
  } else if (slotInput.value === 'Day' && (stVal < '08:00' || stVal > '16:30')) {
    errs.push('For Day slot, serving time must be between 08:00 AM and 04:30 PM.');
  } else if (slotInput.value === 'Night' && (stVal < '17:00' || stVal > '23:30')) {
    errs.push('For Night slot, serving time must be between 05:00 PM and 11:30 PM.');
  }

  const gc = parseInt(guestInput.value) || 0;
  if (gc < 50)   errs.push('Minimum guest count is 50.');
  if (gc > 5000) errs.push('Maximum guest count is 5,000.');

  const vName = document.querySelector('[name="venue_name"]').value.trim();
  if (!vName || vName.length < 3 || !/[A-Za-z]{3,}/.test(vName) || /^(test|asdf|qwer|abcd|xyz|none|na|null)$/i.test(vName))
    errs.push('Please enter a real Venue / Hall name.');
  const vAddr = document.querySelector('[name="venue_address"]').value.trim();
  if (!vAddr || vAddr.length < 10 || !/[A-Za-z]{3,}/.test(vAddr))
    errs.push('Please enter a real, complete street address (at least 10 characters).');
  if (!document.querySelector('[name="venue_city"]').value)
    errs.push('City is required.');
  if (!document.querySelector('[name="venue_state"]').value.trim())
    errs.push('State is required.');

  const pin = pincodeInput.value;
  if (!pin) {
    errs.push('Pincode is required.');
  } else {
    const pErr = validatePincodeLocal(pin);
    if (pErr) errs.push(pErr.replace('⛔ ', ''));
    else if (pinApiValid === false) errs.push(`Pincode ${pin} is not a valid Indian pincode.`);
  }

  if (!document.getElementById('confirm_advance').checked)
    errs.push('Please tick the advance payment agreement.');

  if (errs.length > 0) {
    e.preventDefault();
    let box = document.getElementById('clientErrors');
    if (!box) {
      box = document.createElement('div');
      box.id = 'clientErrors';
      box.className = 'alert alert-danger border-0 shadow-sm mb-4';
      document.getElementById('bookingForm').insertAdjacentElement('beforebegin', box);
    }
    box.innerHTML =
      '<strong><i class="bi bi-exclamation-triangle-fill me-2"></i>Please fix the following:</strong>' +
      '<ul class="mb-0 mt-2">' + errs.map(m=>`<li>${m}</li>`).join('') + '</ul>';
    box.scrollIntoView({ behavior:'smooth', block:'center' });
  }
});

</script>
</body></html>
