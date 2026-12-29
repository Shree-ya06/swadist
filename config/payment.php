<?php
/**
 * Swadista — Payment Gateway Configuration (Razorpay + Demo Fallback)
 * Secrets can be set via environment variables or Admin -> Capacity & Settings (config/payment_settings.json).
 */
$__payCfgFile = __DIR__ . '/payment_settings.json';
$__payCfg = file_exists($__payCfgFile) ? (json_decode(file_get_contents($__payCfgFile), true) ?: []) : [];

define('RAZORPAY_KEY_ID',         $__payCfg['key_id']         ?? (getenv('RAZORPAY_KEY_ID')         ?: ''));
define('RAZORPAY_KEY_SECRET',     $__payCfg['key_secret']     ?? (getenv('RAZORPAY_KEY_SECRET')     ?: ''));
define('RAZORPAY_WEBHOOK_SECRET', $__payCfg['webhook_secret'] ?? (getenv('RAZORPAY_WEBHOOK_SECRET') ?: ''));

function razorpay_is_configured() {
    return RAZORPAY_KEY_ID !== '' && RAZORPAY_KEY_SECRET !== '';
}

function razorpay_create_order($amountInr, $receiptCode) {
    if (!razorpay_is_configured() || !function_exists('curl_init')) {
        return [false, 'Razorpay is not configured or PHP cURL is disabled.'];
    }
    $payload = json_encode([
        'amount'          => (int)round($amountInr * 100),
        'currency'        => 'INR',
        'receipt'         => $receiptCode,
        'payment_capture' => 1,
    ]);
    $ch = curl_init('https://api.razorpay.com/v1/orders');
    curl_setopt_array($ch, [
        CURLOPT_USERPWD        => RAZORPAY_KEY_ID . ':' . RAZORPAY_KEY_SECRET,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $payload,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 6,
        CURLOPT_TIMEOUT        => 15,
        CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
    ]);
    $resp = curl_exec($ch);
    $err  = curl_error($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($resp === false) return [false, 'Gateway network error: ' . $err];
    $json = json_decode($resp, true);
    if ($code >= 200 && $code < 300 && !empty($json['id'])) {
        return [true, $json];
    }
    return [false, $json['error']['description'] ?? 'Could not initiate Razorpay order.'];
}
