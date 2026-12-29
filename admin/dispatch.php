<?php
$pageTitle = 'Dispatch Board';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'reminders') {
    if (!verify_csrf()) { flash('error', 'Session expired. Please refresh.'); header('Location: dispatch.php'); exit; }
    [$sent, $failed] = send_event_reminders($conn);
    flash($failed ? 'error' : 'success', "Reminders: $sent sent" . ($failed ? ", $failed failed (see SMS Log)" : '') . ($sent + $failed === 0 ? ', no events tomorrow needing a reminder.' : '.'));
    header('Location: dispatch.php'); exit;
}

require_once __DIR__ . '/includes_header.php';
$fs = flash('success'); $fe = flash('error');

$range = $_GET['range'] ?? '7';
$limit = in_array($range, ['0','7','30']) ? (int)$range : 7;
$stages = track_stages();

$sql = "SELECT b.*, u.full_name, u.phone, p.name AS pkg,
               (SELECT COUNT(*) FROM booking_staff s WHERE s.booking_id=b.id) AS crew_count
        FROM bookings b JOIN users u ON b.user_id=u.id JOIN packages p ON b.package_id=p.id
        WHERE b.status <> 'Cancelled' AND b.status <> 'Completed'
          AND b.event_date <= DATE_ADD(CURDATE(), INTERVAL $limit DAY)
        ORDER BY b.event_date ASC, b.id ASC";
$rows = [];
$r = $conn->query($sql);
while ($row = $r->fetch_assoc()) $rows[] = $row;

$today = array_filter($rows, fn($x) => days_to_event($x['event_date']) === 0);
$needCrew = array_filter($rows, fn($x) => $x['crew_count'] == 0 && days_to_event($x['event_date']) <= 2);
$balDue   = array_filter($rows, fn($x) => $x['payment_status'] !== 'Fully Paid' && days_to_event($x['event_date']) <= 1);
?>
<?php if (!empty($fs)): ?><div class="alert alert-success border-0 shadow-sm"><?= htmlspecialchars($fs) ?></div><?php endif; ?>
<?php if (!empty($fe)): ?><div class="alert alert-danger border-0 shadow-sm"><?= htmlspecialchars($fe) ?></div><?php endif; ?>
<div class="row g-3 mb-4">
  <div class="col-md-4"><div class="stat-card"><div class="stat-value"><?= count($today) ?></div><div class="stat-label"><i class="bi bi-lightning-charge-fill me-1"></i>Events Today</div></div></div>
  <div class="col-md-4"><div class="stat-card"><div class="stat-value"><?= count($needCrew) ?></div><div class="stat-label"><i class="bi bi-person-exclamation me-1"></i>Need Crew (≤ 2 days)</div></div></div>
  <div class="col-md-4"><div class="stat-card"><div class="stat-value"><?= count($balDue) ?></div><div class="stat-label"><i class="bi bi-cash-coin me-1"></i>Payment Pending (≤ 1 day)</div></div></div>
</div>

<div class="d-flex gap-2 flex-wrap mb-3 align-items-center">
  <?php foreach (['0' => 'Today & overdue', '7' => 'Next 7 days', '30' => 'Next 30 days'] as $k => $lbl): ?>
    <a href="dispatch.php?range=<?= $k ?>" class="btn btn-sm <?= (string)$limit === (string)$k ? 'btn-cf-primary' : 'btn-outline-secondary' ?>" style="border-radius:30px;"><?= $lbl ?></a>
  <?php endforeach; ?>
  <form method="POST" class="ms-auto" onsubmit="return confirm('Send tomorrow\'s event reminders by SMS now?');">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="reminders">
    <button class="btn btn-sm btn-outline-success" style="border-radius:30px;"><i class="bi bi-bell me-1"></i>Send tomorrow's reminders</button>
  </form>
</div>

<?php
$activeGps = [];
try {
    $gq = $conn->query(
        "SELECT dt.*, b.event_date, b.venue_address, b.created_at AS b_created, cd.full_name AS driver_name
         FROM delivery_tracking dt
         JOIN bookings b ON dt.booking_id=b.id
         LEFT JOIN crew_directory cd ON dt.driver_id=cd.id
         WHERE b.status<>'Cancelled' AND dt.delivery_status IN ('Assigned','Dispatched','On the Way','Paused','Arrived')
         ORDER BY dt.last_update_at DESC, dt.id DESC"
    );
    if ($gq) while ($row = $gq->fetch_assoc()) $activeGps[] = $row;
} catch (Throwable $e) {}
?>
<?php if (!empty($activeGps)): ?>
<div class="table-card mb-4">
  <h6 class="mb-3"><i class="bi bi-broadcast text-success me-2"></i>Active Live GPS Deliveries</h6>
  <div class="table-responsive">
    <table class="table table-sm align-middle mb-0">
      <thead><tr><th>Order</th><th>Driver</th><th>Vehicle</th><th>Status</th><th>Last GPS</th><th>Connectivity</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($activeGps as $ag):
        $sec = $ag['last_update_at'] ? (time() - strtotime($ag['last_update_at'])) : null;
        if ($ag['delivery_status'] === 'Paused') $connBadge = '<span class="badge text-bg-secondary">Paused</span>';
        elseif ($ag['delivery_status'] === 'Arrived') $connBadge = '<span class="badge text-bg-primary">Arrived</span>';
        elseif ($sec === null) $connBadge = '<span class="badge text-bg-light border text-dark">Waiting</span>';
        elseif ($sec <= 45) $connBadge = '<span class="badge text-bg-success">Live</span>';
        elseif ($sec <= 180) $connBadge = '<span class="badge text-bg-warning">Delayed</span>';
        else $connBadge = '<span class="badge text-bg-danger">Disconnected</span>';
      ?>
        <tr>
          <td style="white-space:nowrap;"><strong>SW-<?= date('Y', strtotime($ag['b_created'])) ?>-<?= str_pad($ag['booking_id'], 4, '0', STR_PAD_LEFT) ?></strong></td>
          <td class="small"><?= htmlspecialchars($ag['driver_name'] ?: '—') ?></td>
          <td class="small"><?= htmlspecialchars($ag['vehicle_no'] ?: '—') ?></td>
          <td><span class="badge text-bg-dark"><?= htmlspecialchars($ag['delivery_status']) ?></span></td>
          <td class="small muted"><?= $ag['last_update_at'] ? date('h:i:s A', strtotime($ag['last_update_at'])) : '—' ?></td>
          <td><?= $connBadge ?></td>
          <td><a href="delivery_map.php?id=<?= (int)$ag['booking_id'] ?>" class="btn btn-sm btn-outline-success" style="border-radius:20px;">Live Map</a></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>
<?php endif; ?>

<div class="table-card">
  <?php if (!$rows): ?>
    <p class="muted mb-0">Nothing to dispatch in this window.</p>
  <?php else: ?>
  <div class="table-responsive">
    <table class="table align-middle">
      <thead><tr><th>Order</th><th>When</th><th>Customer</th><th>Venue</th><th>Guests</th><th>Stage</th><th>Crew</th><th>Payment</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($rows as $b):
        $d = days_to_event($b['event_date']); $sg = effective_stage($b);
        $when = $d < 0 ? '<span class="badge text-bg-danger">' . abs($d) . 'd overdue</span>'
              : ($d === 0 ? '<span class="badge text-bg-warning">TODAY</span>' : ($d === 1 ? '<span class="badge text-bg-info">Tomorrow</span>' : "in $d days"));
        $pc = match($b['payment_status']) {'Advance Paid'=>'pay-advance','Fully Paid'=>'pay-full',default=>'pay-pending'};
      ?>
        <tr>
          <td><strong><?= booking_code($b) ?></strong><br><span class="muted small"><?= htmlspecialchars($b['event_type']) ?></span></td>
          <td><?= $when ?><br><span class="muted small"><?= date('d M Y', strtotime($b['event_date'])) ?></span></td>
          <td><?= htmlspecialchars($b['full_name']) ?><br><span class="muted small"><?= htmlspecialchars($b['phone']) ?></span></td>
          <td style="max-width:230px;"><span class="small"><?= htmlspecialchars(strlen($b['venue_address'] ?? '') > 70 ? substr($b['venue_address'], 0, 70) . '…' : ($b['venue_address'] ?? '')) ?></span>
            <?php if ($b['venue_address']): ?><a href="<?= htmlspecialchars(maps_link($b['venue_address'])) ?>" target="_blank" rel="noopener" class="ms-1" title="Open map"><i class="bi bi-geo-alt-fill"></i></a><?php endif; ?></td>
          <td><?= $b['guest_count'] ?></td>
          <td><span class="badge text-bg-light border"><?= $sg ?>/9</span><br><span class="small"><?= $stages[$sg][0] ?></span></td>
          <td><?= $b['crew_count'] > 0 ? '<span class="badge text-bg-success">' . $b['crew_count'] . ' assigned</span>' : '<span class="badge text-bg-danger">None</span>' ?></td>
          <td><span class="<?= $pc ?>"><?= htmlspecialchars($b['payment_status']) ?></span></td>
          <td><a href="track.php?id=<?= $b['id'] ?>" class="btn btn-sm btn-cf-primary" style="border-radius:8px;white-space:nowrap;">Manage <i class="bi bi-arrow-right"></i></a></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>
</div>
<?php require_once __DIR__ . '/includes_footer.php'; ?>
