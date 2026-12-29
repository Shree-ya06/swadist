<?php
/**
 * Swadista — Razorpay Server-to-Server Webhook Endpoint
 * Verifies X-Razorpay-Signature and idempotently records captured payments.
 */
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/config/payment.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Method Not Allowed');
}

$raw = file_get_contents('php://input');
$sig = $_SERVER['HTTP_X_RAZORPAY_SIGNATURE'] ?? '';

if (RAZORPAY_WEBHOOK_SECRET === '' || $sig === '' || !hash_equals(hash_hmac('sha256', $raw, RAZORPAY_WEBHOOK_SECRET), $sig)) {
    http_response_code(401);
    exit('Invalid signature');
}

$event = json_decode($raw, true);
if (($event['event'] ?? '') !== 'payment.captured') {
    http_response_code(200);
    exit('Ignored');
}

$payEntity = $event['payload']['payment']['entity'] ?? [];
$payId     = trim($payEntity['id'] ?? '');
$receipt   = trim($payEntity['notes']['receipt'] ?? $payEntity['description'] ?? '');
$bookingId = (int)($payEntity['notes']['booking_id'] ?? 0);
$amountInr = round(((int)($payEntity['amount'] ?? 0)) / 100, 2);

if ($payId === '' || $bookingId <= 0 || $amountInr <= 0) {
    http_response_code(400);
    exit('Missing payload fields');
}

/* Idempotency check */
$chk = $conn->prepare("SELECT id FROM payment_log WHERE reference=? LIMIT 1");
$chk->bind_param('s', $payId);
$chk->execute();
if ($chk->get_result()->num_rows > 0) {
    http_response_code(200);
    exit('Already recorded');
}
$chk->close();

$st = $conn->prepare("SELECT * FROM bookings WHERE id=? AND status<>'Cancelled'");
$st->bind_param('i', $bookingId);
$st->execute();
$b = $st->get_result()->fetch_assoc();
$st->close();
if (!$b) {
    http_response_code(404);
    exit('Booking not found');
}

$paidSoFar = booking_paid_total($conn, $b);
$dueNow    = max(0, (float)$b['total_amount'] - $paidSoFar);
$kind      = ($b['payment_status'] === 'Pending') ? 'Advance' : 'Balance';
$method    = 'Razorpay (' . strtoupper($payEntity['method'] ?? 'Online') . ')';

$conn->begin_transaction();
try {
    $ins = $conn->prepare("INSERT INTO payment_log (booking_id, amount, kind, method, reference, recorded_by) VALUES (?,?,?,?,?,'Customer')");
    $ins->bind_param('idsss', $bookingId, $amountInr, $kind, $method, $payId);
    $ins->execute();
    $ins->close();

    $newPaid = $paidSoFar + $amountInr;
    if ($newPaid >= (float)$b['total_amount'] - 0.01) {
        $conn->query("UPDATE bookings SET payment_status='Fully Paid', balance_amount=0, track_stage=GREATEST(track_stage,2), status=IF(status='Pending','Confirmed',status) WHERE id=$bookingId");
    } else {
        $conn->query("UPDATE bookings SET payment_status='Advance Paid', track_stage=GREATEST(track_stage,2), status=IF(status='Pending','Confirmed',status) WHERE id=$bookingId");
    }
    log_track($conn, $bookingId, max(2, (int)$b['track_stage']), "$kind payment of ₹" . number_format($amountInr, 2) . " verified via Razorpay webhook ($payId).");
    $conn->commit();
} catch (Throwable $e) {
    $conn->rollback();
    http_response_code(500);
    exit('Database error');
}

sms_booking_event($conn, $bookingId, 'payment_received', ['amount' => $amountInr]);
http_response_code(200);
echo 'OK';
