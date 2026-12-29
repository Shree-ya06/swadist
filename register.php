<?php
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/functions.php';
$baseUrl = '';
$pageTitle = 'Register';
if (is_logged_in()) { header('Location: index.php'); exit; }

$errors  = [];
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        $errors[] = 'Session expired. Please refresh and try again.';
    } else {
    $full_name = preg_replace('/\s+/u', ' ', trim($_POST['full_name'] ?? ''));
    $email     = trim($_POST['email']     ?? '');
    $phone     = trim($_POST['phone']     ?? '');
    $password  = $_POST['password']         ?? '';
    $confirm   = $_POST['confirm_password'] ?? '';

    /* ── Full Name ── */
    if ($full_name === '') {
        $errors[] = 'Full name is required.';
    } elseif (mb_strlen($full_name) < 3 || mb_strlen($full_name) > 80 || !preg_match('/^[\p{L}][\p{L}\p{M} .\'-]*$/u', $full_name)) {
        $errors[] = 'Name must be 3–80 characters (letters, spaces, hyphens or apostrophes).';
    }

    /* ── Email ── */
    if ($email === '') {
        $errors[] = 'Email address is required.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Please enter a valid email address (e.g. name@gmail.com).';
    } else {
        $emailDom = strtolower(substr(strrchr($email, '@'), 1));
        $typoDomains = ['gmial.com'=>'gmail.com','gmai.com'=>'gmail.com','gmil.com'=>'gmail.com','gamil.com'=>'gmail.com','gmail.co'=>'gmail.com','gmail.con'=>'gmail.com','yaho.com'=>'yahoo.com','yahooo.com'=>'yahoo.com','hotmial.com'=>'hotmail.com','outlok.com'=>'outlook.com'];
        if (isset($typoDomains[$emailDom])) {
            $errors[] = "Invalid email domain '@$emailDom'. Did you mean '@{$typoDomains[$emailDom]}'?";
        } elseif (function_exists('checkdnsrr') && !@checkdnsrr($emailDom, 'MX')) {
            $errors[] = "The email domain '@$emailDom' cannot receive emails. Please enter a real email address.";
        }
    }

    /* ── Phone ── */
    $phoneClean = preg_replace('/\D/', '', $phone);
    if (strlen($phoneClean) === 12 && str_starts_with($phoneClean, '91')) $phoneClean = substr($phoneClean, 2);
    elseif (strlen($phoneClean) === 11 && str_starts_with($phoneClean, '0')) $phoneClean = substr($phoneClean, 1);
    if ($phone === '') {
        $errors[] = 'Phone number is required.';
    } elseif (!preg_match('/^[6-9]\d{9}$/', $phoneClean)) {
        $errors[] = 'Enter a valid 10-digit Indian mobile number starting with 6, 7, 8 or 9.';
    }

    /* ── Password ── */
    if ($password === '') {
        $errors[] = 'Password is required.';
    } elseif (strlen($password) < 8) {
        $errors[] = 'Password must be at least 8 characters long.';
    } elseif (!preg_match('/[A-Z]/', $password)) {
        $errors[] = 'Password must contain at least one uppercase letter (A–Z).';
    } elseif (!preg_match('/[a-z]/', $password)) {
        $errors[] = 'Password must contain at least one lowercase letter (a–z).';
    } elseif (!preg_match('/[0-9]/', $password)) {
        $errors[] = 'Password must contain at least one number (0–9).';
    }

    /* ── Confirm Password ── */
    if ($confirm === '') {
        $errors[] = 'Please confirm your password.';
    } elseif ($password !== $confirm) {
        $errors[] = 'Passwords do not match. Please re-enter.';
    }

    /* ── Duplicate email ── */
    if (empty($errors)) {
        $stmt = $conn->prepare("SELECT id FROM users WHERE email = ?");
        $stmt->bind_param('s', $email);
        $stmt->execute();
        if ($stmt->get_result()->num_rows > 0)
            $errors[] = 'An account with this email already exists. Please login instead.';
        $stmt->close();
    }

    /* ── Duplicate mobile: one number = one account, so OTPs always reach the right person ── */
    if (empty($errors)) {
        $stmt = $conn->prepare("SELECT id FROM users WHERE phone = ?");
        $stmt->bind_param('s', $phoneClean);
        $stmt->execute();
        if ($stmt->get_result()->num_rows > 0)
            $errors[] = 'This mobile number is already registered. Please log in (you can use "Login with OTP").';
        $stmt->close();
    }

    if (empty($errors)) {
        $err = null; $demo = null;
        if (otp_issue($conn, $phoneClean, 'register', $err, $demo)) {
            if (mail_is_configured()) {
                [$mailOk, $mailErr] = sw_send_otp_email($email, $full_name, $demo, 'account registration');
                if (!$mailOk) {
                    $errors[] = 'Could not send OTP to this email address (' . $mailErr . '). Please check your email and try again.';
                } else {
                    $_SESSION['pending_reg'] = ['name' => $full_name, 'email' => $email, 'phone' => $phoneClean,
                                                'hash' => password_hash($password, PASSWORD_DEFAULT)];
                    $_SESSION['demo_otp'] = $demo;
                    $_SESSION['email_otp_sent'] = true;
                    header('Location: verify_otp.php?purpose=register'); exit;
                }
            } else {
                $_SESSION['pending_reg'] = ['name' => $full_name, 'email' => $email, 'phone' => $phoneClean,
                                            'hash' => password_hash($password, PASSWORD_DEFAULT)];
                $_SESSION['demo_otp'] = $demo;
                $_SESSION['email_otp_sent'] = false;
                header('Location: verify_otp.php?purpose=register'); exit;
            }
        } else {
            $errors[] = $err;
        }
    }
    }
}
require_once __DIR__ . '/includes/header.php';
?>

<section class="section-pad">
  <div class="container" style="max-width:540px;">
    <div class="cf-form-card">
      <div class="text-center mb-4">
        <h3 style="font-family:Inter,sans-serif;font-weight:700;">Create your account</h3>
        <p class="muted" style="font-size:0.9rem;">Sign up to start booking catering for your events.</p>
      </div>

      <?php if (!empty($errors)): ?>
        <div class="alert alert-danger border-0 shadow-sm mb-4">
          <strong><i class="bi bi-exclamation-triangle-fill me-2"></i>Please fix the following:</strong>
          <ul class="mb-0 mt-2">
            <?php foreach ($errors as $e): ?><li><?= htmlspecialchars($e) ?></li><?php endforeach; ?>
          </ul>
        </div>
      <?php endif; ?>

      <form method="POST" id="registerForm" data-validate="register" novalidate>
        <?= csrf_field() ?>
        <!-- Full Name -->
        <div class="mb-3">
          <label>Full Name <span class="text-danger">*</span></label>
          <input type="text" name="full_name" id="full_name" class="form-control"
            placeholder="e.g. Priya Sharma"
            value="<?= htmlspecialchars($_POST['full_name'] ?? '') ?>"
            maxlength="80" required>
          <div class="form-text" style="font-size:0.78rem;">Letters and spaces only, 3–80 characters.</div>
        </div>

        <!-- Email -->
        <div class="mb-3">
          <label>Email Address <span class="text-danger">*</span></label>
          <input type="email" name="email" id="email" class="form-control"
            placeholder="e.g. priya@gmail.com"
            value="<?= htmlspecialchars($_POST['email'] ?? '') ?>" required>
          <div class="form-text" style="font-size:0.78rem;">We'll send booking confirmations to this email.</div>
        </div>

        <!-- Phone -->
        <div class="mb-3">
          <label>Mobile Number <span class="text-danger">*</span></label>
          <div class="input-group">
            <span class="input-group-text" style="background:#f8f8f6;border-color:var(--border);font-weight:600;">+91</span>
            <input type="tel" name="phone" id="phone" class="form-control"
              placeholder="98765 43210"
              value="<?= htmlspecialchars($_POST['phone'] ?? '') ?>"
              maxlength="10" required>
          </div>
          <div class="form-text" style="font-size:0.78rem;">10-digit Indian mobile number starting with 6–9.</div>
        </div>

        <!-- Password -->
        <div class="mb-3">
          <label>Password <span class="text-danger">*</span></label>
          <div class="input-group">
            <input type="password" name="password" id="password" class="form-control"
              placeholder="Min. 8 characters" required>
            <button class="input-group-text" type="button" id="togglePw"
              style="background:#f8f8f6;border-color:var(--border);cursor:pointer;">
              <i class="bi bi-eye" id="eyeIcon"></i>
            </button>
          </div>
          <!-- Strength bar -->
          <div class="mt-2" id="strengthWrap" style="display:none;">
            <div style="height:5px;background:#e5e0d8;border-radius:3px;">
              <div id="strengthBar" style="height:100%;border-radius:3px;transition:all .3s;width:0%;"></div>
            </div>
            <div id="strengthLabel" style="font-size:0.75rem;margin-top:4px;"></div>
          </div>
          <div class="form-text" style="font-size:0.78rem;">Must have uppercase, lowercase and a number.</div>
        </div>

        <!-- Confirm Password -->
        <div class="mb-4">
          <label>Confirm Password <span class="text-danger">*</span></label>
          <input type="password" name="confirm_password" id="confirm_password"
            class="form-control" placeholder="Re-enter password" required>
          <div id="matchMsg" style="font-size:0.78rem;margin-top:4px;"></div>
        </div>

        <button type="submit" class="btn-cf-primary w-100" style="justify-content:center;padding:13px;font-size:0.95rem;">
          <i class="bi bi-person-check"></i> Create Account
        </button>
      </form>

      <p class="text-center mt-3 small">Already have an account? <a href="login.php" style="color:var(--primary);font-weight:600;">Log in</a></p>
    </div>
  </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
<script>
/* ── Toggle password visibility ── */
document.getElementById('togglePw').addEventListener('click', function() {
  const pw = document.getElementById('password');
  const ico = document.getElementById('eyeIcon');
  if (pw.type === 'password') { pw.type = 'text'; ico.className = 'bi bi-eye-slash'; }
  else { pw.type = 'password'; ico.className = 'bi bi-eye'; }
});

/* ── Password strength meter ── */
document.getElementById('password').addEventListener('input', function() {
  const v = this.value;
  const wrap = document.getElementById('strengthWrap');
  const bar  = document.getElementById('strengthBar');
  const lbl  = document.getElementById('strengthLabel');
  if (!v) { wrap.style.display = 'none'; return; }
  wrap.style.display = 'block';
  let score = 0;
  if (v.length >= 8)            score++;
  if (/[A-Z]/.test(v))         score++;
  if (/[a-z]/.test(v))         score++;
  if (/[0-9]/.test(v))         score++;
  if (/[^A-Za-z0-9]/.test(v))  score++;
  const levels = [
    {w:'20%',  c:'#ef4444', t:'Very Weak'},
    {w:'40%',  c:'#f97316', t:'Weak'},
    {w:'60%',  c:'#eab308', t:'Fair'},
    {w:'80%',  c:'#3b82f6', t:'Good'},
    {w:'100%', c:'#22c55e', t:'Strong'},
  ];
  const l = levels[score - 1] || levels[0];
  bar.style.width = l.w; bar.style.background = l.c;
  lbl.style.color = l.c; lbl.textContent = l.t;
});

/* ── Confirm password match ── */
document.getElementById('confirm_password').addEventListener('input', function() {
  const pw  = document.getElementById('password').value;
  const msg = document.getElementById('matchMsg');
  if (!this.value) { msg.textContent = ''; return; }
  if (this.value === pw) { msg.style.color = '#16a34a'; msg.textContent = '✓ Passwords match'; }
  else { msg.style.color = '#dc2626'; msg.textContent = '✗ Passwords do not match'; }
});

/* ── Phone: numbers only ── */
document.getElementById('phone').addEventListener('input', function() {
  this.value = this.value.replace(/\D/g, '').slice(0, 10);
});

/* ── Name: letters only ── */
document.getElementById('full_name').addEventListener('input', function() {
  this.value = this.value.replace(/[^a-zA-Z\s\.]/g, '');
});
</script>
</body></html>
