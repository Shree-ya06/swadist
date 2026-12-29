<?php
$pageTitle = 'Real SMS Log & Gateway';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_admin();

$cfgFile  = __DIR__ . '/../config/sms_settings.json';
$mailFile = __DIR__ . '/../config/mail_settings.json';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) { flash('error', 'Session expired. Please refresh.'); header('Location: sms_log.php'); exit; }
    $act = $_POST['action'] ?? '';
    if ($act === 'save_mail') {
        $smtpUser = trim($_POST['smtp_user'] ?? '');
        $smtpPass = trim($_POST['smtp_pass'] ?? '');
        if (!filter_var($smtpUser, FILTER_VALIDATE_EMAIL)) {
            flash('error', 'Please enter a valid Gmail address.');
        } elseif (strlen(str_replace(' ', '', $smtpPass)) < 16) {
            flash('error', 'Enter a valid 16-character Gmail App Password.');
        } else {
            file_put_contents($mailFile, json_encode(['smtp_user' => $smtpUser, 'smtp_pass' => $smtpPass], JSON_PRETTY_PRINT));
            flash('success', 'Free Email OTP (Gmail SMTP) saved & enabled!');
        }
    } elseif ($act === 'test_mail') {
        $testTo = trim($_POST['test_email'] ?? '');
        $otpTest = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        [$ok, $msg] = sw_send_otp_email($testTo, 'Admin Test', $otpTest, 'email test');
        flash($ok ? 'success' : 'error', $ok ? "Test OTP ($otpTest) sent to $testTo!" : "Email failed: $msg");
    } elseif ($act === 'save_cfg') {
        $newCfg = [
            'auth_key'     => trim($_POST['auth_key'] ?? ''),
            'tpl_otp'      => trim($_POST['tpl_otp'] ?? ''),
            'tpl_booking'  => trim($_POST['tpl_booking'] ?? ''),
            'tpl_payment'  => trim($_POST['tpl_payment'] ?? ''),
            'tpl_dispatch' => trim($_POST['tpl_dispatch'] ?? ''),
            'tpl_reached'  => trim($_POST['tpl_reached'] ?? ''),
            'tpl_reminder' => trim($_POST['tpl_reminder'] ?? ''),
            'tpl_thanks'   => trim($_POST['tpl_thanks'] ?? ''),
        ];
        if ($newCfg['auth_key'] === '') {
            flash('error', 'Please enter your MSG91 Auth Key to enable real SMS.');
        } else {
            file_put_contents($cfgFile, json_encode($newCfg, JSON_PRETTY_PRINT));
            flash('success', 'Live SMS gateway settings saved! Real SMS is now active.');
        }
    } elseif ($act === 'test') {
        $ph = preg_replace('/\D/', '', $_POST['phone'] ?? '');
        if (!sms_normalize($ph)) {
            flash('error', 'Enter a valid 10-digit Indian mobile number.');
        } elseif (sms_mode() !== 'msg91') {
            flash('error', 'Configure your MSG91 Auth Key below first to send a real SMS.');
        } else {
            $st = sms_send($conn, 'otp', $ph, [str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT)]);
            flash($st === 'Sent' ? 'success' : 'error', 'Real SMS Test: ' . sms_status_text($st));
        }
    } elseif ($act === 'clear_demo') {
        $conn->query("DELETE FROM sms_log WHERE status='Demo'");
        flash('success', 'All Demo SMS logs removed.');
    }
    header('Location: sms_log.php'); exit;
}

require_once __DIR__ . '/includes_header.php';
$s = flash('success'); $e = flash('error');
$mode = sms_mode();
$curlOk = function_exists('curl_init');
$savedCfg  = file_exists($cfgFile) ? (json_decode(file_get_contents($cfgFile), true) ?: []) : [];
$savedMail = file_exists($mailFile) ? (json_decode(file_get_contents($mailFile), true) ?: []) : [];
$mailOk    = mail_is_configured();

$counts = ['Sent' => 0, 'Failed' => 0];
$r = $conn->query("SELECT status, COUNT(*) c FROM sms_log WHERE status IN ('Sent','Failed') AND created_at >= CURDATE() GROUP BY status");
if ($r) while ($row = $r->fetch_assoc()) $counts[$row['status']] = (int)$row['c'];

$stFilter = $_GET['status'] ?? 'Real';
$qSearch  = trim($_GET['q'] ?? '');
$where = [];
if ($stFilter === 'Real') {
    $where[] = "status IN ('Sent','Failed')";
} elseif (in_array($stFilter, ['Sent', 'Failed', 'Demo'])) {
    $where[] = "status='" . $conn->real_escape_string($stFilter) . "'";
}
if ($qSearch !== '') {
    $qEsc = $conn->real_escape_string($qSearch);
    $where[] = "(phone LIKE '%$qEsc%' OR message LIKE '%$qEsc%' OR template_key LIKE '%$qEsc%')";
}
$logSql = "SELECT * FROM sms_log" . ($where ? " WHERE " . implode(' AND ', $where) : '') . " ORDER BY id DESC LIMIT 150";
$logs = $conn->query($logSql);
$labels = array_map(fn($t) => $t['label'], sms_templates());
$missing = [];
foreach (sms_templates() as $k => $t) if ($t['id'] === '') $missing[] = $t['label'];
?>
<?php if ($s): ?><div class="alert alert-success border-0 shadow-sm"><?= htmlspecialchars($s) ?></div><?php endif; ?>
<?php if ($e): ?><div class="alert alert-danger border-0 shadow-sm"><?= htmlspecialchars($e) ?></div><?php endif; ?>

<?php if (!$curlOk): ?>
  <div class="alert alert-danger border-0 shadow-sm"><i class="bi bi-exclamation-octagon-fill me-2"></i><strong>PHP cURL is disabled:</strong> Enable <code>extension=curl</code> in XAMPP <code>php.ini</code> and restart Apache to send real SMS.</div>
<?php endif; ?>

<!-- Free Email OTP (Gmail SMTP) -->
<div class="table-card mb-4">
  <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
      <h6 class="mb-0"><i class="bi bi-envelope-check-fill text-success me-2"></i>Free Email OTP (Gmail SMTP — ₹0 Cost)</h6>
      <div class="small muted">Sends real 6-digit OTPs to customers' email on Sign-Up &amp; Login with OTP.</div>
    </div>
    <span class="badge <?= $mailOk ? 'text-bg-success' : 'text-bg-warning' ?>"><?= $mailOk ? 'Email OTP Active ✓' : 'Not Configured' ?></span>
  </div>
  <form method="POST" class="row g-2 align-items-end mb-3">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="save_mail">
    <div class="col-md-4">
      <label class="small fw-semibold">Gmail Address</label>
      <input type="email" name="smtp_user" class="form-control form-control-sm" value="<?= htmlspecialchars($savedMail['smtp_user'] ?? 'swadistcaterers@gmail.com') ?>" required>
    </div>
    <div class="col-md-5">
      <label class="small fw-semibold">16-Char Gmail App Password</label>
      <input type="password" name="smtp_pass" class="form-control form-control-sm" placeholder="xxxx xxxx xxxx xxxx" value="<?= htmlspecialchars($savedMail['smtp_pass'] ?? '') ?>" required>
    </div>
    <div class="col-md-3">
      <button type="submit" class="btn btn-sm btn-cf-primary w-100" style="border-radius:8px;">Save Email OTP</button>
    </div>
  </form>
  <?php if ($mailOk): ?>
  <form method="POST" class="d-flex gap-2 align-items-center">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="test_mail">
    <input type="email" name="test_email" class="form-control form-control-sm" style="max-width:260px;" placeholder="Send test OTP to email..." required>
    <button type="submit" class="btn btn-sm btn-outline-success" style="border-radius:8px;">Send Test Email OTP</button>
  </form>
  <?php else: ?>
  <div class="small muted">How to get a free App Password: Google Account → Security → turn on <strong>2-Step Verification</strong> → search <strong>App Passwords</strong> → create one for <em>Mail</em> and paste the 16 characters above.</div>
  <?php endif; ?>
</div>

<?php if ($mode === 'demo'): ?>
  <div class="alert <?= $mailOk ? 'alert-light border' : 'alert-warning border-0' ?> shadow-sm d-flex flex-wrap justify-content-between align-items-center gap-2">
    <div>
      <?php if ($mailOk): ?>
        <i class="bi bi-info-circle me-2 text-primary"></i><strong>Optional Paid SMS (MSG91):</strong> Email OTP &amp; Order Emails are already active. Add MSG91 keys only if you also want paid phone SMS.
      <?php else: ?>
        <i class="bi bi-key-fill me-2"></i><strong>Real SMS Not Connected Yet:</strong> Paste your <strong>MSG91 Auth Key</strong> &amp; Flow IDs below to send real SMS to customers.
      <?php endif; ?>
    </div>
    <button class="btn btn-sm btn-dark" type="button" data-bs-toggle="collapse" data-bs-target="#smsCfgPanel">Configure MSG91</button>
  </div>
<?php else: ?>
  <div class="alert alert-success border-0 shadow-sm d-flex flex-wrap justify-content-between align-items-center gap-2">
    <div><i class="bi bi-broadcast me-2"></i><strong>Live Mode Active:</strong> Real SMS are being sent via MSG91.
    <?php if ($missing): ?><br><span class="small text-danger">Template ID missing for: <?= htmlspecialchars(implode(', ', $missing)) ?>.</span><?php endif; ?></div>
    <button class="btn btn-sm btn-outline-success" type="button" data-bs-toggle="collapse" data-bs-target="#smsCfgPanel">Edit Keys</button>
  </div>
<?php endif; ?>

<!-- Live Gateway Setup Form -->
<div class="collapse <?= ($mode === 'demo' && !$mailOk) ? 'show' : '' ?> mb-4" id="smsCfgPanel">
  <div class="table-card">
    <h6 class="mb-3"><i class="bi bi-gear-fill me-2"></i>MSG91 Live SMS Configuration</h6>
    <form method="POST" class="row g-3">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="save_cfg">
      <div class="col-md-6">
        <label class="small fw-semibold">MSG91 Auth Key <span class="text-danger">*</span></label>
        <input type="text" name="auth_key" class="form-control form-control-sm" placeholder="Paste your MSG91 Auth Key" value="<?= htmlspecialchars($savedCfg['auth_key'] ?? '') ?>" required>
      </div>
      <div class="col-md-6">
        <label class="small fw-semibold">OTP Flow Template ID</label>
        <input type="text" name="tpl_otp" class="form-control form-control-sm" placeholder="e.g. 64f1a2b3..." value="<?= htmlspecialchars($savedCfg['tpl_otp'] ?? '') ?>">
      </div>
      <div class="col-md-4"><label class="small">Booking Received Flow ID</label><input type="text" name="tpl_booking" class="form-control form-control-sm" value="<?= htmlspecialchars($savedCfg['tpl_booking'] ?? '') ?>"></div>
      <div class="col-md-4"><label class="small">Payment Received Flow ID</label><input type="text" name="tpl_payment" class="form-control form-control-sm" value="<?= htmlspecialchars($savedCfg['tpl_payment'] ?? '') ?>"></div>
      <div class="col-md-4"><label class="small">Dispatched Flow ID</label><input type="text" name="tpl_dispatch" class="form-control form-control-sm" value="<?= htmlspecialchars($savedCfg['tpl_dispatch'] ?? '') ?>"></div>
      <div class="col-md-4"><label class="small">Reached Venue Flow ID</label><input type="text" name="tpl_reached" class="form-control form-control-sm" value="<?= htmlspecialchars($savedCfg['tpl_reached'] ?? '') ?>"></div>
      <div class="col-md-4"><label class="small">Reminder Flow ID</label><input type="text" name="tpl_reminder" class="form-control form-control-sm" value="<?= htmlspecialchars($savedCfg['tpl_reminder'] ?? '') ?>"></div>
      <div class="col-md-4"><label class="small">Thank You / Review Flow ID</label><input type="text" name="tpl_thanks" class="form-control form-control-sm" value="<?= htmlspecialchars($savedCfg['tpl_thanks'] ?? '') ?>"></div>
      <div class="col-12">
        <button type="submit" class="btn btn-sm btn-cf-primary" style="border-radius:8px;"><i class="bi bi-check2-circle me-1"></i>Save &amp; Enable Live SMS</button>
      </div>
    </form>
  </div>
</div>

<div class="row g-3 mb-4">
  <div class="col-md-3"><div class="stat-card"><div class="stat-value text-success"><?= $counts['Sent'] ?></div><div class="stat-label">Real SMS Sent Today</div></div></div>
  <div class="col-md-3"><div class="stat-card"><div class="stat-value text-danger"><?= $counts['Failed'] ?></div><div class="stat-label">Failed Today</div></div></div>
  <div class="col-md-6"><div class="stat-card">
    <form method="POST" class="d-flex gap-2" data-validate="inline"><?= csrf_field() ?><input type="hidden" name="action" value="test">
      <input name="phone" data-rules="required|phone" class="form-control form-control-sm" maxlength="10" placeholder="10-digit mobile" required>
      <button class="btn btn-sm btn-cf-primary" style="border-radius:8px;white-space:nowrap;">Test SMS</button></form>
    <div class="stat-label mt-1">Test live MSG91 SMS delivery</div></div></div>
</div>

<div class="d-flex flex-wrap gap-2 mb-3 align-items-center">
  <?php foreach (['Real' => 'Real Logs (Sent & Failed)', 'Sent' => 'Sent Only', 'Failed' => 'Failed Only', 'Demo' => 'Old Demo Logs'] as $sf => $sLbl): ?>
    <a href="sms_log.php?status=<?= $sf ?><?= $qSearch !== '' ? '&q=' . urlencode($qSearch) : '' ?>" class="btn btn-sm <?= $stFilter === $sf ? 'btn-cf-primary' : 'btn-outline-secondary' ?>" style="border-radius:30px;"><?= $sLbl ?></a>
  <?php endforeach; ?>
  <form method="GET" class="ms-auto d-flex gap-2 align-items-center">
    <input type="hidden" name="status" value="<?= htmlspecialchars($stFilter) ?>">
    <input type="text" name="q" class="form-control form-control-sm" placeholder="Search phone or message..." value="<?= htmlspecialchars($qSearch) ?>" style="width:200px;border-radius:20px;">
    <button class="btn btn-sm btn-outline-dark" style="border-radius:20px;"><i class="bi bi-search"></i></button>
  </form>
  <form method="POST" onsubmit="return confirm('Delete all old Demo SMS logs?');">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="clear_demo">
    <button class="btn btn-sm btn-outline-danger" style="border-radius:20px;"><i class="bi bi-trash me-1"></i>Clear Demo</button>
  </form>
</div>

<div class="table-card">
  <div class="table-responsive">
    <table class="table align-middle">
      <thead><tr><th>Time</th><th>To</th><th>Booking</th><th>Type</th><th>Message</th><th>Gateway Status</th></tr></thead>
      <tbody>
      <?php if (!$logs || $logs->num_rows === 0): ?><tr><td colspan="6" class="muted">No real SMS logs yet. Configure your MSG91 Auth Key above and send a test SMS.</td></tr><?php else: ?>
      <?php while ($l = $logs->fetch_assoc()):
        $cls = ['Sent' => 'text-bg-success', 'Failed' => 'text-bg-danger', 'Demo' => 'text-bg-secondary'][$l['status']] ?? 'text-bg-secondary'; ?>
        <tr>
          <td class="small"><?= date('d M, h:i A', strtotime($l['created_at'])) ?></td>
          <td class="small">+<?= htmlspecialchars($l['phone']) ?></td>
          <td class="small">
            <?php if (!empty($l['booking_id'])): ?>
              <a href="track.php?id=<?= (int)$l['booking_id'] ?>" class="fw-semibold text-decoration-none">#<?= (int)$l['booking_id'] ?></a>
            <?php else: ?>
              <span class="muted">—</span>
            <?php endif; ?>
          </td>
          <td class="small"><?= htmlspecialchars($labels[$l['template_key']] ?? $l['template_key']) ?></td>
          <td class="small" style="max-width:380px;"><?= htmlspecialchars($l['message']) ?>
            <?php if ($l['status'] === 'Failed'): ?><div class="text-danger" style="font-size:.72rem;"><?= htmlspecialchars($l['provider_response']) ?></div><?php endif; ?></td>
          <td><span class="badge <?= $cls ?>"><?= $l['status'] ?></span></td>
        </tr>
      <?php endwhile; endif; ?>
      </tbody>
    </table>
  </div>
</div>
<?php require_once __DIR__ . '/includes_footer.php'; ?>
