<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_admin();
$current = basename($_SERVER['PHP_SELF']);
$sbPending = 0; $sbDispatch = 0; $sbMsgs = 0; $sbLowInv = 0;
try {
    $sbPending  = (int)($conn->query("SELECT COUNT(*) c FROM bookings WHERE status='Pending'")->fetch_assoc()['c'] ?? 0);
    $sbDispatch = (int)($conn->query("SELECT COUNT(*) c FROM bookings WHERE status<>'Cancelled' AND status<>'Completed' AND event_date <= DATE_ADD(CURDATE(), INTERVAL 7 DAY)")->fetch_assoc()['c'] ?? 0);
    $sbMsgs     = (int)($conn->query("SELECT COUNT(*) c FROM contact_messages")->fetch_assoc()['c'] ?? 0);
    $sbLowInv   = (int)($conn->query("SELECT COUNT(*) c FROM inventory_items WHERE current_qty <= min_stock_qty")->fetch_assoc()['c'] ?? 0);
} catch (Throwable $e) {}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= isset($pageTitle) ? $pageTitle . ' - Swadista Admin' : 'Swadista Admin' ?></title>
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=Playfair+Display:wght@600;700&display=swap" rel="stylesheet">
<link href="../assets/vendor/bootstrap/bootstrap.min.css" rel="stylesheet">
<link href="../assets/vendor/bootstrap-icons/bootstrap-icons.min.css" rel="stylesheet">
<link rel="icon" type="image/svg+xml" href="../assets/img/logo.svg">
<link href="../assets/css/style.css" rel="stylesheet">
<link href="../assets/css/animations.css" rel="stylesheet">
</head>
<body>
<div class="d-flex admin-shell">
  <div class="admin-backdrop" id="adminBackdrop" onclick="document.body.classList.remove('admin-nav-open')"></div>
  <div class="admin-sidebar" id="adminSidebar">
    <div class="brand d-flex align-items-center gap-3">
      <img src="../assets/img/logo-light.svg" width="38" height="38" alt="Swadista" style="flex-shrink:0;">
      <div>
        <div class="brand-logo" style="line-height:1.1;color:#FFFFFF;">Swad<span style="color:var(--accent-light);">ista</span></div>
        <div class="brand-sub" style="color:rgba(255,255,255,0.68);">Admin Panel</div>
      </div>
    </div>
    <a href="dashboard.php" class="<?= $current === 'dashboard.php' ? 'active' : '' ?>"><i class="bi bi-speedometer2 me-2"></i><span>Dashboard</span></a>
    <div class="nav-section">Catalog &amp; Operations</div>
    <a href="packages.php" class="<?= $current === 'packages.php' ? 'active' : '' ?>"><i class="bi bi-box-seam me-2"></i><span>Packages</span></a>
    <a href="menu_items.php" class="<?= $current === 'menu_items.php' ? 'active' : '' ?>"><i class="bi bi-egg-fried me-2"></i><span>Menu Items</span></a>
    <a href="dispatch.php" class="<?= in_array($current, ['dispatch.php','track.php','delivery_map.php']) ? 'active' : '' ?>"><i class="bi bi-truck me-2"></i><span>Dispatch Board</span><?php if ($sbDispatch > 0): ?><span class="nav-badge"><?= $sbDispatch ?></span><?php endif; ?></a>
    <a href="operations.php" class="<?= $current === 'operations.php' ? 'active' : '' ?>"><i class="bi bi-sliders me-2"></i><span>Capacity &amp; Fleet</span></a>
    <a href="inventory.php" class="<?= $current === 'inventory.php' ? 'active' : '' ?>"><i class="bi bi-boxes me-2"></i><span>Kitchen &amp; Inventory</span><?php if ($sbLowInv > 0): ?><span class="nav-badge warn"><?= $sbLowInv ?></span><?php endif; ?></a>
    <a href="bookings.php" class="<?= $current === 'bookings.php' ? 'active' : '' ?>"><i class="bi bi-calendar-check me-2"></i><span>Bookings</span><?php if ($sbPending > 0): ?><span class="nav-badge warn"><?= $sbPending ?></span><?php endif; ?></a>
    <a href="reports.php" class="<?= $current === 'reports.php' ? 'active' : '' ?>"><i class="bi bi-graph-up-arrow me-2"></i><span>Business Reports</span></a>
    <div class="nav-section">Communication</div>
    <a href="sms_log.php" class="<?= $current === 'sms_log.php' ? 'active' : '' ?>"><i class="bi bi-chat-dots me-2"></i><span>SMS &amp; Email Log</span></a>
    <a href="feedback.php" class="<?= $current === 'feedback.php' ? 'active' : '' ?>"><i class="bi bi-chat-square-text me-2"></i><span>Feedback</span></a>
    <a href="messages.php" class="<?= $current === 'messages.php' ? 'active' : '' ?>"><i class="bi bi-envelope me-2"></i><span>Messages</span><?php if ($sbMsgs > 0): ?><span class="nav-badge"><?= $sbMsgs ?></span><?php endif; ?></a>
    <div class="nav-section mt-3">Quick Links</div>
    <a href="../index.php" target="_blank" rel="noopener"><i class="bi bi-box-arrow-up-right me-2"></i><span>View Live Website</span></a>
    <a href="logout.php" class="text-danger"><i class="bi bi-box-arrow-right me-2"></i><span>Logout</span></a>
  </div>
  <div class="flex-grow-1" style="min-width:0;">
    <nav class="navbar bg-white border-bottom px-3 px-md-4 py-3 d-flex align-items-center gap-2">
      <button type="button" class="btn btn-sm btn-outline-dark d-lg-none" aria-label="Toggle admin menu" onclick="document.body.classList.toggle('admin-nav-open')"><i class="bi bi-list fs-5"></i></button>
      <span class="fw-semibold"><?= htmlspecialchars($pageTitle ?? 'Dashboard') ?></span>
      <span class="ms-auto muted small">Welcome, <?= htmlspecialchars($_SESSION['admin_name'] ?? 'Admin') ?></span>
    </nav>
    <div class="p-4">
