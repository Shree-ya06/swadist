<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';
$baseUrl = '../';
$pageTitle = 'Admin Login';

if (is_admin()) { header('Location: dashboard.php'); exit; }

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        $errors[] = 'Session expired. Please refresh and try again.';
    } else {
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Please enter a valid email address.';
    }
    if ($password === '') {
        $errors[] = 'Password is required.';
    }

    if (empty($errors)) {
        $waitMins = 0;
        if (login_is_blocked($conn, $email, $waitMins)) {
            $errors[] = "Too many failed admin login attempts. Locked for $waitMins minute(s).";
        } else {
            $stmt = $conn->prepare("SELECT id, full_name, password FROM admins WHERE email = ?");
            $stmt->bind_param('s', $email);
            $stmt->execute();
            $result = $stmt->get_result();

            if ($result->num_rows === 1) {
                $admin = $result->fetch_assoc();
                if (password_verify($password, $admin['password'])) {
                    login_clear_fails($conn, $email);
                    session_regenerate_id(true);
                    $_SESSION['admin_id'] = $admin['id'];
                    $_SESSION['admin_name'] = $admin['full_name'];
                    header('Location: dashboard.php');
                    exit;
                } else {
                    login_record_fail($conn, $email);
                    $errors[] = 'Incorrect email or password.';
                }
            } else {
                login_record_fail($conn, $email);
                $errors[] = 'Incorrect email or password.';
            }
            $stmt->close();
        }
    }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Admin Login - Swadista</title>
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
<link href="../assets/vendor/bootstrap/bootstrap.min.css" rel="stylesheet">
<link href="../assets/vendor/bootstrap-icons/bootstrap-icons.min.css" rel="stylesheet">
<link href="../assets/css/style.css" rel="stylesheet">
<link href="../assets/css/animations.css" rel="stylesheet">
</head>
<body class="bg-soft">
<div class="container d-flex align-items-center justify-content-center" style="min-height:100vh;">
  <div style="max-width:420px;width:100%;">
    <div class="text-center mb-4">
      <a href="../index.php" class="navbar-brand fw-bold" style="font-size:1.6rem;">Swad<span style="color:var(--accent)">ista</span></a>
      <p class="muted">Admin Panel</p>
    </div>
    <div class="cf-form-card">
      <h4 class="mb-3 text-center">Admin Login</h4>
      <?php if (!empty($errors)): ?>
        <div class="alert alert-danger"><?php foreach ($errors as $e): ?><div><?= htmlspecialchars($e) ?></div><?php endforeach; ?></div>
      <?php endif; ?>
      <form method="POST" data-validate="adminlogin" novalidate>
        <?= csrf_field() ?>
        <div class="mb-3">
          <label>Email Address</label>
          <input type="email" name="email" class="form-control" required>
        </div>
        <div class="mb-4">
          <label>Password</label>
          <input type="password" name="password" class="form-control" required>
        </div>
        <button type="submit" class="btn btn-cf-primary w-100" style="justify-content:center;">Login</button>
      </form>
      <p class="small muted text-center mt-3 mb-0">Default: admin@caterflow.com / Admin@123</p>
    </div>
    <p class="text-center mt-3"><a href="../index.php" class="small muted">&larr; Back to website</a></p>
  </div>
</div>
<script src="../assets/js/swadista-validate.js"></script>
</body>
</html>
