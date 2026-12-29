<?php
/**
 * Swadista — SMS / OTP configuration (MSG91)
 * Settings saved via Admin -> SMS Log are stored in config/sms_settings.json.
 */
$__smsCfgFile = __DIR__ . '/sms_settings.json';
$__smsCfg = file_exists($__smsCfgFile) ? (json_decode(file_get_contents($__smsCfgFile), true) ?: []) : [];

define('SMS_MODE', 'msg91');
define('MSG91_AUTH_KEY', $__smsCfg['auth_key'] ?? (getenv('MSG91_AUTH_KEY') ?: ''));
define('MSG91_API_URL',  getenv('MSG91_API_URL') ?: 'https://control.msg91.com/api/v5/flow/');

/* MSG91 Flow Template IDs */
define('SMS_TPL_OTP',      $__smsCfg['tpl_otp']      ?? (getenv('MSG91_TPL_OTP')      ?: ''));
define('SMS_TPL_BOOKING',  $__smsCfg['tpl_booking']  ?? (getenv('MSG91_TPL_BOOKING')  ?: ''));
define('SMS_TPL_PAYMENT',  $__smsCfg['tpl_payment']  ?? (getenv('MSG91_TPL_PAYMENT')  ?: ''));
define('SMS_TPL_DISPATCH', $__smsCfg['tpl_dispatch'] ?? (getenv('MSG91_TPL_DISPATCH') ?: ''));
define('SMS_TPL_REACHED',  $__smsCfg['tpl_reached']  ?? (getenv('MSG91_TPL_REACHED')  ?: ''));
define('SMS_TPL_REMINDER', $__smsCfg['tpl_reminder'] ?? (getenv('MSG91_TPL_REMINDER') ?: ''));
define('SMS_TPL_THANKS',   $__smsCfg['tpl_thanks']   ?? (getenv('MSG91_TPL_THANKS')   ?: ''));

define('SMS_BRAND', 'Swadista');
define('OTP_VALID_MINUTES', 10);
