<?php
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/functions.php';
$baseUrl = '';
$pageTitle = 'Contact Us';

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        $errors[] = 'Session expired. Please refresh and try again.';
    } else {
    $name = preg_replace('/\s+/u', ' ', trim($_POST['name'] ?? ''));
    $email = trim($_POST['email'] ?? '');
    $subject = trim($_POST['subject'] ?? '');
    $message = trim($_POST['message'] ?? '');

    if ($name === '' || $email === '' || $message === '') {
        $errors[] = 'Please fill in all required fields.';
    }
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Please enter a valid email address.';
    }
    if ($name !== '' && (mb_strlen($name) < 2 || mb_strlen($name) > 80 || !preg_match('/^[\p{L}][\p{L}\p{M} .\'-]*$/u', $name))) {
        $errors[] = 'Name must be 2–80 letters (spaces, hyphens or apostrophes allowed).';
    }
    if (mb_strlen($subject) > 120) {
        $errors[] = 'Subject must be under 120 characters.';
    }
    if ($message !== '' && (mb_strlen($message) < 10 || mb_strlen($message) > 1000)) {
        $errors[] = 'Message must be between 10 and 1000 characters.';
    }

    if (empty($errors)) {
        $stmt = $conn->prepare("INSERT INTO contact_messages (name, email, subject, message) VALUES (?, ?, ?, ?)");
        $stmt->bind_param('ssss', $name, $email, $subject, $message);
        $stmt->execute();
        $stmt->close();
        flash('success', 'Your message has been sent. We will get back to you shortly.');
        header('Location: contact.php');
        exit;
    }
    }
}

require_once __DIR__ . '/includes/header.php';
?>

<section class="section-pad">
  <div class="container">
    <h2 class="section-title">Get in Touch</h2>
    <p class="section-subtitle">Have a question about catering for your event? Send us a message.</p>

    <div class="row justify-content-center">
      <div class="col-lg-7">
        <div class="cf-form-card">
          <?php if (!empty($errors)): ?>
            <div class="alert alert-danger"><?php foreach ($errors as $e): ?><div><?= htmlspecialchars($e) ?></div><?php endforeach; ?></div>
          <?php endif; ?>
          <form method="POST" data-validate="contact" novalidate>
            <?= csrf_field() ?>
            <div class="row g-3">
              <div class="col-md-6">
                <label>Your Name</label>
                <input type="text" name="name" class="form-control" value="<?= htmlspecialchars($_POST['name'] ?? ($_SESSION['user_name'] ?? '')) ?>" required>
              </div>
              <div class="col-md-6">
                <label>Email Address</label>
                <input type="email" name="email" class="form-control" value="<?= htmlspecialchars($_POST['email'] ?? '') ?>" required>
              </div>
              <div class="col-12">
                <label>Subject</label>
                <input type="text" name="subject" class="form-control" placeholder="Booking inquiry, feedback, etc." value="<?= htmlspecialchars($_POST['subject'] ?? '') ?>">
              </div>
              <div class="col-12">
                <label>Message</label>
                <textarea name="message" class="form-control" rows="5" required><?= htmlspecialchars($_POST['message'] ?? '') ?></textarea>
              </div>
              <div class="col-12">
                <button type="submit" class="btn btn-cf-primary w-100">Send Message</button>
              </div>
            </div>
          </form>
        </div>
      </div>
      <div class="col-lg-4 mt-4 mt-lg-0">
        <div class="cf-form-card h-100">
          <h5>Contact Information</h5>
          <p class="muted small mb-3"><i class="bi bi-geo-alt me-2"></i>Main Road, Bantwal — 574211</p>
          <p class="muted small mb-3"><i class="bi bi-telephone me-2"></i>+91 98765 43210</p>
          <p class="muted small mb-3"><i class="bi bi-envelope me-2"></i>swadistcaterers@gmail.com</p>
          <p class="muted small mb-0"><i class="bi bi-clock me-2"></i>Mon - Sat, 9:00 AM - 7:00 PM</p>
        </div>
      </div>
    </div>
  </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
