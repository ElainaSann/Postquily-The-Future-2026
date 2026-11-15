<?php
/**
 * Gmail SMTP Mailer – DNS-resilient with SSL fallback.
 * Strategy: resolve IP via gethostbyname → port 587 STARTTLS → fallback port 465 SSL.
 */

define('SMTP_ERROR_LOG', ROOT . '/api/smtp_error.log');

function smtpLog(string $msg): void {
    @file_put_contents(SMTP_ERROR_LOG, date('Y-m-d H:i:s') . ' | ' . $msg . PHP_EOL, FILE_APPEND);
}

function smtpReadLine($fp): string {
    $line = @fgets($fp, 4096);
    if ($line === false) return '';
    return $line;
}

function smtpReadResponse($fp): string {
    $response = '';
    while (true) {
        $line = smtpReadLine($fp);
        if ($line === '') break;
        $response .= $line;
        if (strlen($line) >= 4 && $line[3] === ' ') break;
    }
    return $response;
}

function smtpCommand($fp, string $cmd, string $expect = ''): string {
    fwrite($fp, $cmd . "\r\n");
    fflush($fp);
    $resp = smtpReadResponse($fp);
    if ($expect !== '' && strpos($resp, $expect) === false) {
        smtpLog("CMD [$cmd] => " . trim(substr($resp, 0, 200)));
    }
    return $resp;
}

/**
 * Resolve hostname to IP, with fallback to known Gmail IPs.
 */
function smtpResolveHost(string $hostname): string {
    // Try native DNS first
    $ip = gethostbyname($hostname);
    if ($ip !== $hostname && filter_var($ip, FILTER_VALIDATE_IP)) {
        smtpLog("Resolved $hostname => $ip");
        return $ip;
    }

    // Hardcoded fallback: known Gmail SMTP IPs
    $gmailIps = [
        '74.125.140.108',   // gmail-smtp-in.l.google.com
        '74.125.140.109',
        '142.250.113.108',
        '142.250.113.109',
        '74.125.200.108',
        '173.194.222.108',
        '64.233.190.108',
    ];

    // Try each IP quickly
    foreach ($gmailIps as $testIp) {
        $fp = @fsockopen($testIp, 587, $errno, $errstr, 3);
        if ($fp) {
            fclose($fp);
            smtpLog("Resolved $hostname => $testIp (hardcoded fallback, verified open)");
            return $testIp;
        }
    }

    // Last resort: return first IP
    smtpLog("Using first hardcoded IP for $hostname: " . $gmailIps[0]);
    return $gmailIps[0];
}

/**
 * Try connecting via port 587 (STARTTLS) using resolved IP.
 */
function smtpConnect587(string $ip) {
    $errno = 0;
    $errstr = '';
    $fp = @fsockopen($ip, 587, $errno, $errstr, 15);
    if (!$fp) {
        smtpLog("Port 587 connection failed to $ip: $errno - $errstr");
        return null;
    }
    stream_set_timeout($fp, 15);

    $banner = smtpReadResponse($fp);
    if (strpos($banner, '220') === false) {
        smtpLog("Port 587 bad banner from $ip: " . trim(substr($banner, 0, 200)));
        fclose($fp);
        return null;
    }
    smtpLog("Port 587 banner OK from $ip");

    // EHLO
    $resp = smtpCommand($fp, 'EHLO ' . SMTP_HOST, '250');
    if (strpos($resp, '250') === false) { fclose($fp); return null; }

    // STARTTLS
    $resp = smtpCommand($fp, 'STARTTLS', '220');
    if (strpos($resp, '220') === false) {
        smtpLog("STARTTLS rejected from $ip");
        fclose($fp);
        return null;
    }

    // TLS - try multiple methods
    $tlsMethods = [
        STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT,
        STREAM_CRYPTO_METHOD_TLS_CLIENT,
        STREAM_CRYPTO_METHOD_TLSv1_1_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT,
    ];
    $crypto = false;
    foreach ($tlsMethods as $method) {
        $crypto = @stream_socket_enable_crypto($fp, true, $method);
        if ($crypto) break;
    }
    if (!$crypto) {
        smtpLog("TLS handshake failed on port 587 from $ip");
        fclose($fp);
        return null;
    }
    smtpLog("TLS established on port 587 from $ip");

    // EHLO after TLS
    $resp = smtpCommand($fp, 'EHLO ' . SMTP_HOST, '250');
    if (strpos($resp, '250') === false) { fclose($fp); return null; }

    return $fp;
}

/**
 * Try connecting via port 465 (implicit SSL) using resolved IP.
 */
function smtpConnect465(string $ip) {
    $errno = 0;
    $errstr = '';
    $context = stream_context_create([
        'ssl' => [
            'crypto_method' => STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT,
            'verify_peer'   => true,
            'verify_peer_name' => false,
        ]
    ]);
    $fp = @stream_socket_client("ssl://$ip:465", $errno, $errstr, 15, STREAM_CLIENT_CONNECT, $context);
    if (!$fp) {
        $fp = @fsockopen("ssl://$ip", 465, $errno, $errstr, 15);
    }
    if (!$fp) {
        smtpLog("Port 465 connection failed to $ip: $errno - $errstr");
        return null;
    }
    stream_set_timeout($fp, 15);

    $banner = smtpReadResponse($fp);
    if (strpos($banner, '220') === false) {
        smtpLog("Port 465 bad banner from $ip: " . trim(substr($banner, 0, 200)));
        fclose($fp);
        return null;
    }
    smtpLog("Port 465 banner OK from $ip (implicit SSL)");

    // EHLO
    $resp = smtpCommand($fp, 'EHLO ' . SMTP_HOST, '250');
    if (strpos($resp, '250') === false) { fclose($fp); return null; }

    return $fp;
}

function smtpAuthenticate($fp): bool {
    $resp = smtpCommand($fp, 'AUTH LOGIN', '334');
    if (strpos($resp, '334') === false) { return false; }

    $resp = smtpCommand($fp, base64_encode(SMTP_USER), '334');
    if (strpos($resp, '334') === false) { return false; }

    $resp = smtpCommand($fp, base64_encode(SMTP_PASS), '235');
    if (strpos($resp, '235') === false) {
        smtpLog("AUTH password rejected: " . trim(substr($resp, 0, 200)));
        return false;
    }

    smtpLog("AUTH successful");
    return true;
}

function smtpConnect() {
    $ip = smtpResolveHost(SMTP_HOST);

    // Try port 587 first (STARTTLS)
    smtpLog("Trying port 587 (STARTTLS) to $ip...");
    $fp = smtpConnect587($ip);
    if ($fp && smtpAuthenticate($fp)) {
        smtpLog("Connected via port 587 STARTTLS to $ip");
        return $fp;
    }
    if ($fp) fclose($fp);

    // Fallback: port 465 (implicit SSL)
    smtpLog("Trying port 465 (SSL) to $ip...");
    $fp = smtpConnect465($ip);
    if ($fp && smtpAuthenticate($fp)) {
        smtpLog("Connected via port 465 SSL to $ip");
        return $fp;
    }
    if ($fp) fclose($fp);

    smtpLog("All connection methods failed for " . SMTP_HOST);
    return null;
}

function smtpSendMail(string $toEmail, string $subject, string $htmlBody): bool {
    $fp = smtpConnect();
    if (!$fp) return false;

    $from = SMTP_USER;

    $resp = smtpCommand($fp, "MAIL FROM:<{$from}>", '250');
    if (strpos($resp, '250') === false) {
        smtpLog("MAIL FROM failed: " . trim(substr($resp, 0, 200)));
        @fwrite($fp, "QUIT\r\n"); fclose($fp);
        return false;
    }

    $resp = smtpCommand($fp, "RCPT TO:<{$toEmail}>", '250');
    if (strpos($resp, '250') === false) {
        smtpLog("RCPT TO failed for $toEmail: " . trim(substr($resp, 0, 200)));
        @fwrite($fp, "QUIT\r\n"); fclose($fp);
        return false;
    }

    $resp = smtpCommand($fp, 'DATA', '354');
    if (strpos($resp, '354') === false) {
        smtpLog("DATA failed: " . trim(substr($resp, 0, 200)));
        @fwrite($fp, "QUIT\r\n"); fclose($fp);
        return false;
    }

    $headers  = "From: " . SMTP_FROM_NAME . " <{$from}>\r\n";
    $headers .= "To: <{$toEmail}>\r\n";
    $headers .= "Subject: =?UTF-8?B?" . base64_encode($subject) . "?=\r\n";
    $headers .= "MIME-Version: 1.0\r\n";
    $headers .= "Content-Type: text/html; charset=UTF-8\r\n";
    $headers .= "Content-Transfer-Encoding: base64\r\n";
    $headers .= "Date: " . date('r') . "\r\n";
    $headers .= "Message-ID: <" . bin2hex(random_bytes(16)) . "@" . SMTP_HOST . ">\r\n";

    $encodedBody = chunk_split(base64_encode($htmlBody));
    fwrite($fp, $headers . "\r\n" . $encodedBody . ".\r\n");
    fflush($fp);

    $resp = smtpReadResponse($fp);
    if (strpos($resp, '250') === false) {
        smtpLog("DATA body failed: " . trim(substr($resp, 0, 200)));
        @fwrite($fp, "QUIT\r\n"); fclose($fp);
        return false;
    }

    @fwrite($fp, "QUIT\r\n");
    fclose($fp);

    smtpLog("Email sent to $toEmail successfully");
    return true;
}

function generateLoginOtp(): string {
    return str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
}

function sendLoginOtpEmail(string $email, string $username, string $otp): bool {
    $html = emailLayout('Login Verification', $username, '
        <div style="text-align:center;margin-bottom:32px;">
            <div style="display:inline-block;background:linear-gradient(135deg,#0d6efd,#0056b3);width:72px;height:72px;border-radius:50%;line-height:72px;margin-bottom:16px;">
                <span style="font-size:32px;">&#x1f510;</span>
            </div>
        </div>
        <h1 style="font-size:24px;font-weight:800;margin:0 0 8px;color:#000;">Verifikasi Login</h1>
        <p style="color:#666;font-size:15px;line-height:1.6;margin:0 0 24px;">
            Hi <strong style="color:#000;">' . htmlspecialchars($username) . '</strong>,<br>
            gunakan kode di bawah ini untuk menyelesaikan login kamu:
        </p>
        <div style="background:linear-gradient(135deg,#0d6efd,#0056b3);border-radius:16px;padding:24px 40px;margin:20px 0;display:inline-block;">
            <span style="font-size:36px;font-weight:900;letter-spacing:12px;color:#fff;font-family:monospace;">' . $otp . '</span>
        </div>
        <p style="font-size:13px;color:#999;margin-top:20px;line-height:1.5;">
            Kode ini berlaku selama <strong>5 menit</strong>.<br>
            Jika kamu tidak meminta login ini, abaikan email ini.
        </p>
    ');

    return smtpSendMail($email, 'Kode Login kamu - Postquily', $html);
}

function sendPasswordResetOtpEmail(string $email, string $username, string $otp): bool {
    $html = emailLayout('Reset Password', $username, '
        <div style="text-align:center;margin-bottom:32px;">
            <div style="display:inline-block;background:linear-gradient(135deg,#0d6efd,#0056b3);width:72px;height:72px;border-radius:50%;line-height:72px;margin-bottom:16px;">
                <span style="font-size:32px;">&#x1f511;</span>
            </div>
        </div>
        <h1 style="font-size:24px;font-weight:800;margin:0 0 8px;color:#000;">Reset Password</h1>
        <p style="color:#666;font-size:15px;line-height:1.6;margin:0 0 24px;">
            Hi <strong style="color:#000;">' . htmlspecialchars($username) . '</strong>,<br>
            kamu baru saja meminta untuk mereset password. Gunakan kode di bawah ini:
        </p>
        <div style="background:linear-gradient(135deg,#0d6efd,#0056b3);border-radius:16px;padding:24px 40px;margin:20px 0;display:inline-block;">
            <span style="font-size:36px;font-weight:900;letter-spacing:12px;color:#fff;font-family:monospace;">' . $otp . '</span>
        </div>
        <p style="font-size:13px;color:#999;margin-top:20px;line-height:1.5;">
            Kode ini berlaku selama <strong>5 menit</strong>.<br>
            Jika kamu tidak meminta reset password, abaikan email ini.
        </p>
    ');

    return smtpSendMail($email, 'Kode Reset Password kamu - Postquily', $html);
}

function emailLayout(string $title, string $username, string $bodyContent): string {
    return '<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
</head>
<body style="margin:0;padding:0;background:#f0f2f5;font-family:\'Segoe UI\',Helvetica,Arial,sans-serif;">
<table width="100%" cellpadding="0" cellspacing="0" style="background:#f0f2f5;padding:40px 16px;">
<tr><td align="center">
<table width="100%" cellpadding="0" cellspacing="0" style="max-width:520px;background:#ffffff;border-radius:20px;overflow:hidden;box-shadow:0 4px 24px rgba(0,0,0,0.06);">
    <tr>
        <td style="background:linear-gradient(135deg,#000 0%,#1a1a1a 100%);padding:28px 32px;text-align:center;">
            <div style="width:48px;height:48px;border-radius:50%;background:linear-gradient(135deg,#0d6efd,#0056b3);display:inline-block;line-height:48px;margin-bottom:8px;">
                <span style="font-size:22px;color:#fff;font-weight:900;">P</span>
            </div>
            <br>
            <span style="font-size:18px;font-weight:800;color:#ffffff;letter-spacing:0.5px;">Postquily</span>
        </td>
    </tr>
    <tr>
        <td style="padding:36px 32px 28px;text-align:center;">
            ' . $bodyContent . '
        </td>
    </tr>
    <tr>
        <td style="padding:0 32px;">
            <div style="height:1px;background:linear-gradient(90deg,transparent,#e0e0e0,transparent);"></div>
        </td>
    </tr>
    <tr>
        <td style="padding:20px 32px 24px;text-align:center;">
            <p style="font-size:12px;color:#aaa;margin:0 0 6px;">Postquily &mdash; share your thoughts</p>
            <p style="font-size:11px;color:#ccc;margin:0;">&copy; ' . date('Y') . ' Postquily. All rights reserved.</p>
        </td>
    </tr>
</table>
</td></tr>
</table>
</body>
</html>';
}
