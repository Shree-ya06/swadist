<?php
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/config/payment.php';
$baseUrl   = '';
$pageTitle = 'Advance Payment';
require_login();

$booking_id = (int)($_GET['booking_id'] ?? 0);
if ($booking_id <= 0) { header('Location: my_bookings.php'); exit; }

$stmt = $conn->prepare(
    "SELECT b.*, p.name AS pkg_name FROM bookings b
     JOIN packages p ON b.package_id = p.id
     WHERE b.id = ? AND b.user_id = ?"
);
$uid = $_SESSION['user_id'];
$stmt->bind_param('ii', $booking_id, $uid);
$stmt->execute();
$booking = $stmt->get_result()->fetch_assoc();
if (!$booking) { header('Location: my_bookings.php'); exit; }

if ($booking['status'] === 'Cancelled') {
    flash('error', 'This booking is cancelled and cannot accept payments.');
    header('Location: track.php?id=' . $booking_id); exit;
}

$paidSoFar = booking_paid_total($conn, $booking);
$dueAmount = max(0, round((float)$booking['total_amount'] - $paidSoFar, 2));

if ($booking['payment_status'] === 'Fully Paid' || $dueAmount <= 0) {
    flash('success', 'Payment already completed in full for this booking.');
    header('Location: track.php?id=' . $booking_id); exit;
}

$isBalancePay = ($booking['payment_status'] === 'Advance Paid');
$payAmount    = $isBalancePay ? $dueAmount : (float)$booking['advance_amount'];
$payKind      = $isBalancePay ? 'Balance' : 'Advance';
$pageTitle    = $isBalancePay ? 'Balance Payment' : 'Advance Payment';
$rzpActive    = razorpay_is_configured();
$rzpOrder     = null;
$rzpErr       = null;

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['gateway'] ?? '') === 'razorpay') {
    if (!verify_csrf()) {
        $errors[] = 'Session expired. Please refresh and try again.';
    } elseif ($payAmount <= 0 || $payAmount > $dueAmount) {
        $errors[] = 'Invalid payment amount.';
    } else {
        $rzpOrderId   = trim($_POST['razorpay_order_id'] ?? '');
        $rzpPaymentId = trim($_POST['razorpay_payment_id'] ?? '');
        $rzpSignature = trim($_POST['razorpay_signature'] ?? '');
        $expectedSig  = hash_hmac('sha256', $rzpOrderId . '|' . $rzpPaymentId, RAZORPAY_KEY_SECRET);

        if ($rzpOrderId === '' || $rzpPaymentId === '' || !hash_equals($expectedSig, $rzpSignature)) {
            $errors[] = 'Payment signature verification failed. No amount was recorded.';
        } else {
            /* Idempotent duplicate check */
            $dup = $conn->prepare("SELECT id FROM payment_log WHERE reference=? LIMIT 1");
            $dup->bind_param('s', $rzpPaymentId);
            $dup->execute();
            $already = $dup->get_result()->num_rows > 0;
            $dup->close();

            if (!$already) {
                $conn->begin_transaction();
                try {
                    $method = 'Razorpay';
                    $stmt2 = $conn->prepare("INSERT INTO payment_log (booking_id,amount,kind,method,reference,recorded_by) VALUES (?,?,?,?,?,'Customer')");
                    $stmt2->bind_param('idsss', $booking_id, $payAmount, $payKind, $method, $rzpPaymentId);
                    $stmt2->execute();
                    $stmt2->close();

                    if ($isBalancePay) {
                        $stmt3 = $conn->prepare("UPDATE bookings SET payment_status='Fully Paid', balance_amount=0 WHERE id=?");
                        $stmt3->bind_param('i', $booking_id);
                        $stmt3->execute();
                        $stmt3->close();
                        log_track($conn, $booking_id, max(2, (int)$booking['track_stage']), "Balance payment of ₹" . number_format($payAmount, 2) . " verified via Razorpay ($rzpPaymentId).");
                    } else {
                        $stmt3 = $conn->prepare("UPDATE bookings SET payment_status='Advance Paid', track_stage=GREATEST(track_stage,2), status=IF(status='Pending','Confirmed',status) WHERE id=?");
                        $stmt3->bind_param('i', $booking_id);
                        $stmt3->execute();
                        $stmt3->close();
                        log_track($conn, $booking_id, 2, "30% advance of ₹" . number_format($payAmount, 2) . " verified via Razorpay ($rzpPaymentId). Event date locked.");
                    }
                    $conn->commit();
                } catch (Throwable $ex) {
                    $conn->rollback();
                    throw $ex;
                }
                sms_booking_event($conn, $booking_id, 'payment_received', ['amount' => $payAmount]);
            }
            flash('success', $payKind . ' payment verified! Ref: ' . $rzpPaymentId . '.');
            header('Location: track.php?id=' . $booking_id);
            exit;
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['gateway'] ?? '') !== 'razorpay') {
    if (!verify_csrf()) {
        $errors[] = 'Session expired. Please refresh and try again.';
    } elseif ($payAmount <= 0 || $payAmount > $dueAmount) {
        $errors[] = 'Invalid payment amount.';
    } else {
    $method  = trim($_POST['payment_method'] ?? '');
    $txn_raw = strtoupper(preg_replace('/[^A-Z0-9]/i','',($_POST['transaction_ref'] ?? '')));
    $allowed = ['Card','UPI','Net Banking'];
    if (!in_array($method, $allowed)) $errors[] = 'Please select a valid payment method.';

    if ($method === 'Card') {
        $card_name = preg_replace('/\s+/u', ' ', trim($_POST['card_name'] ?? ''));
        $card_num  = preg_replace('/\s+/','',$_POST['card_number'] ?? '');
        $card_exp  = trim($_POST['card_expiry'] ?? '');
        $card_cvv  = trim($_POST['card_cvv']    ?? '');
        if (mb_strlen($card_name) < 2 || mb_strlen($card_name) > 80 || !preg_match('/^[\p{L}][\p{L}\p{M} .\'-]*$/u', $card_name))
            $errors[] = 'Enter a valid cardholder name.';
        if (!preg_match('/^\d{16}$/', $card_num)) {
            $errors[] = 'Enter a valid 16-digit card number.';
        } else {
            /* Luhn checksum validation */
            $sum = 0; $alt = false;
            for ($i = strlen($card_num) - 1; $i >= 0; $i--) {
                $n = (int)$card_num[$i];
                if ($alt) { $n *= 2; if ($n > 9) $n -= 9; }
                $sum += $n; $alt = !$alt;
            }
            if ($sum % 10 !== 0) $errors[] = 'Card number failed validation check. Please verify the digits.';
        }
        if (!preg_match('/^(0[1-9]|1[0-2])\/(\d{2})$/', $card_exp, $em)) {
            $errors[] = 'Enter expiry in MM/YY format.';
        } else {
            $expYear  = 2000 + (int)$em[2];
            $expMonth = (int)$em[1];
            if ($expYear < (int)date('Y') || ($expYear === (int)date('Y') && $expMonth < (int)date('n'))) {
                $errors[] = 'Card has expired. Please use a valid card.';
            }
        }
        if (!preg_match('/^\d{3,4}$/', $card_cvv))       $errors[] = 'Enter a valid CVV (3–4 digits).';
        $txn_raw = 'CARD' . strtoupper(bin2hex(random_bytes(5)));
    } elseif ($method === 'UPI') {
        $upi = trim($_POST['upi_id'] ?? '');
        if (!preg_match('/^[a-zA-Z0-9._-]{2,}@[a-zA-Z]{2,}$/', $upi)) {
            $errors[] = 'Enter a valid UPI ID (e.g. name@okaxis).';
        }
        $txn_raw = 'UPI' . strtoupper(bin2hex(random_bytes(5)));
    } elseif ($method === 'Net Banking') {
        $bank = trim($_POST['bank'] ?? '');
        $allowedBanks = ['State Bank of India','HDFC Bank','ICICI Bank','Axis Bank','Kotak Mahindra Bank','Punjab National Bank','Other Bank'];
        if (!in_array($bank, $allowedBanks)) $errors[] = 'Please select a valid bank.';
        $txn_raw = 'NB' . strtoupper(bin2hex(random_bytes(5)));
    }

    if (empty($errors)) {
        $conn->begin_transaction();
        try {
            $stmt2 = $conn->prepare(
                "INSERT INTO payment_log (booking_id,amount,kind,method,reference,recorded_by)
                 VALUES (?,?,?,?,?,'Customer')"
            );
            $stmt2->bind_param('idsss', $booking_id, $payAmount, $payKind, $method, $txn_raw);
            $stmt2->execute();
            $stmt2->close();

            if ($isBalancePay) {
                $stmt3 = $conn->prepare("UPDATE bookings SET payment_status='Fully Paid', balance_amount=0 WHERE id=?");
                $stmt3->bind_param('i', $booking_id);
                $stmt3->execute();
                $stmt3->close();
                $curStage = max(2, (int)$booking['track_stage']);
                log_track($conn, $booking_id, $curStage, "Balance payment of ₹" . number_format($payAmount, 2) . " settled via $method ($txn_raw).");
            } else {
                $stmt3 = $conn->prepare("UPDATE bookings SET payment_status='Advance Paid', track_stage=GREATEST(track_stage,2), status=IF(status='Pending','Confirmed',status) WHERE id=?");
                $stmt3->bind_param('i', $booking_id);
                $stmt3->execute();
                $stmt3->close();
                log_track($conn, $booking_id, 2, "30% advance of ₹" . number_format($payAmount, 2) . " paid via $method ($txn_raw). Event date locked.");
            }
            $conn->commit();
        } catch (Throwable $ex) {
            $conn->rollback();
            throw $ex;
        }

        sms_booking_event($conn, $booking_id, 'payment_received', ['amount' => $payAmount]);
        flash('success', $payKind . ' payment successful (Demo Checkout)! Ref: ' . $txn_raw . '. Track every step of your order below.');
        header('Location: track.php?id='.$booking_id); exit;
    }
    }
}

require_once __DIR__ . '/includes/header.php';
?>

<section class="section-pad">
  <div class="container" style="max-width:900px;">

    <!-- Step indicator -->
    <div class="booking-steps mb-5">
      <div class="step done"><span class="step-num"><i class="bi bi-check"></i></span> Package &amp; Menu</div>
      <div class="step-line done"></div>
      <div class="step current"><span class="step-num">2</span> Advance Payment</div>
      <div class="step-line"></div>
      <div class="step"><span class="step-num">3</span> Booking Confirmed</div>
    </div>

    <?php if (!empty($errors)): ?>
      <div class="alert-cf-error mb-4">
        <strong><i class="bi bi-exclamation-circle-fill me-2"></i>Please fix the following:</strong>
        <ul class="mb-0 mt-2"><?php foreach($errors as $e): ?><li><?= htmlspecialchars($e) ?></li><?php endforeach; ?></ul>
      </div>
    <?php endif; ?>

    <div class="row g-4">

      <!-- Payment Form -->
      <div class="col-lg-7">
        <div class="cf-card">
          <?php
            $rzpOk = false; $rzpRes = null;
            if ($rzpActive) {
                [$rzpOk, $rzpRes] = razorpay_create_order($payAmount, booking_code($booking) . '-' . $payKind);
            }
          ?>
          <div class="d-flex justify-content-between align-items-center mb-1">
            <h4 style="font-family:var(--font-display);margin-bottom:0;"><?= $isBalancePay ? 'Balance Settlement' : 'Advance Payment' ?></h4>
            <span class="badge <?= ($rzpActive && $rzpOk) ? 'text-bg-success' : ($rzpActive ? 'text-bg-warning' : 'text-bg-light border') ?>" style="font-size:.7rem;">
              <?= ($rzpActive && $rzpOk) ? 'Razorpay Live' : ($rzpActive ? 'Demo Fallback' : 'Demo Simulation') ?>
            </span>
          </div>
          <p class="muted small mb-4"><?= $isBalancePay ? 'Settle your remaining balance to mark this event Fully Paid.' : 'Pay 30% of your total to confirm and secure your event date.' ?></p>

          <?php if ($rzpActive && $rzpOk):
              $rzpOrder = $rzpRes;
              $uStmt = $conn->prepare("SELECT full_name, email, phone FROM users WHERE id=?");
              $uStmt->bind_param('i', $uid); $uStmt->execute();
              $uInf = $uStmt->get_result()->fetch_assoc();
              $uStmt->close();
          ?>
            <div class="p-4 rounded-3 border bg-light text-center mb-3">
              <i class="bi bi-shield-lock-fill text-success fs-2 mb-2 d-block"></i>
              <h6 class="fw-bold mb-1">Pay Securely via Razorpay</h6>
              <p class="small muted mb-3">Supports UPI, Credit/Debit Cards, Net Banking &amp; Wallets with server-verified signature.</p>
              <button type="button" id="rzpPayBtn" class="btn-cf-primary w-100" style="justify-content:center;padding:14px;">
                <i class="bi bi-lock-fill me-1"></i> Pay ₹<?= number_format($payAmount, 2) ?> via Razorpay
              </button>
            </div>
            <form method="POST" id="rzpVerifyForm">
              <?= csrf_field() ?>
              <input type="hidden" name="gateway" value="razorpay">
              <input type="hidden" name="razorpay_order_id" id="rzp_order_id">
              <input type="hidden" name="razorpay_payment_id" id="rzp_payment_id">
              <input type="hidden" name="razorpay_signature" id="rzp_signature">
            </form>
            <script src="https://checkout.razorpay.com/v1/checkout.js"></script>
            <script>
            document.getElementById('rzpPayBtn').addEventListener('click', function () {
              var rzp = new Razorpay({
                key: <?= json_encode(RAZORPAY_KEY_ID) ?>,
                amount: <?= (int)round($payAmount * 100) ?>,
                currency: 'INR',
                name: 'Swadista Caterers',
                description: <?= json_encode(booking_code($booking) . ' · ' . $payKind . ' Payment') ?>,
                order_id: <?= json_encode($rzpOrder['id']) ?>,
                prefill: { name: <?= json_encode($uInf['full_name'] ?? '') ?>, email: <?= json_encode($uInf['email'] ?? '') ?>, contact: <?= json_encode($uInf['phone'] ?? '') ?> },
                theme: { color: '#18181B' },
                handler: function (res) {
                  document.getElementById('rzp_order_id').value = res.razorpay_order_id;
                  document.getElementById('rzp_payment_id').value = res.razorpay_payment_id;
                  document.getElementById('rzp_signature').value = res.razorpay_signature;
                  document.getElementById('rzpVerifyForm').submit();
                }
              });
              rzp.open();
            });
            </script>
          <?php else: ?>
            <?php if ($rzpActive && !$rzpOk): ?>
              <div class="alert alert-warning border-0 small mb-3">
                <i class="bi bi-wifi-off me-1"></i>
                <strong>Razorpay unreachable:</strong> <?= htmlspecialchars((string)$rzpRes) ?>. You can still complete this payment using <strong>Demo Simulation</strong> below.
              </div>
            <?php endif; ?>

          <form method="POST" id="paymentForm" novalidate>
            <?= csrf_field() ?>

            <!-- Payment Method Tabs -->
            <div class="payment-method-tabs" id="pmTabs">
              <div class="pm-tab active" data-pm="Card" data-panel="panel-Card">
                <i class="bi bi-credit-card-2-front"></i> Card
              </div>
              <div class="pm-tab" data-pm="UPI" data-panel="panel-UPI">
                <i class="bi bi-phone"></i> UPI
              </div>
              <div class="pm-tab" data-pm="Net Banking" data-panel="panel-NetBanking">
                <i class="bi bi-bank"></i> Net Banking
              </div>
            </div>
            <input type="hidden" name="payment_method" id="paymentMethodInput" value="Card">

            <!-- Card Panel -->
            <div class="pm-panel active" id="panel-Card">
              <!-- Live Virtual Card Preview -->
              <div class="vcard-preview">
                <div class="d-flex justify-content-between align-items-start">
                  <div class="vcard-chip"></div>
                  <span id="vcardBrand" style="font-size:.75rem;font-weight:800;letter-spacing:1.5px;color:var(--accent-light);">CARD</span>
                </div>
                <div class="vcard-num" id="vcardNum">•••• •••• •••• ••••</div>
                <div class="vcard-meta">
                  <div><span class="vcard-lbl">Cardholder</span><span class="vcard-val" id="vcardName">YOUR NAME</span></div>
                  <div class="text-end"><span class="vcard-lbl">Expires</span><span class="vcard-val" id="vcardExp">MM/YY</span></div>
                </div>
              </div>

              <div class="mb-3">
                <label class="form-label">Cardholder Name</label>
                <input type="text" class="form-control" name="card_name" id="cardName"
                       placeholder="Name as on card" autocomplete="cc-name">
                <div class="err-msg" id="err_cname">Enter the cardholder name.</div>
              </div>
              <div class="mb-3">
                <label class="form-label">Card Number</label>
                <div class="card-input-row">
                  <input type="text" class="form-control" name="card_number" id="cardNum"
                         placeholder="0000 0000 0000 0000" maxlength="19" autocomplete="cc-number">
                  <i class="bi bi-credit-card"></i>
                </div>
                <div class="err-msg" id="err_card">Enter a valid 16-digit card number.</div>
              </div>
              <div class="row g-3">
                <div class="col-6">
                  <label class="form-label">Expiry</label>
                  <input type="text" class="form-control" name="card_expiry"
                         placeholder="MM / YY" maxlength="5" id="cardExp">
                  <div class="err-msg" id="err_exp">Use MM/YY format.</div>
                </div>
                <div class="col-6">
                  <label class="form-label">CVV</label>
                  <div class="card-input-row">
                    <input type="password" class="form-control" name="card_cvv"
                           placeholder="•••" maxlength="4" id="cardCvv">
                    <i class="bi bi-shield-lock"></i>
                  </div>
                  <div class="err-msg" id="err_cvv">3 or 4 digits.</div>
                </div>
              </div>
              <input type="hidden" name="transaction_ref" value="CARD_AUTO">
            </div>

            <!-- UPI Panel -->
            <div class="pm-panel" id="panel-UPI">
              <div class="mb-2">
                <label class="form-label">Quick Select UPI App</label>
                <div class="upi-apps" id="upiApps">
                  <button type="button" class="upi-chip" data-handle="@okaxis">Google Pay</button>
                  <button type="button" class="upi-chip" data-handle="@ybl">PhonePe</button>
                  <button type="button" class="upi-chip" data-handle="@paytm">Paytm</button>
                  <button type="button" class="upi-chip" data-handle="@upi">BHIM</button>
                </div>
              </div>
              <div class="mb-3">
                <label class="form-label">UPI ID</label>
                <input type="text" class="form-control" name="upi_id" id="upiId" placeholder="yourname@okaxis">
                <div class="err-msg" id="err_upi">Enter a valid UPI ID (e.g. name@okaxis).</div>
              </div>
              <div style="background:var(--bg);border:1px solid var(--border);border-radius:10px;padding:14px;font-size:0.88rem;color:var(--text-muted);">
                <i class="bi bi-info-circle me-2"></i>
                A payment request will be sent to your UPI app. Approve the ₹<?= number_format($payAmount,2) ?> payment to confirm your booking.
              </div>
              <input type="hidden" name="transaction_ref" value="UPI_AUTO">
            </div>

            <!-- Net Banking Panel -->
            <div class="pm-panel" id="panel-NetBanking">
              <div class="mb-3">
                <label class="form-label">Select Your Bank</label>
                <select class="form-select" name="bank" id="bankSelect">
                  <option>State Bank of India</option><option>HDFC Bank</option>
                  <option>ICICI Bank</option><option>Axis Bank</option>
                  <option>Kotak Mahindra Bank</option><option>Punjab National Bank</option>
                  <option>Other Bank</option>
                </select>
              </div>
              <div style="background:var(--bg);border:1px solid var(--border);border-radius:10px;padding:14px;font-size:0.88rem;color:var(--text-muted);">
                <i class="bi bi-info-circle me-2"></i>
                You will be redirected to your bank's secure net banking portal to complete the payment of ₹<?= number_format($payAmount,2) ?>.
              </div>
              <input type="hidden" name="transaction_ref" value="NB_AUTO">
            </div>

            <button type="submit" class="btn btn-cf btn-cf-primary w-100 mt-4" style="padding:14px;font-size:1rem;">
              <i class="bi bi-shield-check me-2"></i>
              Pay ₹<?= number_format($payAmount,2) ?> Securely
            </button>

            <p style="font-size:0.78rem;color:var(--text-muted);text-align:center;margin-top:10px;">
              <i class="bi bi-lock-fill me-1"></i>Demo checkout mode (configure Razorpay in Admin → Capacity &amp; Settings for live payments).
            </p>
          </form>
          <?php endif; ?>
        </div>
      </div>

      <!-- Booking Summary -->
      <div class="col-lg-5">
        <div class="price-summary" style="position:sticky;top:90px;">
          <h5><i class="bi bi-journal-check me-2"></i>Booking Summary</h5>
          <div style="background:rgba(255,255,255,0.06);border-radius:10px;padding:14px 16px;margin-bottom:20px;">
            <div style="font-size:0.8rem;color:rgba(255,255,255,0.55);margin-bottom:2px;">Booking Reference</div>
            <div style="font-family:var(--font-display);font-size:1.15rem;color:#fff;font-weight:700;">
              <?= booking_code($booking) ?>
            </div>
          </div>
          <div class="price-row"><span class="label">Package</span><span class="value"><?= htmlspecialchars($booking['pkg_name']) ?></span></div>
          <div class="price-row"><span class="label">Event Type</span><span class="value"><?= htmlspecialchars($booking['event_type']) ?></span></div>
          <div class="price-row"><span class="label">Event Date</span><span class="value"><?= date('d M Y', strtotime($booking['event_date'])) ?></span></div>
          <div class="price-row"><span class="label">Guests</span><span class="value"><?= (int)$booking['guest_count'] ?></span></div>
          <div class="price-row"><span class="label">Package Base</span><span class="value"><?= rupee($booking['base_amount']) ?></span></div>
          <div class="price-row"><span class="label">Menu Add-ons</span><span class="value"><?= rupee($booking['menu_amount']) ?></span></div>
          <div class="price-row total"><span class="label">Total</span><span class="value"><?= rupee($booking['total_amount']) ?></span></div>
          <div class="advance-box">
            <div><div class="lbl"><i class="bi bi-shield-check me-1"></i><?= $isBalancePay ? 'Balance Due' : 'Pay Now (30%)' ?></div><div style="font-size:0.75rem;color:rgba(201,149,42,0.8);"><?= $isBalancePay ? 'Final settlement' : 'Advance to confirm' ?></div></div>
            <div class="val"><?= rupee($payAmount) ?></div>
          </div>
          <div style="background:rgba(255,255,255,0.07);border-radius:10px;padding:12px 14px;font-size:0.82rem;color:rgba(255,255,255,0.6);">
            <i class="bi bi-calendar-event me-1"></i>
            <?= $isBalancePay ? 'Already paid: ' . rupee($paidSoFar) . ' — paying remaining ' . rupee($payAmount) . '.' : 'Remaining ' . rupee($booking['total_amount'] - $booking['advance_amount']) . ' due on event day.' ?>
          </div>
        </div>
      </div>

    </div>
  </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
<script src="assets/js/script.js"></script>
<script>
(function () {
  const tabs = document.querySelectorAll('#pmTabs .pm-tab');
  const panels = document.querySelectorAll('.pm-panel');
  const methodInput = document.getElementById('paymentMethodInput');

  tabs.forEach(tab => {
    tab.addEventListener('click', function () {
      tabs.forEach(t => t.classList.remove('active'));
      panels.forEach(p => p.classList.remove('active'));
      this.classList.add('active');
      methodInput.value = this.dataset.pm;
      const target = document.getElementById(this.dataset.panel);
      if (target) target.classList.add('active');
    });
  });

  const cardName = document.getElementById('cardName');
  const cardNum = document.getElementById('cardNum');
  const cardExp = document.getElementById('cardExp');
  const cardCvv = document.getElementById('cardCvv');
  const vName = document.getElementById('vcardName');
  const vNum  = document.getElementById('vcardNum');
  const vExp  = document.getElementById('vcardExp');
  const vBrand= document.getElementById('vcardBrand');

  cardName?.addEventListener('input', function () {
    const t = this.value.trim().toUpperCase();
    if (vName) vName.textContent = t || 'YOUR NAME';
  });

  cardNum?.addEventListener('input', function () {
    const d = this.value.replace(/\D/g, '').slice(0, 16);
    this.value = d.replace(/(\d{4})(?=\d)/g, '$1 ');
    if (vNum) vNum.textContent = this.value || '•••• •••• •••• ••••';
    if (vBrand) {
      if (d.startsWith('4')) vBrand.textContent = 'VISA';
      else if (/^5[1-5]/.test(d)) vBrand.textContent = 'MASTERCARD';
      else if (/^(60|65|81|82)/.test(d)) vBrand.textContent = 'RUPAY';
      else vBrand.textContent = 'CARD';
    }
  });

  cardExp?.addEventListener('input', function () {
    let d = this.value.replace(/\D/g, '').slice(0, 4);
    if (d.length >= 3) d = d.slice(0, 2) + '/' + d.slice(2);
    this.value = d;
    if (vExp) vExp.textContent = d || 'MM/YY';
  });

  document.querySelectorAll('#upiApps .upi-chip').forEach(btn => {
    btn.addEventListener('click', function () {
      document.querySelectorAll('#upiApps .upi-chip').forEach(x => x.classList.remove('active'));
      this.classList.add('active');
      const upiEl = document.getElementById('upiId');
      if (upiEl) {
        const base = (upiEl.value.split('@')[0] || 'yourname').trim();
        upiEl.value = base + this.dataset.handle;
        upiEl.focus();
      }
    });
  });

  cardCvv?.addEventListener('input', function () {
    this.value = this.value.replace(/\D/g, '').slice(0, 4);
  });

  function setErr(id, show) {
    const el = document.getElementById(id);
    if (el) el.style.display = show ? 'block' : 'none';
  }

  document.getElementById('paymentForm')?.addEventListener('submit', function (e) {
    const pm = methodInput.value;
    let ok = true;
    ['err_cname', 'err_card', 'err_exp', 'err_cvv', 'err_upi'].forEach(id => setErr(id, false));

    function luhnOk(num) {
      let sum = 0, alt = false;
      for (let i = num.length - 1; i >= 0; i--) {
        let n = parseInt(num[i], 10);
        if (alt) { n *= 2; if (n > 9) n -= 9; }
        sum += n; alt = !alt;
      }
      return sum % 10 === 0;
    }

    if (pm === 'Card') {
      const cn = (document.getElementById('cardName')?.value || '').trim();
      const num = (cardNum?.value || '').replace(/\s+/g, '');
      const exp = (cardExp?.value || '').trim();
      const cvv = (cardCvv?.value || '').trim();
      if (cn.length < 2) { setErr('err_cname', true); ok = false; }
      if (!/^\d{16}$/.test(num) || !luhnOk(num)) { setErr('err_card', true); ok = false; }
      if (!/^(0[1-9]|1[0-2])\/\d{2}$/.test(exp)) {
        setErr('err_exp', true); ok = false;
      } else {
        const parts = exp.split('/');
        const ey = 2000 + parseInt(parts[1], 10), em = parseInt(parts[0], 10);
        const now = new Date();
        if (ey < now.getFullYear() || (ey === now.getFullYear() && em < now.getMonth() + 1)) {
          setErr('err_exp', true); ok = false;
        }
      }
      if (!/^\d{3,4}$/.test(cvv)) { setErr('err_cvv', true); ok = false; }
    } else if (pm === 'UPI') {
      const upi = (document.getElementById('upiId')?.value || '').trim();
      if (!/^[a-zA-Z0-9._-]{2,}@[a-zA-Z]{2,}$/.test(upi)) { setErr('err_upi', true); ok = false; }
    }

    if (!ok) {
      e.preventDefault();
      this.classList.add('sw-shake');
      setTimeout(() => this.classList.remove('sw-shake'), 500);
    }
  });
})();
</script>
</body></html>
