<?php
$pageTitle = 'Messages';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_admin();
require_once __DIR__ . '/includes_header.php';

$messages = $conn->query("SELECT * FROM contact_messages ORDER BY created_at DESC");
?>

<div class="table-card">
  <h6 class="mb-3">Contact Form Messages</h6>
  <?php if ($messages->num_rows === 0): ?>
    <p class="muted">No messages received yet.</p>
  <?php else: ?>
    <div class="table-responsive">
      <table class="table align-middle">
        <thead><tr><th>Name</th><th>Email</th><th>Subject</th><th>Message</th><th>Received</th></tr></thead>
        <tbody>
        <?php while ($m = $messages->fetch_assoc()): ?>
          <tr>
            <td><?= htmlspecialchars($m['name']) ?></td>
            <td><?= htmlspecialchars($m['email']) ?></td>
            <td><?= htmlspecialchars($m['subject']) ?></td>
            <td style="max-width:300px;"><?= htmlspecialchars($m['message']) ?></td>
            <td class="small muted"><?= date('d M Y', strtotime($m['created_at'])) ?></td>
          </tr>
        <?php endwhile; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>

<?php require_once __DIR__ . '/includes_footer.php'; ?>
