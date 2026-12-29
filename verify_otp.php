<?php
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/functions.php';
$baseUrl = '';
$pageTitle = 'Verify OTP';
if (is_logged_in()) { header('Location: index.php'); exit; }

$purpose = ($_GET['purpose'] ?? $_POST['purpose'] ?? '') === 'login' ? 'login' : 'register';
$pending = $_SESSION[$purpose === 'login' ? 'pending_login' : 'pending_reg'] ?? null;
if (!$pending) { header('Location: ' . ($purpose === 'login' ? 'otp_login.php' : 'register.php')); exit; }

$phone  = $pending['phone'];
$errors = [];
$info   = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        $errors[] = 'Session expired. Please refresh and try again.';
    } elseif (($_POST['action'] ?? '') === 'resend') {
        $err = null; $demo = null;
        if (otp_issue($conn, $phone, $purpose, $err, $demo)) {
            $_SESSION['demo_otp'] = $demo;
            $em = $pending['email'] ?? '';
            $nm = $pending['name'] ?? 'Customer';
            [$mailOk, ] = ($em && mail_is_configured()) ? sw_send_otp_email($em, $nm, $demo, $purpose) : [false, ''];
            $_SESSION['email_otp_sent'] = $mailOk;
            $info = $mailOk ? 'A new 6-digit OTP has been sent to your email.' : 'A new OTP has been generated.';
        } else $errors[] = $err;
    } else {
        $err = null;
        if (otp_verify($conn, $phone, $purpose, $_POST['otp'] ?? '', $err)) {
            if ($purpose === 'register') {
                $dup = $conn->prepare("SELECT id FROM users WHERE email=?");
                $dup->bind_param('s', $pending['email']); $dup->execute();
                if ($dup->get_result()->num_rows > 0) {
                    unset($_SESSION['pending_reg'], $_SESSION['demo_otp']);
                    flash('error', 'An account with this email already exists. Please log in.');
                    header('Location: login.php'); exit;
                }
                $dupP = $conn->prepare("SELECT id FROM users WHERE phone=?");
                $dupP->bind_param('s', $pending['phone']); $dupP->execute();
                if ($dupP->get_result()->num_rows > 0) {
                    unset($_SESSION['pending_reg'], $_SESSION['demo_otp']);
                    flash('error', 'This mobile number is already registered. Please log in.');
                    header('Location: login.php'); exit;
                }
                $ins = $conn->prepare("INSERT INTO users (full_name,email,phone,password) VALUES (?,?,?,?)");
                $ins->bind_param('ssss', $pending['name'], $pending['email'], $pending['phone'], $pending['hash']);
                $ins->execute();
                session_regenerate_id(true);
                $_SESSION['user_id']   = $ins->insert_id;
                $_SESSION['user_name'] = $pending['name'];
                unset($_SESSION['pending_reg'], $_SESSION['demo_otp'], $_SESSION['email_otp_sent']);
                flash('success', 'Verified! Welcome to Swadista.');
            } else {
                session_regenerate_id(true);
                $_SESSION['user_id']   = $pending['user_id'];
                $_SESSION['user_name'] = $pending['name'];
                unset($_SESSION['pending_login'], $_SESSION['demo_otp'], $_SESSION['email_otp_sent']);
                flash('success', 'Logged in with OTP. Welcome back!');
            }
            header('Location: index.php'); exit;
        }
        $errors[] = $err;
    }
}

$masked = 'XXXXXX' . substr($phone, -4);
$emailSent = !empty($_SESSION['email_otp_sent']);
$emailRaw  = $pending['email'] ?? '';
$maskedEmail = $emailRaw ? preg_replace('/(^.).*(@.*$)/', '$1***$2', $emailRaw) : '';
$demoOtp = (sms_mode() === 'demo' && !$emailSent) ? ($_SESSION['demo_otp'] ?? null) : null;
require_once __DIR__ . '/includes/header.php';
?>
<section class="section-pad">
  <div class="container" style="max-width:480px;">
    <div class="cf-form-card text-center">
      <div style="width:64px;height:64px;border-radius:50%;background:rgba(24,24,27,.08);color:var(--primary);display:flex;align-items:center;justify-content:center;font-size:1.8rem;margin:0 auto 16px;"><i class="bi <?= $emailSent ? 'bi-envelope-check' : 'bi-chat-dots' ?>"></i></div>
      <h3 style="font-family:Inter,sans-serif;font-weight:700;">Enter the OTP</h3>
      <?php if ($emailSent): ?>
        <p class="muted" style="font-size:.9rem;">We sent a 6-digit OTP to your email <strong><?= htmlspecialchars($maskedEmail) ?></strong>. Valid for <?= (int)OTP_VALID_MINUTES ?> minutes.</p>
      <?php else: ?>
        <p class="muted" style="font-size:.9rem;">We sent a 6-digit code to <strong>+91 <?= htmlspecialchars($masked) ?></strong>. It is valid for <?= (int)OTP_VALID_MINUTES ?> minutes.</p>
      <?php endif; ?>

      <?php if ($demoOtp): ?>
        <div class="alert border-0 text-start mb-3" style="background:#EEF6F1;border-left:4px solid var(--primary) !important;border-radius:12px;font-size:.86rem;">
          <div class="d-flex justify-content-between align-items-center mb-1">
            <strong style="color:var(--primary);"><i class="bi bi-phone-vibrate me-1"></i>Simulated SMS (Demo Mode)</strong>
            <button type="button" class="btn btn-sm btn-success" style="font-size:.72rem;padding:2px 10px;border-radius:20px;" onclick="document.querySelector('.otp-input').value='<?= htmlspecialchars($demoOtp) ?>';">Auto-fill</button>
          </div>
          <div>Your Swadista OTP is <strong style="letter-spacing:3px;font-size:1rem;color:var(--primary);"><?= htmlspecialchars($demoOtp) ?></strong>.</div>
          <div class="muted mt-1" style="font-size:.75rem;">To send real SMS to phones, add your MSG91 key in <code>config/sms.php</code>.</div>
        </div>
      <?php endif; ?>
      <?php if ($info): ?><div class="alert alert-success border-0"><?= htmlspecialchars($info) ?></div><?php endif; ?>
      <?php if ($errors): ?><div class="alert alert-danger border-0 text-start"><?php foreach ($errors as $e): ?><div><?= htmlspecialchars($e) ?></div><?php endforeach; ?></div><?php endif; ?>

      <form method="POST" class="mb-3" data-validate="otp" novalidate>
        <?= csrf_field() ?>
        <input type="hidden" name="purpose" value="<?= $purpose ?>">
        <input type="text" name="otp" class="form-control otp-input" inputmode="numeric" autocomplete="one-time-code" maxlength="6" pattern="\d{6}" placeholder="••••••" autofocus required>
        <button type="submit" class="btn-cf-primary w-100 mt-3" style="justify-content:center;padding:13px;">Verify &amp; Continue</button>
      </form>

      <form method="POST" class="d-inline">
        <?= csrf_field() ?>
        <input type="hidden" name="purpose" value="<?= $purpose ?>"><input type="hidden" name="action" value="resend">
        <button class="btn btn-link small text-decoration-none" style="color:var(--primary);font-weight:600;">Didn't get it? Resend OTP</button>
      </form>
      <div><a href="<?= $purpose === 'login' ? 'otp_login.php' : 'register.php' ?>" class="small muted text-decoration-none">← Change number</a></div>
    </div>
  </div>
</section>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
</body></html>
