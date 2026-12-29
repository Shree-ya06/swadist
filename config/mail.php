<?php
/**
 * Swadista — Free Email OTP Configuration (Gmail SMTP)
 * Configure via Admin -> SMS & Email OTP Log (stored in config/mail_settings.json).
 */
$__mailCfgFile = __DIR__ . '/mail_settings.json';
$__mailCfg = file_exists($__mailCfgFile) ? (json_decode(file_get_contents($__mailCfgFile), true) ?: []) : [];

define('MAIL_SMTP_HOST', 'smtp.gmail.com');
define('MAIL_SMTP_PORT', 465); // SSL
define('MAIL_FROM_NAME', 'Swadista Caterers');
define('MAIL_SMTP_USER', $__mailCfg['smtp_user'] ?? (getenv('MAIL_SMTP_USER') ?: 'swadistcaterers@gmail.com'));
define('MAIL_SMTP_PASS', $__mailCfg['smtp_pass'] ?? (getenv('MAIL_SMTP_PASS') ?: ''));
