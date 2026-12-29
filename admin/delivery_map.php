<?php
$pageTitle = 'Live Delivery Monitor';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_admin();

$id = (int)($_GET['id'] ?? 0);
$st = $conn->prepare(
    "SELECT dt.*, b.event_date, b.event_type, b.venue_address, b.guest_count, b.created_at AS b_created,
            u.full_name AS customer_name, u.phone AS customer_phone, cd.full_name AS driver_name, cd.phone AS driver_phone
     FROM delivery_tracking dt
     JOIN bookings b ON dt.booking_id = b.id
     JOIN users u ON b.user_id = u.id
     LEFT JOIN crew_directory cd ON dt.driver_id = cd.id
     WHERE dt.booking_id = ? LIMIT 1"
);
$st->bind_param('i', $id);
$st->execute();
$d = $st->get_result()->fetch_assoc();
$st->close();

if (!$d) { flash('error', 'No GPS delivery record found for this booking.'); header('Location: dispatch.php'); exit; }
$code = 'SW-' . date('Y', strtotime($d['b_created'])) . '-' . str_pad($id, 4, '0', STR_PAD_LEFT);
require_once __DIR__ . '/includes_header.php';
?>
<link rel="stylesheet" href="../assets/vendor/leaflet/leaflet.css">
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
  <div>
    <a href="dispatch.php" class="small text-decoration-none"><i class="bi bi-arrow-left"></i> Dispatch Board</a>
    <h4 class="mb-0 mt-1 fw-bold"><?= $code ?> · Live Delivery Monitor</h4>
    <div class="small muted"><?= htmlspecialchars($d['customer_name']) ?> · <?= htmlspecialchars($d['venue_address']) ?></div>
  </div>
  <a href="track.php?id=<?= $id ?>" class="btn btn-sm btn-outline-dark" style="border-radius:20px;">Order Control</a>
</div>

<div class="row g-4">
  <div class="col-lg-8">
    <div class="table-card">
      <div class="d-flex justify-content-between align-items-center mb-3">
        <h6 class="mb-0"><i class="bi bi-geo-alt-fill me-2"></i>Live Vehicle Position (OpenStreetMap)</h6>
        <div class="d-flex align-items-center gap-2">
          <button type="button" class="btn btn-sm btn-outline-secondary py-0 px-2" id="admCenterBtn" style="border-radius:20px;font-size:.75rem;"><i class="bi bi-crosshair me-1"></i>Center</button>
          <span class="badge text-bg-secondary" id="admGpsState">Checking GPS...</span>
        </div>
      </div>
      <div id="admMap" style="height:400px;width:100%;border-radius:14px;background:#F4F4F5;border:1px solid var(--border);z-index:1;"></div>
      <div class="d-flex justify-content-between align-items-center mt-2 small">
        <span id="admCoordBox" class="muted">Waiting for driver GPS...</span>
        <a id="admGpsLink" href="#" target="_blank" rel="noopener" class="fw-semibold text-decoration-none" style="display:none;color:var(--primary);">Open in Google Maps →</a>
      </div>
    </div>
  </div>
  <div class="col-lg-4">
    <div class="table-card">
      <h6 class="mb-3"><i class="bi bi-truck me-2"></i>Assignment Details</h6>
      <div class="small mb-2"><strong>Driver:</strong> <?= htmlspecialchars($d['driver_name'] ?: '—') ?> (<?= htmlspecialchars($d['driver_phone'] ?: '—') ?>)</div>
      <div class="small mb-2"><strong>Vehicle:</strong> <?= htmlspecialchars($d['vehicle_no'] ?: '—') ?></div>
      <div class="small mb-2"><strong>Status:</strong> <span id="admDelSt"><?= htmlspecialchars($d['delivery_status']) ?></span></div>
      <div class="small mb-2"><strong>Last GPS Update:</strong> <span id="admLastUpd"><?= $d['last_update_at'] ? date('d M, h:i:s A', strtotime($d['last_update_at'])) : 'Never' ?></span></div>
      <div class="small mb-0"><strong>ETA:</strong> <span id="admEta"><?= htmlspecialchars($d['eta_text_calc'] ?: 'Unavailable') ?></span></div>
    </div>
  </div>
</div>

<script src="../assets/vendor/leaflet/leaflet.js"></script>
<script>
const BID = <?= $id ?>;
const VENUE_ADDR = <?= json_encode($d['venue_address'] ?? '') ?>;
const map = L.map('admMap').setView([12.89, 75.03], 12);
L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19, attribution: '&copy; OpenStreetMap' }).addTo(map);
setTimeout(() => map.invalidateSize(), 250);
let marker, destMarker, routeLine, destLatLng = null, routeKey = '';

document.getElementById('admCenterBtn')?.addEventListener('click', () => {
  if (marker && destMarker) map.fitBounds(L.latLngBounds([marker.getLatLng(), destMarker.getLatLng()]), { padding: [45, 45] });
  else if (marker) map.setView(marker.getLatLng(), 14);
  else if (destMarker) map.setView(destMarker.getLatLng(), 14);
});

(function tryAdmGeocode(queries, idx) {
  if (!queries || idx >= queries.length) return;
  fetch('https://nominatim.openstreetmap.org/search?format=json&limit=1&q=' + encodeURIComponent(queries[idx]))
    .then(r => r.json())
    .then(arr => {
      if (arr && arr[0]) {
        destLatLng = [parseFloat(arr[0].lat), parseFloat(arr[0].lon)];
        const destIcon = L.divIcon({ html: '<div style="background:#D97706;color:#fff;width:32px;height:32px;border-radius:50%;display:flex;align-items:center;justify-content:center;border:2px solid #fff;box-shadow:0 3px 10px rgba(0,0,0,.3);font-size:15px;">📍</div>', className: '', iconSize: [32, 32], iconAnchor: [16, 16] });
        destMarker = L.marker(destLatLng, { icon: destIcon }).addTo(map).bindPopup('<strong>Event Venue</strong><br>' + VENUE_ADDR);
        if (!marker) map.setView(destLatLng, 13);
        else {
          map.fitBounds(L.latLngBounds([marker.getLatLng(), destLatLng]), { padding: [45, 45] });
          drawAdmRoute([marker.getLatLng().lat, marker.getLatLng().lng]);
        }
      } else {
        tryAdmGeocode(queries, idx + 1);
      }
    }).catch(() => tryAdmGeocode(queries, idx + 1));
})((() => {
  const q = [];
  if (VENUE_ADDR) q.push(VENUE_ADDR);
  const pin = (VENUE_ADDR || '').match(/\b\d{6}\b/);
  if (pin) q.push(pin[0] + ', Karnataka, India');
  if (VENUE_ADDR.includes(',')) {
    const parts = VENUE_ADDR.split(',').map(s => s.trim()).filter(Boolean);
    if (parts.length >= 2) q.push(parts.slice(-2).join(', '));
  }
  q.push('Bantwal, Karnataka, India');
  return q;
})(), 0);

function drawAdmRoute(vPos) {
  if (!destLatLng) return;
  const k = vPos[0].toFixed(3) + ',' + vPos[1].toFixed(3);
  if (routeKey === k) return;
  routeKey = k;
  fetch(`https://router.project-osrm.org/route/v1/driving/${vPos[1]},${vPos[0]};${destLatLng[1]},${destLatLng[0]}?overview=full&geometries=geojson`)
    .then(r => r.json())
    .then(data => {
      if (data.routes && data.routes[0]) {
        const rt = data.routes[0];
        const mins = Math.max(1, Math.round(rt.duration / 60));
        const km = (rt.distance / 1000).toFixed(1);
        document.getElementById('admEta').textContent = `${mins} mins (${km} km)`;
        const latlngs = rt.geometry.coordinates.map(c => [c[1], c[0]]);
        if (routeLine) routeLine.setLatLngs(latlngs);
        else routeLine = L.polyline(latlngs, { color: '#D97706', weight: 5, opacity: 0.85 }).addTo(map);
      }
    }).catch(() => {});
}

function pollAdminGps() {
  fetch('../api/gps.php?action=latest&booking_id=' + BID)
    .then(r => r.json())
    .then(d => {
      if (!d.ok) return;
      document.getElementById('admDelSt').textContent = d.delivery_status;
      document.getElementById('admLastUpd').textContent = d.last_update_at || 'Not received yet';
      if (d.eta_text) document.getElementById('admEta').textContent = d.eta_text;
      const stEl = document.getElementById('admGpsState');
      const mapBadge = { live:['Live GPS','text-bg-success'], delayed:['Delayed ('+d.seconds_since+'s)','text-bg-warning'], stale:['Disconnected','text-bg-danger'], paused:['Paused','text-bg-secondary'], arrived:['Arrived at Venue','text-bg-primary'], offline:['Waiting for Driver','text-bg-light border text-dark'] };
      const b = mapBadge[d.freshness] || ['Status: '+d.delivery_status, 'text-bg-dark'];
      stEl.textContent = b[0]; stEl.className = 'badge ' + b[1];

      if (d.last_lat !== null && d.last_lng !== null) {
        document.getElementById('admCoordBox').textContent = `Lat: ${d.last_lat.toFixed(6)}, Lng: ${d.last_lng.toFixed(6)} (±${Math.round(d.last_accuracy || 0)}m)`;
        const gpsLink = document.getElementById('admGpsLink');
        gpsLink.style.display = 'inline-block';
        gpsLink.href = `https://www.google.com/maps?q=${d.last_lat},${d.last_lng}`;
        const pos = [d.last_lat, d.last_lng];
        const vehIcon = L.divIcon({ html: '<div style="background:#18181B;color:#FBBF24;width:36px;height:36px;border-radius:50%;display:flex;align-items:center;justify-content:center;border:2px solid #FBBF24;box-shadow:0 4px 12px rgba(0,0,0,.35);font-size:17px;">🚚</div>', className: '', iconSize: [36, 36], iconAnchor: [18, 18] });
        if (!marker) {
          marker = L.marker(pos, { icon: vehIcon }).addTo(map).bindPopup('<strong>' + (d.vehicle_no || 'Swadista Van') + '</strong>');
          if (destLatLng) map.fitBounds(L.latLngBounds([pos, destLatLng]), { padding: [45, 45] });
          else map.setView(pos, 14);
        } else {
          marker.setLatLng(pos);
        }
        drawAdmRoute(pos);
      }
    }).catch(() => {});
}
pollAdminGps();
setInterval(pollAdminGps, 12000);
</script>
<?php require_once __DIR__ . '/includes_footer.php'; ?>
