<?php
$pageTitle = 'Feedback';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_admin();
require_once __DIR__ . '/includes_header.php';

$feedback = $conn->query("SELECT f.*, u.full_name, u.email, b.event_type, b.created_at AS b_created, b.id AS b_id FROM feedback f
                           JOIN users u ON f.user_id = u.id
                           LEFT JOIN bookings b ON f.booking_id = b.id
                           ORDER BY f.created_at DESC");
$avgRating = $conn->query("SELECT AVG(rating) avg_r, COUNT(*) c, AVG(food_rating) fr, AVG(service_rating) sr, AVG(timing_rating) tr FROM feedback")->fetch_assoc();
?>

<div class="row g-3 mb-4">
  <div class="col-md-4">
    <div class="stat-card">
      <div class="stat-value"><?= $avgRating['c'] > 0 ? number_format($avgRating['avg_r'], 1) : '—' ?> / 5</div>
      <div class="stat-label"><i class="bi bi-star-fill me-1"></i>Average Rating</div>
    </div>
  </div>
  <div class="col-md-4">
    <div class="stat-card">
      <div class="stat-value"><?= $avgRating['c'] ?></div>
      <div class="stat-label"><i class="bi bi-chat-square-text me-1"></i>Total Reviews</div>
    </div>
  </div>
  <div class="col-md-4">
    <div class="stat-card">
      <div class="stat-label mb-1">Food <strong><?= $avgRating['fr'] ? number_format($avgRating['fr'],1) : '—' ?></strong> · Service <strong><?= $avgRating['sr'] ? number_format($avgRating['sr'],1) : '—' ?></strong> · Timing <strong><?= $avgRating['tr'] ? number_format($avgRating['tr'],1) : '—' ?></strong></div>
      <div class="stat-label"><i class="bi bi-bar-chart me-1"></i>Category Averages</div>
    </div>
  </div>
</div>

<div class="table-card">
  <h6 class="mb-3">Customer Feedback</h6>
  <?php if ($feedback->num_rows === 0): ?>
    <p class="muted">No feedback submitted yet.</p>
  <?php else: ?>
    <?php while ($f = $feedback->fetch_assoc()): ?>
      <div class="border-bottom pb-3 mb-3">
        <div class="d-flex justify-content-between">
          <strong><?= htmlspecialchars($f['full_name']) ?></strong>
          <span class="stars"><?= str_repeat('★', $f['rating']) . str_repeat('☆', 5 - $f['rating']) ?></span>
        </div>
        <?php if ($f['b_id']): ?><div class="small muted">Event: <a href="track.php?id=<?= $f['b_id'] ?>">SW-<?= date('Y', strtotime($f['b_created'])) ?>-<?= str_pad($f['b_id'],4,'0',STR_PAD_LEFT) ?></a> · <?= htmlspecialchars($f['event_type']) ?></div><?php endif; ?>
        <?php if ($f['food_rating']): ?><div class="small mt-1"><span class="badge text-bg-light border">Food <?= $f['food_rating'] ?>/5</span> <span class="badge text-bg-light border">Service <?= $f['service_rating'] ?>/5</span> <span class="badge text-bg-light border">Timing <?= $f['timing_rating'] ?>/5</span></div><?php endif; ?>
        <p class="mb-1 mt-1"><?= htmlspecialchars($f['message']) ?></p>
        <p class="small muted mb-0"><?= date('d M Y, h:i A', strtotime($f['created_at'])) ?> &middot; <?= htmlspecialchars($f['email']) ?></p>
      </div>
    <?php endwhile; ?>
  <?php endif; ?>
</div>

<?php require_once __DIR__ . '/includes_footer.php'; ?>
