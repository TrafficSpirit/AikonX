<?php
ini_set('display_errors', '0');
umask(0077);
require_once __DIR__ . '/contact-handler.php';
require_once __DIR__ . '/aikx-mailer.php';
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('Content-Type: application/json; charset=utf-8');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { http_response_code(405); header('Allow: POST'); echo '{"accepted":false}'; exit; }
if ((int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 16384) { http_response_code(413); echo '{"accepted":false}'; exit; }
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
if ($origin && !in_array($origin, ['https://aikonx.com.au', 'https://www.aikonx.com.au'], true)) { http_response_code(403); echo '{"accepted":false}'; exit; }
$private = dirname(__DIR__) . '/.dapem';
$config = is_file($private . '/measurement.json') ? json_decode(file_get_contents($private . '/measurement.json'), true) : null;
/* Dapem tracking is measurement only: a missing or invalid config, or missing cURL, never blocks an enquiry. */
$trackingOk = !(!is_array($config) || !preg_match('/^[a-f0-9]{64}$/', $config['secret'] ?? '') || !preg_match('#^https://dapem\.toolsforscale\.com/api/measurement/server/[a-f0-9]{48}$#', $config['endpoint'] ?? '') || !function_exists('curl_init'));
if (!$trackingOk) $config = ['secret' => '', 'endpoint' => ''];
// Limit public submissions without storing raw IP addresses or personal form contents.
$rateDir = $private . '/rate';
aikxPrivateDir($private);
aikxPrivateDir($rateDir);
/* Rate-limit key: the tracking secret when present, otherwise a private random salt kept beside the rate files. */
$rateSecret = $trackingOk ? $config['secret'] : '';
if ($rateSecret === '') {
    $saltFile = $rateDir . '/.salt';
    $salt = is_file($saltFile) ? trim((string)@file_get_contents($saltFile)) : '';
    if ($salt === '') { $salt = bin2hex(random_bytes(32)); @file_put_contents($saltFile, $salt); @chmod($saltFile, 0600); }
    $rateSecret = $salt !== '' ? $salt : hash('sha256', 'aikx-rate|' . __DIR__);
}
$rate = fopen($rateDir . '/' . hash_hmac('sha256', $_SERVER['REMOTE_ADDR'] ?? 'unknown', $rateSecret) . '.json', 'c+');
if (!$rate || !flock($rate, LOCK_EX)) { http_response_code(503); echo '{"accepted":false}'; exit; }
$window = json_decode(stream_get_contents($rate), true);
if (!$window || ($window['since'] ?? 0) < time() - 900) $window = ['since' => time(), 'count' => 0];
$window['count']++;
ftruncate($rate, 0); rewind($rate); fwrite($rate, json_encode($window)); flock($rate, LOCK_UN); fclose($rate);
if ($window['count'] > 10) { http_response_code(429); header('Retry-After: 900'); echo '{"accepted":false,"error":"Please wait before trying again."}'; exit; }
$mailCfg = aikxMailConfig($private);
$send = function ($replyTo, $subject, $body) use ($mailCfg) {
    return aikxSmtpSend($mailCfg, $mailCfg['from'], ['hello@aikonx.com.au', 'abhik@trafficradius.com.au'], $replyTo, $subject, $body);
};
$track = function ($event) use ($config, $trackingOk) {
    if (!$trackingOk) return false;
    try {
    $json = json_encode($event, JSON_UNESCAPED_SLASHES);
    $timestamp = (string)round(microtime(true) * 1000);
    $curl = curl_init($config['endpoint']);
    curl_setopt_array($curl, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $json, CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 3, CURLOPT_TIMEOUT => 8, CURLOPT_FOLLOWLOCATION => false, CURLOPT_PROTOCOLS => CURLPROTO_HTTPS, CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'X-Dapem-Timestamp: ' . $timestamp, 'X-Dapem-Signature: ' . hash_hmac('sha256', $timestamp . '.' . $json, $config['secret'])]]);
    $body = curl_exec($curl); $status = curl_getinfo($curl, CURLINFO_HTTP_CODE); curl_close($curl);
    $result = is_string($body) ? json_decode($body, true) : null;
    return $status === 200 && !empty($result['accepted']);
    } catch (Throwable $error) { return false; }
};
try { list($status, $response) = aikxContact($_POST, $_SERVER, $config, $send, $track, $private . '/submissions', $private . '/leads'); }
catch (Throwable $error) { $status = 503; $response = ['accepted' => false, 'error' => 'The enquiry service is temporarily unavailable.']; }
http_response_code($status);
if ($status === 200 && !empty($response['accepted']) && strpos($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json') === false) { header('Location: /thank-you/', true, 303); exit; }
echo json_encode($response);
