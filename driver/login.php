<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';

if (!empty($_SESSION['driver_id'])) {
    header('Location: index.php'); exit;
}

$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        $errors[] = 'Session expired. Please refresh and try again.';
    } else {
        $phone = preg_replace('/\D/', '', $_POST['phone'] ?? '');
        if (strlen($phone) === 12 && str_starts_with($phone, '91')) $phone = substr($phone, 2);
        elseif (strlen($phone) === 11 && str_starts_with($phone, '0')) $phone = substr($phone, 1);
        $pin = $_POST['pin'] ?? '';

        if (!preg_match('/^[6-9]\d{9}$/', $phone)) {
            $errors[] = 'Enter a valid 10-digit registered driver mobile number.';
        } elseif (strlen($pin) < 4) {
            $errors[] = 'Enter your Driver PIN.';
        } elseif (login_is_blocked($conn, 'driver:' . $phone, $minsLeft)) {
            $errors[] = "Too many failed attempts. Locked for $minsLeft minute(s).";
        } else {
            try {
                $st = $conn->prepare("SELECT id, full_name, role, phone, pin_hash FROM crew_directory WHERE RIGHT(REPLACE(REPLACE(phone,' ',''),'+',''),10)=? AND is_available=1 ORDER BY id DESC");
                $st->bind_param('s', $phone);
                $st->execute();
                $res = $st->get_result();
                $drv = null;
                while ($row = $res->fetch_assoc()) {
                    if (!empty($row['pin_hash']) && password_verify($pin, $row['pin_hash'])) {
                        $drv = $row;
                        break;
                    }
                }
                $st->close();
            } catch (Throwable $e) {
                $drv = null;
                $errors[] = 'Database migration alter_v7_gps.sql is required first.';
            }

            if (empty($errors)) {
                if ($drv) {
                    login_clear_fails($conn, 'driver:' . $phone);
                    session_regenerate_id(true);
                    $_SESSION['driver_id']    = (int)$drv['id'];
                    $_SESSION['driver_name']  = $drv['full_name'];
                    $_SESSION['driver_role']  = $drv['role'];
                    header('Location: index.php'); exit;
                } else {
                    login_record_fail($conn, 'driver:' . $phone);
                    $errors[] = 'Invalid mobile number or Driver PIN (or PIN not set by Admin yet).';
                }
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
<title>Driver Login — Swadista</title>
<link href="../assets/vendor/bootstrap/bootstrap.min.css" rel="stylesheet">
<link href="../assets/vendor/bootstrap-icons/bootstrap-icons.min.css" rel="stylesheet">
<link href="../assets/css/style.css" rel="stylesheet">
</head>
<body class="bg-soft">
<div class="container d-flex align-items-center justify-content-center" style="min-height:100vh;">
  <div style="max-width:420px;width:100%;">
    <div class="text-center mb-4">
      <img src="../assets/img/logo.svg" width="48" height="48" alt="Swadista" class="mx-auto mb-2">
      <h4 class="fw-bold mb-0">Swadista Driver Console</h4>
      <p class="muted small">Live GPS Delivery Portal</p>
    </div>
    <div class="cf-form-card">
      <?php if ($errors): ?><div class="alert alert-danger border-0 small"><?php foreach ($errors as $e): ?><div><?= htmlspecialchars($e) ?></div><?php endforeach; ?></div><?php endif; ?>
      <form method="POST" data-validate="inline" novalidate>
        <?= csrf_field() ?>
        <div class="mb-3">
          <label class="fw-semibold small">Registered Mobile Number</label>
          <input type="tel" name="phone" data-rules="required|phone" class="form-control" maxlength="10" inputmode="numeric" placeholder="10-digit mobile" value="<?= htmlspecialchars($_POST['phone'] ?? '') ?>" required>
        </div>
        <div class="mb-4">
          <label class="fw-semibold small">Driver PIN</label>
          <input type="password" name="pin" data-rules="required|min:4|max:6" class="form-control" inputmode="numeric" placeholder="Enter your PIN" required>
        </div>
        <button type="submit" class="btn-cf-primary w-100" style="justify-content:center;padding:13px;">Sign In to Delivery Console</button>
      </form>
      <p class="small muted text-center mt-3 mb-0">Ask Admin (Capacity &amp; Fleet) to set or reset your Driver PIN.</p>
    </div>
    <p class="text-center mt-3"><a href="../index.php" class="small muted">← Back to Swadista</a></p>
  </div>
</div>
<script src="../assets/js/swadista-validate.js"></script>
</body>
</html>
