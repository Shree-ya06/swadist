<?php
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/functions.php';
$baseUrl = '';
$pageTitle = 'Rate Your Event';
require_login();

$user_id = (int)$_SESSION['user_id'];
$errors  = [];
$pre     = (int)($_GET['booking_id'] ?? $_POST['booking_id'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        $errors[] = 'Session expired. Please refresh and try again.';
    } else {
    $clamp   = fn($v) => max(1, min(5, (int)$v));
    $rating  = $clamp($_POST['rating'] ?? 5);
    $food    = $clamp($_POST['food_rating'] ?? 5);
    $service = $clamp($_POST['service_rating'] ?? 5);
    $timing  = $clamp($_POST['timing_rating'] ?? 5);
    $message = trim($_POST['message'] ?? '');
    $booking_id = !empty($_POST['booking_id']) ? (int)$_POST['booking_id'] : null;

    if (mb_strlen($message) < 10 || mb_strlen($message) > 500) {
        $errors[] = 'Review message must be between 10 and 500 characters.';
    }

    if ($booking_id) {   // must be the customer's own booking, reviewed only once
        $chk = $conn->prepare("SELECT (SELECT COUNT(*) FROM feedback WHERE booking_id=b.id AND user_id=b.user_id) AS done FROM bookings b WHERE b.id=? AND b.user_id=?");
        $chk->bind_param('ii', $booking_id, $user_id);
        $chk->execute();
        $row = $chk->get_result()->fetch_assoc();
        if (!$row)              $errors[] = 'That booking was not found.';
        elseif ($row['done'] > 0) $errors[] = 'You have already reviewed this event. Thank you!';
    }

    if (empty($errors)) {
        $stmt = $conn->prepare("INSERT INTO feedback (user_id, booking_id, rating, food_rating, service_rating, timing_rating, message) VALUES (?,?,?,?,?,?,?)");
        $stmt->bind_param('iiiiiis', $user_id, $booking_id, $rating, $food, $service, $timing, $message);
        $stmt->execute();
        $stmt->close();
        flash('success', 'Thank you! Your review helps us serve you better.');
        header('Location: ' . ($booking_id ? 'track.php?id=' . $booking_id : 'feedback.php'));
        exit;
    }
    }
}

/* events that are finished and not yet reviewed */
$bookingsStmt = $conn->prepare(
    "SELECT b.* FROM bookings b
     WHERE b.user_id = ? AND (b.status='Completed' OR b.track_stage=9)
       AND NOT EXISTS (SELECT 1 FROM feedback f WHERE f.booking_id=b.id AND f.user_id=b.user_id)
     ORDER BY b.event_date DESC"
);
$bookingsStmt->bind_param('i', $user_id);
$bookingsStmt->execute();
$userBookings = $bookingsStmt->get_result();

$pastFeedbackStmt = $conn->prepare("SELECT * FROM feedback WHERE user_id = ? ORDER BY created_at DESC LIMIT 5");
$pastFeedbackStmt->bind_param('i', $user_id);
$pastFeedbackStmt->execute();
$pastFeedback = $pastFeedbackStmt->get_result();

function star_group($name, $label) { ?>
  <div class="d-flex justify-content-between align-items-center py-2 border-bottom">
    <span style="font-weight:600;font-size:.9rem;"><?= $label ?></span>
    <div class="rate-stars">
      <?php for ($i = 5; $i >= 1; $i--): ?>
        <input type="radio" id="<?= $name . $i ?>" name="<?= $name ?>" value="<?= $i ?>" <?= $i === 5 ? 'checked' : '' ?>>
        <label for="<?= $name . $i ?>" title="<?= $i ?> star"><i class="bi bi-star-fill"></i></label>
      <?php endfor; ?>
    </div>
  </div>
<?php }

require_once __DIR__ . '/includes/header.php';
?>

<section class="section-pad">
  <div class="container" style="max-width: 700px;">
    <span class="section-label">Your Review</span>
    <h2 class="section-title">Rate Your Event</h2>
    <p class="section-subtitle">Tell us how the food, the serving crew and the timing were. We read every review.</p>

    <?php if (!empty($errors)): ?>
      <div class="alert alert-danger"><?php foreach ($errors as $e): ?><div><?= htmlspecialchars($e) ?></div><?php endforeach; ?></div>
    <?php endif; ?>

    <div class="cf-form-card mb-4">
      <form method="POST" data-validate="feedback" novalidate>
        <?= csrf_field() ?>
        <div class="mb-3">
          <label>Which event?</label>
          <select name="booking_id" class="form-select">
            <option value="">General feedback (no specific event)</option>
            <?php while ($b = $userBookings->fetch_assoc()): ?>
              <option value="<?= $b['id'] ?>" <?= $pre === (int)$b['id'] ? 'selected' : '' ?>><?= booking_code($b) ?> · <?= htmlspecialchars($b['event_type']) ?> · <?= date('d M Y', strtotime($b['event_date'])) ?></option>
            <?php endwhile; ?>
          </select>
        </div>

        <div class="mb-4">
          <?php star_group('rating', 'Overall experience'); ?>
          <?php star_group('food_rating', 'Food quality &amp; taste'); ?>
          <?php star_group('service_rating', 'Serving crew &amp; behaviour'); ?>
          <?php star_group('timing_rating', 'Punctuality (food on time)'); ?>
        </div>

        <div class="mb-4">
          <label>Your Review</label>
          <textarea name="message" class="form-control" rows="4" placeholder="What did your guests love? Anything we can do better?" required></textarea>
        </div>
        <button type="submit" class="btn btn-cf-primary w-100">Submit Review</button>
      </form>
    </div>

    <?php if ($pastFeedback->num_rows > 0): ?>
      <h5 class="mb-3">Your Past Reviews</h5>
      <?php while ($f = $pastFeedback->fetch_assoc()): ?>
        <div class="cf-form-card mb-3 p-3">
          <div class="stars mb-1"><?= str_repeat('★', $f['rating']) . str_repeat('☆', 5 - $f['rating']) ?></div>
          <p class="mb-1"><?= htmlspecialchars($f['message']) ?></p>
          <p class="small muted mb-0"><?= date('d M Y', strtotime($f['created_at'])) ?></p>
        </div>
      <?php endwhile; ?>
    <?php endif; ?>
  </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
</body></html>
