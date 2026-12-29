<?php
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/functions.php';
$baseUrl = '';
$pageTitle = 'Track Your Order';

$error = '';
$result = null;
$log = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST' || isset($_GET['code'])) {
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && !verify_csrf()) {
        $error = 'Session expired. Please refresh and try again.';
    } else {
    $rawCode = strtoupper(trim($_POST['booking_code'] ?? $_GET['code'] ?? ''));
    $phone   = preg_replace('/\D/', '', $_POST['phone'] ?? '');
    if (strlen($phone) === 12 && str_starts_with($phone, '91')) $phone = substr($phone, 2);
    elseif (strlen($phone) === 11 && str_starts_with($phone, '0')) $phone = substr($phone, 1);

    if (!preg_match('/^SW-\d{4}-(\d{1,6})$/', $rawCode, $m)) {
        $error = 'Enter a valid Booking ID in format SW-YYYY-0001.';
    } elseif (strlen($phone) !== 10 || !preg_match('/^[6-9]\d{9}$/', $phone)) {
        $error = 'Enter the 10-digit registered mobile number.';
    } else {
        $bid = (int)$m[1];
        $st = $conn->prepare(
            "SELECT b.*, u.phone, p.name AS package_name
             FROM bookings b
             JOIN users u ON b.user_id = u.id
             JOIN packages p ON b.package_id = p.id
             WHERE b.id = ? AND RIGHT(REPLACE(u.phone,' ',''), 10) = ?"
        );
        $st->bind_param('is', $bid, $phone);
        $st->execute();
        $result = $st->get_result()->fetch_assoc();
        $st->close();
        if (!$result) {
            $error = 'No booking found matching that Booking ID and mobile number.';
        } else {
            $r = $conn->query("SELECT stage, note, created_at FROM booking_track WHERE booking_id=$bid ORDER BY created_at ASC, id ASC");
            while ($row = $r->fetch_assoc()) $log[(int)$row['stage']] = $row;
        }
    }
    }
}

require_once __DIR__ . '/includes/header.php';
?>
<section class="section-pad">
  <div class="container" style="max-width:780px;">
    <div class="text-center mb-4">
      <span class="section-label">Pin-to-Pin Tracker</span>
      <h2 class="section-title">Track Your Catering Order</h2>
      <p class="section-sub">Enter your Booking ID (e.g. <code>SW-<?= date('Y') ?>-0001</code>) and registered mobile number to check live kitchen &amp; delivery status.</p>
    </div>

    <div class="cf-form-card mb-4">
      <?php if ($error): ?>
        <div class="alert alert-danger border-0 shadow-sm mb-3"><i class="bi bi-exclamation-circle-fill me-2"></i><?= htmlspecialchars($error) ?></div>
      <?php endif; ?>
      <form method="POST" class="row g-3" data-validate="inline" novalidate>
        <?= csrf_field() ?>
        <div class="col-md-5">
          <label>Booking ID <span class="text-danger">*</span></label>
          <input type="text" name="booking_code" class="form-control" placeholder="SW-<?= date('Y') ?>-0001"
                 value="<?= htmlspecialchars($_POST['booking_code'] ?? $_GET['code'] ?? '') ?>" required>
        </div>
        <div class="col-md-5">
          <label>Registered Mobile <span class="text-danger">*</span></label>
          <input type="text" name="phone" data-rules="required|phone" class="form-control" placeholder="10-digit mobile number"
                 value="<?= htmlspecialchars($_POST['phone'] ?? '') ?>" maxlength="10" required>
        </div>
        <div class="col-md-2 d-flex align-items-end">
          <button type="submit" class="btn-cf-primary w-100" style="justify-content:center;padding:11px;">Track</button>
        </div>
      </form>
    </div>

    <?php if ($result):
      $stages = track_stages();
      $stage  = effective_stage($result);
      $code   = booking_code($result);
      $cancelled = ($result['status'] === 'Cancelled');
    ?>
    <div class="trk-card">
      <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3 pb-3 border-bottom">
        <div>
          <div class="trk-code" style="color:var(--primary);"><?= $code ?></div>
          <h4 class="mb-0"><?= htmlspecialchars($result['event_type']) ?></h4>
          <div class="small muted"><?= date('D, d M Y', strtotime($result['event_date'])) ?> · <?= number_format($result['guest_count']) ?> guests · <?= htmlspecialchars($result['package_name']) ?></div>
        </div>
        <?php if (is_logged_in() && (int)$result['user_id'] === (int)$_SESSION['user_id']): ?>
          <a href="track.php?id=<?= (int)$result['id'] ?>" class="btn-cf-primary" style="padding:8px 16px;font-size:.82rem;"><?= $stage >= 5 ? 'Live GPS Map &amp; Details' : 'Full Tracker &amp; Crew' ?> <i class="bi bi-arrow-right"></i></a>
        <?php else: ?>
          <a href="login.php?next=<?= urlencode('track.php?id=' . (int)$result['id']) ?>" class="btn-cf-outline" style="padding:8px 16px;font-size:.82rem;">Login for Live Map &amp; Details</a>
        <?php endif; ?>
      </div>

      <?php if ($cancelled): ?>
        <div class="alert alert-danger border-0 mb-0">This booking has been cancelled.</div>
      <?php else: ?>
        <div class="trk-line">
          <?php foreach ($stages as $n => [$label, $icon, $desc]):
            $state = $n < $stage ? 'done' : ($n === $stage ? 'current' : 'todo');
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
            </div>
          </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>
    <?php endif; ?>
  </div>
</section>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
</body></html>
