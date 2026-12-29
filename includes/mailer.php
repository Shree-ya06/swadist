<?php
/**
 * Swadista — Lightweight Pure-PHP Gmail SSL SMTP Mailer (No Composer required)
 */
require_once __DIR__ . '/../config/mail.php';

function mail_is_configured() {
    return MAIL_SMTP_USER !== '' && MAIL_SMTP_PASS !== '';
}

function sw_smtp_read($fp) {
    $data = '';
    while ($line = fgets($fp, 515)) {
        $data .= $line;
        if (isset($line[3]) && $line[3] === ' ') break;
    }
    return $data;
}

function sw_smtp_cmd($fp, $cmd, $expectCode) {
    fwrite($fp, $cmd . "\r\n");
    $resp = sw_smtp_read($fp);
    $code = (int)substr($resp, 0, 3);
    if ($code !== $expectCode) {
        return [false, trim($resp)];
    }
    return [true, trim($resp)];
}

/**
 * Send an HTML email via Gmail SSL SMTP (port 465).
 * Returns [bool $ok, string $errorOrInfo].
 */
function sw_send_email($toEmail, $toName, $subject, $htmlBody) {
    if (!mail_is_configured()) {
        return [false, 'Gmail App Password not configured yet.'];
    }
    if (!filter_var($toEmail, FILTER_VALIDATE_EMAIL)) {
        return [false, 'Invalid recipient email address.'];
    }

    $ctx = stream_context_create([
        'ssl' => ['verify_peer' => false, 'verify_peer_name' => false, 'allow_self_signed' => true]
    ]);
    $fp = @stream_socket_client('ssl://' . MAIL_SMTP_HOST . ':' . MAIL_SMTP_PORT, $errno, $errstr, 12, STREAM_CLIENT_CONNECT, $ctx);
    if (!$fp) {
        return [false, "SMTP connection failed ($errno): $errstr"];
    }
    stream_set_timeout($fp, 12);

    $greet = sw_smtp_read($fp);
    if ((int)substr($greet, 0, 3) !== 220) { fclose($fp); return [false, 'SMTP greeting error: ' . trim($greet)]; }

    foreach ([
        ["EHLO localhost", 250, 'EHLO'],
        ["AUTH LOGIN", 334, 'AUTH LOGIN'],
        [base64_encode(MAIL_SMTP_USER), 334, 'Gmail Username'],
        [base64_encode(str_replace(' ', '', MAIL_SMTP_PASS)), 235, 'Gmail App Password'],
        ["MAIL FROM:<" . MAIL_SMTP_USER . ">", 250, 'MAIL FROM'],
        ["RCPT TO:<$toEmail>", 250, 'RCPT TO'],
        ["DATA", 354, 'DATA'],
    ] as [$cmd, $code, $stepName]) {
        [$ok, $msg] = sw_smtp_cmd($fp, $cmd, $code);
        if (!$ok) {
            fclose($fp);
            if (str_contains($msg, '535')) {
                return [false, 'Google rejected the password (535). Use a 16-character Google App Password (not your regular Gmail password) created for ' . MAIL_SMTP_USER . '.'];
            }
            return [false, "SMTP error at $stepName: $msg"];
        }
    }

    $safeSubj = '=?UTF-8?B?' . base64_encode($subject) . '?=';
    $logoPath = __DIR__ . '/../assets/img/swadista-profile-logo.png';
    $hasLogo  = file_exists($logoPath);

    $headers  = "From: " . MAIL_FROM_NAME . " <" . MAIL_SMTP_USER . ">\r\n";
    $headers .= "To: $toName <$toEmail>\r\n";
    $headers .= "Subject: $safeSubj\r\n";
    $headers .= "MIME-Version: 1.0\r\n";
    $headers .= "Date: " . date('r') . "\r\n";

    if ($hasLogo && str_contains($htmlBody, 'cid:swadista_logo')) {
        $boundary = 'sw_rel_' . bin2hex(random_bytes(8));
        $headers .= "Content-Type: multipart/related; boundary=\"$boundary\"\r\n\r\n";
        $logoB64  = chunk_split(base64_encode(file_get_contents($logoPath)));
        $bodyPart = "--$boundary\r\n"
                  . "Content-Type: text/html; charset=UTF-8\r\n"
                  . "Content-Transfer-Encoding: base64\r\n\r\n"
                  . chunk_split(base64_encode($htmlBody)) . "\r\n"
                  . "--$boundary\r\n"
                  . "Content-Type: image/png; name=\"swadista-logo.png\"\r\n"
                  . "Content-Transfer-Encoding: base64\r\n"
                  . "Content-ID: <swadista_logo>\r\n"
                  . "Content-Disposition: inline; filename=\"swadista-logo.png\"\r\n\r\n"
                  . $logoB64 . "\r\n"
                  . "--$boundary--";
        $payload = $headers . $bodyPart . "\r\n.";
    } else {
        $headers .= "Content-Type: text/html; charset=UTF-8\r\n\r\n";
        $payload = $headers . str_replace("\n.", "\n..", $htmlBody) . "\r\n.";
    }

    [$ok, $msg] = sw_smtp_cmd($fp, $payload, 250);
    fwrite($fp, "QUIT\r\n");
    fclose($fp);

    return [$ok, $ok ? 'Email sent' : $msg];
}

function sw_email_shell($badgeHtml, $headline, $bodyHtml, $ctaUrl = '', $ctaLabel = '') {
    $ctaBlock = ($ctaUrl !== '' && $ctaLabel !== '')
        ? '<div style="margin:22px 0 8px;"><a href="' . htmlspecialchars($ctaUrl) . '" style="display:inline-block;background:#18181B;color:#FBBF24;text-decoration:none;font-weight:700;font-size:14px;padding:12px 24px;border-radius:30px;border:1px solid #D97706;">' . htmlspecialchars($ctaLabel) . '</a></div>'
        : '';

    return '<div style="background:#F4F4F5;padding:24px 12px;font-family:Arial,Helvetica,sans-serif;">'
         . '<div style="max-width:600px;margin:0 auto;background:#FFFFFF;border:1px solid #E4E4E7;border-radius:16px;overflow:hidden;box-shadow:0 6px 24px rgba(0,0,0,0.06);">'
         . '<div style="background:linear-gradient(135deg,#09090B,#18181B);padding:20px 28px;border-bottom:3px solid #D97706;">'
         . '<table cellpadding="0" cellspacing="0" border="0"><tr>'
         . '<td style="padding-right:14px;vertical-align:middle;"><img src="cid:swadista_logo" width="46" height="46" alt="Swadista" style="border-radius:12px;display:block;border:1px solid #D97706;"></td>'
         . '<td style="vertical-align:middle;"><div style="font-size:22px;font-weight:800;color:#FFFFFF;letter-spacing:-0.3px;">Swad<span style="color:#F59E0B;">ista</span> <span style="font-weight:400;font-size:14px;color:#A1A1AA;">Caterers</span></div>'
         . '<div style="font-size:11px;color:#FBBF24;letter-spacing:1.2px;text-transform:uppercase;margin-top:3px;">Chef-Crafted Catering · Tracked Pin to Pin</div></td>'
         . '</tr></table>'
         . '</div>'
         . '<div style="padding:28px;">'
         . $badgeHtml
         . '<h2 style="margin:0 0 12px;font-size:21px;color:#18181B;line-height:1.3;">' . htmlspecialchars($headline) . '</h2>'
         . $bodyHtml
         . $ctaBlock
         . '</div>'
         . '<div style="background:#FAFAFA;border-top:1px solid #E4E4E7;padding:20px 28px;">'
         . '<div style="font-size:12px;font-weight:700;color:#18181B;text-transform:uppercase;letter-spacing:0.8px;margin-bottom:6px;">About Swadista Caterers</div>'
         . '<p style="margin:0 0 10px;font-size:12px;color:#52525B;line-height:1.55;">Based at Main Road, Bantwal (574211), Swadista Caterers delivers bespoke vegetarian &amp; non-vegetarian spreads for weddings, receptions, corporate events, and family celebrations across Karnataka with trained service crews and 9-stage live tracking.</p>'
         . '<div style="font-size:12px;color:#71717A;line-height:1.6;">'
         . '<strong>Address:</strong> Main Road, Bantwal — 574211 &nbsp;|&nbsp; '
         . '<strong>Phone:</strong> +91 98765 43210 &nbsp;|&nbsp; '
         . '<strong>Email:</strong> swadistcaterers@gmail.com'
         . '</div>'
         . '</div>'
         . '</div></div>';
}

function sw_send_otp_email($toEmail, $toName, $otpCode, $purpose = 'verification') {
    $subj = "Your Swadista Verification Code: $otpCode";
    $badge = '<div style="display:inline-block;background:#FEF3C7;color:#92400E;font-weight:700;font-size:11px;padding:4px 12px;border-radius:20px;margin-bottom:12px;letter-spacing:0.8px;text-transform:uppercase;">Security Verification</div>';
    $body  = '<p style="margin:0 0 12px;color:#18181B;font-size:14px;">Dear <strong>' . htmlspecialchars($toName) . '</strong>,</p>'
           . '<p style="margin:0 0 18px;color:#3F3F46;font-size:14px;line-height:1.6;">Please enter the 6-digit One-Time Password (OTP) below to complete your ' . htmlspecialchars($purpose) . ' with Swadista Caterers:</p>'
           . '<div style="background:#FAFAFA;border:2px dashed #D97706;border-radius:12px;padding:18px;text-align:center;font-size:32px;font-weight:800;letter-spacing:10px;color:#18181B;margin-bottom:18px;">' . htmlspecialchars($otpCode) . '</div>'
           . '<p style="margin:0;font-size:13px;color:#71717A;">This code expires in <strong>10 minutes</strong>. For your security, never share this OTP with anyone.</p>';
    $html = sw_email_shell($badge, 'Verify Your Account', $body);
    return sw_send_email($toEmail, $toName, $subj, $html);
}

function sw_send_booking_email($toEmail, $toName, $subject, $headline, $messageHtml, $bookingCode = '', array $summaryRows = [], $trackUrl = '') {
    $badge = $bookingCode !== '' ? '<div style="display:inline-block;background:#FEF3C7;color:#92400E;font-weight:700;font-size:12px;padding:5px 14px;border-radius:20px;margin-bottom:14px;letter-spacing:.6px;">ORDER ' . htmlspecialchars($bookingCode) . '</div>' : '';
    $tableHtml = '';
    if (!empty($summaryRows)) {
        $tableHtml .= '<table width="100%" cellpadding="9" cellspacing="0" style="border-collapse:collapse;margin:18px 0 8px;background:#FAFAFA;border:1px solid #E4E4E7;border-radius:10px;font-size:13px;">';
        foreach ($summaryRows as $lbl => $val) {
            if ($val === '' || $val === null) continue;
            $tableHtml .= '<tr>'
                        . '<td style="border-bottom:1px solid #E4E4E7;color:#71717A;font-weight:600;width:36%;">' . htmlspecialchars($lbl) . '</td>'
                        . '<td style="border-bottom:1px solid #E4E4E7;color:#18181B;font-weight:600;">' . htmlspecialchars($val) . '</td>'
                        . '</tr>';
        }
        $tableHtml .= '</table>';
    }
    $body = '<p style="margin:0 0 12px;color:#18181B;font-size:14px;">Dear <strong>' . htmlspecialchars($toName) . '</strong>,</p>'
          . '<div style="color:#3F3F46;font-size:14px;line-height:1.65;">' . $messageHtml . '</div>'
          . $tableHtml;
    $html = sw_email_shell($badge, $headline, $body, $trackUrl, $trackUrl !== '' ? 'Track Your Order Live →' : '');
    return sw_send_email($toEmail, $toName, $subject, $html);
}
