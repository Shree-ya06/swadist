<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';

if (empty($_SESSION['driver_id'])) {
    header('Location: login.php'); exit;
}

$driverId   = (int)$_SESSION['driver_id'];
$driverName = $_SESSION['driver_name'] ?? 'Driver';

$assignments = [];
$st = $conn->prepare(
    "SELECT dt.*, b.event_date, b.event_type, b.guest_count, b.venue_address, b.notes, b.created_at AS b_created,
            u.full_name AS customer_name, u.phone AS customer_phone
     FROM delivery_tracking dt
     JOIN bookings b ON dt.booking_id = b.id
     JOIN users u ON b.user_id = u.id
     WHERE dt.driver_id = ? AND b.status <> 'Cancelled' AND dt.delivery_status NOT IN ('Completed','Cancelled')
     ORDER BY b.event_date ASC, dt.id DESC"
);
$st->bind_param('i', $driverId);
$st->execute();
$res = $st->get_result();
while ($row = $res->fetch_assoc()) $assignments[] = $row;
$st->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Driver Delivery Console — Swadista</title>
<link href="../assets/vendor/bootstrap/bootstrap.min.css" rel="stylesheet">
<link href="../assets/vendor/bootstrap-icons/bootstrap-icons.min.css" rel="stylesheet">
<link href="../assets/css/style.css" rel="stylesheet">
<style>
  .drv-btn { padding:15px 16px; font-size:1rem; font-weight:700; border-radius:14px; display:flex; align-items:center; justify-content:center; gap:8px; width:100%; border:0; transition:opacity .2s; }
  .drv-btn:disabled { opacity:.45; cursor:not-allowed; }
  .gps-pill { display:inline-flex; align-items:center; gap:6px; font-size:.78rem; font-weight:700; padding:5px 12px; border-radius:20px; }
</style>
</head>
<body class="bg-soft">
<nav class="bg-dark text-white px-3 py-3 d-flex justify-content-between align-items-center">
  <div class="d-flex align-items-center gap-2">
    <img src="../assets/img/logo-light.svg" width="32" height="32" alt="Swadista">
    <div>
      <div class="fw-bold" style="line-height:1.1;">Swadista Driver</div>
      <div style="font-size:.72rem;color:#FBBF24;"><?= htmlspecialchars($driverName) ?></div>
    </div>
  </div>
  <a href="logout.php" class="btn btn-sm btn-outline-light" style="border-radius:20px;"><i class="bi bi-box-arrow-right me-1"></i>Logout</a>
</nav>

<div class="container py-4" style="max-width:600px;">
  <div class="alert alert-light border small mb-3">
    <i class="bi bi-info-circle-fill text-warning me-1"></i>
    <strong>Browser GPS Notice:</strong> Keep this page open and screen active while delivering. Web browsers may pause GPS updates if the browser is minimized or closed.
  </div>

  <?php if (empty($assignments)): ?>
    <div class="cf-form-card text-center py-5">
      <i class="bi bi-truck fs-1 text-muted"></i>
      <h5 class="mt-3">No Active Deliveries Assigned</h5>
      <p class="muted small mb-0">When Admin assigns a catering delivery to you, it will appear here.</p>
    </div>
  <?php else: foreach ($assignments as $a):
    $code = 'SW-' . date('Y', strtotime($a['b_created'])) . '-' . str_pad($a['booking_id'], 4, '0', STR_PAD_LEFT);
    $bid  = (int)$a['booking_id'];
    $dst  = $a['delivery_status'];
    $tooEarly = !empty($a['scheduled_departure']) && time() < (strtotime($a['scheduled_departure']) - 900);
  ?>
  <div class="cf-form-card mb-4" id="card-<?= $bid ?>" data-bid="<?= $bid ?>" data-status="<?= htmlspecialchars($dst) ?>">
    <div class="d-flex justify-content-between align-items-start gap-2 mb-3">
      <div>
        <div class="small fw-bold text-uppercase" style="color:var(--accent);letter-spacing:1px;"><?= $code ?></div>
        <h5 class="mb-0 fw-bold"><?= htmlspecialchars($a['event_type']) ?></h5>
        <div class="small muted"><?= date('D, d M Y', strtotime($a['event_date'])) ?> · <?= number_format((int)$a['guest_count']) ?> guests</div>
      </div>
      <span class="badge text-bg-dark" id="stBadge-<?= $bid ?>"><?= htmlspecialchars($dst) ?></span>
    </div>

    <div class="p-3 rounded-3 bg-light border small mb-3">
      <div class="mb-1"><strong>Customer:</strong> <?= htmlspecialchars($a['customer_name']) ?> · <a href="tel:<?= htmlspecialchars($a['customer_phone']) ?>" class="fw-bold text-decoration-none"><i class="bi bi-telephone-fill me-1"></i><?= htmlspecialchars($a['customer_phone']) ?></a></div>
      <div class="mb-1"><strong>Venue:</strong> <?= htmlspecialchars($a['venue_address']) ?></div>
      <div class="mb-1"><strong>Vehicle:</strong> <?= htmlspecialchars($a['vehicle_no'] ?: 'Assigned') ?><?= $a['scheduled_departure'] ? ' · <strong>Depart:</strong> ' . date('h:i A', strtotime($a['scheduled_departure'])) : '' ?></div>
      <?php if (!empty($a['notes'])): ?><div class="text-danger mt-1"><strong>Instructions:</strong> <?= htmlspecialchars($a['notes']) ?></div><?php endif; ?>
      <a href="<?= htmlspecialchars(maps_link($a['venue_address'])) ?>" target="_blank" rel="noopener" class="btn btn-sm btn-outline-dark mt-2" style="border-radius:20px;"><i class="bi bi-map me-1"></i>Navigate in Google Maps</a>
    </div>

    <div class="d-flex justify-content-between align-items-center mb-3">
      <span class="gps-pill bg-light border" id="gpsPill-<?= $bid ?>"><i class="bi bi-broadcast"></i> GPS Idle</span>
      <span class="small muted" id="gpsMeta-<?= $bid ?>"><?= $a['last_update_at'] ? 'Last: ' . date('h:i:s A', strtotime($a['last_update_at'])) : 'No coordinates sent yet' ?></span>
    </div>
    <div class="alert alert-danger py-2 px-3 small mb-3 d-none justify-content-between align-items-center gap-2" id="gpsErr-<?= $bid ?>">
      <span id="gpsErrTxt-<?= $bid ?>"></span>
      <button type="button" id="btnRetryGps-<?= $bid ?>" class="btn btn-sm btn-danger flex-shrink-0 d-none" onclick="startGpsWatch(<?= $bid ?>)" style="border-radius:20px;font-size:.75rem;">Retry GPS</button>
    </div>

    <div class="d-grid gap-2">
      <?php if ($tooEarly && $dst === 'Assigned'): ?>
        <div class="alert alert-warning py-2 px-3 small mb-1"><i class="bi bi-clock-fill me-1"></i>Scheduled departure is <strong><?= date('h:i A', strtotime($a['scheduled_departure'])) ?></strong>. Start Delivery opens 15 mins prior (<?= date('h:i A', strtotime($a['scheduled_departure']) - 900) ?>).</div>
      <?php endif; ?>
      <button type="button" class="drv-btn bg-success text-white" id="btnStart-<?= $bid ?>" onclick="drvAction(<?= $bid ?>, 'start')" <?= ($tooEarly || in_array($dst, ['Dispatched','On the Way','Arrived'])) ? 'disabled' : '' ?>>
        <i class="bi bi-play-circle-fill"></i> Start Delivery &amp; Share GPS
      </button>
      <div class="row g-2">
        <div class="col-6">
          <button type="button" class="drv-btn bg-warning text-dark" id="btnPause-<?= $bid ?>" onclick="drvAction(<?= $bid ?>, 'pause')" <?= !in_array($dst, ['Dispatched','On the Way']) ? 'disabled' : '' ?>>
            <i class="bi bi-pause-circle-fill"></i> Pause GPS
          </button>
        </div>
        <div class="col-6">
          <button type="button" class="drv-btn bg-dark text-white" id="btnResume-<?= $bid ?>" onclick="drvAction(<?= $bid ?>, 'resume')" <?= $dst !== 'Paused' ? 'disabled' : '' ?>>
            <i class="bi bi-arrow-clockwise"></i> Resume GPS
          </button>
        </div>
      </div>
      <button type="button" class="drv-btn bg-primary text-white" id="btnArrive-<?= $bid ?>" onclick="drvAction(<?= $bid ?>, 'arrive')" <?= !in_array($dst, ['Dispatched','On the Way','Paused']) ? 'disabled' : '' ?>>
        <i class="bi bi-geo-alt-fill"></i> Mark Arrived at Venue
      </button>
      <button type="button" class="drv-btn btn-outline-success border border-2 border-success bg-white text-success" id="btnDone-<?= $bid ?>" onclick="if(confirm('Confirm delivery & unloading completed?')) drvAction(<?= $bid ?>, 'complete')" <?= $dst !== 'Arrived' ? 'disabled' : '' ?>>
        <i class="bi bi-check-circle-fill"></i> Confirm Delivery Completed
      </button>
    </div>
  </div>
  <?php endforeach; endif; ?>
</div>

<script>
const CSRF_TOKEN = <?= json_encode(csrf_token()) ?>;
const watchers = {};
const timers = {};
const lastPos = {};

function showErr(bid, msg, isGpsErr) {
  const el = document.getElementById('gpsErr-' + bid);
  const tx = document.getElementById('gpsErrTxt-' + bid);
  const rb = document.getElementById('btnRetryGps-' + bid);
  if (!el || !tx) return;
  el.classList.toggle('d-none', !msg);
  el.classList.toggle('d-flex', !!msg);
  tx.textContent = msg || '';
  if (rb) rb.classList.toggle('d-none', !(msg && isGpsErr));
}

function setPill(bid, text, cls) {
  const p = document.getElementById('gpsPill-' + bid);
  if (!p) return;
  p.className = 'gps-pill ' + cls;
  p.innerHTML = '<i class="bi bi-broadcast"></i> ' + text;
}

function sendCoord(bid) {
  const pos = lastPos[bid];
  if (!pos) return;
  if (!navigator.onLine) {
    setPill(bid, 'Offline — Waiting for Network', 'bg-warning text-dark');
    return;
  }
  fetch('../api/gps.php?action=update', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': CSRF_TOKEN },
    body: JSON.stringify({
      booking_id: bid,
      latitude: pos.lat,
      longitude: pos.lng,
      accuracy: pos.acc,
      recorded_at: pos.ts
    })
  })
  .then(r => r.json())
  .then(d => {
    if (d.ok) {
      showErr(bid, '');
      const isApprox = d.accuracy > 1500;
      setPill(bid, isApprox ? 'Approximate Location (Laptop/IP)' : 'Live GPS Sharing', isApprox ? 'bg-warning text-dark' : 'bg-success text-white');
      document.getElementById('gpsMeta-' + bid).textContent = 'Sent at ' + d.received_at + ' (±' + (d.accuracy >= 1000 ? (d.accuracy / 1000).toFixed(1) + 'km' : d.accuracy + 'm') + ')';
    } else if (!d.throttled) {
      showErr(bid, d.error || 'GPS update rejected.');
      if (d.error && d.error.includes('Session')) location.href = 'login.php';
    }
  })
  .catch(() => setPill(bid, 'Network Retry...', 'bg-warning text-dark'));
}

function startGpsWatch(bid) {
  if (!('geolocation' in navigator)) {
    showErr(bid, 'This browser/device does not support Geolocation.', false);
    return false;
  }
  stopGpsWatch(bid);
  setPill(bid, 'Acquiring GPS...', 'bg-warning text-dark');

  watchers[bid] = navigator.geolocation.watchPosition(
    p => {
      lastPos[bid] = { lat: p.coords.latitude, lng: p.coords.longitude, acc: p.coords.accuracy, ts: Math.floor(p.timestamp / 1000) };
      if (p.coords.accuracy > 150) {
        setPill(bid, 'Weak GPS (±' + Math.round(p.coords.accuracy) + 'm)', 'bg-warning text-dark');
      }
      if (!timers[bid]) {
        sendCoord(bid);
        timers[bid] = setInterval(() => sendCoord(bid), 12000);
      }
    },
    err => {
      const m = err.code === 1 ? 'Location permission denied. Click the lock/site icon in your browser address bar → Location → Allow (and turn on Windows Location), then refresh.'
              : err.code === 2 ? 'GPS signal unavailable.' : 'GPS request timed out.';
      showErr(bid, m, true);
      setPill(bid, 'GPS Error', 'bg-danger text-white');
    },
    { enableHighAccuracy: true, maximumAge: 5000, timeout: 15000 }
  );
  return true;
}

function stopGpsWatch(bid) {
  if (watchers[bid] !== undefined) { navigator.geolocation.clearWatch(watchers[bid]); delete watchers[bid]; }
  if (timers[bid]) { clearInterval(timers[bid]); delete timers[bid]; }
}

function drvAction(bid, act) {
  if (act === 'start' && !('geolocation' in navigator)) {
    showErr(bid, 'Geolocation is not supported on this device.'); return;
  }
  fetch('../api/gps.php?action=' + encodeURIComponent(act), {
    method: 'POST',
    headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': CSRF_TOKEN },
    body: JSON.stringify({ booking_id: bid })
  })
  .then(r => r.json())
  .then(d => {
    if (!d.ok) { showErr(bid, d.error || 'Action failed'); return; }
    showErr(bid, '');
    document.getElementById('stBadge-' + bid).textContent = d.delivery_status;
    const st = d.delivery_status;
    document.getElementById('btnStart-' + bid).disabled  = d.tracking_active || st === 'Arrived' || st === 'Completed';
    document.getElementById('btnPause-' + bid).disabled  = !d.tracking_active;
    document.getElementById('btnResume-' + bid).disabled = st !== 'Paused';
    document.getElementById('btnArrive-' + bid).disabled = !['Dispatched', 'On the Way', 'Paused'].includes(st);
    document.getElementById('btnDone-' + bid).disabled   = st !== 'Arrived';

    if (d.tracking_active) {
      startGpsWatch(bid);
    } else {
      stopGpsWatch(bid);
      setPill(bid, d.delivery_status === 'Paused' ? 'GPS Paused' : 'GPS Stopped', 'bg-secondary text-white');
      if (d.delivery_status === 'Completed') location.reload();
    }
  })
  .catch(() => showErr(bid, 'Network error. Please try again.'));
}

window.addEventListener('online', () => {
  document.querySelectorAll('[data-bid]').forEach(c => {
    const bid = +c.dataset.bid;
    if (timers[bid]) sendCoord(bid);
  });
});

/* Auto-resume GPS watch if delivery was already active */
document.querySelectorAll('[data-bid]').forEach(c => {
  const st = c.dataset.status;
  if (st === 'Dispatched' || st === 'On the Way') startGpsWatch(+c.dataset.bid);
});
</script>
</body>
</html>
