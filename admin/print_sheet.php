<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_admin();

$id = (int)($_GET['id'] ?? 0);
$st = $conn->prepare(
    "SELECT b.*, u.full_name, u.phone, u.email, p.name AS pkg, p.features AS pkg_features
     FROM bookings b JOIN users u ON b.user_id=u.id JOIN packages p ON b.package_id=p.id
     WHERE b.id=?"
);
$st->bind_param('i', $id);
$st->execute();
$b = $st->get_result()->fetch_assoc();
if (!$b) { flash('error', 'Booking not found.'); header('Location: dispatch.php'); exit; }

$code   = booking_code($b);
$stages = track_stages();
$stage  = effective_stage($b);
$paid   = booking_paid_total($conn, $b);
$due    = max(0, (float)$b['total_amount'] - $paid);

$items = [];
$r = $conn->query("SELECT m.name, m.category, m.is_veg FROM booking_menu_items bm JOIN menu_items m ON bm.menu_item_id=m.id WHERE bm.booking_id=$id ORDER BY m.category, m.name");
while ($row = $r->fetch_assoc()) $items[$row['category']][] = $row;

$crew = [];
$r = $conn->query("SELECT * FROM booking_staff WHERE booking_id=$id ORDER BY FIELD(role,'Head Chef','Captain','Driver','Server','Helper'), staff_name");
while ($row = $r->fetch_assoc()) $crew[] = $row;
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Kitchen &amp; Dispatch Sheet · <?= $code ?></title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
<style>
  body { background:#F5F2EB; font-family:'Inter',system-ui,sans-serif; }
  .sheet { max-width:860px; margin:28px auto; background:#fff; border-radius:14px; padding:34px; box-shadow:0 10px 30px rgba(0,0,0,.08); }
  .chk-box { width:16px; height:16px; border:1.5px solid #555; display:inline-block; border-radius:3px; vertical-align:middle; margin-right:8px; }
  @media print {
    body { background:#fff; }
    .sheet { margin:0; box-shadow:none; padding:10px; }
    .no-print { display:none !important; }
  }
</style>
</head>
<body>
<div class="sheet">
  <div class="d-flex justify-content-between align-items-center mb-3 no-print">
    <a href="track.php?id=<?= $id ?>" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i>Back to Order Control</a>
    <button onclick="window.print()" class="btn btn-sm btn-dark"><i class="bi bi-printer me-1"></i>Print Kitchen &amp; Run Sheet</button>
  </div>

  <div class="d-flex justify-content-between align-items-start border-bottom pb-3 mb-3">
    <div>
      <span class="badge bg-dark mb-1">KITCHEN PRODUCTION &amp; DISPATCH SHEET</span>
      <h3 class="mb-0 fw-bold"><?= $code ?> · <?= htmlspecialchars($b['event_type']) ?></h3>
      <div class="text-muted small">Current Stage: <?= $stage ?>/9 — <?= $stages[$stage][0] ?></div>
    </div>
    <div class="text-end">
      <div class="fs-4 fw-bold text-success"><?= (int)$b['guest_count'] ?> PAX</div>
      <div class="small fw-semibold"><?= date('D, d M Y', strtotime($b['event_date'])) ?></div>
      <div class="small text-muted"><?= htmlspecialchars($b['pkg']) ?></div>
      <?php $qrAdmin = urlencode("http://" . ($_SERVER['HTTP_HOST'] ?? 'localhost') . "/swadist/admin/track.php?id=" . $id); ?>
      <img src="https://api.qrserver.com/v1/create-qr-code/?size=72x72&data=<?= $qrAdmin ?>" width="64" height="64" alt="QR" class="mt-1 border rounded p-1" onerror="this.style.display='none';">
    </div>
  </div>

  <div class="row g-3 mb-4 small">
    <div class="col-md-6">
      <div class="p-3 bg-light rounded-3 h-100">
        <div class="fw-bold text-uppercase text-muted mb-1" style="font-size:.7rem;">Customer &amp; Venue</div>
        <div class="fw-bold"><?= htmlspecialchars($b['full_name']) ?> · <?= htmlspecialchars($b['phone']) ?></div>
        <div><?= htmlspecialchars($b['venue_address'] ?: '—') ?></div>
        <?php if (!empty($b['notes'])): ?>
          <div class="mt-2 text-danger fw-semibold"><i class="bi bi-exclamation-circle me-1"></i><?= htmlspecialchars($b['notes']) ?></div>
        <?php endif; ?>
      </div>
    </div>
    <div class="col-md-6">
      <div class="p-3 bg-light rounded-3 h-100">
        <div class="fw-bold text-uppercase text-muted mb-1" style="font-size:.7rem;">Dispatch &amp; Payment Collection</div>
        <div><strong>Vehicle:</strong> <?= htmlspecialchars($b['vehicle_no'] ?: 'Not assigned') ?> · <strong>ETA:</strong> <?= htmlspecialchars($b['eta_text'] ?: '—') ?></div>
        <div><strong>Total:</strong> ₹<?= number_format($b['total_amount'], 2) ?> · <strong>Paid:</strong> ₹<?= number_format($paid, 2) ?></div>
        <div class="mt-1"><strong>Balance to Collect:</strong> <span class="badge <?= $due > 0 ? 'bg-danger' : 'bg-success' ?>">₹<?= number_format($due, 2) ?></span></div>
      </div>
    </div>
  </div>

  <?php $pkgInclusions = array_filter(array_map('trim', explode('|', $b['pkg_features'] ?? ''))); ?>
  <?php if (!empty($pkgInclusions)): ?>
  <h6 class="fw-bold text-uppercase text-muted small mb-2">Package Core Spread — <?= htmlspecialchars($b['pkg']) ?> (<?= (int)$b['guest_count'] ?> guests)</h6>
  <table class="table table-sm table-bordered mb-4 small">
    <thead class="table-light"><tr><th style="width:36px;">Done</th><th>Included Package Item / Course</th><th class="text-end">Portions</th></tr></thead>
    <tbody>
      <?php foreach ($pkgInclusions as $inc): ?>
      <tr>
        <td class="text-center"><span class="chk-box" style="margin:0;"></span></td>
        <td class="fw-semibold"><?= htmlspecialchars($inc) ?></td>
        <td class="text-end fw-bold"><?= (int)$b['guest_count'] ?></td>
      </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>

  <h6 class="fw-bold text-uppercase text-muted small mb-2">Extra Add-On Dishes (<?= (int)$b['guest_count'] ?> portions each)</h6>
  <?php if (empty($items)): ?>
    <p class="text-muted small mb-4">No extra add-on dishes selected (standard package spread only).</p>
  <?php else: ?>
  <table class="table table-sm table-bordered mb-4 small">
    <thead class="table-light"><tr><th style="width:36px;">Done</th><th>Category</th><th>Dish Name</th><th>Type</th><th class="text-end">Portions</th></tr></thead>
    <tbody>
      <?php foreach ($items as $cat => $list): foreach ($list as $it): ?>
      <tr>
        <td class="text-center"><span class="chk-box" style="margin:0;"></span></td>
        <td><?= htmlspecialchars($cat) ?></td>
        <td class="fw-semibold"><?= htmlspecialchars($it['name']) ?></td>
        <td><?= $it['is_veg'] ? '🟢 Veg' : '🔴 Non-Veg' ?></td>
        <td class="text-end fw-bold"><?= (int)$b['guest_count'] ?></td>
      </tr>
      <?php endforeach; endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>

  <h6 class="fw-bold text-uppercase text-muted small mb-2">Assigned Service Crew</h6>
  <?php if (empty($crew)): ?>
    <p class="text-muted small">No crew assigned yet.</p>
  <?php else: ?>
    <div class="row g-2 small">
      <?php foreach ($crew as $c): ?>
      <div class="col-md-4"><div class="border rounded p-2"><strong><?= htmlspecialchars($c['staff_name']) ?></strong><br><span class="text-muted"><?= htmlspecialchars($c['role']) ?><?= $c['phone'] ? ' · ' . htmlspecialchars($c['phone']) : '' ?></span></div></div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</div>
</body>
</html>
