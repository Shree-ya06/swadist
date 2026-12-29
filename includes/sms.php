<?php
/**
 * Swadista — SMS & OTP engine (MSG91 Flow API)
 * Sending never throws: a failed SMS must never break booking or login.
 */
require_once __DIR__ . '/../config/sms.php';

/** 'msg91' when a key is configured, otherwise 'demo' (nothing leaves the server). */
function sms_mode() {
    return (SMS_MODE === 'msg91' && MSG91_AUTH_KEY !== '') ? 'msg91' : 'demo';
}

/** 10-digit or +91 number -> 91XXXXXXXXXX, or null if invalid. */
function sms_normalize($phone) {
    $d = preg_replace('/\D/', '', (string)$phone);
    if (strlen($d) === 10 && preg_match('/^[6-9]/', $d)) return '91' . $d;
    if (preg_match('/^91[6-9]\d{9}$/', $d)) return $d;
    return null;
}

/**
 * Message catalogue. {1},{2}... are the variables.
 * The wording here MUST match the text you register on DLT (see SMS_SETUP.md).
 */
function sms_templates() {
    $b = SMS_BRAND;
    return [
        'otp'              => ['id' => SMS_TPL_OTP,      'label' => 'OTP code',
            'text' => "Your $b OTP is {1}. It is valid for " . OTP_VALID_MINUTES . " minutes. Do not share this code with anyone."],
        'booking_received' => ['id' => SMS_TPL_BOOKING,  'label' => 'Booking received',
            'text' => "Hi {1}, your $b booking {2} for {3} is received. Please pay the advance to lock your date."],
        'payment_received' => ['id' => SMS_TPL_PAYMENT,  'label' => 'Payment received',
            'text' => "$b: payment of Rs {1} received for booking {2}. Balance due: Rs {3}. Thank you!"],
        'dispatched'       => ['id' => SMS_TPL_DISPATCH, 'label' => 'Food dispatched',
            'text' => "$b: your food for booking {1} has left our kitchen for your venue. ETA {2}. Track it live in your account."],
        'reached'          => ['id' => SMS_TPL_REACHED,  'label' => 'Crew reached venue',
            'text' => "$b: our team has reached your venue for booking {1}. Wishing you a wonderful event!"],
        'reminder'         => ['id' => SMS_TPL_REMINDER, 'label' => 'Event reminder (day before)',
            'text' => "$b reminder: your event {1} is tomorrow, {2}. Our crew will arrive on time. Call us for any change."],
        'completed'        => ['id' => SMS_TPL_THANKS,   'label' => 'Thank you + review',
            'text' => "Thank you for choosing $b! Please rate your event {1} in your account. Your feedback matters."],
    ];
}

/** POST to MSG91. Returns [bool ok, string response]. */
function msg91_post($templateId, $mobile, array $vars) {
    if (!function_exists('curl_init')) return [false, 'PHP curl extension is not enabled (enable extension=curl in php.ini)'];
    $recipient = ['mobiles' => $mobile];
    foreach (array_values($vars) as $i => $v) $recipient['var' . ($i + 1)] = (string)$v;
    $body = json_encode(['template_id' => $templateId, 'short_url' => '0', 'recipients' => [$recipient]]);

    $ch = curl_init(MSG91_API_URL);
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $body,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT        => 12,
        CURLOPT_HTTPHEADER     => ['authkey: ' . MSG91_AUTH_KEY, 'Content-Type: application/json', 'accept: application/json'],
    ]);
    $out  = curl_exec($ch);
    $err  = curl_error($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($out === false) return [false, 'Network error: ' . $err];
    $j  = json_decode($out, true);
    $ok = ($code >= 200 && $code < 300 && is_array($j) && (($j['type'] ?? '') === 'success'));
    return [$ok, $out];
}

/**
 * Send one SMS. Returns 'Sent' | 'Failed' | 'Demo'. Always logged to sms_log.
 */
function sms_send($conn, $key, $phone, array $vars, $userId = null, $bookingId = null) {
    $tpls = sms_templates();
    if (!isset($tpls[$key])) return 'Failed';

    $mobile = sms_normalize($phone);
    $text   = $tpls[$key]['text'];
    foreach (array_values($vars) as $i => $v) $text = str_replace('{' . ($i + 1) . '}', (string)$v, $text);

    $status = 'Demo'; $resp = 'Demo mode: no MSG91 key set, SMS not sent';
    if (!$mobile) {
        $status = 'Failed'; $resp = 'Invalid phone number';
    } elseif (sms_mode() === 'msg91') {
        if ($tpls[$key]['id'] === '') {
            $status = 'Failed'; $resp = 'Template ID for "' . $key . '" is not set in config/sms.php';
        } else {
            try { [$ok, $resp] = msg91_post($tpls[$key]['id'], $mobile, $vars); }
            catch (Throwable $e) { $ok = false; $resp = 'Error: ' . $e->getMessage(); }
            $status = $ok ? 'Sent' : 'Failed';
        }
    }

    try {
        $ph = $mobile ?: (string)$phone; $resp = substr((string)$resp, 0, 500);
        $ins = $conn->prepare("INSERT INTO sms_log (user_id, booking_id, phone, template_key, message, status, provider_response) VALUES (?,?,?,?,?,?,?)");
        $ins->bind_param('iisssss', $userId, $bookingId, $ph, $key, $text, $status, $resp);
        $ins->execute();
    } catch (Throwable $e) { /* table missing? never break the page */ }

    return $status;
}

/** Human text for admin flash messages. */
function sms_status_text($s) {
    return match ($s) {
        'Sent'   => 'SMS sent to customer',
        'Demo'   => 'SMS saved in log (demo mode, no real SMS)',
        default  => 'SMS FAILED, see Admin → SMS Log',
    };
}

/** Build and send a booking-related SMS + Email notification. $extra['amount'] for payment_received. */
function sms_booking_event($conn, $bookingId, $key, array $extra = []) {
    $st = $conn->prepare("SELECT b.*, u.full_name, u.phone, u.email FROM bookings b JOIN users u ON b.user_id=u.id WHERE b.id=?");
    $st->bind_param('i', $bookingId);
    $st->execute();
    $b = $st->get_result()->fetch_assoc();
    if (!$b) return 'Failed';

    $code  = booking_code($b);
    $first = explode(' ', trim($b['full_name']))[0];
    $date  = date('d M Y', strtotime($b['event_date']));
    $due   = max(0, (float)$b['total_amount'] - booking_paid_total($conn, $b));

    switch ($key) {
        case 'booking_received': $vars = [$first, $code, $date]; break;
        case 'payment_received':
            $vars = [number_format((float)($extra['amount'] ?? 0), 0, '.', ''), $code, number_format($due, 0, '.', '')];
            break;
        case 'dispatched': $vars = [$code, trim((string)$b['eta_text']) !== '' ? $b['eta_text'] : 'shortly']; break;
        case 'reminder':   $vars = [$code, $date]; break;
        default:           $vars = [$code];            // reached, completed
    }

    if (function_exists('mail_is_configured') && mail_is_configured() && !empty($b['email'])) {
        $evType = htmlspecialchars($b['event_type'] ?? 'Catering Event');
        $guests = number_format((int)$b['guest_count']);
        $venue  = htmlspecialchars($b['venue_address'] ?? '');
        $eta    = htmlspecialchars(trim((string)($b['eta_text'] ?? '')) ?: 'Shortly');
        $veh    = htmlspecialchars(trim((string)($b['vehicle_no'] ?? '')) ?: 'Assigned');
        $amtFmt = '₹' . number_format((float)($extra['amount'] ?? 0), 2);
        $dueFmt = '₹' . number_format($due, 2);

        $paidTot = booking_paid_total($conn, $b);
        $summaryRows = [
            'Booking ID'     => $code,
            'Event'          => ($b['event_type'] ?? 'Catering Event') . ' · ' . $date,
            'Guests'         => number_format((int)$b['guest_count']) . ' guests',
            'Venue'          => $b['venue_address'] ?? '',
            'Total Amount'   => '₹' . number_format((float)$b['total_amount'], 2),
            'Paid So Far'    => '₹' . number_format($paidTot, 2),
            'Balance Due'    => $due > 0 ? '₹' . number_format($due, 2) : 'Fully Paid ✓',
        ];
        if (!empty($b['vehicle_no'])) $summaryRows['Vehicle & ETA'] = $b['vehicle_no'] . ($b['eta_text'] ? ' (ETA: ' . $b['eta_text'] . ')' : '');

        $mailMap = [
            'booking_received' => ["Booking Received · $code", "We Received Your Catering Request!", "Thank you for choosing Swadista Caterers. Please complete your 30% advance payment (<strong>₹" . number_format((float)$b['advance_amount'], 2) . "</strong>) to lock your event date."],
            'payment_received' => ["Payment Confirmed · $code", "Payment Received — Thank You!", "We have received your payment of <strong>$amtFmt</strong>. Your booking summary is below:"],
            'dispatched'       => ["Order Dispatched · $code", "Your Catering Order Is On The Way!", "Your freshly prepared food has left our Bantwal kitchen!"],
            'reached'          => ["Crew Reached Venue · $code", "Our Crew Has Arrived at Your Venue!", "Our service team has reached your venue and is setting up the dining stations."],
            'reminder'         => ["Event Tomorrow · $code", "Reminder: Your Event Is Tomorrow!", "This is a friendly reminder for your upcoming event tomorrow. Our crew will arrive on time."],
            'completed'        => ["Thank You · $code", "Event Completed — Rate Your Experience!", "Thank you for celebrating with Swadista Caterers! Log in to your account to rate our food and service."],
        ];
        if (isset($mailMap[$key])) {
            [$mSubj, $mHead, $mBody] = $mailMap[$key];
            $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
            $trkUrl = "http://$host/swadist/track.php?id=" . (int)$bookingId;
            try { sw_send_booking_email($b['email'], $b['full_name'], $mSubj, $mHead, $mBody, $code, $summaryRows, $trkUrl); } catch (Throwable $e) {}
        }
    }

    return sms_send($conn, $key, $b['phone'], $vars, (int)$b['user_id'], (int)$bookingId);
}

/** Day-before reminders. Returns [sent, failed]. Safe to run many times a day. */
function send_event_reminders($conn) {
    $sent = 0; $failed = 0;
    $r = $conn->query("SELECT id FROM bookings
                       WHERE event_date = DATE_ADD(CURDATE(), INTERVAL 1 DAY)
                         AND status NOT IN ('Cancelled','Completed') AND reminder_sent = 0");
    while ($row = $r->fetch_assoc()) {
        $id = (int)$row['id'];
        if (sms_booking_event($conn, $id, 'reminder') !== 'Failed') {
            $conn->query("UPDATE bookings SET reminder_sent=1 WHERE id=$id");
            $sent++;
        } else $failed++;
    }
    return [$sent, $failed];
}

/* ===================== OTP ===================== */

/** Create + send an OTP. $purpose = 'register' | 'login'. Returns bool; sets $err, $demoCode. */
function otp_issue($conn, $phone, $purpose, &$err = null, &$demoCode = null) {
    $mobile = sms_normalize($phone);
    if (!$mobile) { $err = 'Enter a valid 10-digit Indian mobile number.'; return false; }

    $q = $conn->prepare("SELECT TIMESTAMPDIFF(SECOND, created_at, NOW()) AS s FROM otp_codes WHERE phone=? AND purpose=? ORDER BY id DESC LIMIT 1");
    $q->bind_param('ss', $mobile, $purpose); $q->execute();
    $last = $q->get_result()->fetch_assoc();
    if ($last && (int)$last['s'] < 30) { $err = 'Please wait ' . (30 - (int)$last['s']) . ' seconds before requesting another OTP.'; return false; }

    $q = $conn->prepare("SELECT COUNT(*) c FROM otp_codes WHERE phone=? AND created_at > DATE_SUB(NOW(), INTERVAL 1 HOUR)");
    $q->bind_param('s', $mobile); $q->execute();
    if ((int)$q->get_result()->fetch_assoc()['c'] >= 5) { $err = 'Too many OTP requests. Please try again after an hour.'; return false; }

    $code = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    $hash = password_hash($code, PASSWORD_DEFAULT);

    $q = $conn->prepare("UPDATE otp_codes SET used=1 WHERE phone=? AND purpose=? AND used=0");
    $q->bind_param('ss', $mobile, $purpose); $q->execute();

    $mins = (int)OTP_VALID_MINUTES;
    $q = $conn->prepare("INSERT INTO otp_codes (phone, purpose, code_hash, expires_at) VALUES (?,?,?, DATE_ADD(NOW(), INTERVAL $mins MINUTE))");
    $q->bind_param('sss', $mobile, $purpose, $hash); $q->execute();
    $otpId = $q->insert_id;

    $status = sms_send($conn, 'otp', $phone, [$code]);
    if ($status === 'Failed') {
        $conn->query("UPDATE otp_codes SET used=1 WHERE id=" . (int)$otpId);
        $err = 'We could not send the SMS right now. Please try again in a moment.';
        return false;
    }
    $demoCode = ($status === 'Demo') ? $code : null;
    return true;
}

/** Check an OTP. Max 5 wrong tries per code. */
function otp_verify($conn, $phone, $purpose, $code, &$err = null) {
    $mobile = sms_normalize($phone);
    $code   = preg_replace('/\D/', '', (string)$code);
    if (!$mobile || strlen($code) !== 6) { $err = 'Enter the 6-digit OTP.'; return false; }

    $q = $conn->prepare("SELECT id, code_hash, attempts FROM otp_codes WHERE phone=? AND purpose=? AND used=0 AND expires_at > NOW() ORDER BY id DESC LIMIT 1");
    $q->bind_param('ss', $mobile, $purpose); $q->execute();
    $row = $q->get_result()->fetch_assoc();
    if (!$row) { $err = 'This OTP has expired. Please request a new one.'; return false; }

    $id = (int)$row['id'];
    if ((int)$row['attempts'] >= 5) { $conn->query("UPDATE otp_codes SET used=1 WHERE id=$id"); $err = 'Too many wrong attempts. Please request a new OTP.'; return false; }

    if (!password_verify($code, $row['code_hash'])) {
        $conn->query("UPDATE otp_codes SET attempts=attempts+1 WHERE id=$id");
        $left = 4 - (int)$row['attempts'];
        $err = $left > 0 ? "Incorrect OTP. $left attempt" . ($left > 1 ? 's' : '') . ' left.' : 'Incorrect OTP. Please request a new one.';
        return false;
    }
    $conn->query("UPDATE otp_codes SET used=1 WHERE id=$id");
    return true;
}
