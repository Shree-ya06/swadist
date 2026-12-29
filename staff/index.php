<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';

if (empty($_SESSION['staff_id'])) { header('Location: login.php'); exit; }

$staffId    = (int)$_SESSION['staff_id'];
$staffName  = $_SESSION['staff_name'] ?? 'Staff';
$staffRole  = $_SESSION['staff_role'] ?? 'Crew';
$staffPhone = preg_replace('/\D/', '', $_SESSION['staff_phone'] ?? '');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'update_task') {
    if (!verify_csrf()) { flash('error', 'Session expired. Please refresh.'); header('Location: index.php'); exit; }
    $tid = (int)($_POST['task_id'] ?? 0);
    $stVal = $_POST['status'] ?? '';
    if (!in_array($stVal, ['Pending','In Progress','Completed'])) {
        flash('error', 'Invalid task status.');
    } else {
        $chk = $conn->prepare("SELECT et.id, b.event_date FROM event_tasks et JOIN bookings b ON et.booking_id=b.id WHERE et.id=? AND et.staff_id=? LIMIT 1");
        $chk->bind_param('ii', $tid, $staffId);
        $chk->execute();
        $tRow = $chk->get_result()->fetch_assoc();
        $chk->close();
        if (!$tRow) {
            flash('error', 'You can only update tasks assigned to your profile.');
        } else {
            $dLeft = days_to_event($tRow['event_date']);
            if ($dLeft < 0) {
                flash('error', 'Event date (' . date('d M Y', strtotime($tRow['event_date'])) . ') has already passed. Contact Admin to close or cancel this order.');
            } elseif ($dLeft > 1) {
                flash('error', 'Tasks open 1 day before Event Day (' . date('d M Y', strtotime($tRow['event_date'])) . ').');
            } else {
                $u = $conn->prepare("UPDATE event_tasks SET status=?, updated_by=? WHERE id=? AND staff_id=?");
                $u->bind_param('ssii', $stVal, $staffName, $tid, $staffId);
                $u->execute(); $u->close();
                flash('success', "Task marked '$stVal'.");
            }
        }
    }
    header('Location: index.php'); exit;
}

/* Assigned tasks for this staff member */
$tasks = [];
$tq = $conn->prepare(
    "SELECT et.*, b.event_date, b.event_type, b.guest_count, b.venue_address, b.created_at AS b_created
     FROM event_tasks et
     JOIN bookings b ON et.booking_id = b.id
     WHERE et.staff_id = ? AND b.status <> 'Cancelled'
     ORDER BY FIELD(et.status,'In Progress','Pending','Completed'), b.event_date ASC"
);
$tq->bind_param('i', $staffId);
$tq->execute();
$resT = $tq->get_result();
while ($row = $resT->fetch_assoc()) $tasks[] = $row;
$tq->close();

/* Work schedule: events where this staff is assigned in booking_staff OR event_tasks */
$schedule = [];
$sq = $conn->prepare(
    "SELECT DISTINCT b.id, b.event_date, b.event_type, b.guest_count, b.venue_address, b.track_stage, b.notes, b.created_at,
            p.name AS pkg_name, bs.role AS assigned_role
     FROM bookings b
     JOIN packages p ON b.package_id = p.id
     LEFT JOIN booking_staff bs ON bs.booking_id = b.id AND (RIGHT(REPLACE(COALESCE(bs.phone,''),' ',''), 10) = ? OR bs.staff_name = ?)
     LEFT JOIN event_tasks et ON et.booking_id = b.id AND et.staff_id = ?
     WHERE b.status <> 'Cancelled' AND b.status <> 'Completed'
       AND (bs.id IS NOT NULL OR et.id IS NOT NULL)
     ORDER BY b.event_date ASC"
);
$sq->bind_param('ssi', $staffPhone, $staffName, $staffId);
$sq->execute();
$resS = $sq->get_result();
while ($row = $resS->fetch_assoc()) $schedule[] = $row;
$sq->close();

$stages = track_stages();
$s = flash('success'); $e = flash('error');
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Staff Schedule &amp; Tasks — Swadista</title>
<link href="../assets/vendor/bootstrap/bootstrap.min.css" rel="stylesheet">
<link href="../assets/vendor/bootstrap-icons/bootstrap-icons.min.css" rel="stylesheet">
<link href="../assets/css/style.css" rel="stylesheet">
</head>
<body class="bg-soft">
<nav class="bg-dark text-white px-3 py-3 d-flex justify-content-between align-items-center">
  <div class="d-flex align-items-center gap-2">
    <img src="../assets/img/logo-light.svg" width="32" height="32" alt="Swadista">
    <div>
      <div class="fw-bold" style="line-height:1.1;">Swadista Staff</div>
      <div style="font-size:.72rem;color:#FBBF24;"><?= htmlspecialchars($staffName) ?> · <?= htmlspecialchars($staffRole) ?></div>
    </div>
  </div>
  <a href="logout.php" class="btn btn-sm btn-outline-light" style="border-radius:20px;"><i class="bi bi-box-arrow-right me-1"></i>Logout</a>
</nav>

<div class="container py-4" style="max-width:860px;">
  <?php if ($s): ?><div class="alert alert-success border-0 shadow-sm"><?= htmlspecialchars($s) ?></div><?php endif; ?>
  <?php if ($e): ?><div class="alert alert-danger border-0 shadow-sm"><?= htmlspecialchars($e) ?></div><?php endif; ?>

  <div class="row g-3 mb-4">
    <div class="col-6"><div class="stat-card py-3"><div class="stat-value"><?= count($schedule) ?></div><div class="stat-label">Upcoming Assigned Events</div></div></div>
    <div class="col-6"><div class="stat-card py-3"><div class="stat-value text-warning"><?= count(array_filter($tasks, fn($t) => $t['status'] !== 'Completed')) ?></div><div class="stat-label">Open Assigned Tasks</div></div></div>
  </div>

  <!-- Assigned Tasks -->
  <div class="cf-form-card mb-4">
    <h5 class="mb-3"><i class="bi bi-list-check me-2" style="color:var(--accent);"></i>My Assigned Tasks &amp; Responsibilities</h5>
    <?php if (empty($tasks)): ?>
      <p class="muted small mb-0">No specific checklist tasks assigned to you yet. When Admin assigns tasks in Event Management, they will appear here.</p>
    <?php else: foreach ($tasks as $t):
      $code = 'SW-' . date('Y', strtotime($t['b_created'])) . '-' . str_pad($t['booking_id'], 4, '0', STR_PAD_LEFT);
      $badgeCls = $t['status'] === 'Completed' ? 'text-bg-success' : ($t['status'] === 'In Progress' ? 'text-bg-warning' : 'text-bg-secondary');
      $tDays = days_to_event($t['event_date']);
      $tLocked = ($tDays < 0 || $tDays > 1);
    ?>
      <div class="border rounded-3 p-3 mb-2 bg-light d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div>
          <div class="small fw-bold" style="color:var(--accent);"><?= $code ?> · <?= htmlspecialchars($t['phase']) ?> · <?= date('d M Y', strtotime($t['event_date'])) ?></div>
          <div class="fw-bold"><?= htmlspecialchars($t['task_title']) ?></div>
          <div class="small muted"><?= htmlspecialchars($t['event_type']) ?> · <?= number_format((int)$t['guest_count']) ?> guests · <?= htmlspecialchars($t['venue_address']) ?></div>
        </div>
        <?php if ($tLocked): ?>
          <div class="d-flex align-items-center gap-2">
            <span class="badge <?= $badgeCls ?>"><?= htmlspecialchars($t['status']) ?></span>
            <span class="badge text-bg-danger"><?= $tDays < 0 ? 'Event Date Passed (Locked)' : 'Opens 1d Before Event' ?></span>
          </div>
        <?php else: ?>
        <form method="POST" class="d-flex align-items-center gap-2">
          <?= csrf_field() ?><input type="hidden" name="action" value="update_task"><input type="hidden" name="task_id" value="<?= (int)$t['id'] ?>">
          <span class="badge <?= $badgeCls ?>"><?= htmlspecialchars($t['status']) ?></span>
          <select name="status" class="form-select form-select-sm" style="width:auto;">
            <?php foreach (['Pending','In Progress','Completed'] as $stOpt): ?>
              <option <?= $t['status'] === $stOpt ? 'selected' : '' ?>><?= $stOpt ?></option>
            <?php endforeach; ?>
          </select>
          <button class="btn btn-sm btn-cf-primary" style="border-radius:8px;">Update</button>
        </form>
        <?php endif; ?>
      </div>
    <?php endforeach; endif; ?>
  </div>

  <!-- Work Schedule -->
  <div class="cf-form-card">
    <h5 class="mb-3"><i class="bi bi-calendar-week me-2" style="color:var(--accent);"></i>My Work Schedule</h5>
    <?php if (empty($schedule)): ?>
      <p class="muted small mb-0">No upcoming events on your schedule right now.</p>
    <?php else: foreach ($schedule as $ev):
      $code = 'SW-' . date('Y', strtotime($ev['created_at'])) . '-' . str_pad($ev['id'], 4, '0', STR_PAD_LEFT);
      $stg = max(1, (int)$ev['track_stage']);
      $evId = (int)$ev['id'];
      $srvPassed = ($stg < 8) ? serving_time_passed($ev['event_date'], $ev['notes'] ?? '') : null;
      $dishes = [];
      $dq = $conn->query("SELECT m.name, m.category FROM booking_menu_items bm JOIN menu_items m ON bm.menu_item_id=m.id WHERE bm.booking_id=$evId ORDER BY m.category, m.name");
      if ($dq) while ($dr = $dq->fetch_assoc()) $dishes[] = $dr['name'] . ' (' . $dr['category'] . ')';
    ?>
      <div class="border-top py-3">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
          <div>
            <strong><?= $code ?> · <?= htmlspecialchars($ev['event_type']) ?></strong>
            <span class="badge text-bg-light border ms-1"><?= htmlspecialchars($ev['assigned_role'] ?: $staffRole) ?></span>
            <div class="small muted"><?= date('D, d M Y', strtotime($ev['event_date'])) ?> · <?= number_format((int)$ev['guest_count']) ?> guests · <?= htmlspecialchars($ev['pkg_name']) ?></div>
            <div class="small muted"><i class="bi bi-geo-alt me-1"></i><?= htmlspecialchars($ev['venue_address']) ?></div>
          </div>
          <div class="d-flex flex-wrap gap-1 align-items-center">
            <span class="badge text-bg-dark"><?= htmlspecialchars($stages[$stg][0] ?? 'Scheduled') ?></span>
            <?php if ($srvPassed): ?><span class="badge text-bg-danger"><i class="bi bi-exclamation-triangle-fill me-1"></i>Serving (<?= htmlspecialchars($srvPassed) ?>) Passed</span><?php endif; ?>
          </div>
        </div>
        <div class="mt-2 p-2 rounded bg-light border small">
          <strong><i class="bi bi-egg-fried me-1"></i>Kitchen Menu:</strong>
          <?= $dishes ? htmlspecialchars(implode(', ', $dishes)) : 'Standard package menu applies' ?>
          <?php if (!empty($ev['notes'])): ?>
            <div class="text-danger mt-1"><strong>Notes:</strong> <?= htmlspecialchars($ev['notes']) ?></div>
          <?php endif; ?>
        </div>
      </div>
    <?php endforeach; endif; ?>
  </div>
</div>
</body>
</html>
