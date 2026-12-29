<?php
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/functions.php';
$baseUrl = '';
$pageTitle = 'Book a Free Menu Tasting';

$errors = [];
$minDate = date('Y-m-d', strtotime('+1 day'));
$maxDate = date('Y-m-d', strtotime('+3 months'));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        $errors[] = 'Session expired. Please refresh and try again.';
    } else {
    $name   = preg_replace('/\s+/u', ' ', trim($_POST['name'] ?? ''));
    $email  = trim($_POST['email'] ?? '');
    $phone  = preg_replace('/\D/', '', $_POST['phone'] ?? '');
    $tDate  = trim($_POST['tasting_date'] ?? '');
    $tSlot  = trim($_POST['tasting_slot'] ?? '');
    $guests = (int)($_POST['expected_guests'] ?? 0);
    $dishes = trim($_POST['sample_dishes'] ?? '');

    if (mb_strlen($name) < 2 || mb_strlen($name) > 80 || !preg_match('/^[\p{L}][\p{L}\p{M} .\'-]*$/u', $name))
        $errors[] = 'Please enter a valid full name.';
    if (!filter_var($email, FILTER_VALIDATE_EMAIL))
        $errors[] = 'Please enter a valid email address.';
    if (!preg_match('/^[6-9]\d{9}$/', $phone))
        $errors[] = 'Enter a valid 10-digit Indian mobile number.';
    if ($tDate === '' || $tDate <= date('Y-m-d') || $tDate > $maxDate)
        $errors[] = 'Select a tasting date from tomorrow up to 3 months ahead.';
    if (!in_array($tSlot, ['12:00 PM – 1:30 PM', '4:00 PM – 5:30 PM']))
        $errors[] = 'Please select a valid tasting time slot.';
    if ($guests < 200 || $guests > 5000)
        $errors[] = 'Complimentary tastings are available for events with 200 – 5,000 guests.';
    if (mb_strlen($dishes) < 5 || mb_strlen($dishes) > 300)
        $errors[] = 'Please list 2–4 dishes you would like to taste.';

    if (empty($errors)) {
        $subj = "[TASTING REQUEST] $tDate ($tSlot) · $guests guests";
        $msg  = "Phone: $phone | Expected Guests: $guests | Tasting Date: $tDate ($tSlot) | Requested Dishes: $dishes";
        $st = $conn->prepare("INSERT INTO contact_messages (name, email, subject, message) VALUES (?, ?, ?, ?)");
        $st->bind_param('ssss', $name, $email, $subj, $msg);
        $st->execute();
        $st->close();

        if (function_exists('mail_is_configured') && mail_is_configured()) {
            $rows = [
                'Tasting Venue' => 'Swadista Kitchen, Main Road, Bantwal — 574211',
                'Date & Slot'   => date('D, d M Y', strtotime($tDate)) . " ($tSlot)",
                'Event Size'    => number_format($guests) . ' guests',
                'Sample Dishes' => $dishes,
            ];
            try {
                sw_send_booking_email($email, $name, 'Menu Tasting Request Received · Swadista', 'Your Complimentary Tasting Request', 'We have received your request for a complimentary menu tasting at our Bantwal kitchen. Our Head Chef will confirm your table shortly.', 'TASTING', $rows);
            } catch (Throwable $e) {}
        }

        flash('success', "Tasting request submitted for " . date('d M Y', strtotime($tDate)) . " ($tSlot) at our Bantwal kitchen!");
        header('Location: tasting.php');
        exit;
    }
    }
}

require_once __DIR__ . '/includes/header.php';
?>
<section class="section-pad">
  <div class="container" style="max-width:740px;">
    <div class="text-center mb-4">
      <span class="section-label">For 200+ Guest Events</span>
      <h2 class="section-title">Book a Free Menu Tasting</h2>
      <p class="section-sub">Planning a wedding, reception, or corporate gala? Taste up to 4 signature dishes with our Head Chef at <strong>Main Road, Bantwal — 574211</strong> before booking.</p>
    </div>

    <div class="cf-form-card">
      <?php if (!empty($errors)): ?>
        <div class="alert alert-danger border-0 mb-3"><?php foreach ($errors as $e): ?><div><i class="bi bi-exclamation-circle me-1"></i><?= htmlspecialchars($e) ?></div><?php endforeach; ?></div>
      <?php endif; ?>
      <form method="POST" data-validate="inline" class="row g-3" novalidate>
        <?= csrf_field() ?>
        <div class="col-md-6">
          <label>Your Name <span class="text-danger">*</span></label>
          <input type="text" name="name" data-rules="required|name|min:2|max:80" class="form-control" value="<?= htmlspecialchars($_POST['name'] ?? ($_SESSION['user_name'] ?? '')) ?>" required>
        </div>
        <div class="col-md-6">
          <label>Email Address <span class="text-danger">*</span></label>
          <input type="email" name="email" data-rules="required|email" class="form-control" value="<?= htmlspecialchars($_POST['email'] ?? '') ?>" required>
        </div>
        <div class="col-md-6">
          <label>Mobile Number <span class="text-danger">*</span></label>
          <input type="tel" name="phone" data-rules="required|phone" class="form-control" maxlength="10" value="<?= htmlspecialchars($_POST['phone'] ?? '') ?>" required>
        </div>
        <div class="col-md-6">
          <label>Expected Event Guests (Min 200) <span class="text-danger">*</span></label>
          <input type="number" name="expected_guests" data-rules="required|int|minv:200|maxv:5000" class="form-control" min="200" max="5000" placeholder="e.g. 350" value="<?= htmlspecialchars($_POST['expected_guests'] ?? '250') ?>" required>
        </div>
        <div class="col-md-6">
          <label>Preferred Tasting Date <span class="text-danger">*</span></label>
          <input type="date" name="tasting_date" data-rules="required" class="form-control" min="<?= $minDate ?>" max="<?= $maxDate ?>" value="<?= htmlspecialchars($_POST['tasting_date'] ?? '') ?>" required>
        </div>
        <div class="col-md-6">
          <label>Time Slot <span class="text-danger">*</span></label>
          <select name="tasting_slot" data-rules="required" class="form-select" required>
            <option value="12:00 PM – 1:30 PM">12:00 PM – 1:30 PM (Lunch)</option>
            <option value="4:00 PM – 5:30 PM">4:00 PM – 5:30 PM (Evening)</option>
          </select>
        </div>
        <div class="col-12">
          <label>Dishes You Want to Taste (2–4 items) <span class="text-danger">*</span></label>
          <textarea name="sample_dishes" data-rules="required|min:5|max:300" class="form-control" rows="3" placeholder="e.g. Paneer Tikka, Hyderabadi Chicken Biryani, Dal Makhani, Rasmalai" required><?= htmlspecialchars($_POST['sample_dishes'] ?? '') ?></textarea>
        </div>
        <div class="col-12">
          <button type="submit" class="btn-cf-primary w-100" style="justify-content:center;padding:13px;"><i class="bi bi-calendar2-check me-1"></i>Schedule Free Tasting</button>
        </div>
      </form>
    </div>
  </div>
</section>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
</body></html>
