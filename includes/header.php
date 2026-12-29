<?php if (!isset($conn)) { require_once __DIR__ . '/../config/db.php'; require_once __DIR__ . '/functions.php'; } ?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= isset($pageTitle) ? $pageTitle . ' — Swadista' : 'Swadista · Catering, Tracked Pin to Pin' ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:ital,wght@0,600;0,700;1,600&family=Playfair+Display:wght@600;700;800&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link href="<?= $baseUrl ?? '' ?>assets/vendor/bootstrap/bootstrap.min.css" rel="stylesheet">
<link href="<?= $baseUrl ?? '' ?>assets/vendor/bootstrap-icons/bootstrap-icons.min.css" rel="stylesheet">
<link rel="icon" type="image/svg+xml" href="<?= $baseUrl ?? '' ?>assets/img/logo.svg">
<link href="<?= $baseUrl ?? '' ?>assets/css/style.css" rel="stylesheet">
<link href="<?= $baseUrl ?? '' ?>assets/css/animations.css" rel="stylesheet">
</head>
<body>

<nav class="cf-navbar">
  <div class="container">
    <div class="d-flex flex-wrap flex-lg-nowrap align-items-center justify-content-between w-100">

      <!-- LOGO -->
      <a class="cf-logo" href="<?= $baseUrl ?? '' ?>index.php">
        <img class="cf-logo-icon" src="<?= $baseUrl ?? '' ?>assets/img/logo.svg" alt="Swadista logo" width="42" height="42">
        <span class="cf-logo-text">Swad<span>ista</span></span>
      </a>

      <!-- HAMBURGER -->
      <button class="navbar-toggler border-0 d-lg-none" type="button" data-bs-toggle="collapse" data-bs-target="#navMain" style="background:none;">
        <i class="bi bi-list" style="font-size:1.5rem;color:var(--primary);"></i>
      </button>

      <!-- NAV LINKS -->
      <?php $curPg = basename($_SERVER['PHP_SELF']); ?>
      <div class="collapse navbar-collapse d-lg-flex align-items-center justify-content-end gap-1" id="navMain">
        <a class="nav-link <?= $curPg === 'index.php' ? 'active' : '' ?>" href="<?= $baseUrl ?? '' ?>index.php">Home</a>
        <a class="nav-link" href="<?= $baseUrl ?? '' ?>index.php#packages">Packages</a>
        <a class="nav-link" href="<?= $baseUrl ?? '' ?>index.php#occasions">Occasions</a>
        <a class="nav-link" href="<?= $baseUrl ?? '' ?>index.php#menu">Menu</a>
        <a class="nav-link <?= $curPg === 'tasting.php' ? 'active' : '' ?>" href="<?= $baseUrl ?? '' ?>tasting.php">Free Tasting</a>
        <a class="nav-link <?= in_array($curPg, ['track_order.php','track.php']) ? 'active' : '' ?>" href="<?= $baseUrl ?? '' ?>track_order.php">Track Order</a>
        <a class="nav-link <?= $curPg === 'contact.php' ? 'active' : '' ?>" href="<?= $baseUrl ?? '' ?>contact.php">Contact</a>
        <?php if (is_logged_in()): ?>
          <a class="nav-link <?= $curPg === 'booking.php' ? 'active' : '' ?>" href="<?= $baseUrl ?? '' ?>booking.php">Book Now</a>
          <a class="nav-link <?= $curPg === 'my_bookings.php' ? 'active' : '' ?>" href="<?= $baseUrl ?? '' ?>my_bookings.php">My Bookings</a>
          <a class="btn-nav-outline ms-2" href="<?= $baseUrl ?? '' ?>logout.php"><i class="bi bi-box-arrow-right me-1"></i><?= htmlspecialchars($_SESSION['user_name'] ?? 'Logout') ?></a>
        <?php else: ?>
          <a class="nav-link <?= $curPg === 'login.php' ? 'active' : '' ?>" href="<?= $baseUrl ?? '' ?>login.php">Login</a>
          <a class="btn-nav-primary ms-2" href="<?= $baseUrl ?? '' ?>register.php">Get Started</a>
        <?php endif; ?>
      </div>
    </div>
  </div>
</nav>

<?php $fs = flash('success'); $fe = flash('error'); ?>
<?php if ($fs): ?>
<div class="container mt-3"><div class="alert alert-success alert-dismissible fade show border-0 shadow-sm" role="alert">
  <i class="bi bi-check-circle-fill me-2"></i><?= htmlspecialchars($fs) ?>
  <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
</div></div>
<?php endif; ?>
<?php if ($fe): ?>
<div class="container mt-3"><div class="alert alert-danger alert-dismissible fade show border-0 shadow-sm" role="alert">
  <i class="bi bi-exclamation-circle-fill me-2"></i><?= htmlspecialchars($fe) ?>
  <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
</div></div>
<?php endif; ?>
