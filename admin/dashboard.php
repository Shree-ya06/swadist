<?php
$pageTitle = 'Dashboard';
require_once __DIR__ . '/includes_header.php';

$totalBookings   = $conn->query("SELECT COUNT(*) c FROM bookings")->fetch_assoc()['c'];
$pendingBookings = $conn->query("SELECT COUNT(*) c FROM bookings WHERE status='Pending'")->fetch_assoc()['c'];
$confirmedBookings=$conn->query("SELECT COUNT(*) c FROM bookings WHERE status='Confirmed'")->fetch_assoc()['c'];
$totalRevenue    = $conn->query("SELECT COALESCE(SUM(total_amount),0) s FROM bookings WHERE status IN ('Confirmed','Completed')")->fetch_assoc()['s'];
$totalUsers      = $conn->query("SELECT COUNT(*) c FROM users")->fetch_assoc()['c'];
$totalAdvance    = $conn->query("SELECT COALESCE(SUM(advance_amount),0) s FROM bookings WHERE payment_status IN ('Advance Paid','Fully Paid')")->fetch_assoc()['s'];
$todayEvents     = $conn->query("SELECT COUNT(*) c FROM bookings WHERE event_date=CURDATE() AND status<>'Cancelled'")->fetch_assoc()['c'];
$pendingBalance  = $conn->query("SELECT COALESCE(SUM(balance_amount),0) s FROM bookings WHERE status IN ('Pending','Confirmed') AND payment_status<>'Fully Paid'")->fetch_assoc()['s'];

$statusData = $conn->query("SELECT status, COUNT(*) c FROM bookings GROUP BY status");
$statusLabels = []; $statusCounts = [];
while ($r = $statusData->fetch_assoc()) { $statusLabels[] = $r['status']; $statusCounts[] = (int)$r['c']; }

$trend = $conn->query("SELECT DATE_FORMAT(created_at,'%b %Y') label, COUNT(*) c, COALESCE(SUM(total_amount),0) rev
                        FROM bookings WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
                        GROUP BY DATE_FORMAT(created_at,'%Y-%m') ORDER BY DATE_FORMAT(created_at,'%Y-%m')");
$trendLabels=[]; $trendCounts=[]; $trendRev=[];
while ($r=$trend->fetch_assoc()) { $trendLabels[]=$r['label']; $trendCounts[]=(int)$r['c']; $trendRev[]=(float)$r['rev']; }

$popular = $conn->query("SELECT p.name, COUNT(b.id) c FROM packages p LEFT JOIN bookings b ON b.package_id=p.id GROUP BY p.id ORDER BY c DESC");
$pkgLabels=[]; $pkgCounts=[];
while ($r=$popular->fetch_assoc()) { $pkgLabels[]=$r['name']; $pkgCounts[]=(int)$r['c']; }

$recent = $conn->query("SELECT b.*, u.full_name, p.name AS pkg FROM bookings b JOIN users u ON b.user_id=u.id JOIN packages p ON b.package_id=p.id ORDER BY b.created_at DESC LIMIT 8");
?>

<!-- Quick Operations Strip -->
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4 p-3 rounded-3 bg-white border">
  <div class="d-flex flex-wrap gap-3 align-items-center small">
    <span><i class="bi bi-lightning-charge-fill text-warning me-1"></i><strong><?= (int)$todayEvents ?></strong> <?= (int)$todayEvents === 1 ? 'Event' : 'Events' ?> Today</span>
    <span class="text-muted d-none d-md-inline">|</span>
    <span><i class="bi bi-wallet2 text-success me-1"></i>Advance Collected: <strong>₹<?= number_format($totalAdvance, 0) ?></strong></span>
    <span class="text-muted d-none d-md-inline">|</span>
    <span><i class="bi bi-hourglass text-danger me-1"></i>Pending Balance: <strong>₹<?= number_format($pendingBalance, 0) ?></strong></span>
  </div>
  <div class="d-flex gap-2">
    <a href="dispatch.php" class="btn btn-sm btn-cf-primary" style="border-radius:20px;"><i class="bi bi-truck me-1"></i>Dispatch Board</a>
    <a href="bookings.php?export=csv" class="btn btn-sm btn-outline-dark" style="border-radius:20px;"><i class="bi bi-download me-1"></i>Export CSV</a>
  </div>
</div>

<!-- Stat Cards -->
<div class="row g-3 mb-4">
  <div class="col-6 col-xl-3">
    <div class="stat-card d-flex justify-content-between align-items-start">
      <div><div class="stat-value"><?= $totalBookings ?></div><div class="stat-label">Total Bookings</div></div>
      <div class="stat-icon"><i class="bi bi-calendar3"></i></div>
    </div>
  </div>
  <div class="col-6 col-xl-3">
    <div class="stat-card d-flex justify-content-between align-items-start">
      <div><div class="stat-value"><?= $pendingBookings ?></div><div class="stat-label">Pending Review</div></div>
      <div class="stat-icon"><i class="bi bi-hourglass-split"></i></div>
    </div>
  </div>
  <div class="col-6 col-xl-3">
    <div class="stat-card d-flex justify-content-between align-items-start">
      <div><div class="stat-value"><?= $totalUsers ?></div><div class="stat-label">Registered Users</div></div>
      <div class="stat-icon"><i class="bi bi-people"></i></div>
    </div>
  </div>
  <div class="col-6 col-xl-3">
    <div class="stat-card h-100 d-flex justify-content-between align-items-start gap-2">
      <div style="min-width:0;"><div class="stat-value" style="font-size:clamp(1.2rem,2.2vw,1.6rem);word-break:break-word;">₹<?= number_format($totalRevenue/1000,0) ?>K</div><div class="stat-label">Revenue (Confirmed+)</div></div>
      <div class="stat-icon flex-shrink-0"><i class="bi bi-cash-stack"></i></div>
    </div>
  </div>
</div>

<!-- Charts Row -->
<div class="row g-3 mb-4">
  <div class="col-lg-7">
    <div class="table-card h-100">
      <h6 class="mb-3" style="font-weight:700;">Booking Trend — Last 6 Months</h6>
      <canvas id="trendChart" height="120"></canvas>
    </div>
  </div>
  <div class="col-lg-5">
    <div class="table-card h-100">
      <h6 class="mb-3" style="font-weight:700;">Bookings by Status</h6>
      <canvas id="statusChart" height="120"></canvas>
    </div>
  </div>
</div>

<div class="row g-3 mb-4">
  <div class="col-lg-5">
    <div class="table-card">
      <h6 class="mb-3" style="font-weight:700;">Bookings by Package</h6>
      <canvas id="pkgChart" height="150"></canvas>
    </div>
  </div>
  <div class="col-lg-7">
    <div class="table-card">
      <h6 class="mb-3" style="font-weight:700;">Recent Bookings</h6>
      <div class="table-responsive">
        <table class="table">
          <thead><tr><th>#</th><th>Customer</th><th>Package</th><th>Event Date</th><th>Total</th><th>Status</th><th>Payment</th></tr></thead>
          <tbody>
          <?php while ($b=$recent->fetch_assoc()): ?>
            <tr>
              <td><a href="track.php?id=<?= $b['id'] ?>" class="fw-bold text-decoration-none" style="color:var(--primary);"><?= booking_code($b) ?></a></td>
              <td><?= htmlspecialchars($b['full_name']) ?></td>
              <td style="font-size:0.82rem;"><?= htmlspecialchars($b['pkg']) ?></td>
              <td><?= date('d M Y', strtotime($b['event_date'])) ?></td>
              <td>₹<?= number_format($b['total_amount'],0) ?></td>
              <td><span class="<?= status_badge_class($b['status']) ?>"><?= $b['status'] ?></span></td>
              <td>
                <?php $pc = match($b['payment_status']) {'Advance Paid'=>'pay-advance','Fully Paid'=>'pay-full',default=>'pay-pending'}; ?>
                <span class="<?= $pc ?>"><?= htmlspecialchars($b['payment_status']) ?></span>
              </td>
            </tr>
          <?php endwhile; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.4/dist/chart.umd.min.js"></script>
<script>
Chart.defaults.font.family = "'Inter', system-ui, sans-serif";
Chart.defaults.color = '#6B7280';

new Chart(document.getElementById('trendChart'), {
  type: 'line',
  data: {
    labels: <?= json_encode($trendLabels) ?>,
    datasets: [{
      label: 'Bookings',
      data: <?= json_encode($trendCounts) ?>,
      borderColor: '#18181B', backgroundColor: 'rgba(24,24,27,0.08)',
      fill: true, tension: 0.4, pointBackgroundColor: '#1B4332', pointRadius: 5
    }]
  },
  options: { plugins:{legend:{display:false}}, scales:{y:{beginAtZero:true,ticks:{precision:0}}} }
});

new Chart(document.getElementById('statusChart'), {
  type: 'doughnut',
  data: {
    labels: <?= json_encode($statusLabels) ?>,
    datasets: [{ data: <?= json_encode($statusCounts) ?>, backgroundColor: ['#D4A017','#1E40AF','#065F46','#991B1B'], borderWidth: 2, borderColor: '#fff' }]
  },
  options: { plugins:{legend:{position:'bottom',labels:{padding:16,font:{size:12}}}} }
});

new Chart(document.getElementById('pkgChart'), {
  type: 'bar',
  data: {
    labels: <?= json_encode($pkgLabels) ?>,
    datasets: [{ label:'Bookings', data: <?= json_encode($pkgCounts) ?>, backgroundColor: ['#2D6A4F','#1B4332','#0D2818'], borderRadius: 8 }]
  },
  options: { plugins:{legend:{display:false}}, scales:{y:{beginAtZero:true,ticks:{precision:0}}} }
});
</script>

<?php require_once __DIR__ . '/includes_footer.php'; ?>
