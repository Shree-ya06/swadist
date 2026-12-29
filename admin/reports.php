<?php
$pageTitle = 'Business Reports';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_admin();

$from = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['from'] ?? '') ? $_GET['from'] : date('Y-m-d', strtotime('-90 days'));
$to   = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['to'] ?? '')   ? $_GET['to']   : date('Y-m-d', strtotime('+60 days'));
if ($from > $to) { $tmp = $from; $from = $to; $to = $tmp; }

/* Summary metrics */
$st = $conn->prepare("SELECT COUNT(*) total_b,
    SUM(status='Confirmed') conf_b, SUM(status='Completed') comp_b, SUM(status='Cancelled') canc_b,
    COALESCE(SUM(CASE WHEN status IN ('Confirmed','Completed') THEN total_amount ELSE 0 END),0) gross_rev,
    COALESCE(SUM(guest_count),0) total_guests
    FROM bookings WHERE event_date BETWEEN ? AND ?");
$st->bind_param('ss', $from, $to);
$st->execute();
$sum = $st->get_result()->fetch_assoc();
$st->close();

$stPay = $conn->prepare("SELECT
    COALESCE(SUM(CASE WHEN kind IN ('Advance','Balance') THEN amount ELSE 0 END),0) collected,
    COALESCE(SUM(CASE WHEN kind='Refund' THEN amount ELSE 0 END),0) refunded
    FROM payment_log WHERE DATE(paid_at) BETWEEN ? AND ?");
$stPay->bind_param('ss', $from, $to);
$stPay->execute();
$paySum = $stPay->get_result()->fetch_assoc();
$stPay->close();

/* CSV export */
if (($_GET['export'] ?? '') === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="swadista-report-' . $from . '-to-' . $to . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Period From', $from, 'Period To', $to]);
    fputcsv($out, ['Total Bookings', $sum['total_b'], 'Confirmed+Completed Revenue', $sum['gross_rev'], 'Collected (Period)', $paySum['collected'], 'Refunded (Period)', $paySum['refunded']]);
    fputcsv($out, []);
    fputcsv($out, ['Booking Code','Event Date','Customer','Package','Event Type','Guests','Total','Status','Payment Status']);
    $qCsv = $conn->prepare("SELECT b.*, u.full_name, p.name AS pkg FROM bookings b JOIN users u ON b.user_id=u.id JOIN packages p ON b.package_id=p.id WHERE b.event_date BETWEEN ? AND ? ORDER BY b.event_date ASC");
    $qCsv->bind_param('ss', $from, $to);
    $qCsv->execute();
    $res = $qCsv->get_result();
    while ($r = $res->fetch_assoc()) {
        fputcsv($out, [booking_code($r), $r['event_date'], $r['full_name'], $r['pkg'], $r['event_type'], $r['guest_count'], $r['total_amount'], $r['status'], $r['payment_status']]);
    }
    fclose($out); exit;
}

/* Package breakdown */
$pkgStmt = $conn->prepare("SELECT p.name, COUNT(b.id) cnt, COALESCE(SUM(b.guest_count),0) guests,
    COALESCE(SUM(CASE WHEN b.status<>'Cancelled' THEN b.total_amount ELSE 0 END),0) rev
    FROM packages p LEFT JOIN bookings b ON b.package_id=p.id AND b.event_date BETWEEN ? AND ?
    GROUP BY p.id ORDER BY rev DESC");
$pkgStmt->bind_param('ss', $from, $to);
$pkgStmt->execute();
$pkgRows = $pkgStmt->get_result()->fetch_all(MYSQLI_ASSOC);
$pkgStmt->close();

/* Payment ledger */
$ledStmt = $conn->prepare("SELECT pl.*, b.created_at AS b_created, u.full_name FROM payment_log pl
    JOIN bookings b ON pl.booking_id=b.id JOIN users u ON b.user_id=u.id
    WHERE DATE(pl.paid_at) BETWEEN ? AND ? ORDER BY pl.paid_at DESC LIMIT 20");
$ledStmt->bind_param('ss', $from, $to);
$ledStmt->execute();
$ledRows = $ledStmt->get_result()->fetch_all(MYSQLI_ASSOC);
$ledStmt->close();

require_once __DIR__ . '/includes_header.php';
?>
<div class="table-card mb-4">
  <form method="GET" class="row g-2 align-items-end">
    <div class="col-6 col-md-3">
      <label class="small fw-semibold">From Date</label>
      <input type="date" name="from" class="form-control form-control-sm" value="<?= htmlspecialchars($from) ?>" required>
    </div>
    <div class="col-6 col-md-3">
      <label class="small fw-semibold">To Date</label>
      <input type="date" name="to" class="form-control form-control-sm" value="<?= htmlspecialchars($to) ?>" required>
    </div>
    <div class="col-6 col-md-3">
      <button class="btn btn-sm btn-cf-primary w-100">Apply Date Range</button>
    </div>
    <div class="col-6 col-md-3">
      <a href="reports.php?from=<?= urlencode($from) ?>&to=<?= urlencode($to) ?>&export=csv" class="btn btn-sm btn-outline-success w-100"><i class="bi bi-download me-1"></i>Export Report CSV</a>
    </div>
  </form>
</div>

<div class="row g-3 mb-4">
  <div class="col-6 col-lg-3"><div class="stat-card h-100 py-3"><div class="stat-value" style="font-size:clamp(1.15rem,2vw,1.55rem);"><?= (int)$sum['total_b'] ?></div><div class="stat-label">Bookings (<?= (int)$sum['comp_b'] ?> completed · <?= (int)$sum['canc_b'] ?> cancelled)</div></div></div>
  <div class="col-6 col-lg-3"><div class="stat-card h-100 py-3"><div class="stat-value" style="font-size:clamp(1.15rem,2vw,1.55rem);word-break:break-word;">₹<?= number_format((float)$sum['gross_rev'], 0) ?></div><div class="stat-label">Confirmed+ Revenue</div></div></div>
  <div class="col-6 col-lg-3"><div class="stat-card h-100 py-3"><div class="stat-value text-success" style="font-size:clamp(1.15rem,2vw,1.55rem);word-break:break-word;">₹<?= number_format((float)$paySum['collected'], 0) ?></div><div class="stat-label">Payments Collected</div></div></div>
  <div class="col-6 col-lg-3"><div class="stat-card h-100 py-3"><div class="stat-value text-danger" style="font-size:clamp(1.15rem,2vw,1.55rem);word-break:break-word;">₹<?= number_format((float)$paySum['refunded'], 0) ?></div><div class="stat-label">Refunds Issued</div></div></div>
</div>

<div class="row g-4">
  <div class="col-lg-5">
    <div class="table-card h-100">
      <h6 class="mb-3"><i class="bi bi-box-seam me-2"></i>Package Performance</h6>
      <div class="table-responsive">
        <table class="table table-sm align-middle mb-0">
          <thead><tr><th>Package</th><th>Events</th><th>Guests</th><th>Revenue</th></tr></thead>
          <tbody>
            <?php foreach ($pkgRows as $pr): ?>
            <tr>
              <td><strong><?= htmlspecialchars($pr['name']) ?></strong></td>
              <td><?= (int)$pr['cnt'] ?></td>
              <td><?= number_format((int)$pr['guests']) ?></td>
              <td class="fw-semibold">₹<?= number_format((float)$pr['rev'], 0) ?></td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
  <div class="col-lg-7">
    <div class="table-card h-100">
      <h6 class="mb-3"><i class="bi bi-wallet2 me-2"></i>Recent Payment &amp; Refund Ledger</h6>
      <div class="table-responsive">
        <table class="table table-sm align-middle mb-0">
          <thead><tr><th>Date</th><th>Order</th><th>Customer</th><th>Type</th><th>Method</th><th>Amount</th></tr></thead>
          <tbody>
            <?php if (empty($ledRows)): ?>
              <tr><td colspan="6" class="text-center py-3 muted">No transactions in this period.</td></tr>
            <?php endif; ?>
            <?php foreach ($ledRows as $lr):
              $bCode = 'SW-' . date('Y', strtotime($lr['b_created'])) . '-' . str_pad($lr['booking_id'], 4, '0', STR_PAD_LEFT);
            ?>
            <tr>
              <td class="small"><?= date('d M Y', strtotime($lr['paid_at'])) ?></td>
              <td style="white-space:nowrap;"><a href="track.php?id=<?= (int)$lr['booking_id'] ?>" class="fw-bold text-decoration-none"><?= $bCode ?></a></td>
              <td class="small"><?= htmlspecialchars($lr['full_name']) ?></td>
              <td><span class="badge <?= $lr['kind'] === 'Refund' ? 'text-bg-danger' : 'text-bg-success' ?>"><?= htmlspecialchars($lr['kind']) ?></span></td>
              <td class="small muted"><?= htmlspecialchars($lr['method'] ?: '—') ?></td>
              <td class="fw-bold"><?= $lr['kind'] === 'Refund' ? '−' : '+' ?>₹<?= number_format((float)$lr['amount'], 2) ?></td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</div>
<?php require_once __DIR__ . '/includes_footer.php'; ?>
