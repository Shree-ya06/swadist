<footer>
  <div class="container">
    <div class="row g-5">
      <div class="col-lg-4">
        <div class="footer-brand">
          <img src="<?= $baseUrl ?? '' ?>assets/img/logo-light.svg" width="34" height="34" alt="Swadista logo">
          <span>Swad<span>ista</span></span>
        </div>
        <p style="max-width:280px;line-height:1.75;">Chef-crafted catering for every occasion, tracked pin to pin: from our kitchen to your venue to the last plate served.</p>
        <div class="d-flex gap-3 mt-4">
          <a href="#" style="width:36px;height:36px;background:rgba(255,255,255,0.08);border-radius:50%;display:flex;align-items:center;justify-content:center;color:rgba(255,255,255,0.6);" class="text-decoration-none"><i class="bi bi-instagram"></i></a>
          <a href="#" style="width:36px;height:36px;background:rgba(255,255,255,0.08);border-radius:50%;display:flex;align-items:center;justify-content:center;color:rgba(255,255,255,0.6);" class="text-decoration-none"><i class="bi bi-facebook"></i></a>
          <a href="#" style="width:36px;height:36px;background:rgba(255,255,255,0.08);border-radius:50%;display:flex;align-items:center;justify-content:center;color:rgba(255,255,255,0.6);" class="text-decoration-none"><i class="bi bi-twitter-x"></i></a>
        </div>
      </div>
      <div class="col-6 col-lg-2">
        <h6>Quick Links</h6>
        <ul>
          <li><a href="<?= $baseUrl ?? '' ?>index.php">Home</a></li>
          <li><a href="<?= $baseUrl ?? '' ?>index.php#occasions">Occasions</a></li>
          <li><a href="<?= $baseUrl ?? '' ?>index.php#menu">Menu</a></li>
          <li><a href="<?= $baseUrl ?? '' ?>contact.php">Contact Us</a></li>
          <li><a href="<?= $baseUrl ?? '' ?>register.php">Register</a></li>
        </ul>
      </div>
      <div class="col-6 col-lg-2">
        <h6>Customer</h6>
        <ul>
          <li><a href="<?= $baseUrl ?? '' ?>login.php">Login</a></li>
          <li><a href="<?= $baseUrl ?? '' ?>booking.php">Book Catering</a></li>
          <li><a href="<?= $baseUrl ?? '' ?>my_bookings.php">My Bookings &amp; Tracking</a></li>
          <li><a href="<?= $baseUrl ?? '' ?>feedback.php">Leave Feedback</a></li>
          <li><a href="<?= $baseUrl ?? '' ?>staff/login.php">Staff Portal</a></li>
          <li><a href="<?= $baseUrl ?? '' ?>driver/login.php">Driver Portal</a></li>
          <li><a href="<?= $baseUrl ?? '' ?>admin/login.php">Admin Panel</a></li>
        </ul>
      </div>
      <div class="col-lg-4">
        <h6>Contact Us</h6>
        <ul>
          <li><i class="bi bi-geo-alt me-2" style="color:var(--accent-light);"></i>Main Road, Bantwal — 574211</li>
          <li><i class="bi bi-telephone me-2" style="color:var(--accent-light);"></i>+91 98765 43210</li>
          <li><i class="bi bi-envelope me-2" style="color:var(--accent-light);"></i>swadistcaterers@gmail.com</li>
          <li><i class="bi bi-clock me-2" style="color:var(--accent-light);"></i>Mon – Sat, 9 AM – 7 PM</li>
        </ul>
      </div>
    </div>
  </div>
  <div class="footer-bottom">
    <div class="container d-flex flex-wrap justify-content-between gap-2">
      <span>&copy; <?= date('Y') ?> Swadista. All rights reserved.</span>
      <span>Made with <i class="bi bi-heart-fill" style="color:#e44;"></i> for great events</span>
    </div>
  </div>
</footer>
<script src="<?= $baseUrl ?? '' ?>assets/vendor/bootstrap/bootstrap.bundle.min.js"></script>
<script src="<?= $baseUrl ?? '' ?>assets/js/swadista-fx.js"></script>
<script src="<?= $baseUrl ?? '' ?>assets/js/swadista-validate.js"></script>
