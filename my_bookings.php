<?php
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/functions.php';
$baseUrl = '';
$pageTitle = 'My Bookings';
require_login();

$uid  = $_SESSION['user_id'];
$stmt = $conn->prepare(
    "SELECT b.*, p.name AS package_name FROM bookings b
     JOIN packages p ON b.package_id=p.id
     WHERE b.user_id=? ORDER BY b.created_at DESC"
);
$stmt->bind_param('i', $uid);
$stmt->execute();
$bookings = $stmt->get_result();

$rows = [];
while ($r = $bookings->fetch_assoc()) $rows[] = $r;
$cntAll = count($rows);
$cntUpcoming = 0; $cntLive = 0; $cntDone = 0; $cntCancel = 0; $totalDue = 0;
foreach ($rows as $r) {
    $st = effective_stage($r);
    if ($r['status'] === 'Cancelled') { $cntCancel++; continue; }
    if ($st === 9 || $r['status'] === 'Completed') $cntDone++;
    else $cntUpcoming++;
    if ($st >= 5 && $st <= 8) $cntLive++;
    $totalDue += max(0, (float)$r['total_amount'] - booking_paid_total($conn, $r));
}

require_once __DIR__ . '/includes/header.php';
?>

<section class="section-pad">
  <div class="container">
    <div class="d-flex justify-content-between align-items-start flex-wrap gap-3 mb-4">
      <div>
        <span class="section-label">Customer Dashboard</span>
        <h2 class="section-title mb-1">My Bookings &amp; Live Tracking</h2>
        <p class="muted" style="font-size:0.9rem;">Track payments, kitchen prep, live GPS delivery, and invoices for all your events.</p>
      </div>
      <div class="d-flex gap-2 flex-wrap">
        <a href="tasting.php" class="btn-cf-outline" style="padding:10px 18px;font-size:.86rem;"><i class="bi bi-cup-hot"></i> Free Tasting</a>
        <a href="booking.php" class="btn-cf-primary"><i class="bi bi-plus-circle"></i> New Booking</a>
      </div>
    </div>

    <?php if ($cntAll > 0): ?>
    <div class="row g-3 mb-4">
      <div class="col-6 col-md-3"><div class="stat-card py-3 px-3"><div class="stat-value" style="font-size:1.55rem;"><?= $cntAll ?></div><div class="stat-label">Total Bookings</div></div></div>
      <div class="col-6 col-md-3"><div class="stat-card py-3 px-3"><div class="stat-value" style="font-size:1.55rem;color:var(--accent);"><?= $cntUpcoming ?></div><div class="stat-label">Active / Upcoming</div></div></div>
      <div class="col-6 col-md-3"><div class="stat-card py-3 px-3"><div class="stat-value" style="font-size:1.55rem;color:#16A34A;"><?= $cntDone ?></div><div class="stat-label">Completed Events</div></div></div>
      <div class="col-6 col-md-3"><div class="stat-card py-3 px-3"><div class="stat-value" style="font-size:1.55rem;">₹<?= number_format($totalDue, 0) ?></div><div class="stat-label">Balance Due</div></div></div>
    </div>

    <div class="d-flex flex-wrap gap-2 mb-4" id="custFilterPills">
      <button type="button" class="btn btn-sm btn-dark active" data-filter="all" style="border-radius:30px;">All (<?= $cntAll ?>)</button>
      <button type="button" class="btn btn-sm btn-outline-dark" data-filter="upcoming" style="border-radius:30px;">Upcoming (<?= $cntUpcoming ?>)</button>
      <?php if ($cntLive > 0): ?><button type="button" class="btn btn-sm btn-outline-success" data-filter="live" style="border-radius:30px;"><i class="bi bi-broadcast me-1"></i>Live GPS (<?= $cntLive ?>)</button><?php endif; ?>
      <button type="button" class="btn btn-sm btn-outline-dark" data-filter="completed" style="border-radius:30px;">Completed (<?= $cntDone ?>)</button>
      <?php if ($cntCancel > 0): ?><button type="button" class="btn btn-sm btn-outline-danger" data-filter="cancelled" style="border-radius:30px;">Cancelled (<?= $cntCancel ?>)</button><?php endif; ?>
    </div>
    <?php endif; ?>

    <?php if (empty($rows)): ?>
      <div class="cf-form-card text-center py-5">
        <i class="bi bi-calendar-x" style="font-size:3.5rem;color:var(--border);"></i>
        <h5 class="mt-3 mb-2">No bookings yet</h5>
        <p class="muted">You haven't made any bookings yet. Start by choosing your occasion.</p>
        <a href="index.php#occasions" class="btn-cf-primary mt-2"><i class="bi bi-eye"></i> Explore Occasions</a>
      </div>
    <?php else: ?>
      <div class="row g-4" id="custBookingList">
        <?php foreach ($rows as $b):
          $cfId = booking_code($b);
          $stg  = effective_stage($b);
          $stgs = track_stages();
          $isCancelled = ($b['status'] === 'Cancelled');
          $isLiveGps   = (!$isCancelled && $stg >= 5 && $stg <= 8);
          $isDone      = (!$isCancelled && ($stg === 9 || $b['status'] === 'Completed'));
          $filterTag   = $isCancelled ? 'cancelled' : ($isDone ? 'completed' : ($isLiveGps ? 'upcoming live' : 'upcoming'));
          $hasReview = $conn->query("SELECT id FROM feedback WHERE booking_id=" . (int)$b['id'] . " LIMIT 1")->num_rows > 0;
          $paidTotal = booking_paid_total($conn, $b);
          $remBal    = max(0, (float)$b['total_amount'] - $paidTotal);
          $payClass = match($b['payment_status'] ?? 'Pending') {
            'Advance Paid' => 'pay-advance',
            'Fully Paid'   => 'pay-full',
            default        => 'pay-pending',
          };
        ?>
        <div class="col-12 cust-booking-item" data-tags="<?= $filterTag ?>">
          <div class="cf-form-card p-0" style="overflow:hidden;">
            <div class="row g-0">

              <!-- LEFT: booking details -->
              <div class="col-lg-8 p-4">
                <div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-3">
                  <div>
                    <h5 style="font-family:Inter,sans-serif;font-weight:800;color:var(--primary);margin-bottom:2px;"><?= $cfId ?></h5>
                    <span style="font-size:0.8rem;color:var(--text-muted);">
                      <i class="bi bi-clock me-1"></i>Booked on <?= date('d M Y, h:i A', strtotime($b['created_at'])) ?>
                    </span>
                  </div>
                  <div class="d-flex gap-2 flex-wrap">
                    <span class="<?= status_badge_class($b['status']) ?>"><?= htmlspecialchars($b['status']) ?></span>
                    <span class="<?= $payClass ?>"><?= htmlspecialchars($b['payment_status'] ?? 'Pending') ?></span>
                  </div>
                </div>

                <div class="row g-3 mb-3">
                  <div class="col-6 col-sm-3">
                    <div style="font-size:0.72rem;color:var(--text-muted);font-weight:700;text-transform:uppercase;letter-spacing:0.5px;margin-bottom:4px;">Package</div>
                    <div style="font-weight:600;font-size:0.88rem;"><?= htmlspecialchars($b['package_name']) ?></div>
                  </div>
                  <div class="col-6 col-sm-3">
                    <div style="font-size:0.72rem;color:var(--text-muted);font-weight:700;text-transform:uppercase;letter-spacing:0.5px;margin-bottom:4px;">Event Date</div>
                    <div style="font-weight:600;font-size:0.88rem;"><?= date('d M Y', strtotime($b['event_date'])) ?></div>
                  </div>
                  <div class="col-6 col-sm-3">
                    <div style="font-size:0.72rem;color:var(--text-muted);font-weight:700;text-transform:uppercase;letter-spacing:0.5px;margin-bottom:4px;">Guests</div>
                    <div style="font-weight:600;font-size:0.88rem;"><?= number_format($b['guest_count']) ?></div>
                  </div>
                  <div class="col-6 col-sm-3">
                    <div style="font-size:0.72rem;color:var(--text-muted);font-weight:700;text-transform:uppercase;letter-spacing:0.5px;margin-bottom:4px;">Event Type</div>
                    <div style="font-weight:600;font-size:0.88rem;"><?= htmlspecialchars($b['event_type'] ?? '—') ?></div>
                  </div>
                </div>

                <!-- Venue -->
                <?php if (!empty($b['venue_address'])): ?>
                <div style="background:#FAFAFA;border-radius:8px;padding:10px 14px;font-size:0.83rem;color:var(--text-muted);">
                  <i class="bi bi-geo-alt-fill me-1" style="color:var(--primary);"></i>
                  <?= htmlspecialchars($b['venue_address']) ?>
                </div>
                <?php endif; ?>

                <!-- Live tracking strip -->
                <?php if (!$isCancelled): ?>
                <div class="mt-3">
                  <div class="d-flex justify-content-between mb-1" style="font-size:0.78rem;">
                    <span style="font-weight:700;color:var(--primary);"><i class="bi <?= $stgs[$stg][1] ?> me-1"></i><?= $stgs[$stg][0] ?></span>
                    <span class="muted">Step <?= $stg ?> of 9</span>
                  </div>
                  <div class="trk-bar"><div style="width:<?= round($stg / 9 * 100) ?>%"></div></div>
                </div>
                <?php endif; ?>
                <div class="d-flex flex-wrap gap-2 mt-3">
                  <a href="track.php?id=<?= $b['id'] ?>" class="btn-cf-primary" style="padding:8px 18px;font-size:0.82rem;"><i class="bi <?= $isLiveGps ? 'bi-broadcast' : 'bi-geo' ?>"></i> <?= $isLiveGps ? 'Live GPS Map &amp; Track' : 'Track Order' ?></a>
                  <?php if (!$isCancelled && ($b['payment_status'] ?? '') === 'Pending'): ?>
                    <a href="payment.php?booking_id=<?= $b['id'] ?>" class="btn-cf-accent" style="padding:8px 18px;font-size:0.82rem;"><i class="bi bi-lock"></i> Pay Advance</a>
                  <?php elseif (!$isCancelled && $remBal > 0 && ($b['payment_status'] ?? '') === 'Advance Paid'): ?>
                    <a href="payment.php?booking_id=<?= $b['id'] ?>&mode=balance" class="btn-cf-accent" style="padding:8px 18px;font-size:0.82rem;"><i class="bi bi-credit-card"></i> Settle Balance</a>
                  <?php endif; ?>
                  <?php if (!$isCancelled && ($b['payment_status'] ?? '') !== 'Pending'): ?>
                    <a href="invoice.php?id=<?= $b['id'] ?>" target="_blank" class="btn-cf-outline" style="padding:8px 16px;font-size:0.82rem;"><i class="bi bi-receipt"></i> Invoice</a>
                  <?php endif; ?>
                  <?php if ($stg === 9 && !$hasReview && !$isCancelled): ?>
                    <a href="feedback.php?booking_id=<?= $b['id'] ?>" class="btn-cf-accent" style="padding:8px 18px;font-size:0.82rem;"><i class="bi bi-star-fill"></i> Rate Event</a>
                  <?php endif; ?>
                </div>
              </div>

              <!-- RIGHT: payment summary -->
              <div class="col-lg-4" style="background:linear-gradient(160deg,#09090B,#18181B);padding:28px;display:flex;flex-direction:column;justify-content:center;">
                <div style="color:rgba(255,255,255,0.45);font-size:0.7rem;text-transform:uppercase;letter-spacing:1px;margin-bottom:6px;">Total Amount</div>
                <div style="color:#fff;font-size:1.9rem;font-weight:800;font-family:Inter,sans-serif;margin-bottom:16px;">₹<?= number_format($b['total_amount'], 2) ?></div>

                <div style="height:1px;background:rgba(255,255,255,0.1);margin-bottom:16px;"></div>

                <div class="d-flex justify-content-between align-items-center mb-2">
                  <span style="color:rgba(255,255,255,0.55);font-size:0.8rem;">Advance (<?= $b['advance_percent'] ?? 30 ?>%)</span>
                  <span style="color:#4ade80;font-weight:700;font-size:0.95rem;">₹<?= number_format($b['advance_amount'], 2) ?></span>
                </div>
                <div class="d-flex justify-content-between align-items-center mb-3">
                  <span style="color:rgba(255,255,255,0.55);font-size:0.8rem;">Balance (event day)</span>
                  <span style="color:rgba(255,255,255,0.85);font-weight:600;font-size:0.9rem;">₹<?= number_format($b['balance_amount'], 2) ?></span>
                </div>

                <?php if (($b['payment_status']??'') === 'Pending'): ?>
                <div style="background:rgba(217,119,6,0.2);border:1px solid rgba(217,119,6,0.4);border-radius:8px;padding:8px 12px;font-size:0.78rem;color:#F59E0B;">
                  <i class="bi bi-exclamation-triangle-fill me-1"></i>
                  Advance payment pending
                </div>
                <?php elseif (($b['payment_status']??'') === 'Advance Paid'): ?>
                <div style="background:rgba(74,222,128,0.15);border:1px solid rgba(74,222,128,0.3);border-radius:8px;padding:8px 12px;font-size:0.78rem;color:#4ade80;">
                  <i class="bi bi-check-circle-fill me-1"></i>
                  Advance received — Date confirmed!
                </div>
                <?php else: ?>
                <div style="background:rgba(74,222,128,0.15);border:1px solid rgba(74,222,128,0.3);border-radius:8px;padding:8px 12px;font-size:0.78rem;color:#4ade80;">
                  <i class="bi bi-check-circle-fill me-1"></i>
                  Fully paid — All clear!
                </div>
                <?php endif; ?>
              </div>

            </div>
          </div>
        </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
<script>
document.querySelectorAll('#custFilterPills [data-filter]').forEach(function(btn){
  btn.addEventListener('click', function(){
    document.querySelectorAll('#custFilterPills [data-filter]').forEach(function(b){
      b.classList.remove('active','btn-dark','btn-success','btn-danger');
      if (b.dataset.filter === 'live') b.classList.add('btn-outline-success');
      else if (b.dataset.filter === 'cancelled') b.classList.add('btn-outline-danger');
      else b.classList.add('btn-outline-dark');
    });
    this.classList.add('active');
    this.classList.remove('btn-outline-dark','btn-outline-success','btn-outline-danger');
    if (this.dataset.filter === 'live') this.classList.add('btn-success');
    else if (this.dataset.filter === 'cancelled') this.classList.add('btn-danger');
    else this.classList.add('btn-dark');
    var f = this.dataset.filter;
    document.querySelectorAll('.cust-booking-item').forEach(function(card){
      var tags = (card.dataset.tags || '').split(' ');
      card.style.display = (f === 'all' || tags.indexOf(f) !== -1) ? '' : 'none';
    });
  });
});
</script>
</body></html>
