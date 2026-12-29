<?php
$pageTitle = 'Bookings';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['booking_id'])) {
    if (!verify_csrf()) { flash('error', 'Session expired. Please refresh.'); header('Location: bookings.php'); exit; }
    $id      = (int)$_POST['booking_id'];
    $status  = trim($_POST['status'] ?? '');
    $payStat = trim($_POST['payment_status'] ?? '');
    $allowed = ['Pending','Confirmed','Completed','Cancelled'];
    $allowedPay = ['Pending','Advance Paid','Fully Paid'];
    if (!in_array($status,$allowed) || !in_array($payStat,$allowedPay)) {
        flash('error', 'Invalid booking or payment status.');
    } elseif ($status === 'Completed' && $payStat === 'Pending') {
        flash('error', 'Cannot mark a booking Completed while payment is still Pending.');
    } else {
        $bOld = $conn->query("SELECT * FROM bookings WHERE id=$id")->fetch_assoc();
        $s = $conn->prepare("UPDATE bookings SET status=?, payment_status=? WHERE id=?");
        $s->bind_param('ssi', $status, $payStat, $id);
        $s->execute();
        if ($status === 'Cancelled' && $bOld && $bOld['status'] !== 'Cancelled') {
            try { $conn->query("UPDATE delivery_tracking SET delivery_status='Cancelled', tracking_active=0 WHERE booking_id=$id"); } catch (Throwable $e) {}
            $paidAmt = booking_paid_total($conn, $bOld);
            if ($paidAmt > 0) {
                $refCode = 'REF' . strtoupper(bin2hex(random_bytes(4)));
                $rp = $conn->prepare("INSERT INTO payment_log (booking_id, amount, kind, method, reference, recorded_by) VALUES (?, ?, 'Refund', 'Original Method', ?, 'Admin')");
                $rp->bind_param('ids', $id, $paidAmt, $refCode);
                $rp->execute(); $rp->close();
                log_track($conn, $id, (int)$bOld['track_stage'], "Cancelled by Admin · Advance refund of ₹" . number_format($paidAmt, 2) . " initiated ($refCode).");
                flash('success', 'Booking cancelled and ₹' . number_format($paidAmt, 2) . ' refund logged.');
                header('Location: bookings.php'); exit;
            }
        }
        if ($status === 'Completed') {
            $conn->query("UPDATE bookings SET track_stage=9 WHERE id=$id");
        } elseif ($payStat !== 'Pending') {
            $conn->query("UPDATE bookings SET track_stage=GREATEST(track_stage, 2) WHERE id=$id");
        }
        flash('success','Booking updated.');
    }
    header('Location: bookings.php'); exit;
}

$filter = $_GET['status'] ?? 'All';
$search = trim($_GET['q'] ?? '');
$where  = [];
if ($filter !== 'All' && in_array($filter, ['Pending','Confirmed','Completed','Cancelled'])) {
    $where[] = "b.status='" . $conn->real_escape_string($filter) . "'";
}
if ($search !== '') {
    $qEsc = $conn->real_escape_string($search);
    $where[] = "(u.full_name LIKE '%$qEsc%' OR u.email LIKE '%$qEsc%' OR u.phone LIKE '%$qEsc%' OR b.venue_address LIKE '%$qEsc%' OR CONCAT('SW-',YEAR(b.created_at),'-',LPAD(b.id,4,'0')) LIKE '%$qEsc%')";
}
$sql = "SELECT b.*, u.full_name, u.email, u.phone, p.name AS pkg FROM bookings b
        JOIN users u ON b.user_id=u.id JOIN packages p ON b.package_id=p.id";
if (!empty($where)) $sql .= " WHERE " . implode(' AND ', $where);
$sql .= " ORDER BY b.created_at DESC";

if (($_GET['export'] ?? '') === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="swadista-bookings-' . date('Y-m-d') . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Booking Code','Customer','Email','Phone','Package','Event Type','Event Date','Guests','Total','Advance','Balance','Status','Payment Status']);
    $resCsv = $conn->query($sql);
    while ($row = $resCsv->fetch_assoc()) {
        fputcsv($out, [booking_code($row), $row['full_name'], $row['email'], $row['phone'], $row['pkg'], $row['event_type'], $row['event_date'], $row['guest_count'], $row['total_amount'], $row['advance_amount'], $row['balance_amount'], $row['status'], $row['payment_status']]);
    }
    fclose($out);
    exit;
}

$bookings = $conn->query($sql);

require_once __DIR__ . '/includes_header.php';
$s = flash('success');
$errMsg = flash('error');
?>
<?php if ($s): ?><div class="alert alert-success border-0 shadow-sm"><?= htmlspecialchars($s) ?></div><?php endif; ?>
<?php if ($errMsg): ?><div class="alert alert-danger border-0 shadow-sm"><?= htmlspecialchars($errMsg) ?></div><?php endif; ?>

<div class="d-flex gap-2 flex-wrap mb-3 align-items-center">
  <?php foreach (['All','Pending','Confirmed','Completed','Cancelled'] as $st): ?>
    <a href="bookings.php?status=<?= $st ?><?= $search !== '' ? '&q=' . urlencode($search) : '' ?>" class="btn btn-sm <?= $filter===$st ? 'btn-cf-primary' : 'btn-outline-secondary' ?>" style="border-radius:30px;"><?= $st ?></a>
  <?php endforeach; ?>
  <form method="GET" class="ms-auto d-flex gap-2 align-items-center">
    <input type="hidden" name="status" value="<?= htmlspecialchars($filter) ?>">
    <input type="text" name="q" class="form-control form-control-sm" placeholder="Search ID, name, phone..." value="<?= htmlspecialchars($search) ?>" style="width:210px;border-radius:20px;">
    <button class="btn btn-sm btn-outline-dark" aria-label="Search bookings" style="border-radius:20px;"><i class="bi bi-search"></i></button>
    <a href="bookings.php?status=<?= urlencode($filter) ?>&q=<?= urlencode($search) ?>&export=csv" class="btn btn-sm btn-outline-success" style="border-radius:20px;"><i class="bi bi-download me-1"></i>CSV</a>
  </form>
</div>

<div class="table-card">
  <div class="table-responsive">
    <table class="table">
      <thead>
        <tr><th>#</th><th>Customer</th><th>Package</th><th>Event Date</th><th>Guests</th><th>Total</th><th>Advance</th><th>Balance</th><th>Status</th><th>Payment</th><th>Update</th><th>Track</th></tr>
      </thead>
      <tbody>
      <?php if ($bookings->num_rows === 0): ?>
        <tr><td colspan="12" class="text-center py-4 muted">No bookings match this filter or search.</td></tr>
      <?php endif; ?>
      <?php while ($b=$bookings->fetch_assoc()): ?>
        <tr>
          <td style="white-space:nowrap;"><strong><?= booking_code($b) ?></strong></td>
          <td><?= htmlspecialchars($b['full_name']) ?><br><span class="muted" style="font-size:0.75rem;"><?= htmlspecialchars($b['email']) ?></span></td>
          <td><?= htmlspecialchars($b['pkg']) ?></td>
          <td><?= date('d M Y', strtotime($b['event_date'])) ?></td>
          <td><?= $b['guest_count'] ?></td>
          <td>₹<?= number_format($b['total_amount'],0) ?></td>
          <td style="color:#065F46;font-weight:600;">₹<?= number_format($b['advance_amount'],0) ?></td>
          <td>₹<?= number_format($b['balance_amount'],0) ?></td>
          <td><span class="<?= status_badge_class($b['status']) ?>"><?= $b['status'] ?></span></td>
          <td><?php $pc = match($b['payment_status']) {'Advance Paid'=>'pay-advance','Fully Paid'=>'pay-full',default=>'pay-pending'}; ?>
            <span class="<?= $pc ?>"><?= htmlspecialchars($b['payment_status']) ?></span></td>
          <td>
            <form method="POST" class="d-flex flex-column gap-1" style="min-width:150px;" onsubmit="if(this.status.value==='Cancelled') return confirm('Cancel this booking and log any advance refund?');">
              <?= csrf_field() ?>
              <input type="hidden" name="booking_id" value="<?= $b['id'] ?>">
              <select name="status" class="form-select form-select-sm">
                <?php foreach (['Pending','Confirmed','Completed','Cancelled'] as $st): ?>
                  <option <?= $b['status']===$st?'selected':'' ?>><?= $st ?></option>
                <?php endforeach; ?>
              </select>
              <select name="payment_status" class="form-select form-select-sm">
                <?php foreach (['Pending','Advance Paid','Fully Paid'] as $ps): ?>
                  <option <?= $b['payment_status']===$ps?'selected':'' ?>><?= $ps ?></option>
                <?php endforeach; ?>
              </select>
              <button type="submit" class="btn btn-sm btn-cf-primary" style="border-radius:8px;">Save</button>
            </form>
          </td>
          <td><a href="track.php?id=<?= $b['id'] ?>" class="btn btn-sm btn-outline-success" style="border-radius:8px;white-space:nowrap;"><i class="bi bi-signpost-split"></i> Order</a></td>
        </tr>
      <?php endwhile; ?>
      </tbody>
    </table>
  </div>
</div>

<?php require_once __DIR__ . '/includes_footer.php'; ?>
