<?php
$pageTitle = 'Capacity, Fleet & Crew';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../config/payment.php';
require_once __DIR__ . '/../config/maps.php';
require_admin();

$payCfgFile  = __DIR__ . '/../config/payment_settings.json';
$mapsCfgFile = __DIR__ . '/../config/maps_settings.json';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) { flash('error', 'Session expired. Please refresh.'); header('Location: operations.php'); exit; }
    $act = $_POST['action'] ?? '';

    if ($act === 'save_capacity') {
        $minAdv = max(1, min(30, (int)($_POST['min_advance_days'] ?? 1)));
        $maxAdv = max(30, min(1095, (int)($_POST['max_advance_days'] ?? 730)));
        $rawBlackout = array_filter(array_map('trim', explode(',', $_POST['blackout_dates'] ?? '')));
        $validBlackout = [];
        $badDate = false;
        foreach ($rawBlackout as $bd) {
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $bd) || !strtotime($bd)) { $badDate = true; break; }
            $validBlackout[] = $bd;
        }
        $rawPins = array_filter(array_map(fn($x) => preg_replace('/\D/', '', $x), explode(',', $_POST['allowed_pin_prefixes'] ?? '')));
        if ($minAdv >= $maxAdv) {
            flash('error', 'Max Advance Days must be greater than Min Advance Days.');
        } elseif ($badDate) {
            flash('error', 'Blackout dates must be valid YYYY-MM-DD dates separated by commas.');
        } elseif (empty($rawPins)) {
            flash('error', 'Enter at least one serviceable pincode prefix (e.g. 56,57,58).');
        } else {
            $pairs = [
                'max_bookings_per_day'  => (string)max(1, min(50, (int)($_POST['max_bookings_per_day'] ?? 4))),
                'max_bookings_per_slot' => (string)max(1, min(30, (int)($_POST['max_bookings_per_slot'] ?? 3))),
                'max_guests_per_event'  => (string)max(50, min(20000, (int)($_POST['max_guests_per_event'] ?? 5000))),
                'min_advance_days'      => (string)$minAdv,
                'max_advance_days'      => (string)$maxAdv,
                'blackout_dates'        => implode(',', array_unique($validBlackout)),
                'allowed_pin_prefixes'  => implode(',', array_unique($rawPins)),
            ];
            try {
                $st = $conn->prepare("INSERT INTO catering_settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)");
                foreach ($pairs as $k => $v) { $st->bind_param('ss', $k, $v); $st->execute(); }
                $st->close();
                flash('success', 'Booking capacity & availability rules saved.');
            } catch (Throwable $e) {
                flash('error', 'Run database/alter_v6.sql in phpMyAdmin first to save capacity settings.');
            }
        }
    } elseif ($act === 'add_vehicle') {
        $reg = strtoupper(trim($_POST['reg_no'] ?? ''));
        $typ = trim($_POST['vehicle_type'] ?? 'Insulated Catering Van');
        $cap = max(50, (int)($_POST['capacity_guests'] ?? 500));
        if (!preg_match('/^[A-Z]{2}[ -]?\d{1,2}[ -]?[A-Z]{0,3}[ -]?\d{1,4}$/', $reg)) {
            flash('error', 'Enter a valid vehicle registration number (e.g. KA 19 AB 1234).');
        } else {
            try {
                $st = $conn->prepare("INSERT INTO vehicles (reg_no, vehicle_type, capacity_guests) VALUES (?,?,?)");
                $st->bind_param('ssi', $reg, $typ, $cap);
                $st->execute();
                flash('success', "Vehicle $reg added to fleet.");
            } catch (Throwable $e) {
                flash('error', 'Could not add vehicle (duplicate registration or missing alter_v6.sql).');
            }
        }
    } elseif ($act === 'toggle_vehicle') {
        $vid = (int)($_POST['vid'] ?? 0);
        try { $conn->query("UPDATE vehicles SET is_available = 1 - is_available WHERE id=$vid"); flash('success', 'Vehicle availability updated.'); } catch (Throwable $e) {}
    } elseif ($act === 'add_crew_dir') {
        $nm  = preg_replace('/\s+/u', ' ', trim($_POST['full_name'] ?? ''));
        $rl  = $_POST['role'] ?? 'Server';
        $ph  = preg_replace('/\D/', '', $_POST['phone'] ?? '');
        $pin = trim($_POST['driver_pin'] ?? '');
        if (mb_strlen($nm) < 2 || !preg_match('/^[\p{L}][\p{L}\p{M} .\'-]*$/u', $nm)) {
            flash('error', 'Enter a valid crew member name.');
        } elseif (!preg_match('/^[6-9]\d{9}$/', $ph)) {
            flash('error', 'Enter a valid 10-digit Indian mobile number.');
        } elseif ($pin !== '' && !preg_match('/^\d{4,6}$/', $pin)) {
            flash('error', 'Driver PIN must be 4–6 digits.');
        } else {
            $dup = $conn->prepare("SELECT full_name FROM crew_directory WHERE RIGHT(REPLACE(phone,' ',''), 10)=? LIMIT 1");
            $dup->bind_param('s', $ph);
            $dup->execute();
            $dupRow = $dup->get_result()->fetch_assoc();
            $dup->close();
            if ($dupRow) {
                flash('error', "Mobile $ph is already registered to {$dupRow['full_name']} in Crew Directory.");
            } else {
                try {
                    $pinHash = $pin !== '' ? password_hash($pin, PASSWORD_DEFAULT) : null;
                    $st = $conn->prepare("INSERT INTO crew_directory (full_name, role, phone, pin_hash) VALUES (?,?,?,?)");
                    $st->bind_param('ssss', $nm, $rl, $ph, $pinHash);
                    $st->execute();
                    flash('success', "$nm added to Crew Directory.");
                } catch (Throwable $e) {
                    flash('error', 'Run database/alter_v6.sql and alter_v7_gps.sql in phpMyAdmin first.');
                }
            }
        }
    } elseif ($act === 'set_driver_pin') {
        $cid = (int)($_POST['cid'] ?? 0);
        $pin = trim($_POST['driver_pin'] ?? '');
        if (!preg_match('/^\d{4,6}$/', $pin)) {
            flash('error', 'Driver PIN must be 4–6 digits.');
        } else {
            $phash = password_hash($pin, PASSWORD_DEFAULT);
            $st = $conn->prepare("UPDATE crew_directory SET pin_hash=? WHERE id=?");
            $st->bind_param('si', $phash, $cid);
            $st->execute();
            flash('success', 'Driver PIN updated.');
        }
    } elseif ($act === 'save_maps') {
        $mKey = trim($_POST['maps_api_key'] ?? '');
        file_put_contents($mapsCfgFile, json_encode(['api_key' => $mKey], JSON_PRETTY_PRINT));
        flash('success', $mKey !== '' ? 'Google Maps API Key saved!' : 'Google Maps API Key cleared.');
    } elseif ($act === 'toggle_crew') {
        $cid = (int)($_POST['cid'] ?? 0);
        try { $conn->query("UPDATE crew_directory SET is_available = 1 - is_available WHERE id=$cid"); flash('success', 'Crew availability updated.'); } catch (Throwable $e) {}
    } elseif ($act === 'save_razorpay') {
        $rzp = [
            'key_id'         => trim($_POST['key_id'] ?? ''),
            'key_secret'     => trim($_POST['key_secret'] ?? ''),
            'webhook_secret' => trim($_POST['webhook_secret'] ?? ''),
        ];
        file_put_contents($payCfgFile, json_encode($rzp, JSON_PRETTY_PRINT));
        flash('success', $rzp['key_id'] !== '' ? 'Razorpay gateway keys saved!' : 'Razorpay keys cleared (Demo Simulation mode active).');
    }

    header('Location: operations.php'); exit;
}

require_once __DIR__ . '/includes_header.php';
$s = flash('success'); $e = flash('error');
$cfg = get_catering_settings($conn);
$payCfg  = file_exists($payCfgFile) ? (json_decode(file_get_contents($payCfgFile), true) ?: []) : [];
$mapsCfg = file_exists($mapsCfgFile) ? (json_decode(file_get_contents($mapsCfgFile), true) ?: []) : [];

$vehicles = []; $crewDir = []; $conflicts = [];
try {
    $vr = $conn->query("SELECT * FROM vehicles ORDER BY id DESC");
    if ($vr) while ($row = $vr->fetch_assoc()) $vehicles[] = $row;
    $cr = $conn->query("SELECT * FROM crew_directory ORDER BY role, full_name");
    if ($cr) while ($row = $cr->fetch_assoc()) $crewDir[] = $row;
} catch (Throwable $ex) {}

$cfQ = $conn->query("SELECT event_date, vehicle_no, COUNT(*) c FROM bookings WHERE status<>'Cancelled' AND vehicle_no IS NOT NULL AND vehicle_no<>'' AND event_date>=CURDATE() GROUP BY event_date, vehicle_no HAVING c > 1");
if ($cfQ) while ($row = $cfQ->fetch_assoc()) $conflicts[] = $row;
?>
<?php if ($s): ?><div class="alert alert-success border-0 shadow-sm"><?= htmlspecialchars($s) ?></div><?php endif; ?>
<?php if ($e): ?><div class="alert alert-danger border-0 shadow-sm"><?= htmlspecialchars($e) ?></div><?php endif; ?>

<?php if (!empty($conflicts)): ?>
<div class="alert alert-danger border-0 shadow-sm">
  <strong><i class="bi bi-exclamation-triangle-fill me-2"></i>Vehicle Conflict Detected!</strong>
  <?php foreach ($conflicts as $cf): ?>
    <div class="small mt-1">Vehicle <strong><?= htmlspecialchars($cf['vehicle_no']) ?></strong> is assigned to <?= (int)$cf['c'] ?> active events on <?= date('d M Y', strtotime($cf['event_date'])) ?>.</div>
  <?php endforeach; ?>
</div>
<?php endif; ?>

<div class="row g-4">
  <!-- Dynamic Booking Capacity -->
  <div class="col-lg-6">
    <div class="table-card h-100">
      <h6 class="mb-3"><i class="bi bi-sliders me-2"></i>Dynamic Booking Capacity &amp; Rules</h6>
      <form method="POST" class="row g-3" data-validate="inline" novalidate>
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="save_capacity">
        <div class="col-6">
          <label class="small fw-semibold">Max Bookings / Day</label>
          <input type="number" name="max_bookings_per_day" data-rules="required|num:1:50" min="1" max="50" class="form-control form-control-sm" value="<?= htmlspecialchars($cfg['max_bookings_per_day']) ?>" required>
        </div>
        <div class="col-6">
          <label class="small fw-semibold">Max Bookings / Slot (Day/Night)</label>
          <input type="number" name="max_bookings_per_slot" data-rules="required|num:1:30" min="1" max="30" class="form-control form-control-sm" value="<?= htmlspecialchars($cfg['max_bookings_per_slot']) ?>" required>
        </div>
        <div class="col-4">
          <label class="small fw-semibold">Max Guests / Event</label>
          <input type="number" name="max_guests_per_event" data-rules="required|num:50:20000" min="50" max="20000" class="form-control form-control-sm" value="<?= htmlspecialchars($cfg['max_guests_per_event']) ?>" required>
        </div>
        <div class="col-4">
          <label class="small fw-semibold">Min Advance (Days)</label>
          <input type="number" name="min_advance_days" data-rules="required|num:1:30" min="1" max="30" class="form-control form-control-sm" value="<?= htmlspecialchars($cfg['min_advance_days']) ?>" required>
        </div>
        <div class="col-4">
          <label class="small fw-semibold">Max Advance (Days)</label>
          <input type="number" name="max_advance_days" data-rules="required|num:30:1095" min="30" max="1095" class="form-control form-control-sm" value="<?= htmlspecialchars($cfg['max_advance_days']) ?>" required>
        </div>
        <div class="col-12">
          <label class="small fw-semibold">Blackout / Holiday Dates <span class="muted">(YYYY-MM-DD, comma-separated)</span></label>
          <input type="text" name="blackout_dates" class="form-control form-control-sm" placeholder="2026-12-31,2027-01-01" value="<?= htmlspecialchars($cfg['blackout_dates']) ?>">
        </div>
        <div class="col-12">
          <label class="small fw-semibold">Serviceable Pincode Prefixes <span class="muted">(comma-separated)</span></label>
          <input type="text" name="allowed_pin_prefixes" data-rules="required" class="form-control form-control-sm" value="<?= htmlspecialchars($cfg['allowed_pin_prefixes']) ?>" required>
        </div>
        <div class="col-12"><button class="btn btn-sm btn-cf-primary" style="border-radius:8px;">Save Capacity Rules</button></div>
      </form>
    </div>
  </div>

  <!-- Razorpay Payment Gateway Settings -->
  <div class="col-lg-6">
    <div class="table-card h-100">
      <div class="d-flex justify-content-between align-items-center mb-3">
        <h6 class="mb-0"><i class="bi bi-credit-card-2-front me-2"></i>Razorpay Payment Gateway</h6>
        <span class="badge <?= razorpay_is_configured() ? 'text-bg-success' : 'text-bg-secondary' ?>"><?= razorpay_is_configured() ? 'Live / Test Key Active' : 'Demo Mode' ?></span>
      </div>
      <form method="POST" class="row g-3">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="save_razorpay">
        <div class="col-12">
          <label class="small fw-semibold">Razorpay Key ID</label>
          <input type="text" name="key_id" autocomplete="off" class="form-control form-control-sm" placeholder="rzp_test_... or rzp_live_..." value="<?= htmlspecialchars($payCfg['key_id'] ?? '') ?>">
        </div>
        <div class="col-12">
          <label class="small fw-semibold">Razorpay Key Secret</label>
          <input type="password" name="key_secret" autocomplete="new-password" class="form-control form-control-sm" placeholder="Enter Key Secret" value="<?= htmlspecialchars($payCfg['key_secret'] ?? '') ?>">
        </div>
        <div class="col-12">
          <label class="small fw-semibold">Webhook Secret <span class="muted">(for razorpay_webhook.php)</span></label>
          <input type="password" name="webhook_secret" autocomplete="new-password" class="form-control form-control-sm" placeholder="Optional webhook signing secret" value="<?= htmlspecialchars($payCfg['webhook_secret'] ?? '') ?>">
        </div>
        <div class="col-12"><button class="btn btn-sm btn-cf-primary" style="border-radius:8px;">Save Gateway Keys</button></div>
      </form>
      <hr class="my-3">
      <div class="d-flex justify-content-between align-items-center mb-1">
        <h6 class="mb-0"><i class="bi bi-geo-alt-fill me-2 text-success"></i>Live GPS Map &amp; Route Engine</h6>
        <span class="badge text-bg-success">Active · ₹0 Cost</span>
      </div>
      <p class="small muted mb-0">Powered by <strong>Leaflet.js + OpenStreetMap + OSRM</strong>. Real-time vehicle tracking, venue geocoding, and driving ETA run automatically with no API key required.</p>
    </div>
  </div>

  <!-- Vehicle Fleet -->
  <div class="col-lg-6">
    <div class="table-card">
      <h6 class="mb-3"><i class="bi bi-truck me-2"></i>Vehicle Fleet Management</h6>
      <form method="POST" class="row g-2 mb-3" data-validate="inline" novalidate>
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="add_vehicle">
        <div class="col-12 col-sm-4"><input name="reg_no" data-rules="required|vehicle" class="form-control form-control-sm" placeholder="KA 19 AB 1234" required></div>
        <div class="col-12 col-sm-4"><input name="vehicle_type" class="form-control form-control-sm" placeholder="Insulated Van" value="Insulated Catering Van"></div>
        <div class="col-6 col-sm-2"><input name="capacity_guests" type="number" min="50" class="form-control form-control-sm" value="500"></div>
        <div class="col-6 col-sm-2"><button class="btn btn-sm btn-cf-primary w-100">Add</button></div>
      </form>
      <?php if (!$vehicles): ?><p class="small muted mb-0">No vehicles registered yet.</p><?php else: foreach ($vehicles as $v): ?>
        <form method="POST" class="d-flex justify-content-between align-items-center border-top py-2 small">
          <?= csrf_field() ?><input type="hidden" name="action" value="toggle_vehicle"><input type="hidden" name="vid" value="<?= (int)$v['id'] ?>">
          <div><strong><?= htmlspecialchars($v['reg_no']) ?></strong> · <?= htmlspecialchars($v['vehicle_type']) ?> (<?= (int)$v['capacity_guests'] ?> pax)</div>
          <button class="btn btn-sm <?= $v['is_available'] ? 'btn-outline-success' : 'btn-outline-secondary' ?>" style="border-radius:20px;font-size:.72rem;"><?= $v['is_available'] ? 'Available' : 'Unavailable' ?></button>
        </form>
      <?php endforeach; endif; ?>
    </div>
  </div>

  <!-- Crew Directory -->
  <div class="col-lg-6">
    <div class="table-card">
      <h6 class="mb-3"><i class="bi bi-people-fill me-2"></i>Master Crew Directory</h6>
      <form method="POST" class="row g-2 mb-3" data-validate="inline" novalidate>
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="add_crew_dir">
        <div class="col-12 col-sm-3"><input name="full_name" data-rules="required|name|min:2|max:100" class="form-control form-control-sm" placeholder="Name" required></div>
        <div class="col-6 col-sm-3"><select name="role" class="form-select form-select-sm"><?php foreach (['Head Chef','Captain','Server','Driver','Helper'] as $r): ?><option><?= $r ?></option><?php endforeach; ?></select></div>
        <div class="col-6 col-sm-2"><input name="phone" data-rules="required|phone" class="form-control form-control-sm" maxlength="10" placeholder="Phone" required></div>
        <div class="col-6 col-sm-2"><input name="driver_pin" type="password" autocomplete="new-password" class="form-control form-control-sm" maxlength="6" placeholder="PIN"></div>
        <div class="col-6 col-sm-2"><button class="btn btn-sm btn-cf-primary w-100">Add</button></div>
      </form>
      <?php if (!$crewDir): ?><p class="small muted mb-0">No master crew profiles yet.</p><?php else: foreach ($crewDir as $cd): ?>
        <div class="d-flex flex-wrap justify-content-between align-items-center border-top py-2 small gap-2">
          <div><strong><?= htmlspecialchars($cd['full_name']) ?></strong> <span class="badge text-bg-light border"><?= htmlspecialchars($cd['role']) ?></span> · <?= htmlspecialchars($cd['phone']) ?></div>
          <div class="d-flex gap-1 align-items-center">
            <form method="POST" class="d-flex gap-1">
              <?= csrf_field() ?><input type="hidden" name="action" value="set_driver_pin"><input type="hidden" name="cid" value="<?= (int)$cd['id'] ?>">
              <input type="password" name="driver_pin" class="form-control form-control-sm" style="width:82px;" maxlength="6" placeholder="New PIN" required>
              <button class="btn btn-sm btn-outline-dark" style="font-size:.7rem;">Set PIN</button>
            </form>
            <form method="POST">
              <?= csrf_field() ?><input type="hidden" name="action" value="toggle_crew"><input type="hidden" name="cid" value="<?= (int)$cd['id'] ?>">
              <button class="btn btn-sm <?= $cd['is_available'] ? 'btn-outline-success' : 'btn-outline-secondary' ?>" style="border-radius:20px;font-size:.72rem;"><?= $cd['is_available'] ? 'Available' : 'Off' ?></button>
            </form>
          </div>
        </div>
      <?php endforeach; endif; ?>
    </div>
  </div>
</div>
<?php require_once __DIR__ . '/includes_footer.php'; ?>
