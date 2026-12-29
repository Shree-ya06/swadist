<?php
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/functions.php';
$baseUrl = '';
$pageTitle = 'Login with OTP';
if (is_logged_in()) { header('Location: index.php'); exit; }

$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        $errors[] = 'Session expired. Please refresh and try again.';
    } else {
    $ident = trim($_POST['identifier'] ?? $_POST['phone'] ?? '');
    $digits = preg_replace('/\D/', '', $ident);
    $isEmail = filter_var($ident, FILTER_VALIDATE_EMAIL);

    if (!$isEmail && !preg_match('/^[6-9]\d{9}$/', $digits)) {
        $errors[] = 'Enter a valid registered Email address or 10-digit Indian mobile number.';
    } else {
        if ($isEmail) {
            $q = $conn->prepare("SELECT id, full_name, email, phone FROM users WHERE email=? ORDER BY id DESC LIMIT 1");
            $q->bind_param('s', $ident);
        } else {
            $q = $conn->prepare("SELECT id, full_name, email, phone FROM users WHERE RIGHT(REPLACE(REPLACE(phone,' ',''),'+',''), 10) = ? ORDER BY id DESC LIMIT 1");
            $q->bind_param('s', $digits);
        }
        $q->execute();
        $u = $q->get_result()->fetch_assoc();
        if (!$u) {
            $errors[] = 'No account found with that email or mobile number. Please register first.';
        } else {
            $err = null; $demo = null;
            $userPhone = preg_replace('/\D/', '', $u['phone']);
            $userPhone = strlen($userPhone) > 10 ? substr($userPhone, -10) : $userPhone;
            if (otp_issue($conn, $userPhone, 'login', $err, $demo)) {
                $_SESSION['pending_login'] = ['user_id' => (int)$u['id'], 'name' => $u['full_name'], 'phone' => $userPhone, 'email' => $u['email']];
                $_SESSION['demo_otp'] = $demo;
                [$mailOk, ] = mail_is_configured() ? sw_send_otp_email($u['email'], $u['full_name'], $demo, 'login') : [false, ''];
                $_SESSION['email_otp_sent'] = $mailOk;
                header('Location: verify_otp.php?purpose=login'); exit;
            }
            $errors[] = $err;
        }
    }
    }
}
require_once __DIR__ . '/includes/header.php';
?>
<section class="section-pad">
  <div class="container" style="max-width:480px;">
    <div class="cf-form-card">
      <div class="text-center mb-4">
        <h3 style="font-family:Inter,sans-serif;font-weight:700;">Login with OTP</h3>
        <p class="muted" style="font-size:.9rem;">Enter your registered Email or Mobile Number to receive a 6-digit login code.</p>
      </div>
      <?php if ($errors): ?><div class="alert alert-danger border-0"><?php foreach ($errors as $e): ?><div><?= htmlspecialchars($e) ?></div><?php endforeach; ?></div><?php endif; ?>
      <form method="POST" data-validate="inline" novalidate>
        <?= csrf_field() ?>
        <div class="mb-3">
          <label>Email Address or 10-Digit Mobile <span class="text-danger">*</span></label>
          <input type="text" name="identifier" class="form-control" placeholder="name@gmail.com or 98765 43210" value="<?= htmlspecialchars($_POST['identifier'] ?? '') ?>" required>
        </div>
        <button type="submit" class="btn-cf-primary w-100" style="justify-content:center;padding:13px;">Send OTP</button>
      </form>
      <p class="text-center mt-3 small"><a href="login.php" style="color:var(--primary);font-weight:600;">← Login with email &amp; password</a></p>
    </div>
  </div>
</section>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
</body></html>
