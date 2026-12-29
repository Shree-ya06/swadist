<?php
$pageTitle = 'Order Control';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_admin();

$id = (int)($_GET['id'] ?? $_POST['booking_id'] ?? 0);
$self = 'track.php?id=' . $id;

/* ───────────── POST actions ───────────── */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $id > 0) {
    if (!verify_csrf()) { flash('error', 'Session expired. Please refresh and try again.'); header('Location: ' . $self); exit; }
    $action = $_POST['action'] ?? '';

    if ($action === 'stage') {
        $stage = max(1, min(9, (int)($_POST['stage'] ?? 1)));
        $note  = trim($_POST['note'] ?? '');
        $bRow  = $conn->query("SELECT * FROM bookings WHERE id=$id")->fetch_assoc();
        $prev  = (int)($bRow['track_stage'] ?? 1);
        $crewCnt = (int)$conn->query("SELECT COUNT(*) c FROM booking_staff WHERE booking_id=$id")->fetch_assoc()['c'];
        $paidNow = booking_paid_total($conn, $bRow);
        $dueNow  = max(0, (float)$bRow['total_amount'] - $paidNow);
        $daysLeft = days_to_event($bRow['event_date']);
        $evDateFmt = date('d M Y', strtotime($bRow['event_date']));

        $delRow = null;
        try { $delRow = $conn->query("SELECT delivery_status FROM delivery_tracking WHERE booking_id=$id LIMIT 1")->fetch_assoc(); } catch (Throwable $e) {}
        $delSt = $delRow['delivery_status'] ?? null;

        $stageErr = null;
        if (($bRow['status'] ?? '') === 'Cancelled') {
            $stageErr = 'Cannot update stages for a cancelled booking.';
        } elseif ($stage === $prev && $note === '') {
            $stageErr = 'Order is already at Stage ' . $stage . ' (' . track_stages()[$stage][0] . '). Add a note or select a new stage.';
        } elseif ($stage >= 2 && ($bRow['payment_status'] ?? 'Pending') === 'Pending') {
            $stageErr = 'Advance payment (30%) must be recorded before moving past Stage 1.';
        } elseif ($stage === 4 && $daysLeft > 1) {
            $stageErr = "Cannot start Kitchen Preparation yet — event is in $daysLeft days ($evDateFmt). Kitchen prep opens 1 day before or on Event Day.";
        } elseif ($stage >= 5 && $daysLeft > 0) {
            $whenTxt = ($daysLeft === 1) ? 'tomorrow' : "in $daysLeft days";
            $stageErr = "Cannot move to '" . track_stages()[$stage][0] . "' before Event Day — event is $whenTxt ($evDateFmt).";
        } elseif ($stage === 5 && $prev < 5 && $daysLeft < 0) {
            $stageErr = "Cannot dispatch — Event Day ($evDateFmt) has already passed. Cancel or reschedule this booking.";
        } elseif ($stage >= 4 && $crewCnt === 0) {
            $stageErr = 'Assign at least 1 crew member (Head Chef / Captain) before starting Kitchen Preparation.';
        } elseif ($stage >= 5 && (trim($bRow['vehicle_no'] ?? '') === '' || trim($bRow['eta_text'] ?? '') === '')) {
            $stageErr = 'Save Vehicle No. and ETA before marking Dispatched to Venue.';
        } elseif ($stage === 6 && $delSt && !in_array($delSt, ['Arrived', 'Completed', 'Cancelled'])) {
            $stageErr = "Driver has not marked 'Arrived at Venue' in the Driver Console yet (current GPS status: $delSt).";
        } elseif ($stage >= 7 && $delSt && !in_array($delSt, ['Completed', 'Cancelled'])) {
            $stageErr = "Driver has not confirmed delivery completion in the Driver Console yet (current GPS status: $delSt).";
        } elseif ($stage === 9 && ($bRow['payment_status'] ?? '') !== 'Fully Paid' && $dueNow > 0) {
            $stageErr = 'Record the remaining Balance payment (₹' . number_format($dueNow, 2) . ') before marking Event Completed.';
        } elseif ($stage < $prev && $note === '') {
            $stageErr = 'Please enter a reason note when moving a stage backwards.';
        }

        if ($stageErr) {
            flash('error', $stageErr);
        } else {
            $u = $conn->prepare("UPDATE bookings SET track_stage=? WHERE id=?");
            $u->bind_param('ii', $stage, $id); $u->execute();
            log_track($conn, $id, $stage, $note);

            if ($stage === 9)      $conn->query("UPDATE bookings SET status='Completed' WHERE id=$id AND status<>'Cancelled'");
            elseif ($stage >= 3)   $conn->query("UPDATE bookings SET status='Confirmed' WHERE id=$id AND status IN ('Pending','Completed')");
            else                   $conn->query("UPDATE bookings SET status='Pending' WHERE id=$id AND status='Completed'");
            $smsNote = '';
            $smsKeys = [5 => 'dispatched', 6 => 'reached', 9 => 'completed'];
            if ($stage !== $prev && isset($smsKeys[$stage])) {
                $smsNote = ' · ' . sms_status_text(sms_booking_event($conn, $id, $smsKeys[$stage]));
            } elseif ($stage !== $prev && function_exists('mail_is_configured') && mail_is_configured()) {
                $uInfo = $conn->query("SELECT u.full_name, u.email, b.event_type, b.event_date, b.created_at, b.id FROM bookings b JOIN users u ON b.user_id=u.id WHERE b.id=$id")->fetch_assoc();
                if ($uInfo && !empty($uInfo['email'])) {
                    $sgTitle = track_stages()[$stage][0];
                    $sgDesc  = track_stages()[$stage][2];
                    $bCode   = booking_code($uInfo);
                    $msgHtml = "Your order stage is now <strong>$stage/9: " . htmlspecialchars($sgTitle) . "</strong>.<br><br>" . htmlspecialchars($sgDesc) . ($note !== '' ? "<br><br><strong>Team Note:</strong> " . htmlspecialchars($note) : '');
                    try { sw_send_booking_email($uInfo['email'], $uInfo['full_name'], "Order Update ($sgTitle) · $bCode", $sgTitle, $msgHtml, $bCode); } catch (Throwable $e) {}
                }
            }
            flash('success', 'Stage updated: ' . track_stages()[$stage][0] . $smsNote);
        }
    }

    if ($action === 'vehicle') {
        $v = strtoupper(trim($_POST['vehicle_no'] ?? '')); $e = trim($_POST['eta_text'] ?? '');
        $bEv = $conn->query("SELECT event_date FROM bookings WHERE id=$id")->fetch_assoc()['event_date'] ?? '';
        $vConflict = $conn->prepare("SELECT id FROM bookings WHERE event_date=? AND vehicle_no=? AND id<>? AND status<>'Cancelled' LIMIT 1");
        $vConflict->bind_param('ssi', $bEv, $v, $id);
        $vConflict->execute();
        $hasConflict = $vConflict->get_result()->num_rows > 0;
        $vConflict->close();

        if ($v === '' || !preg_match('/^[A-Z]{2}[ -]?\d{1,2}[ -]?[A-Z]{0,3}[ -]?\d{1,4}$/', $v)) {
            flash('error', 'Enter a valid vehicle registration number (e.g. KA 19 AB 1234).');
        } elseif ($e === '' || mb_strlen($e) > 60) {
            flash('error', 'Please enter a valid ETA (under 60 characters).');
        } elseif ($hasConflict) {
            flash('error', "Conflict: Vehicle $v is already assigned to another active event on $bEv.");
        } else {
            $u = $conn->prepare("UPDATE bookings SET vehicle_no=?, eta_text=? WHERE id=?");
            $u->bind_param('ssi', $v, $e, $id); $u->execute();
            flash('success', 'Vehicle & ETA saved.');
        }
    }

    if ($action === 'assign_gps') {
        $drvId = (int)($_POST['driver_id'] ?? 0);
        $vehId = (int)($_POST['vehicle_id'] ?? 0);
        $dep   = trim($_POST['scheduled_departure'] ?? '');
        $bRow  = $conn->query("SELECT * FROM bookings WHERE id=$id")->fetch_assoc();
        if (!$bRow || $bRow['status'] === 'Cancelled' || $bRow['payment_status'] === 'Pending') {
            flash('error', 'Only confirmed/advance-paid bookings can be assigned for live GPS dispatch.');
        } else {
            $drv = $conn->query("SELECT * FROM crew_directory WHERE id=$drvId AND is_available=1")->fetch_assoc();
            $veh = $conn->query("SELECT * FROM vehicles WHERE id=$vehId AND is_available=1")->fetch_assoc();
            if (!$drv || !$veh) {
                flash('error', 'Please select an available driver and vehicle from Capacity & Fleet.');
            } else {
                $evDate = $bRow['event_date'];
                $dConf = $conn->query("SELECT dt.booking_id FROM delivery_tracking dt JOIN bookings b ON dt.booking_id=b.id WHERE dt.driver_id=$drvId AND b.event_date='$evDate' AND dt.booking_id<>$id AND dt.delivery_status NOT IN ('Completed','Cancelled') LIMIT 1")->num_rows;
                $vConf = $conn->query("SELECT dt.booking_id FROM delivery_tracking dt JOIN bookings b ON dt.booking_id=b.id WHERE dt.vehicle_id=$vehId AND b.event_date='$evDate' AND dt.booking_id<>$id AND dt.delivery_status NOT IN ('Completed','Cancelled') LIMIT 1")->num_rows;
                if ($dConf > 0) {
                    flash('error', "Conflict: Driver {$drv['full_name']} is already assigned to another delivery on $evDate.");
                } elseif ($vConf > 0) {
                    flash('error', "Conflict: Vehicle {$veh['reg_no']} is already assigned to another delivery on $evDate.");
                } else {
                    $depVal = $dep !== '' ? date('Y-m-d H:i:s', strtotime($dep)) : null;
                    $st = $conn->prepare("INSERT INTO delivery_tracking (booking_id, driver_id, vehicle_id, vehicle_no, scheduled_departure, delivery_status) VALUES (?,?,?,?,?,'Assigned') ON DUPLICATE KEY UPDATE driver_id=VALUES(driver_id), vehicle_id=VALUES(vehicle_id), vehicle_no=VALUES(vehicle_no), scheduled_departure=VALUES(scheduled_departure)");
                    $st->bind_param('iiiss', $id, $drvId, $vehId, $veh['reg_no'], $depVal);
                    $st->execute();
                    $st->close();
                    $conn->query("UPDATE bookings SET vehicle_no='" . $conn->real_escape_string($veh['reg_no']) . "' WHERE id=$id");
                    flash('success', "Live GPS delivery assigned to {$drv['full_name']} ({$veh['reg_no']}).");
                }
            }
        }
    }

    if ($action === 'reject_booking') {
        $rej = trim($_POST['rejection_reason'] ?? '');
        if (mb_strlen($rej) < 5 || mb_strlen($rej) > 250) {
            flash('error', 'Provide a rejection reason (5–250 characters).');
        } else {
            $bRow = $conn->query("SELECT b.*, u.full_name, u.email FROM bookings b JOIN users u ON b.user_id=u.id WHERE b.id=$id")->fetch_assoc();
            $paidBefore = $bRow ? booking_paid_total($conn, $bRow) : 0;
            $conn->begin_transaction();
            try {
                $u = $conn->prepare("UPDATE bookings SET status='Cancelled', rejection_reason=? WHERE id=?");
                $u->bind_param('si', $rej, $id); $u->execute();
                try { $conn->query("UPDATE delivery_tracking SET delivery_status='Cancelled', tracking_active=0 WHERE booking_id=$id"); } catch (Throwable $e) {}
                $refMsg = '';
                if ($paidBefore > 0) {
                    $refCode = 'REF' . strtoupper(bin2hex(random_bytes(4)));
                    $rp = $conn->prepare("INSERT INTO payment_log (booking_id, amount, kind, method, reference, recorded_by) VALUES (?, ?, 'Refund', 'Original Method', ?, 'Admin')");
                    $rp->bind_param('ids', $id, $paidBefore, $refCode);
                    $rp->execute(); $rp->close();
                    $refMsg = ' · Full advance refund of ₹' . number_format($paidBefore, 2) . " logged ($refCode).";
                }
                log_track($conn, $id, 1, "Rejected by Swadista Admin: $rej" . $refMsg);
                $conn->commit();
            } catch (Throwable $ex) {
                $conn->rollback(); throw $ex;
            }
            if ($bRow && !empty($bRow['email']) && function_exists('mail_is_configured') && mail_is_configured()) {
                $bCode = booking_code($bRow);
                $msgHtml = "Your booking <strong>$bCode</strong> was cancelled by our team.<br><strong>Reason:</strong> " . htmlspecialchars($rej)
                         . ($paidBefore > 0 ? "<br><br>A full refund of <strong>₹" . number_format($paidBefore, 2) . "</strong> has been initiated and will reflect in 3–5 business days." : '');
                try { sw_send_booking_email($bRow['email'], $bRow['full_name'], "Booking Cancelled & Refund · $bCode", "Booking Cancelled", $msgHtml, $bCode); } catch (Throwable $e) {}
            }
            flash('success', 'Booking rejected' . ($paidBefore > 0 ? ' and ₹' . number_format($paidBefore, 2) . ' advance refund logged.' : '.'));
        }
    }

    if ($action === 'add_staff') {
        $name = preg_replace('/\s+/u', ' ', trim($_POST['staff_name'] ?? '')); $role = $_POST['role'] ?? 'Server'; $ph = preg_replace('/\D/', '', $_POST['phone'] ?? '');
        $roles = ['Head Chef','Captain','Server','Driver','Helper'];
        if (mb_strlen($name) < 2 || mb_strlen($name) > 100 || !preg_match('/^[\p{L}][\p{L}\p{M} .\'-]*$/u', $name)) {
            flash('error', 'Staff name must be 2–100 letters.');
        } elseif (!in_array($role, $roles)) {
            flash('error', 'Please select a valid crew role.');
        } elseif ($ph !== '' && !preg_match('/^[6-9]\d{9}$/', $ph)) {
            flash('error', 'Staff phone must be a valid 10-digit Indian mobile number.');
        } else {
            $u = $conn->prepare("INSERT INTO booking_staff (booking_id, staff_name, role, phone) VALUES (?,?,?,?)");
            $u->bind_param('isss', $id, $name, $role, $ph); $u->execute();
            flash('success', "$name added to the crew.");
        }
    }

    if ($action === 'del_staff') {
        $sid = (int)($_POST['staff_id'] ?? 0);
        $u = $conn->prepare("DELETE FROM booking_staff WHERE id=? AND booking_id=?");
        $u->bind_param('ii', $sid, $id); $u->execute();
        flash('success', 'Crew member removed.');
    }

    if ($action === 'payment') {
        $kind   = $_POST['kind'] ?? 'Advance';
        $amount = (float)($_POST['amount'] ?? 0);
        $method = trim($_POST['method'] ?? '');
        $ref    = trim($_POST['reference'] ?? '');
        $bPay   = $conn->query("SELECT * FROM bookings WHERE id=$id")->fetch_assoc();
        $paidNow= $bPay ? booking_paid_total($conn, $bPay) : 0;
        $dueNow = $bPay ? max(0, (float)$bPay['total_amount'] - $paidNow) : 0;

        if (!in_array($kind, ['Advance','Balance','Refund']) || $amount <= 0) {
            flash('error', 'Enter a valid payment amount greater than ₹0.');
        } elseif ($kind !== 'Refund' && $amount > $dueNow + 0.01) {
            flash('error', 'Payment amount (₹' . number_format($amount, 2) . ') exceeds the remaining balance due (₹' . number_format($dueNow, 2) . ').');
        } elseif ($kind === 'Refund' && $amount > $paidNow + 0.01) {
            flash('error', 'Refund amount cannot exceed total paid (₹' . number_format($paidNow, 2) . ').');
        } else {
            $u = $conn->prepare("INSERT INTO payment_log (booking_id, amount, kind, method, reference, recorded_by) VALUES (?,?,?,?,?,'Admin')");
            $u->bind_param('idsss', $id, $amount, $kind, $method, $ref); $u->execute();
            if ($kind === 'Advance') $conn->query("UPDATE bookings SET payment_status='Advance Paid', track_stage=GREATEST(track_stage,2), status=IF(status='Pending','Confirmed',status) WHERE id=$id AND payment_status='Pending'");
            if ($kind === 'Balance') $conn->query("UPDATE bookings SET payment_status='Fully Paid' WHERE id=$id");
            $smsNote = '';
            if ($kind !== 'Refund') $smsNote = ' · ' . sms_status_text(sms_booking_event($conn, $id, 'payment_received', ['amount' => $amount]));
            flash('success', "$kind payment of ₹" . number_format($amount, 2) . ' recorded.' . $smsNote);
        }
    }

    if ($action === 'add_task') {
        $title = trim($_POST['task_title'] ?? '');
        $phase = $_POST['phase'] ?? 'Preparation';
        $stId  = !empty($_POST['staff_id']) ? (int)$_POST['staff_id'] : null;
        if (mb_strlen($title) < 2 || mb_strlen($title) > 150) {
            flash('error', 'Task title must be 2–150 characters.');
        } elseif (!in_array($phase, ['Preparation','Packing','Dispatch','Venue Setup','Service'])) {
            flash('error', 'Invalid event phase.');
        } else {
            $u = $conn->prepare("INSERT INTO event_tasks (booking_id, staff_id, task_title, phase) VALUES (?,?,?,?)");
            $u->bind_param('iiss', $id, $stId, $title, $phase);
            $u->execute(); $u->close();
            flash('success', 'Event checklist task added.');
        }
    }

    if ($action === 'seed_tasks') {
        $chkT = (int)($conn->query("SELECT COUNT(*) c FROM event_tasks WHERE booking_id=$id")->fetch_assoc()['c'] ?? 0);
        if ($chkT > 0) {
            flash('error', 'Checklist already has tasks for this event.');
        } else {
            $defs = [
                ['Preparation', 'Verify ingredients & start kitchen prep'],
                ['Packing',     'Pack hot cambros, cutlery & serving bowls'],
                ['Dispatch',    'Load vehicle & verify route/venue contact'],
                ['Venue Setup', 'Arrange buffet tables, chafing dishes & counters'],
                ['Service',     'Manage serving & post-event cleanup'],
            ];
            $u = $conn->prepare("INSERT INTO event_tasks (booking_id, task_title, phase) VALUES (?,?,?)");
            foreach ($defs as [$ph, $ttl]) { $u->bind_param('iss', $id, $ttl, $ph); $u->execute(); }
            $u->close();
            flash('success', 'Standard 5-step catering checklist loaded.');
        }
    }

    if ($action === 'toggle_task_admin') {
        $tid = (int)($_POST['task_id'] ?? 0);
        $stV = $_POST['status'] ?? 'Pending';
        if (in_array($stV, ['Pending','In Progress','Completed'])) {
            $u = $conn->prepare("UPDATE event_tasks SET status=?, updated_by='Admin' WHERE id=? AND booking_id=?");
            $u->bind_param('sii', $stV, $tid, $id);
            $u->execute(); $u->close();
            flash('success', 'Checklist task updated.');
        }
    }

    header('Location: ' . $self); exit;
}

/* ───────────── load booking ───────────── */
$st = $conn->prepare(
    "SELECT b.*, u.full_name, u.email, u.phone, p.name AS pkg FROM bookings b
     JOIN users u ON b.user_id=u.id JOIN packages p ON b.package_id=p.id WHERE b.id=?"
);
$st->bind_param('i', $id); $st->execute();
$b = $st->get_result()->fetch_assoc();
if (!$b) { flash('error', 'Booking not found.'); header('Location: bookings.php'); exit; }

$stages = track_stages();
$stage  = effective_stage($b);
$code   = booking_code($b);
$days   = days_to_event($b['event_date']);

$crew = $conn->query("SELECT * FROM booking_staff WHERE booking_id=$id ORDER BY FIELD(role,'Head Chef','Captain','Driver','Server','Helper'), staff_name");
$pays = $conn->query("SELECT * FROM payment_log WHERE booking_id=$id ORDER BY paid_at DESC, id DESC");
$hist = $conn->query("SELECT * FROM booking_track WHERE booking_id=$id ORDER BY created_at DESC, id DESC LIMIT 12");
$items= $conn->query("SELECT m.name, m.category FROM booking_menu_items bm JOIN menu_items m ON bm.menu_item_id=m.id WHERE bm.booking_id=$id ORDER BY m.category, m.name");

$paid = (float)$conn->query("SELECT COALESCE(SUM(CASE WHEN kind='Refund' THEN -amount ELSE amount END),0) s FROM payment_log WHERE booking_id=$id")->fetch_assoc()['s'];
if ($paid == 0) { if ($b['payment_status']==='Advance Paid') $paid=(float)$b['advance_amount']; if ($b['payment_status']==='Fully Paid') $paid=(float)$b['total_amount']; }
$due = max(0, (float)$b['total_amount'] - $paid);

require_once __DIR__ . '/includes_header.php';
$s = flash('success'); $e = flash('error');
?>
<?php if ($s): ?><div class="alert alert-success border-0 shadow-sm"><?= htmlspecialchars($s) ?></div><?php endif; ?>
<?php if ($e): ?><div class="alert alert-danger border-0 shadow-sm"><?= htmlspecialchars($e) ?></div><?php endif; ?>
<?php $srvOverdue = ($b['status'] !== 'Cancelled' && $stage < 8) ? serving_time_passed($b['event_date'], $b['notes'] ?? '') : null; ?>
<?php if ($srvOverdue): ?>
<div class="alert alert-warning border-0 shadow-sm">
  <i class="bi bi-clock-history me-2"></i><strong>Serving Time Overdue (<?= htmlspecialchars($srvOverdue) ?>):</strong> This order is still at <strong><?= htmlspecialchars($stages[$stage][0]) ?></strong>. Update dispatch/serving or cancel if the event did not proceed.
</div>
<?php endif; ?>

<div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-4">
  <div>
    <a href="dispatch.php" class="small text-decoration-none"><i class="bi bi-arrow-left"></i> Dispatch Board</a>
    <h4 class="mt-1 mb-1" style="font-family:Inter,sans-serif;font-weight:800;"><?= $code ?> · <?= htmlspecialchars($b['event_type']) ?></h4>
    <div class="muted small">
      <?= htmlspecialchars($b['full_name']) ?> · <?= htmlspecialchars($b['phone']) ?> ·
      <?= date('D, d M Y', strtotime($b['event_date'])) ?> (<?= $days > 0 ? "in $days days" : ($days === 0 ? 'TODAY' : abs($days) . ' days ago') ?>) ·
      <?= $b['guest_count'] ?> guests · <?= htmlspecialchars($b['pkg']) ?>
    </div>
  </div>
  <div class="d-flex gap-2">
    <a href="print_sheet.php?id=<?= $id ?>" target="_blank" class="btn btn-sm btn-outline-dark" style="border-radius:8px;"><i class="bi bi-printer me-1"></i>Print Kitchen &amp; Run Sheet</a>
  </div>
</div>

<div class="row g-4">
  <!-- LEFT -->
  <div class="col-lg-7">

    <!-- stage control -->
    <?php
      $hasAdv = ($b['payment_status'] !== 'Pending');
      $hasCrew = ($crew->num_rows > 0);
      $hasVeh = (trim($b['vehicle_no'] ?? '') !== '' && trim($b['eta_text'] ?? '') !== '');
      $isFullPaid = ($b['payment_status'] === 'Fully Paid' || $due <= 0);
    ?>
    <div class="table-card mb-4">
      <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <h6 class="mb-0"><i class="bi bi-signpost-split me-2"></i>Pin-to-Pin Order Control</h6>
        <div class="d-flex flex-wrap gap-2" style="font-size:.75rem;">
          <span class="badge <?= $hasAdv ? 'text-bg-success' : 'text-bg-danger' ?>"><?= $hasAdv ? '✓' : '✗' ?> Advance</span>
          <span class="badge <?= $hasCrew ? 'text-bg-success' : 'text-bg-warning' ?>"><?= $hasCrew ? '✓' : '!' ?> Crew (Stage 4+)</span>
          <span class="badge <?= $hasVeh ? 'text-bg-success' : 'text-bg-warning' ?>"><?= $hasVeh ? '✓' : '!' ?> Vehicle &amp; ETA (Stage 5+)</span>
          <span class="badge <?= $isFullPaid ? 'text-bg-success' : 'text-bg-secondary' ?>"><?= $isFullPaid ? '✓' : '•' ?> Fully Paid (Stage 9)</span>
        </div>
      </div>
      <div class="d-flex flex-wrap gap-1 mb-3">
        <?php foreach ($stages as $n => $sg): ?>
          <span class="badge <?= $n < $stage ? 'text-bg-success' : ($n === $stage ? 'text-bg-warning' : 'text-bg-light border') ?>" style="font-weight:600;padding:7px 10px;"><?= $n ?>. <?= $sg[0] ?></span>
        <?php endforeach; ?>
      </div>
      <?php
        $delStCur = $curDel['delivery_status'] ?? null;
        $isCancelledOrd = ($b['status'] === 'Cancelled');
      ?>
      <?php if ($isCancelledOrd): ?>
        <div class="alert alert-danger border-0 mb-3"><i class="bi bi-x-circle-fill me-2"></i>This booking is <strong>Cancelled</strong>. Stage updates are locked.</div>
      <?php elseif ($stage === 9): ?>
        <div class="alert alert-success border-0 mb-3 d-flex align-items-center justify-content-between">
          <span><i class="bi bi-patch-check-fill me-2"></i><strong>Order Completed (9/9)</strong> — All catering stages &amp; payments are finished.</span>
          <a href="invoice.php?id=<?= $id ?>" target="_blank" class="btn btn-sm btn-success" style="border-radius:20px;display:none;"></a>
        </div>
      <?php endif; ?>
      <form method="POST" class="row g-2" data-validate="inline" novalidate>
        <?= csrf_field() ?>
        <input type="hidden" name="booking_id" value="<?= $id ?>"><input type="hidden" name="action" value="stage">
        <div class="col-md-5">
          <select name="stage" class="form-select" <?= $isCancelledOrd ? 'disabled' : '' ?>>
            <?php foreach ($stages as $n => $sg):
              $lockedByDate = ($n === 4 && $days > 1) || ($n >= 5 && $days > 0) || ($n === 5 && $stage < 5 && $days < 0);
              $lockedByPrep = (!$hasAdv && $n >= 2) || (!$hasCrew && $n >= 4) || (!$hasVeh && $n >= 5) || ($n === 9 && !$isFullPaid);
              $lockedByDrv  = ($delStCur && !in_array($delStCur, ['Cancelled'])) && (($n === 6 && !in_array($delStCur, ['Arrived','Completed'])) || ($n >= 7 && $delStCur !== 'Completed'));
              $isOptLocked  = $lockedByDate || $lockedByPrep || $lockedByDrv;
              $lockNote = ($n === 4 && $days > 1) ? ' (Opens 1d before)'
                        : (($n >= 5 && $days > 0) ? ' (Event day only)'
                        : (($n === 5 && $stage < 5 && $days < 0) ? ' (Event day passed)'
                        : ((!$hasAdv && $n >= 2) ? ' (Pay Advance first)'
                        : ((!$hasCrew && $n >= 4) ? ' (Assign Crew first)'
                        : ((!$hasVeh && $n >= 5) ? ' (Save Vehicle & ETA)'
                        : ($lockedByDrv ? ' (Wait for Driver GPS)'
                        : (($n === 9 && !$isFullPaid) ? ' (Settle Balance first)' : '')))))));
            ?>
              <option value="<?= $n ?>" <?= $n === min(9, $stage + 1) ? 'selected' : '' ?> <?= $isOptLocked ? 'disabled' : '' ?>><?= $n ?>. <?= $sg[0] . $lockNote ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-md-7"><input name="note" data-rules="max:250" class="form-control" maxlength="250" placeholder="Note shown to customer (optional), e.g. Chef Ravi started the biryani" <?= $isCancelledOrd ? 'disabled' : '' ?>></div>
        <?php if (!$isCancelledOrd): ?>
        <div class="col-12 d-flex flex-wrap gap-2">
          <button class="btn btn-cf-primary" style="border-radius:8px;" <?= $stage === 9 ? 'title="Add an optional customer note"' : '' ?>><i class="bi bi-check2-circle me-1"></i>Update &amp; notify customer view</button>
          <?php if ($stage < 9): $nxt = $stage + 1;
            $nxtLocked = ($nxt === 4 && $days > 1) || ($nxt >= 5 && $days > 0) || ($nxt === 5 && $days < 0)
                      || (!$hasAdv && $nxt >= 2) || (!$hasCrew && $nxt >= 4) || (!$hasVeh && $nxt >= 5)
                      || ($nxt === 9 && !$isFullPaid)
                      || ($delStCur && !in_array($delStCur, ['Cancelled']) && (($nxt === 6 && !in_array($delStCur, ['Arrived','Completed'])) || ($nxt >= 7 && $delStCur !== 'Completed')));
          ?>
            <button type="submit" name="stage" value="<?= $nxt ?>" class="btn <?= $nxtLocked ? 'btn-outline-secondary' : 'btn-outline-success' ?>" style="border-radius:8px;" <?= $nxtLocked ? 'disabled title="Complete prerequisite step first"' : '' ?>>
              <i class="bi <?= $nxtLocked ? 'bi-lock-fill' : 'bi-fast-forward-fill' ?> me-1"></i><?= $nxtLocked ? "Locked: $nxt. {$stages[$nxt][0]}" : "Quick Advance → $nxt. {$stages[$nxt][0]}" ?>
            </button>
          <?php endif; ?>
        </div>
        <?php endif; ?>
      </form>
      <?php if ($hist->num_rows): ?>
      <hr><div class="small muted mb-1 fw-semibold">Recent activity</div>
      <?php while ($h = $hist->fetch_assoc()): ?>
        <div class="small py-1 border-bottom"><strong><?= $stages[$h['stage']][0] ?></strong> · <?= date('d M, h:i A', strtotime($h['created_at'])) ?><?= $h['note'] ? ' — ' . htmlspecialchars($h['note']) : '' ?></div>
      <?php endwhile; endif; ?>
    </div>

    <!-- Authorize Live GPS Delivery -->
    <?php
      $gpsDrivers = []; $gpsVehicles = []; $curDel = null;
      try {
        $drQ = $conn->query("SELECT id, full_name, role FROM crew_directory WHERE is_available=1 ORDER BY full_name");
        if ($drQ) while ($row = $drQ->fetch_assoc()) $gpsDrivers[] = $row;
        $vhQ = $conn->query("SELECT id, reg_no, vehicle_type FROM vehicles WHERE is_available=1 ORDER BY reg_no");
        if ($vhQ) while ($row = $vhQ->fetch_assoc()) $gpsVehicles[] = $row;
        $curDel = $conn->query("SELECT * FROM delivery_tracking WHERE booking_id=$id LIMIT 1")->fetch_assoc();
      } catch (Throwable $e) {}
    ?>
    <div class="table-card mb-4">
      <div class="d-flex justify-content-between align-items-center mb-3">
        <h6 class="mb-0"><i class="bi bi-broadcast me-2"></i>Live GPS Delivery Assignment</h6>
        <?php if ($curDel): ?><a href="delivery_map.php?id=<?= $id ?>" class="btn btn-sm btn-outline-success" style="border-radius:20px;">Open Live Map</a><?php endif; ?>
      </div>
      <?php if ($curDel): ?>
        <div class="alert alert-light border py-2 px-3 small mb-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
          <div>
            <strong>Assigned GPS Status:</strong>
            <span class="badge text-bg-dark ms-1"><?= htmlspecialchars($curDel['delivery_status']) ?></span>
            <?php if (!empty($curDel['vehicle_no'])): ?><span class="ms-2 muted">Vehicle: <strong><?= htmlspecialchars($curDel['vehicle_no']) ?></strong></span><?php endif; ?>
          </div>
          <span class="muted">Driver updates Stages 5–7 from <strong>Driver Portal</strong></span>
        </div>
      <?php endif; ?>
      <div class="small muted mb-3 p-2 rounded bg-light border">
        <strong>Standard Catering Procedure:</strong>
        1) Customer pays 30% Advance → 2) Admin assigns Crew &amp; starts Kitchen Prep → 3) Admin assigns Driver &amp; Vehicle here → 4) Driver signs in to <strong>Driver Portal</strong> and clicks <em>Start Delivery → Mark Arrived → Confirm Delivery Completed</em> → 5) Balance settled → Admin marks <em>Event Completed</em>.
      </div>
      <?php if (empty($gpsDrivers) || empty($gpsVehicles)): ?>
        <p class="small muted mb-0">Add available Drivers &amp; Vehicles in <a href="operations.php">Capacity &amp; Fleet</a> to authorize live GPS delivery.</p>
      <?php else: ?>
      <form method="POST" class="row g-2">
        <?= csrf_field() ?><input type="hidden" name="booking_id" value="<?= $id ?>"><input type="hidden" name="action" value="assign_gps">
        <div class="col-md-4">
          <select name="driver_id" class="form-select form-select-sm" required>
            <option value="">— Select Driver —</option>
            <?php foreach ($gpsDrivers as $gd): ?>
              <option value="<?= (int)$gd['id'] ?>" <?= ($curDel['driver_id'] ?? 0) == $gd['id'] ? 'selected' : '' ?>><?= htmlspecialchars($gd['full_name']) ?> (<?= $gd['role'] ?>)</option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-md-4">
          <select name="vehicle_id" class="form-select form-select-sm" required>
            <option value="">— Select Vehicle —</option>
            <?php foreach ($gpsVehicles as $gv): ?>
              <option value="<?= (int)$gv['id'] ?>" <?= ($curDel['vehicle_id'] ?? 0) == $gv['id'] ? 'selected' : '' ?>><?= htmlspecialchars($gv['reg_no']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-md-4">
          <input type="datetime-local" name="scheduled_departure" class="form-control form-control-sm" value="<?= !empty($curDel['scheduled_departure']) ? date('Y-m-d\TH:i', strtotime($curDel['scheduled_departure'])) : '' ?>">
        </div>
        <div class="col-12"><button class="btn btn-sm btn-cf-primary" style="border-radius:8px;">Authorize &amp; Assign GPS Delivery</button></div>
      </form>
      <?php endif; ?>
    </div>

    <!-- vehicle -->
    <div class="table-card mb-4">
      <h6 class="mb-3"><i class="bi bi-truck me-2"></i>Vehicle &amp; ETA</h6>
      <form method="POST" class="row g-2" data-validate="inline" novalidate>
        <?= csrf_field() ?>
        <input type="hidden" name="booking_id" value="<?= $id ?>"><input type="hidden" name="action" value="vehicle">
        <div class="col-md-5"><input name="vehicle_no" data-rules="required|vehicle" class="form-control" placeholder="Vehicle no. e.g. KA 01 AB 1234" value="<?= htmlspecialchars($b['vehicle_no'] ?? '') ?>" required></div>
        <div class="col-md-4"><input name="eta_text" data-rules="required|max:60" class="form-control" placeholder="ETA e.g. 11:30 AM" value="<?= htmlspecialchars($b['eta_text'] ?? '') ?>" required></div>
        <div class="col-md-3"><button class="btn btn-cf-primary w-100" style="border-radius:8px;">Save</button></div>
      </form>
    </div>

    <!-- crew -->
    <div class="table-card mb-4">
      <h6 class="mb-3"><i class="bi bi-person-badge me-2"></i>Service Crew <span class="muted fw-normal">(chefs, captain, serving boys, driver)</span></h6>
      <form method="POST" class="row g-2 mb-3" data-validate="inline" novalidate>
        <?= csrf_field() ?>
        <input type="hidden" name="booking_id" value="<?= $id ?>"><input type="hidden" name="action" value="add_staff">
        <div class="col-md-4"><input name="staff_name" data-rules="required|name|min:2|max:100" class="form-control" placeholder="Name" required></div>
        <div class="col-md-3">
          <select name="role" class="form-select"><?php foreach (['Head Chef','Captain','Server','Driver','Helper'] as $r): ?><option><?= $r ?></option><?php endforeach; ?></select>
        </div>
        <div class="col-md-3"><input name="phone" data-rules="phone" class="form-control" placeholder="Phone"></div>
        <div class="col-md-2"><button class="btn btn-cf-primary w-100" style="border-radius:8px;">Add</button></div>
      </form>
      <?php if ($crew->num_rows === 0): ?>
        <p class="muted small mb-0">No crew assigned yet. Suggested: 1 chef, 1 captain and 1 server per 25 guests.</p>
      <?php else: while ($c = $crew->fetch_assoc()): ?>
        <form method="POST" class="d-flex align-items-center justify-content-between border-bottom py-2">
          <?= csrf_field() ?>
          <input type="hidden" name="booking_id" value="<?= $id ?>"><input type="hidden" name="action" value="del_staff"><input type="hidden" name="staff_id" value="<?= $c['id'] ?>">
          <div><strong><?= htmlspecialchars($c['staff_name']) ?></strong> <span class="badge text-bg-light border ms-1"><?= $c['role'] ?></span>
            <span class="muted small ms-2"><?= htmlspecialchars($c['phone'] ?? '') ?></span></div>
          <button class="btn btn-sm btn-outline-danger" aria-label="Remove crew member" style="border-radius:8px;" onclick="return confirm('Remove this crew member?')"><i class="bi bi-trash"></i></button>
        </form>
      <?php endwhile; endif; ?>
    </div>

    <!-- event checklist & staff tasks -->
    <?php
      $evTasks = [];
      try {
        $tq = $conn->query("SELECT et.*, cd.full_name AS staff_name FROM event_tasks et LEFT JOIN crew_directory cd ON et.staff_id=cd.id WHERE et.booking_id=$id ORDER BY FIELD(et.phase,'Preparation','Packing','Dispatch','Venue Setup','Service'), et.id");
        if ($tq) while ($tr = $tq->fetch_assoc()) $evTasks[] = $tr;
      } catch (Throwable $e) {}
    ?>
    <div class="table-card">
      <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <h6 class="mb-0"><i class="bi bi-list-check me-2"></i>Event Preparation Checklist &amp; Staff Tasks</h6>
        <?php if (empty($evTasks)): ?>
        <form method="POST" class="d-inline">
          <?= csrf_field() ?><input type="hidden" name="booking_id" value="<?= $id ?>"><input type="hidden" name="action" value="seed_tasks">
          <button class="btn btn-sm btn-outline-dark" style="border-radius:20px;">+ Load Standard Checklist</button>
        </form>
        <?php endif; ?>
      </div>
      <form method="POST" class="row g-2 mb-3" data-validate="inline" novalidate>
        <?= csrf_field() ?><input type="hidden" name="booking_id" value="<?= $id ?>"><input type="hidden" name="action" value="add_task">
        <div class="col-md-5"><input name="task_title" data-rules="required|min:2|max:150" class="form-control form-control-sm" placeholder="Task (e.g. Pack hot cambros)" required></div>
        <div class="col-md-3">
          <select name="phase" class="form-select form-select-sm"><?php foreach (['Preparation','Packing','Dispatch','Venue Setup','Service'] as $ph): ?><option><?= $ph ?></option><?php endforeach; ?></select>
        </div>
        <div class="col-md-2">
          <select name="staff_id" class="form-select form-select-sm">
            <option value="">Any</option>
            <?php foreach ($gpsDrivers as $gd): ?><option value="<?= (int)$gd['id'] ?>"><?= htmlspecialchars($gd['full_name']) ?></option><?php endforeach; ?>
          </select>
        </div>
        <div class="col-md-2"><button class="btn btn-sm btn-cf-primary w-100">Add</button></div>
      </form>
      <?php if (empty($evTasks)): ?>
        <p class="small muted mb-0">No checklist tasks yet. Click <strong>+ Load Standard Checklist</strong> or add a task above.</p>
      <?php else: foreach ($evTasks as $et): ?>
        <div class="d-flex flex-wrap justify-content-between align-items-center border-top py-2 small gap-2">
          <div>
            <span class="badge text-bg-light border me-1"><?= htmlspecialchars($et['phase']) ?></span>
            <strong><?= htmlspecialchars($et['task_title']) ?></strong>
            <?php if (!empty($et['staff_name'])): ?><span class="muted ms-1">→ <?= htmlspecialchars($et['staff_name']) ?></span><?php endif; ?>
          </div>
          <form method="POST" class="d-flex gap-1 align-items-center">
            <?= csrf_field() ?><input type="hidden" name="booking_id" value="<?= $id ?>"><input type="hidden" name="action" value="toggle_task_admin"><input type="hidden" name="task_id" value="<?= (int)$et['id'] ?>">
            <select name="status" class="form-select form-select-sm" style="width:auto;" onchange="this.form.submit()">
              <?php foreach (['Pending','In Progress','Completed'] as $stO): ?><option <?= $et['status']===$stO ? 'selected' : '' ?>><?= $stO ?></option><?php endforeach; ?>
            </select>
          </form>
        </div>
      <?php endforeach; endif; ?>
    </div>
  </div>

  <!-- RIGHT -->
  <div class="col-lg-5">

    <!-- venue -->
    <div class="table-card mb-4">
      <h6 class="mb-2"><i class="bi bi-geo-alt-fill me-2"></i>Event Location</h6>
      <p class="small mb-2"><?= htmlspecialchars($b['venue_address'] ?: '—') ?></p>
      <?php if (!empty($b['venue_landmark'])): ?><p class="small muted mb-2">Landmark: <?= htmlspecialchars($b['venue_landmark']) ?></p><?php endif; ?>
      <?php if ($b['venue_address']): ?>
        <a href="<?= htmlspecialchars(maps_link($b['venue_address'])) ?>" target="_blank" rel="noopener" class="btn btn-sm btn-outline-success" style="border-radius:8px;"><i class="bi bi-map me-1"></i>Open in Google Maps</a>
      <?php endif; ?>
    </div>

    <!-- payments -->
    <div class="table-card mb-4">
      <h6 class="mb-3"><i class="bi bi-wallet2 me-2"></i>Payments</h6>
      <div class="row text-center g-2 mb-3">
        <div class="col-4"><div class="small muted">Total</div><strong>₹<?= number_format($b['total_amount'], 0) ?></strong></div>
        <div class="col-4"><div class="small muted">Received</div><strong class="text-success">₹<?= number_format($paid, 0) ?></strong></div>
        <div class="col-4"><div class="small muted">Due</div><strong class="<?= $due > 0 ? 'text-danger' : 'text-success' ?>">₹<?= number_format($due, 0) ?></strong></div>
      </div>
      <form method="POST" class="row g-2 mb-3" data-validate="inline" novalidate>
        <?= csrf_field() ?>
        <input type="hidden" name="booking_id" value="<?= $id ?>"><input type="hidden" name="action" value="payment">
        <div class="col-5">
          <select name="kind" class="form-select form-select-sm"><option>Advance</option><option <?= $b['payment_status'] === 'Advance Paid' ? 'selected' : '' ?>>Balance</option><option>Refund</option></select>
        </div>
        <div class="col-7"><input name="amount" data-rules="required|num|minv:1" type="number" step="0.01" min="1" class="form-control form-control-sm" placeholder="Amount ₹" value="<?= $b['payment_status'] === 'Pending' ? $b['advance_amount'] : ($due > 0 ? $due : '') ?>" required></div>
        <div class="col-5">
          <select name="method" class="form-select form-select-sm"><?php foreach (['Cash','UPI','Card','Bank Transfer'] as $m): ?><option><?= $m ?></option><?php endforeach; ?></select>
        </div>
        <div class="col-7"><input name="reference" data-rules="max:60" class="form-control form-control-sm" placeholder="Reference / txn id"></div>
        <div class="col-12"><button class="btn btn-sm btn-cf-primary w-100" style="border-radius:8px;">Record payment</button></div>
      </form>
      <?php while ($p = $pays->fetch_assoc()): ?>
        <div class="d-flex justify-content-between small border-top py-2">
          <span><strong><?= $p['kind'] ?></strong> · <?= htmlspecialchars($p['method'] ?? '') ?> <span class="muted"><?= date('d M, h:i A', strtotime($p['paid_at'])) ?></span></span>
          <strong><?= $p['kind'] === 'Refund' ? '−' : '+' ?>₹<?= number_format($p['amount'], 2) ?></strong>
        </div>
      <?php endwhile; ?>
    </div>

    <!-- kitchen sheet -->
    <div class="table-card mb-4">
      <h6 class="mb-2"><i class="bi bi-card-checklist me-2"></i>Kitchen Sheet</h6>
      <?php if ($items->num_rows === 0): ?>
        <p class="small muted mb-0">No extra dishes selected, the package menu applies.</p>
      <?php else: $cat = ''; while ($it = $items->fetch_assoc()):
        if ($it['category'] !== $cat) { $cat = $it['category']; echo '<div class="small fw-semibold mt-2">' . htmlspecialchars($cat) . '</div>'; } ?>
        <div class="small">• <?= htmlspecialchars($it['name']) ?></div>
      <?php endwhile; endif; ?>
      <?php if (!empty($b['notes'])): ?><div class="small mt-3 p-2 rounded" style="background:#FEF3C7;"><strong>Customer note:</strong> <?= htmlspecialchars($b['notes']) ?></div><?php endif; ?>
    </div>

    <!-- customer feedback -->
    <?php $ordRev = $conn->query("SELECT rating, food_rating, service_rating, timing_rating, message, created_at FROM feedback WHERE booking_id=$id LIMIT 1")->fetch_assoc(); ?>
    <div class="table-card">
      <div class="d-flex justify-content-between align-items-center mb-2">
        <h6 class="mb-0"><i class="bi bi-star-fill text-warning me-2"></i>Customer Feedback</h6>
        <a href="feedback.php" class="small text-decoration-none">All Reviews →</a>
      </div>
      <?php if ($ordRev): ?>
        <div class="text-warning mb-1"><?= str_repeat('★', (int)$ordRev['rating']) . str_repeat('☆', 5 - (int)$ordRev['rating']) ?> <span class="small muted ms-1">(<?= date('d M Y', strtotime($ordRev['created_at'])) ?>)</span></div>
        <div class="small muted mb-2">Food: <strong><?= (int)$ordRev['food_rating'] ?>/5</strong> · Service: <strong><?= (int)$ordRev['service_rating'] ?>/5</strong> · Timing: <strong><?= (int)$ordRev['timing_rating'] ?>/5</strong></div>
        <p class="small mb-0">"<?= htmlspecialchars($ordRev['message']) ?>"</p>
      <?php elseif ($stage === 9): ?>
        <p class="small muted mb-0">Event completed — awaiting customer review (customer sees the <strong>Rate Event</strong> button in My Bookings &amp; Track Order).</p>
      <?php else: ?>
        <p class="small muted mb-0">Feedback unlocks for the customer once this order reaches <strong>Stage 9 (Event Completed)</strong>.</p>
      <?php endif; ?>
    </div>
  </div>
</div>

<?php require_once __DIR__ . '/includes_footer.php'; ?>
