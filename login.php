<?php
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/functions.php';
$baseUrl = '';
$pageTitle = 'Login';
$nextRaw = trim($_GET['next'] ?? $_POST['next'] ?? '');
$nextUrl = (preg_match('/^[a-zA-Z0-9_]+\.php(\?[a-zA-Z0-9_=&%+\-\.]*)?$/', $nextRaw)) ? $nextRaw : 'index.php';
if (is_logged_in()) { header('Location: ' . $nextUrl); exit; }

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        $errors[] = 'Session expired. Please refresh and try again.';
    } else {
    $email    = trim($_POST['email']    ?? '');
    $password = $_POST['password'] ?? '';

    /* ── Validation ── */
    if ($email === '')
        $errors[] = 'Email address is required.';
    elseif (!filter_var($email, FILTER_VALIDATE_EMAIL))
        $errors[] = 'Please enter a valid email address.';
    if ($password === '')
        $errors[] = 'Password is required.';

    if (empty($errors)) {
        $waitMins = 0;
        if (login_is_blocked($conn, $email, $waitMins)) {
            $errors[] = "Too many failed login attempts. Please try again in $waitMins minute(s).";
        } else {
            $stmt = $conn->prepare("SELECT id,full_name,password FROM users WHERE email=?");
            $stmt->bind_param('s', $email);
            $stmt->execute();
            $result = $stmt->get_result();
            if ($result->num_rows === 1) {
                $user = $result->fetch_assoc();
                if (password_verify($password, $user['password'])) {
                    login_clear_fails($conn, $email);
                    session_regenerate_id(true);
                    $_SESSION['user_id']   = $user['id'];
                    $_SESSION['user_name'] = $user['full_name'];
                    header('Location: ' . $nextUrl); exit;
                } else {
                    login_record_fail($conn, $email);
                    $errors[] = 'Incorrect email or password. Please try again.';
                }
            } else {
                login_record_fail($conn, $email);
                $errors[] = 'Incorrect email or password. Please try again.';
            }
            $stmt->close();
        }
    }
    }
}
require_once __DIR__ . '/includes/header.php';
?>

<section class="section-pad">
  <div class="container" style="max-width:460px;">
    <div class="cf-form-card">
      <div class="text-center mb-4">
        <h3 style="font-family:Inter,sans-serif;font-weight:700;">Welcome back</h3>
        <p class="muted" style="font-size:0.9rem;">Log in to manage your catering bookings.</p>
      </div>

      <?php if (!empty($errors)): ?>
        <div class="alert alert-danger border-0 shadow-sm mb-4">
          <?php foreach ($errors as $e): ?>
            <div><i class="bi bi-exclamation-circle-fill me-2"></i><?= htmlspecialchars($e) ?></div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>

      <form method="POST" data-validate="login" novalidate>
        <?= csrf_field() ?>
        <input type="hidden" name="next" value="<?= htmlspecialchars($nextRaw) ?>">
        <div class="mb-3">
          <label>Email Address <span class="text-danger">*</span></label>
          <input type="email" name="email" class="form-control"
            placeholder="your@email.com"
            value="<?= htmlspecialchars($_POST['email'] ?? '') ?>" required>
        </div>
        <div class="mb-4">
          <label>Password <span class="text-danger">*</span></label>
          <div class="input-group">
            <input type="password" name="password" id="loginPw" class="form-control"
              placeholder="Enter your password" required>
            <button type="button" class="input-group-text" id="toggleLoginPw"
              style="background:#f8f8f6;border-color:var(--border);cursor:pointer;">
              <i class="bi bi-eye" id="loginEyeIcon"></i>
            </button>
          </div>
        </div>
        <button type="submit" class="btn-cf-primary w-100" style="justify-content:center;padding:13px;font-size:0.95rem;">
          <i class="bi bi-box-arrow-in-right"></i> Login
        </button>
      </form>

      <div class="text-center mt-3"><a href="otp_login.php" class="btn-cf-outline" style="padding:9px 20px;font-size:.85rem;"><i class="bi bi-phone"></i> Login with OTP instead</a></div>
      <p class="text-center mt-3 small">Don't have an account? <a href="register.php" style="color:var(--primary);font-weight:600;">Sign up free</a></p>
      <div class="d-flex justify-content-center flex-wrap gap-2 small muted pt-2 border-top">
        <a href="admin/login.php" style="color:var(--text-muted);">Admin Login →</a>
        <span>·</span>
        <a href="staff/login.php" style="color:var(--primary);font-weight:600;"><i class="bi bi-person-badge me-1"></i>Staff Portal →</a>
        <span>·</span>
        <a href="driver/login.php" style="color:var(--primary);font-weight:600;"><i class="bi bi-truck me-1"></i>Driver Portal →</a>
      </div>
    </div>
  </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
<script>
document.getElementById('toggleLoginPw').addEventListener('click', function() {
  const pw  = document.getElementById('loginPw');
  const ico = document.getElementById('loginEyeIcon');
  if (pw.type === 'password') { pw.type = 'text'; ico.className = 'bi bi-eye-slash'; }
  else { pw.type = 'password'; ico.className = 'bi bi-eye'; }
});
</script>
</body></html>
