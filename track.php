<?php
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/config/maps.php';
$baseUrl   = '';
$pageTitle = 'Track Order';
require_login();

$id  = (int)($_GET['id'] ?? 0);
$uid = (int)$_SESSION['user_id'];

$st = $conn->prepare(
    "SELECT b.*, p.name AS package_name, p.features AS package_features FROM bookings b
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

$code      = booking_code($b);
$stages    = track_stages();
$stage     = effective_stage($b);
$cancelled = ($b['status'] === 'Cancelled');
$days      = days_to_event($b['event_date']);

/* ---- customer self-service cancellation (allowed before Stage 4 Kitchen Prep & before Event Day) ---- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'cancel_booking') {
    $reason = trim($_POST['cancel_reason'] ?? '');
    if (!verify_csrf()) {
        flash('error', 'Session expired. Please refresh and try again.');
    } elseif ($cancelled) {
        flash('error', 'This booking is already cancelled.');
    } elseif ($stage >= 4 || $days <= 0) {
        flash('error', 'Event day / kitchen preparation has started. Please call +91 98765 43210 for urgent changes.');
    } elseif (mb_strlen($reason) < 5) {
        flash('error', 'Please provide a brief cancellation reason (at least 5 characters).');
    } else {
        $paidBefore = booking_paid_total($conn, $b);
        $refundPct  = ($days >= 3) ? 100 : 50;
        $refundAmt  = round($paidBefore * $refundPct / 100, 2);

        $conn->begin_transaction();
        try {
            $cu = $conn->prepare("UPDATE bookings SET status='Cancelled' WHERE id=? AND user_id=?");
            $cu->bind_param('ii', $id, $uid);
            $cu->execute();
            $cu->close();

            $refundNote = '';
            if ($refundAmt > 0) {
                $refCode = 'REF' . strtoupper(bin2hex(random_bytes(4)));
                $rp = $conn->prepare("INSERT INTO payment_log (booking_id, amount, kind, method, reference, recorded_by) VALUES (?, ?, 'Refund', 'Original Method', ?, 'Customer')");
                $rp->bind_param('ids', $id, $refundAmt, $refCode);
                $rp->execute();
                $rp->close();
                $refundNote = " · {$refundPct}% advance refund of ₹" . number_format($refundAmt, 2) . " initiated ($refCode, credited in 3–5 business days).";
            }

            log_track($conn, $id, $stage, "Cancelled by customer: $reason" . $refundNote);
            $conn->commit();
        } catch (Throwable $ex) {
            $conn->rollback();
            throw $ex;
        }

        if (function_exists('mail_is_configured') && mail_is_configured()) {
            $uEm = $conn->query("SELECT full_name, email FROM users WHERE id=$uid")->fetch_assoc();
            if ($uEm && !empty($uEm['email'])) {
                $rows = [
                    'Booking ID'    => $code,
                    'Event & Date'  => ($b['event_type'] ?? 'Event') . ' · ' . date('d M Y', strtotime($b['event_date'])),
                    'Paid Amount'   => '₹' . number_format($paidBefore, 2),
                    'Refund Amount' => $refundAmt > 0 ? '₹' . number_format($refundAmt, 2) . " ({$refundPct}%)" : '₹0.00 (No advance paid)',
                    'Reason'        => $reason,
                ];
                $msgHtml = $refundAmt > 0
                    ? "Your booking <strong>$code</strong> has been cancelled. Per our cancellation policy, <strong>{$refundPct}%</strong> of your paid amount (<strong>₹" . number_format($refundAmt, 2) . "</strong>) will be refunded within 3–5 business days."
                    : "Your booking <strong>$code</strong> has been cancelled as requested.";
                try { sw_send_booking_email($uEm['email'], $uEm['full_name'], "Booking Cancelled · $code", "Booking Cancelled & Refund Summary", $msgHtml, $code, $rows); } catch (Throwable $e) {}
            }
        }

        flash('success', "Booking $code cancelled." . ($refundAmt > 0 ? " Refund of ₹" . number_format($refundAmt, 2) . " ({$refundPct}%) initiated (3–5 business days)." : ''));
    }
    header('Location: track.php?id=' . $id);
    exit;
}

/* ---- customer modification request (before Stage 4) ---- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'request_mod') {
    $modNote = trim($_POST['mod_note'] ?? '');
    if (!verify_csrf()) {
        flash('error', 'Session expired. Please refresh and try again.');
    } elseif ($cancelled || $stage >= 4 || $days <= 0) {
        flash('error', 'Modifications are locked once kitchen preparation or event day begins.');
    } elseif (mb_strlen($modNote) < 5 || mb_strlen($modNote) > 250) {
        flash('error', 'Describe your requested change in 5–250 characters.');
    } else {
        try {
            $mu = $conn->prepare("UPDATE bookings SET modification_note=? WHERE id=? AND user_id=?");
            $mu->bind_param('sii', $modNote, $id, $uid);
            $mu->execute();
            $mu->close();
        } catch (Throwable $e) {}
        log_track($conn, $id, $stage, "Customer modification request: $modNote");
        flash('success', 'Modification request sent to our team. We will review and confirm shortly.');
    }
    header('Location: track.php?id=' . $id);
    exit;
}

/* ---- timeline log: latest entry per stage ---- */
$log = [];
$r = $conn->query("SELECT stage, note, created_at FROM booking_track WHERE booking_id=$id ORDER BY created_at ASC, id ASC");
while ($row = $r->fetch_assoc()) $log[(int)$row['stage']] = $row;

/* ---- payments ---- */
$payments = [];
$r = $conn->query("SELECT * FROM payment_log WHERE booking_id=$id ORDER BY paid_at ASC, id ASC");
while ($row = $r->fetch_assoc()) $payments[] = $row;

$paid = 0.0;
foreach ($payments as $p) $paid += ($p['kind'] === 'Refund' ? -1 : 1) * (float)$p['amount'];
if (!$payments) {                       // status was set manually by admin, no log rows
    if ($b['payment_status'] === 'Advance Paid') $paid = (float)$b['advance_amount'];
    if ($b['payment_status'] === 'Fully Paid')   $paid = (float)$b['total_amount'];
}
$total   = (float)$b['total_amount'];
$due     = max(0, $total - $paid);
$paidPct = $total > 0 ? min(100, (int)round($paid / $total * 100)) : 0;

/* stage 2 timestamp comes from the first advance payment */
foreach ($payments as $p) {
    if ($p['kind'] === 'Advance') { $log[2]['created_at'] = $log[2]['created_at'] ?? $p['paid_at']; break; }
}
$log[1]['created_at'] = $log[1]['created_at'] ?? $b['created_at'];

/* ---- crew ---- */
$crew = [];
$r = $conn->query("SELECT * FROM booking_staff WHERE booking_id=$id ORDER BY FIELD(role,'Head Chef','Captain','Driver','Server','Helper'), staff_name");
while ($row = $r->fetch_assoc()) $crew[] = $row;

/* ---- ordered menu items ---- */
$orderedMenu = [];
$r = $conn->query("SELECT m.name, m.category, m.is_veg, bm.price_at_booking FROM booking_menu_items bm JOIN menu_items m ON bm.menu_item_id=m.id WHERE bm.booking_id=$id ORDER BY m.category, m.name");
while ($row = $r->fetch_assoc()) $orderedMenu[$row['category']][] = $row;

/* ---- review ---- */
$rv = $conn->prepare("SELECT * FROM feedback WHERE booking_id=? AND user_id=? ORDER BY id DESC LIMIT 1");
$rv->bind_param('ii', $id, $uid);
$rv->execute();
$review = $rv->get_result()->fetch_assoc();

$live = (!$cancelled && $stage >= 4 && $stage <= 8);

require_once __DIR__ . '/includes/header.php';
?>

<!-- ═══════════ TRACK HERO ═══════════ -->
<section class="trk-hero">
  <div class="container">
    <a href="my_bookings.php" class="trk-back"><i class="bi bi-arrow-left"></i> My Bookings</a>
    <div class="d-flex flex-wrap justify-content-between align-items-end gap-3 mt-3">
      <div>
        <div class="trk-code"><?= $code ?></div>
        <h1 class="trk-title"><?= htmlspecialchars($b['event_type'] ?? 'Your Event') ?></h1>
        <div class="trk-meta">
          <span><i class="bi bi-calendar-event"></i> <?= date('l, d M Y', strtotime($b['event_date'])) ?></span>
          <span><i class="bi bi-people"></i> <?= number_format($b['guest_count']) ?> guests</span>
          <span><i class="bi bi-box-seam"></i> <?= htmlspecialchars($b['package_name']) ?></span>
        </div>
      </div>
      <div class="trk-countdown">
        <?php if ($cancelled): ?>
          <span class="num" style="font-size:1.3rem;">Cancelled</span>
        <?php elseif ($stage === 9): ?>
          <span class="num" style="font-size:1.3rem;">Completed</span><span class="lbl">Thank you for choosing us</span>
        <?php elseif ($days >= 0): ?>
          <div class="trk-cd-grid" id="liveCountdown" data-event="<?= htmlspecialchars($b['event_date']) ?>">
            <div class="trk-cd-box"><b id="cdDays"><?= $days ?></b><span>Days</span></div>
            <div class="trk-cd-box"><b id="cdHours">--</b><span>Hrs</span></div>
            <div class="trk-cd-box"><b id="cdMins">--</b><span>Min</span></div>
          </div>
          <span class="lbl mt-2"><?= $days === 0 ? 'Event Day — Happening Today!' : ($days === 1 ? 'Tomorrow — Final Prep' : 'Countdown to Event') ?></span>
        <?php else: ?>
          <span class="num" style="font-size:1.3rem;">Event date passed</span>
        <?php endif; ?>
      </div>
    </div>
  </div>
</section>

<section class="section-pad" style="padding-top:44px;">
  <div class="container">

    <?php if ($cancelled):
      $refundTot = 0.0;
      foreach ($payments as $p) if ($p['kind'] === 'Refund') $refundTot += (float)$p['amount'];
    ?>
      <div class="alert alert-danger border-0 shadow-sm mb-4">
        <div><i class="bi bi-x-octagon-fill me-2"></i><strong>This booking was cancelled.</strong> Please <a href="contact.php">contact us</a> if you need assistance.</div>
        <?php if ($refundTot > 0): ?>
          <div class="mt-2 pt-2 border-top border-danger-subtle small fw-semibold text-success">
            <i class="bi bi-arrow-counterclockwise me-1"></i>Advance Refund of ₹<?= number_format($refundTot, 2) ?> initiated (credited to original payment method in 3–5 business days).
          </div>
        <?php endif; ?>
      </div>
    <?php else:
      $pctFill = round((($stage - 1) / 8) * 100);
    ?>
      <!-- Pin-to-Pin Visual Stepper -->
      <div class="trk-stepper-wrap">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
          <div>
            <span class="small fw-bold text-uppercase" style="letter-spacing:1px;color:var(--primary);">Pin-to-Pin Journey</span>
            <h5 class="mb-0" style="font-family:Inter,sans-serif;font-weight:800;">Stage <?= $stage ?> of 9 · <?= $stages[$stage][0] ?></h5>
          </div>
          <div class="d-flex align-items-center gap-2 flex-wrap">
            <span class="badge text-bg-success" style="font-size:.8rem;padding:7px 12px;border-radius:20px;"><?= round($stage / 9 * 100) ?>% Complete</span>
            <a href="invoice.php?id=<?= $id ?>" target="_blank" class="btn btn-sm btn-outline-secondary" style="border-radius:20px;"><i class="bi bi-printer me-1"></i>Invoice</a>
            <?php $waText = urlencode("Hi Swadista Caterers, regarding my booking $code ({$b['event_type']} on " . date('d M Y', strtotime($b['event_date'])) . ")."); ?>
            <a href="https://wa.me/9198765 43210?text=<?= $waText ?>" target="_blank" rel="noopener" class="btn btn-sm btn-outline-success" style="border-radius:20px;"><i class="bi bi-whatsapp me-1"></i>WhatsApp</a>
            <button type="button" class="btn btn-sm btn-outline-dark" style="border-radius:20px;" onclick="navigator.clipboard?.writeText(location.href);this.innerHTML='<i class=\'bi bi-check2 me-1\'></i>Copied';"><i class="bi bi-share me-1"></i>Copy Link</button>
          </div>
        </div>
        <div class="trk-stepper-track">
          <div class="trk-stepper-fill" style="width:calc((100% - 48px) * <?= $pctFill / 100 ?>);"></div>
          <?php foreach ($stages as $n => [$sLbl, $sIco, $sDesc]):
            $nState = $n < $stage ? 'done' : ($n === $stage ? 'current' : 'todo');
          ?>
          <div class="trk-node <?= $nState ?>" title="<?= htmlspecialchars($sLbl) ?>">
            <div class="trk-node-dot"><i class="bi <?= $nState === 'done' ? 'bi-check-lg' : $sIco ?>"></i></div>
            <div class="trk-node-lbl"><?= htmlspecialchars($sLbl) ?></div>
          </div>
          <?php endforeach; ?>
        </div>
      </div>
    <?php endif; ?>

    <?php if ($stage === 9 && !$review && !$cancelled): ?>
    <!-- review prompt -->
    <div class="trk-review-cta mb-4">
      <div>
        <h5 class="mb-1">How was your event? 🎉</h5>
        <p class="mb-0">Rate the food, service and timing. It takes under a minute and helps us serve you better.</p>
      </div>
      <a href="feedback.php?booking_id=<?= $id ?>" class="btn-cf-accent"><i class="bi bi-star-fill"></i> Rate This Event</a>
    </div>
    <?php endif; ?>

    <div class="row g-4">

      <!-- ═════ LEFT : timeline + live map ═════ -->
      <div class="col-lg-7">
        <?php if (!$cancelled && $stage < 5): ?>
        <div class="trk-card mb-4 py-3 px-4" style="background:linear-gradient(135deg,#FFFBEB,#FEF3C7);border:1px solid #FDE68A;">
          <div class="d-flex align-items-center gap-3">
            <div class="d-flex align-items-center justify-content-center rounded-circle bg-white shadow-sm flex-shrink-0" style="width:44px;height:44px;color:var(--accent);font-size:1.25rem;">
              <i class="bi bi-geo-alt-fill"></i>
            </div>
            <div>
              <div class="fw-bold small" style="color:var(--primary);">Live GPS Delivery Map Unlocks at Dispatch (Stage 5)</div>
              <div class="small muted mb-0">Once our catering team dispatches your order from the kitchen, you can track the vehicle's live route and ETA right here.</div>
            </div>
          </div>
        </div>
        <?php endif; ?>
        <?php if (!$cancelled && $stage >= 5 && $stage <= 8): ?>
        <div class="trk-card mb-4" id="custGpsCard">
          <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
            <h5 class="mb-0"><i class="bi bi-truck me-2" style="color:var(--accent);"></i>Live Delivery Map</h5>
            <div class="d-flex align-items-center gap-2">
              <button type="button" class="btn btn-sm btn-outline-secondary py-0 px-2" id="custCenterBtn" style="border-radius:20px;font-size:.75rem;"><i class="bi bi-crosshair me-1"></i>Center</button>
              <span class="badge text-bg-secondary" id="custGpsBadge">Checking GPS...</span>
            </div>
          </div>
          <div class="row g-2 mb-3 small">
            <div class="col-4 p-2 rounded bg-light border"><div class="muted" style="font-size:.7rem;">Delivery Status</div><strong id="custDelSt">—</strong></div>
            <div class="col-4 p-2 rounded bg-light border"><div class="muted" style="font-size:.7rem;">Estimated Arrival</div><strong id="custEta">Unavailable</strong></div>
            <div class="col-4 p-2 rounded bg-light border"><div class="muted" style="font-size:.7rem;">Last GPS Update</div><strong id="custLastUpd">—</strong></div>
          </div>
          <?php if ($stage >= 5 && $stage <= 8): ?>
            <link rel="stylesheet" href="assets/vendor/leaflet/leaflet.css">
            <div id="custMap" style="height:360px;width:100%;border-radius:14px;background:#F4F4F5;border:1px solid var(--border);z-index:1;"></div>
            <div class="d-flex justify-content-between align-items-center mt-2 small">
              <span class="muted" id="custCoordTxt">Waiting for driver's live GPS signal...</span>
              <a id="custExtMap" href="#" target="_blank" rel="noopener" class="fw-semibold text-decoration-none" style="display:none;color:var(--primary);">Open in Google Maps →</a>
            </div>
          <?php endif; ?>
        </div>
        <?php endif; ?>
        <div class="trk-card">
          <div class="d-flex justify-content-between align-items-center mb-4">
            <h5 class="mb-0"><i class="bi bi-geo me-2" style="color:var(--accent);"></i>Live Order Tracking</h5>
            <?php if ($live): ?><span class="trk-live"><i></i> LIVE</span><?php endif; ?>
          </div>

          <div class="trk-line">
            <?php foreach ($stages as $n => [$label, $icon, $desc]):
              $state = $cancelled ? 'todo' : ($n < $stage ? 'done' : ($n === $stage ? 'current' : 'todo'));
              $entry = $log[$n] ?? null;
            ?>
            <div class="trk-step <?= $state ?>">
              <div class="trk-dot"><i class="bi <?= $state === 'done' ? 'bi-check-lg' : $icon ?>"></i></div>
              <div class="trk-body">
                <div class="trk-label"><?= $label ?></div>
                <div class="trk-desc"><?= $desc ?></div>
                <?php if (!empty($entry['note'])): ?>
                  <div class="trk-note"><i class="bi bi-chat-left-text me-1"></i><?= htmlspecialchars($entry['note']) ?></div>
                <?php endif; ?>
                <?php if ($state !== 'todo' && !empty($entry['created_at'])): ?>
                  <div class="trk-time"><?= date('d M, h:i A', strtotime($entry['created_at'])) ?></div>
                <?php endif; ?>
                <?php if ($n === 5 && $state !== 'todo' && ($b['vehicle_no'] || $b['eta_text'])): ?>
                  <div class="trk-chips">
                    <?php if ($b['vehicle_no']): ?><span><i class="bi bi-truck"></i> <?= htmlspecialchars($b['vehicle_no']) ?></span><?php endif; ?>
                    <?php if ($b['eta_text']): ?><span><i class="bi bi-clock"></i> ETA <?= htmlspecialchars($b['eta_text']) ?></span><?php endif; ?>
                  </div>
                <?php endif; ?>
              </div>
            </div>
            <?php endforeach; ?>
          </div>
        </div>
      </div>

      <!-- ═════ RIGHT : venue / payment / crew / review ═════ -->
      <div class="col-lg-5">

        <!-- Event-Day Readiness Checklist -->
        <?php if (!$cancelled): ?>
        <div class="trk-card mb-4">
          <h6 class="trk-h"><i class="bi bi-patch-check-fill"></i> Event-Day Readiness</h6>
          <div class="d-flex flex-column gap-2" style="font-size:.85rem;">
            <div class="d-flex justify-content-between align-items-center py-1 border-bottom">
              <span>Date Locked (30% Advance)</span>
              <span class="badge <?= $b['payment_status'] !== 'Pending' ? 'text-bg-success' : 'text-bg-warning' ?>"><?= $b['payment_status'] !== 'Pending' ? 'Verified ✓' : 'Pending' ?></span>
            </div>
            <div class="d-flex justify-content-between align-items-center py-1 border-bottom">
              <span>Menu &amp; <?= number_format($b['guest_count']) ?> Guests</span>
              <span class="badge <?= $stage >= 3 ? 'text-bg-success' : 'text-bg-light border text-dark' ?>"><?= $stage >= 3 ? 'Confirmed ✓' : 'In Review' ?></span>
            </div>
            <div class="d-flex justify-content-between align-items-center py-1 border-bottom">
              <span>Service Crew Assigned</span>
              <span class="badge <?= !empty($crew) ? 'text-bg-success' : 'text-bg-light border text-dark' ?>"><?= !empty($crew) ? count($crew) . ' Assigned ✓' : 'Scheduled' ?></span>
            </div>
            <div class="d-flex justify-content-between align-items-center py-1 border-bottom">
              <span>Dispatch Vehicle &amp; ETA</span>
              <span class="badge <?= !empty($b['vehicle_no']) ? 'text-bg-success' : 'text-bg-light border text-dark' ?>"><?= !empty($b['vehicle_no']) ? htmlspecialchars($b['vehicle_no']) : 'Pending Dispatch' ?></span>
            </div>
            <div class="d-flex justify-content-between align-items-center pt-1">
              <span>Final Balance Settlement</span>
              <span class="badge <?= $due <= 0 ? 'text-bg-success' : 'text-bg-light border text-dark' ?>"><?= $due <= 0 ? 'Fully Paid ✓' : '₹' . number_format($due, 0) . ' Due' ?></span>
            </div>
          </div>
          <?php if (!$cancelled && $stage < 4 && $days > 0):
            $estRefundPct = ($days >= 3) ? 100 : 50;
          ?>
          <div class="mt-3 pt-3 border-top d-flex flex-column gap-2">
            <button type="button" class="btn btn-sm btn-outline-dark w-100" data-bs-toggle="collapse" data-bs-target="#modBox" style="border-radius:10px;">
              <i class="bi bi-pencil-square me-1"></i>Request Booking Modification
            </button>
            <div class="collapse" id="modBox">
              <form method="POST" class="p-3 rounded-3 bg-light border">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="request_mod">
                <label class="small fw-semibold mb-1">What would you like to change? (Requires admin approval)</label>
                <input type="text" name="mod_note" class="form-control form-control-sm mb-2" placeholder="e.g. Increase guests from 150 to 180" minlength="5" maxlength="250" required>
                <button type="submit" class="btn btn-sm btn-dark w-100">Send Request</button>
              </form>
            </div>
            <button type="button" class="btn btn-sm btn-outline-danger w-100" data-bs-toggle="collapse" data-bs-target="#cancelBox" style="border-radius:10px;">
              <i class="bi bi-x-circle me-1"></i>Need to Cancel Booking?
            </button>
            <div class="collapse mt-2" id="cancelBox">
              <form method="POST" class="p-3 rounded-3" style="background:#FEF2F2;border:1px solid #FECACA;">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="cancel_booking">
                <div class="small text-danger mb-2">
                  <i class="bi bi-info-circle me-1"></i><strong>Refund Policy:</strong> ≥3 days before event = <strong>100% advance refund</strong> · 1–2 days before = <strong>50% refund</strong>.
                  <?php if ($paid > 0): ?><br>Your estimated refund today: <strong>₹<?= number_format($paid * $estRefundPct / 100, 2) ?> (<?= $estRefundPct ?>%)</strong>.<?php endif; ?>
                </div>
                <label class="small fw-semibold text-danger mb-1">Reason for cancellation</label>
                <input type="text" name="cancel_reason" class="form-control form-control-sm mb-2" placeholder="e.g. Event postponed" minlength="5" maxlength="200" required>
                <button type="submit" class="btn btn-sm btn-danger w-100" onclick="return confirm('Are you sure you want to cancel this booking?');">Confirm Cancellation</button>
              </form>
            </div>
          </div>
          <?php endif; ?>
        </div>
        <?php endif; ?>

        <!-- Venue & QR Event Pass -->
        <div class="trk-card mb-4">
          <h6 class="trk-h"><i class="bi bi-geo-alt-fill"></i> Delivery Location &amp; Event Pass</h6>
          <div class="d-flex justify-content-between align-items-start gap-3 mb-3">
            <div>
              <p class="mb-2" style="font-size:.9rem;"><?= htmlspecialchars($b['venue_address'] ?: 'Venue not provided') ?></p>
              <?php if (str_contains($b['notes'] ?? '', 'Zero-Waste NGO Surplus Pack')): ?>
                <span class="badge text-bg-success"><i class="bi bi-heart-fill me-1"></i>Zero-Waste NGO Surplus Pledge Active</span>
              <?php endif; ?>
            </div>
            <?php
              $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
              $qrTarget = urlencode("http://$host/swadist/admin/track.php?id=" . $id);
            ?>
            <div class="text-center flex-shrink-0" title="Captain 1-Scan Check-In QR">
              <img src="https://api.qrserver.com/v1/create-qr-code/?size=86x86&data=<?= $qrTarget ?>" width="78" height="78" alt="Event Pass QR" class="border rounded p-1 bg-white" onerror="this.style.display='none';">
              <div style="font-size:.65rem;color:var(--text-muted);margin-top:2px;">Captain Pass</div>
            </div>
          </div>
          <?php if (!empty($b['venue_address'])): ?>
          <a href="<?= htmlspecialchars(maps_link($b['venue_address'])) ?>" target="_blank" rel="noopener" class="btn-cf-outline w-100" style="justify-content:center;">
            <i class="bi bi-map"></i> Open in Google Maps
          </a>
          <?php endif; ?>
        </div>

        <!-- Payment -->
        <div class="trk-card mb-4">
          <h6 class="trk-h"><i class="bi bi-wallet2"></i> Payment Tracker</h6>
          <div class="d-flex justify-content-between align-items-baseline mb-1">
            <span style="font-size:.8rem;color:var(--text-muted);">Paid so far</span>
            <strong style="font-size:1.25rem;color:var(--primary);">₹<?= number_format($paid, 2) ?></strong>
          </div>
          <div class="trk-bar"><div style="width:<?= $paidPct ?>%"></div></div>
          <div class="d-flex justify-content-between mt-1 mb-3" style="font-size:.78rem;color:var(--text-muted);">
            <span><?= $paidPct ?>% of ₹<?= number_format($total, 2) ?></span>
            <span><?= $due > 0 ? 'Balance ₹' . number_format($due, 2) : 'All settled ✓' ?></span>
          </div>

          <?php if ($payments): foreach ($payments as $p): ?>
            <div class="trk-pay">
              <div>
                <strong><?= htmlspecialchars($p['kind']) ?> payment</strong>
                <span><?= date('d M Y, h:i A', strtotime($p['paid_at'])) ?> · <?= htmlspecialchars($p['method'] ?: '—') ?><?= $p['reference'] ? ' · ' . htmlspecialchars($p['reference']) : '' ?></span>
              </div>
              <b class="<?= $p['kind'] === 'Refund' ? 'text-danger' : '' ?>"><?= $p['kind'] === 'Refund' ? '−' : '+' ?>₹<?= number_format($p['amount'], 2) ?></b>
            </div>
          <?php endforeach; elseif ($paid > 0): ?>
            <div class="trk-pay"><div><strong><?= htmlspecialchars($b['payment_status']) ?></strong><span>Confirmed by our team</span></div><b>+₹<?= number_format($paid, 2) ?></b></div>
          <?php else: ?>
            <div class="trk-pay"><div><strong>No payment received yet</strong><span>Advance (<?= (int)$b['advance_percent'] ?>%) locks your date</span></div><b>₹<?= number_format($b['advance_amount'], 2) ?></b></div>
          <?php endif; ?>

          <?php if (!$cancelled && $b['payment_status'] === 'Pending'): ?>
            <a href="payment.php?booking_id=<?= $id ?>" class="btn-cf-primary w-100 mt-3" style="justify-content:center;"><i class="bi bi-lock"></i> Pay Advance ₹<?= number_format($b['advance_amount'], 0) ?></a>
          <?php elseif (!$cancelled && $due > 0): ?>
            <a href="payment.php?booking_id=<?= $id ?>" class="btn-cf-accent w-100 mt-3" style="justify-content:center;"><i class="bi bi-credit-card"></i> Settle Balance ₹<?= number_format($due, 0) ?> Online</a>
            <p class="mt-2 mb-0" style="font-size:.76rem;color:var(--text-muted);"><i class="bi bi-info-circle me-1"></i>Or pay the balance on event day after service.</p>
          <?php endif; ?>
        </div>

        <!-- Ordered Menu -->
        <?php $pkgCore = array_filter(array_map('trim', explode('|', $b['package_features'] ?? ''))); ?>
        <?php if (!empty($pkgCore) || !empty($orderedMenu)): ?>
        <div class="trk-card mb-4">
          <h6 class="trk-h"><i class="bi bi-card-checklist"></i> Your Ordered Menu (<?= number_format($b['guest_count']) ?> guests)</h6>
          <?php if (!empty($pkgCore)): ?>
            <div class="mb-3">
              <div class="small fw-bold text-uppercase mb-1" style="color:var(--primary);font-size:.7rem;letter-spacing:.6px;"><?= htmlspecialchars($b['package_name']) ?> · Included Spread</div>
              <div class="d-flex flex-wrap gap-2">
                <?php foreach ($pkgCore as $pc): ?>
                  <span class="trk-menu-chip"><i class="bi bi-check-circle-fill text-success"></i> <?= htmlspecialchars($pc) ?></span>
                <?php endforeach; ?>
              </div>
            </div>
          <?php endif; ?>
          <?php if (!empty($orderedMenu)): ?>
            <div class="small fw-bold text-uppercase mb-1 mt-2" style="color:var(--accent);font-size:.7rem;letter-spacing:.6px;">Extra Add-On Dishes</div>
            <?php foreach ($orderedMenu as $cat => $items): ?>
              <div class="mb-2">
                <div class="small fw-bold text-uppercase mb-1" style="color:var(--text-muted);font-size:.68rem;letter-spacing:.6px;"><?= htmlspecialchars($cat) ?></div>
                <div class="d-flex flex-wrap gap-2">
                  <?php foreach ($items as $it): ?>
                    <span class="trk-menu-chip">
                      <span class="trk-veg-dot" style="background:<?= $it['is_veg'] ? '#16a34a' : '#dc2626' ?>;"></span>
                      <?= htmlspecialchars($it['name']) ?>
                    </span>
                  <?php endforeach; ?>
                </div>
              </div>
            <?php endforeach; ?>
          <?php endif; ?>
          <?php if (!empty($b['notes'])): ?>
            <div class="mt-3 pt-2 border-top small" style="color:var(--text-muted);"><i class="bi bi-journal-text me-1"></i><?= htmlspecialchars($b['notes']) ?></div>
          <?php endif; ?>
        </div>
        <?php endif; ?>

        <!-- Crew -->
        <div class="trk-card mb-4">
          <h6 class="trk-h"><i class="bi bi-person-badge"></i> Your Service Crew</h6>
          <?php if (!$crew): ?>
            <p class="mb-0" style="font-size:.85rem;color:var(--text-muted);">Your chefs, captain and serving staff will be assigned and shown here before the event.</p>
          <?php else: ?>
            <p style="font-size:.8rem;color:var(--text-muted);margin-bottom:12px;"><?= count($crew) ?> team member<?= count($crew) > 1 ? 's' : '' ?> assigned to your event</p>
            <?php foreach ($crew as $c): ?>
            <div class="trk-crew">
              <div class="av"><?= strtoupper(preg_match('/^./u', $c['staff_name'], $__m) ? $__m[0] : '?') ?></div>
              <div class="flex-grow-1"><strong><?= htmlspecialchars($c['staff_name']) ?></strong><span><?= htmlspecialchars($c['role']) ?></span></div>
              <?php if ($c['phone']): ?><a href="tel:<?= htmlspecialchars($c['phone']) ?>" title="Call"><i class="bi bi-telephone-fill"></i></a><?php endif; ?>
            </div>
            <?php endforeach; ?>
          <?php endif; ?>
        </div>

        <?php if ($review): ?>
        <!-- Their review -->
        <div class="trk-card">
          <h6 class="trk-h"><i class="bi bi-star-fill"></i> Your Review</h6>
          <div class="stars mb-1" style="font-size:1.2rem;"><?= str_repeat('★', (int)$review['rating']) . str_repeat('☆', 5 - (int)$review['rating']) ?></div>
          <?php if ($review['food_rating']): ?>
          <div class="trk-chips mb-2">
            <span>Food <?= (int)$review['food_rating'] ?>/5</span>
            <span>Service <?= (int)$review['service_rating'] ?>/5</span>
            <span>Timing <?= (int)$review['timing_rating'] ?>/5</span>
          </div>
          <?php endif; ?>
          <p class="mb-0" style="font-size:.88rem;"><?= htmlspecialchars($review['message']) ?></p>
        </div>
        <?php endif; ?>

      </div>
    </div>
  </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
<script>
(function(){
  var cd = document.getElementById('liveCountdown');
  if (cd) {
    var target = new Date(cd.dataset.event + 'T09:00:00').getTime();
    function tick() {
      var diff = Math.max(0, target - Date.now());
      var d = Math.floor(diff / 86400000);
      var h = Math.floor((diff % 86400000) / 3600000);
      var m = Math.floor((diff % 3600000) / 60000);
      document.getElementById('cdDays').textContent = d;
      document.getElementById('cdHours').textContent = (h < 10 ? '0' : '') + h;
      document.getElementById('cdMins').textContent = (m < 10 ? '0' : '') + m;
    }
    tick(); setInterval(tick, 30000);
  }
})();
</script>
<?php if ($live): ?>
<script src="assets/vendor/leaflet/leaflet.js"></script>
<script>
(function(){
  var isDispatched = <?= ($stage >= 5 && $stage <= 8) ? 'true' : 'false' ?>;
  var venueAddr = <?= json_encode($b['venue_address'] ?? '') ?>;
  var map, vMarker, dMarker, routeLine, destLatLng = null, routeLoadedFor = '';

  if (isDispatched && window.L && document.getElementById('custMap')) {
    map = L.map('custMap').setView([12.89, 75.03], 12);
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
      maxZoom: 19,
      attribution: '&copy; OpenStreetMap'
    }).addTo(map);
    setTimeout(function(){ if (map) map.invalidateSize(); }, 250);

    var centerBtn = document.getElementById('custCenterBtn');
    if (centerBtn) {
      centerBtn.addEventListener('click', function(){
        if (vMarker && dMarker) map.fitBounds(L.latLngBounds([vMarker.getLatLng(), dMarker.getLatLng()]), { padding: [45, 45] });
        else if (vMarker) map.setView(vMarker.getLatLng(), 14);
        else if (dMarker) map.setView(dMarker.getLatLng(), 14);
      });
    }

    function geocodeQueries(addr) {
      var list = [];
      if (addr) list.push(addr);
      var pin = (addr || '').match(/\b\d{6}\b/);
      if (pin) list.push(pin[0] + ', Karnataka, India');
      if (addr && addr.indexOf(',') !== -1) {
        var parts = addr.split(',').map(function(s){ return s.trim(); }).filter(Boolean);
        if (parts.length >= 2) list.push(parts.slice(-2).join(', '));
      }
      list.push('Bantwal, Karnataka, India');
      return list;
    }

    function tryGeocode(queries, idx) {
      if (!queries || idx >= queries.length) return;
      fetch('https://nominatim.openstreetmap.org/search?format=json&limit=1&q=' + encodeURIComponent(queries[idx]))
        .then(r => r.json())
        .then(arr => {
          if (arr && arr[0]) {
            destLatLng = [parseFloat(arr[0].lat), parseFloat(arr[0].lon)];
            var destIcon = L.divIcon({ html: '<div style="background:#D97706;color:#fff;width:32px;height:32px;border-radius:50%;display:flex;align-items:center;justify-content:center;border:2px solid #fff;box-shadow:0 3px 10px rgba(0,0,0,.3);font-size:15px;">📍</div>', className: '', iconSize: [32, 32], iconAnchor: [16, 16] });
            dMarker = L.marker(destLatLng, { icon: destIcon }).addTo(map).bindPopup('<strong>Event Venue</strong><br>' + venueAddr);
            if (!vMarker) map.setView(destLatLng, 13);
            else {
              map.fitBounds(L.latLngBounds([vMarker.getLatLng(), destLatLng]), { padding: [45, 45] });
              updateRoute([vMarker.getLatLng().lat, vMarker.getLatLng().lng]);
            }
          } else {
            tryGeocode(queries, idx + 1);
          }
        }).catch(function(){ tryGeocode(queries, idx + 1); });
    }

    if (venueAddr) tryGeocode(geocodeQueries(venueAddr), 0);
  }

  function updateRoute(vPos) {
    if (!map || !destLatLng) return;
    var key = vPos[0].toFixed(3) + ',' + vPos[1].toFixed(3);
    if (routeLoadedFor === key) return;
    routeLoadedFor = key;
    fetch(`https://router.project-osrm.org/route/v1/driving/${vPos[1]},${vPos[0]};${destLatLng[1]},${destLatLng[0]}?overview=full&geometries=geojson`)
      .then(r => r.json())
      .then(data => {
        if (data.routes && data.routes[0]) {
          var rt = data.routes[0];
          var mins = Math.max(1, Math.round(rt.duration / 60));
          var km   = (rt.distance / 1000).toFixed(1);
          document.getElementById('custEta').textContent = mins + ' mins (' + km + ' km)';
          var latlngs = rt.geometry.coordinates.map(c => [c[1], c[0]]);
          if (routeLine) routeLine.setLatLngs(latlngs);
          else routeLine = L.polyline(latlngs, { color: '#D97706', weight: 5, opacity: 0.85 }).addTo(map);
        }
      }).catch(function(){});
  }

  function pollCustomerGps() {
    if (!isDispatched) return;
    fetch('api/gps.php?action=latest&booking_id=<?= $id ?>')
      .then(r => r.json())
      .then(d => {
        if (!d.ok) {
          document.getElementById('custGpsBadge').textContent = 'GPS Not Assigned';
          return;
        }
        document.getElementById('custDelSt').textContent = d.delivery_status;
        document.getElementById('custLastUpd').textContent = d.last_update_at || 'Waiting';
        if (d.eta_text) document.getElementById('custEta').textContent = d.eta_text;

        var badge = document.getElementById('custGpsBadge');
        var styles = { live:['Live GPS','text-bg-success'], delayed:['Delayed ('+d.seconds_since+'s ago)','text-bg-warning'], stale:['GPS Signal Stale ('+d.seconds_since+'s ago)','text-bg-danger'], paused:['Paused by Driver','text-bg-secondary'], arrived:['Arrived at Venue','text-bg-primary'], offline:['Waiting for Driver GPS','text-bg-light border text-dark'] };
        var s = styles[d.freshness] || ['Status: '+d.delivery_status,'text-bg-dark'];
        badge.textContent = s[0]; badge.className = 'badge ' + s[1];

        if (d.last_lat !== null && d.last_lng !== null) {
          var cTxt = document.getElementById('custCoordTxt');
          var cBtn = document.getElementById('custExtMap');
          if (cTxt) cTxt.textContent = 'Live GPS: ' + d.last_lat.toFixed(5) + ', ' + d.last_lng.toFixed(5) + ' (±' + Math.round(d.last_accuracy || 0) + 'm)';
          if (cBtn) { cBtn.style.display = 'inline-block'; cBtn.href = 'https://www.google.com/maps?q=' + d.last_lat + ',' + d.last_lng; }

          if (map && window.L) {
            var pos = [d.last_lat, d.last_lng];
            var vehIcon = L.divIcon({ html: '<div style="background:#18181B;color:#FBBF24;width:36px;height:36px;border-radius:50%;display:flex;align-items:center;justify-content:center;border:2px solid #FBBF24;box-shadow:0 4px 12px rgba(0,0,0,.35);font-size:17px;">🚚</div>', className: '', iconSize: [36, 36], iconAnchor: [18, 18] });
            if (!vMarker) {
              vMarker = L.marker(pos, { icon: vehIcon }).addTo(map).bindPopup('<strong>' + (d.vehicle_no || 'Swadista Van') + '</strong><br>' + d.driver_name);
              if (destLatLng) map.fitBounds(L.latLngBounds([pos, destLatLng]), { padding: [45, 45] });
              else map.setView(pos, 14);
            } else {
              vMarker.setLatLng(pos);
            }
            updateRoute(pos);
          }
        }
      }).catch(function(){});
  }

  pollCustomerGps();
  setInterval(pollCustomerGps, 12000);
})();
</script>
<?php endif; ?>
</body></html>
