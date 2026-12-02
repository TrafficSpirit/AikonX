<?php
/* Authenticated SMTP sender (works with AWS SES SMTP or any SMTP provider). No credentials live in this file.
   Settings come from environment variables, or from ../.dapem/mail.json written at deploy time (never committed):
   AIKX_SMTP_HOST, AIKX_SMTP_PORT (default 587), AIKX_SMTP_USER, AIKX_SMTP_PASS, AIKX_SMTP_SECURE (tls = STARTTLS, ssl = implicit TLS; default tls), AIKX_MAIL_FROM (default hello@aikonx.com.au). */

function aikxMailConfig(string $privateDir): array {
    $keys = ['host' => 'AIKX_SMTP_HOST', 'port' => 'AIKX_SMTP_PORT', 'user' => 'AIKX_SMTP_USER', 'pass' => 'AIKX_SMTP_PASS', 'secure' => 'AIKX_SMTP_SECURE', 'from' => 'AIKX_MAIL_FROM'];
    $file = [];
    $path = $privateDir . '/mail.json';
    if (is_file($path)) { $decoded = json_decode((string)@file_get_contents($path), true); if (is_array($decoded)) $file = $decoded; }
    $cfg = [];
    foreach ($keys as $k => $env) {
        $v = getenv($env);
        if ($v === false || $v === '') $v = isset($file[$k]) ? (string)$file[$k] : (isset($file[$env]) ? (string)$file[$env] : '');
        $cfg[$k] = trim((string)$v);
    }
    if ($cfg['port'] === '') $cfg['port'] = '587';
    if ($cfg['secure'] === '') $cfg['secure'] = 'tls';
    if ($cfg['from'] === '') $cfg['from'] = 'hello@aikonx.com.au';
    return $cfg;
}

function aikxSmtpRead($fp): array {
    $text = ''; $code = 0;
    while (($line = fgets($fp, 1024)) !== false) {
        $text .= $line;
        if (strlen($line) >= 4 && $line[3] === ' ') { $code = (int)substr($line, 0, 3); break; }
        if (strlen($line) < 4) break;
    }
    return [$code, $text];
}

function aikxSmtpCmd($fp, string $cmd, array $okCodes): array {
    if ($cmd !== '') fwrite($fp, $cmd . "\r\n");
    $r = aikxSmtpRead($fp);
    if (!in_array($r[0], $okCodes, true)) throw new RuntimeException('SMTP ' . ($cmd === '' ? 'greeting' : strtok($cmd, ' ')) . ' failed with code ' . $r[0]);
    return $r;
}

/* Returns true on success or a short, secret-free failure reason. */
function aikxSmtpSend(array $cfg, string $from, array $to, string $replyTo, string $subject, string $body) {
    if ($cfg['host'] === '' || $cfg['user'] === '' || $cfg['pass'] === '') return 'smtp_not_configured';
    foreach (array_merge([$from, $replyTo], $to) as $addr) if (!filter_var($addr, FILTER_VALIDATE_EMAIL) || preg_match('/[\r\n]/', $addr)) return 'invalid_address';
    $fp = null;
    try {
        $implicit = $cfg['secure'] === 'ssl';
        $fp = @stream_socket_client(($implicit ? 'ssl://' : 'tcp://') . $cfg['host'] . ':' . (int)$cfg['port'], $errno, $errstr, 10);
        if (!$fp) return 'smtp_connect_failed';
        stream_set_timeout($fp, 15);
        aikxSmtpCmd($fp, '', [220]);
        $ehlo = 'EHLO aikonx.com.au';
        aikxSmtpCmd($fp, $ehlo, [250]);
        if (!$implicit) {
            aikxSmtpCmd($fp, 'STARTTLS', [220]);
            if (!@stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) return 'smtp_tls_failed';
            aikxSmtpCmd($fp, $ehlo, [250]);
        }
        aikxSmtpCmd($fp, 'AUTH LOGIN', [334]);
        aikxSmtpCmd($fp, base64_encode($cfg['user']), [334]);
        aikxSmtpCmd($fp, base64_encode($cfg['pass']), [235]);
        aikxSmtpCmd($fp, 'MAIL FROM:<' . $from . '>', [250]);
        foreach ($to as $rcpt) aikxSmtpCmd($fp, 'RCPT TO:<' . $rcpt . '>', [250, 251]);
        aikxSmtpCmd($fp, 'DATA', [354]);
        $domain = substr(strrchr($from, '@'), 1);
        $headers = [
            'Date: ' . date('r'),
            'From: ' . $from,
            'To: ' . implode(', ', $to),
            'Reply-To: ' . $replyTo,
            'Subject: ' . (preg_match('/[^\x20-\x7e]/', $subject) ? '=?UTF-8?B?' . base64_encode($subject) . '?=' : $subject),
            'Message-ID: <' . bin2hex(random_bytes(12)) . '@' . $domain . '>',
            'MIME-Version: 1.0',
            'Content-Type: text/plain; charset=UTF-8',
            'Content-Transfer-Encoding: base64',
        ];
        fwrite($fp, implode("\r\n", $headers) . "\r\n\r\n" . chunk_split(base64_encode($body), 76, "\r\n") . ".\r\n");
        $done = aikxSmtpRead($fp);
        if ($done[0] !== 250) throw new RuntimeException('SMTP DATA rejected with code ' . $done[0]);
        @fwrite($fp, "QUIT\r\n");
        return true;
    } catch (Throwable $e) {
        return substr(preg_replace('/[\r\n]+/', ' ', $e->getMessage()), 0, 160);
    } finally {
        if (is_resource($fp)) @fclose($fp);
    }
}
