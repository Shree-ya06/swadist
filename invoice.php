<?php
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/functions.php';
require_login();

$id  = (int)($_GET['id'] ?? 0);
$uid = (int)$_SESSION['user_id'];

$st = $conn->prepare(
    "SELECT b.*, u.full_name, u.email, u.phone, p.name AS package_name, p.price_per_guest
     FROM bookings b
     JOIN users u ON b.user_id = u.id
     JOIN packages p ON b.package_id = p.id
     WHERE b.id = ? AND b.user_id = ?"
);
$st->bind_param('ii', $id, $uid);
$st->execute();
$b = $st->get_result()->fetch_assoc();
if (!$b) {
    flash('error', 'Booking not found.');
    header('Location: my_bookings.php'); exit;
}

$code = booking_code($b);
$items = [];
$r = $conn->query("SELECT m.name, m.category, m.is_veg, bm.price_at_booking FROM booking_menu_items bm JOIN menu_items m ON bm.menu_item_id=m.id WHERE bm.booking_id=$id ORDER BY m.category, m.name");
while ($row = $r->fetch_assoc()) $items[] = $row;

$payments = [];
$r = $conn->query("SELECT * FROM payment_log WHERE booking_id=$id ORDER BY paid_at ASC, id ASC");
while ($row = $r->fetch_assoc()) $payments[] = $row;

$paid = booking_paid_total($conn, $b);
$due  = max(0, (float)$b['total_amount'] - $paid);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Invoice <?= $code ?> — Swadista</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
<style>
  body { background:#F5F2EB; font-family:'Inter',system-ui,sans-serif; color:#1A1A1A; }
  .inv-box { max-width:820px; margin:32px auto; background:#fff; border-radius:16px; padding:40px; box-shadow:0 12px 35px rgba(0,0,0,.08); }
  .inv-head { border-bottom:2px solid #18181B; padding-bottom:20px; margin-bottom:24px; }
  .inv-brand { font-size:1.7rem; font-weight:800; color:#18181B; }
  .inv-brand span { color:#D97706; }
  @media print {
    body { background:#fff; }
    .inv-box { margin:0; box-shadow:none; padding:12px; }
    .no-print { display:none !important; }
  }
</style>
</head>
<body>
<div class="inv-box">
  <div class="d-flex justify-content-between align-items-center mb-4 no-print">
    <a href="track.php?id=<?= $id ?>" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i>Back to Tracking</a>
    <button onclick="window.print()" class="btn btn-sm btn-success" style="background:#18181B;border-color:#18181B;"><i class="bi bi-printer me-1"></i>Print / Save PDF</button>
  </div>

  <div class="inv-head d-flex flex-wrap justify-content-between align-items-start gap-3">
    <div>
      <div class="inv-brand">Swad<span>ista</span> Catering</div>
      <div class="text-muted small">Main Road, Bantwal — 574211 · +91 98765 43210 · swadistcaterers@gmail.com</div>
    </div>
    <div class="text-end">
      <div class="text-uppercase small fw-bold text-muted">Booking Invoice</div>
      <h4 class="mb-0 fw-bold" style="color:#18181B;"><?= $code ?></h4>
      <div class="small text-muted">Issued: <?= date('d M Y', strtotime($b['created_at'])) ?></div>
    </div>
  </div>

  <div class="row g-3 mb-4 small">
    <div class="col-md-6">
      <div class="text-uppercase text-muted fw-bold mb-1" style="font-size:.72rem;">Billed To</div>
      <div class="fw-bold"><?= htmlspecialchars($b['full_name']) ?></div>
      <div><?= htmlspecialchars($b['phone']) ?> · <?= htmlspecialchars($b['email']) ?></div>
    </div>
    <div class="col-md-6">
      <div class="text-uppercase text-muted fw-bold mb-1" style="font-size:.72rem;">Event &amp; Venue</div>
      <div class="fw-bold"><?= htmlspecialchars($b['event_type']) ?> · <?= date('d M Y', strtotime($b['event_date'])) ?></div>
      <div><?= htmlspecialchars($b['venue_address'] ?: '—') ?></div>
    </div>
  </div>

  <table class="table table-bordered align-middle small mb-4">
    <thead class="table-light">
      <tr><th>Item / Description</th><th class="text-end">Rate / Guest</th><th class="text-end">Guests</th><th class="text-end">Amount</th></tr>
    </thead>
    <tbody>
      <tr>
        <td><strong><?= htmlspecialchars($b['package_name']) ?></strong> <span class="text-muted">(Base Catering Package)</span></td>
        <td class="text-end">₹<?= number_format($b['price_per_guest'], 2) ?></td>
        <td class="text-end"><?= (int)$b['guest_count'] ?></td>
        <td class="text-end fw-semibold">₹<?= number_format($b['base_amount'], 2) ?></td>
      </tr>
      <?php foreach ($items as $it):
        $lineAmt = (float)$it['price_at_booking'] * (int)$b['guest_count'];
      ?>
      <tr>
        <td><?= htmlspecialchars($it['name']) ?> <span class="badge bg-light text-dark border"><?= htmlspecialchars($it['category']) ?></span></td>
        <td class="text-end">₹<?= number_format($it['price_at_booking'], 2) ?></td>
        <td class="text-end"><?= (int)$b['guest_count'] ?></td>
        <td class="text-end">₹<?= number_format($lineAmt, 2) ?></td>
      </tr>
      <?php endforeach; ?>
    </tbody>
    <tfoot>
      <tr><th colspan="3" class="text-end">Grand Total</th><th class="text-end fs-6" style="color:#18181B;">₹<?= number_format($b['total_amount'], 2) ?></th></tr>
      <tr><th colspan="3" class="text-end text-success">Paid So Far</th><th class="text-end text-success">₹<?= number_format($paid, 2) ?></th></tr>
      <tr><th colspan="3" class="text-end <?= $due > 0 ? 'text-danger' : 'text-muted' ?>">Balance Due</th><th class="text-end <?= $due > 0 ? 'text-danger' : 'text-muted' ?>">₹<?= number_format($due, 2) ?></th></tr>
    </tfoot>
  </table>

  <?php if ($payments): ?>
  <h6 class="fw-bold small text-uppercase text-muted mb-2">Payment History</h6>
  <table class="table table-sm small mb-0">
    <thead><tr><th>Date</th><th>Type</th><th>Method</th><th>Reference</th><th class="text-end">Amount</th></tr></thead>
    <tbody>
      <?php foreach ($payments as $p): ?>
      <tr>
        <td><?= date('d M Y, h:i A', strtotime($p['paid_at'])) ?></td>
        <td><?= htmlspecialchars($p['kind']) ?></td>
        <td><?= htmlspecialchars($p['method'] ?: '—') ?></td>
        <td><code><?= htmlspecialchars($p['reference'] ?: '—') ?></code></td>
        <td class="text-end fw-semibold"><?= $p['kind'] === 'Refund' ? '−' : '' ?>₹<?= number_format($p['amount'], 2) ?></td>
      </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>
</div>
</body>
</html>
