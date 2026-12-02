<?php
/* Private-store helpers: directories are 0700, files 0600, and a deny-all .htaccess is added in case a store ever sits under the web root. */
if (!function_exists('aikxPrivateDir')) {
    function aikxPrivateDir(string $dir): bool {
        if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) return false;
        @chmod($dir, 0700);
        $deny = $dir . '/.htaccess';
        if (!is_file($deny)) { @file_put_contents($deny, "Require all denied\n<IfModule !mod_authz_core.c>\nOrder allow,deny\nDeny from all\n</IfModule>\n"); @chmod($deny, 0600); }
        return true;
    }
    function aikxWriteJson(string $path, array $data): bool {
        $tmp = $path . '.' . bin2hex(random_bytes(4)) . '.tmp';
        $json = json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);
        if ($json === false || @file_put_contents($tmp, $json, LOCK_EX) !== strlen($json)) { @unlink($tmp); return false; }
        @chmod($tmp, 0600);
        if (!@rename($tmp, $path)) { @unlink($tmp); return false; }
        return true;
    }
    function aikxLogEmailFailure(string $dir, string $id, string $reason): void {
        $line = gmdate('c') . ' lead=' . $id . ' email_failed reason=' . $reason . "\n";
        $log = $dir . '/email-failures.log';
        @file_put_contents($log, $line, FILE_APPEND | LOCK_EX); @chmod($log, 0600);
        error_log('aikonx enquiry email failed: lead=' . $id . ' reason=' . $reason);
    }
}
/* Server-side accepted enquiries only. Personal form contents go to the site owner, never Dapem. */
function aikxContact(array $post, array $server, array $config, callable $sendMail, callable $track, string $storage, ?string $leadStore = null): array {
    $id = (string)($post['dapem_event_id'] ?? '');
    if (!empty($post['bot-field'])) return [200, ['accepted' => false, 'ignored' => true]];
    $isAudit = trim((string)($post['form-name'] ?? 'contact')) === 'audit-popup';
    $email = trim((string)($post['email'] ?? ''));
    /* Domain name replaces the old Company field. Optional on the contact form, required for the audit popup. Any 'company' value is ignored. */
    $domainRaw = trim((string)($post['domain'] ?? ''));
    $domain = preg_replace('/[\r\n]+/', ' ', $domainRaw);
    $message = trim((string)($post['message'] ?? ''));
    $phone = '';
    $roleCode = ''; $revenueCode = '';
    $roles = ['owner_founder' => 'Business owner/founder', 'marketing' => 'Marketing manager or team', 'ecommerce' => 'E-commerce brand', 'agency' => 'Agency or freelancer', 'other' => 'Other'];
    $revenues = ['under_500k' => 'Under $500k', '500k_1m' => '$500k–$1M', '1m_5m' => '$1M–$5M', '5m_20m' => '$5M–$20M', '20m_plus' => '$20M+'];
    if ($isAudit) {
        $first = preg_replace('/[\r\n]+/', ' ', trim((string)($post['first_name'] ?? '')));
        $last = preg_replace('/[\r\n]+/', ' ', trim((string)($post['last_name'] ?? '')));
        $name = trim($first . ' ' . $last);
        $phone = trim((string)($post['phone'] ?? ''));
        $roleCode = trim((string)($post['role'] ?? ''));
        $revenueCode = trim((string)($post['revenue_range'] ?? ''));
        if ($first === '' || $last === '' || strlen($first) > 100 || strlen($last) > 100 || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 254 || preg_match('/[\r\n]/', $email)
            || $domain === '' || strlen($domainRaw) > 300 || strpos($domain, '.') === false || !preg_match('/^[0-9+\-() ]{6,20}$/', $phone))
            return [422, ['accepted' => false, 'error' => 'Please check your name, email, website and phone number.']];
        if (!isset($roles[$roleCode]) || ($revenueCode !== '' && !isset($revenues[$revenueCode])))
            return [422, ['accepted' => false, 'error' => 'Please check your answers.']];
    } else {
        $name = trim((string)($post['name'] ?? ''));
        if (!$name || strlen($name) > 200 || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 254 || preg_match('/[\r\n]/', $email) || strlen($domainRaw) > 300 || strlen($message) > 5000)
            return [422, ['accepted' => false, 'error' => 'Please check your name, email and message.']];
    }
    /* Qualification fields: allowlisted values (code => label for the owner email). Missing = 'Not provided'; unknown = rejected. Any stray 'term_openness' value is ignored. */
    $budgets = ['under_1500' => 'Under $1,500', '1500_3000' => '$1,500–$3,000', '3000_6000' => '$3,000–$6,000', '6000_plus' => '$6,000+'];
    $budgetCode = trim((string)($post['budget_band'] ?? ''));
    if ($budgetCode !== '' && !isset($budgets[$budgetCode]))
        return [422, ['accepted' => false, 'error' => 'Please check your budget answer.']];
    $clean = function ($v) { return preg_replace('/[\r\n]+/', ' ', substr(trim((string)$v), 0, 300)); };
    $landing = $clean($post['landing_page'] ?? '');
    $referrer = $clean($post['referrer_page'] ?? '');
    $branch = $clean($post['branch'] ?? '');
    if (!$id) { $hex = bin2hex(random_bytes(16)); $id = substr($hex,0,8).'-'.substr($hex,8,4).'-4'.substr($hex,13,3).'-a'.substr($hex,17,3).'-'.substr($hex,20); }
    if (!preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}$/i', $id)) return [400, ['accepted' => false, 'error' => 'Invalid submission identifier.']];
    if (!aikxPrivateDir($storage)) return [503, ['accepted' => false, 'error' => 'The enquiry service is temporarily unavailable.']];
    $lock = fopen($storage . '/' . $id . '.json', 'c+');
    if (!$lock || !flock($lock, LOCK_EX)) return [503, ['accepted' => false]];
    try {
        $existing = json_decode(stream_get_contents($lock), true);
        if (!empty($existing['accepted'])) {
            if (($post['dapem_analytics_consent'] ?? '') === 'granted' && empty($existing['trackingRecorded']) && !empty($existing['trackingEvent'])) {
                $existing['trackingRecorded'] = (bool)$track($existing['trackingEvent']);
                ftruncate($lock,0); rewind($lock); fwrite($lock,json_encode($existing)); fflush($lock);
            }
            unset($existing['trackingEvent']);
            return [200, $existing];
        }
        $testId = (string)($post['dapem_test_id'] ?? '');
        if ($testId && !preg_match('/^[a-f0-9-]{36}$/i', $testId)) return [400, ['accepted' => false, 'error' => 'Invalid tracking test identifier.']];
        $subject = ($testId ? '[Dapem tracking test] ' : '') . ($isAudit ? 'Free audit request' : 'Website enquiry');
        if ($isAudit) {
            $body = "Name: " . $name . "\nEmail: " . $email . "\nPhone: " . $phone . "\nDomain name: " . $domain
                . "\nRole: " . $roles[$roleCode] . "\nAnnual revenue: " . ($revenueCode !== '' ? $revenues[$revenueCode] : 'Not provided')
                . "\n\nLanding page: " . $landing . "\nReferrer: " . $referrer . "\nBranch: " . $branch;
        } else {
            $body = "Name: " . $name . "\nEmail: " . $email . "\nDomain name: " . ($domain !== '' ? $domain : 'Not provided') . "\n\n" . $message;
            $body .= "\n\nMonthly budget: " . ($budgetCode !== '' ? $budgets[$budgetCode] : 'Not provided')

                . "\nLanding page: " . $landing . "\nReferrer: " . $referrer . "\nBranch: " . $branch;
        }
        $services = ['ux_ui_design', 'conversion_rate_optimization', 'web_design', 'website_redesign', 'ai_marketing_automation', 'website_cost_guide', 'landing_pages', 'analytics_tracking', 'attribution_reporting', 'marketing_audits'];
        $service = (string)($post['service'] ?? '');
        if (!in_array($service, $services, true)) $service = '';
        $sourceUrl = trim((string)($post['source_url'] ?? ''));
        if (strlen($sourceUrl) > 300 || preg_match('/[\r\n]/', $sourceUrl) || !preg_match('#^https://aikonx\.com\.au/[A-Za-z0-9/_\-.]*$#', $sourceUrl)) $sourceUrl = '';
        $pageLabel = preg_replace('/[\r\n]+/', ' ', substr(trim((string)($post['page'] ?? '')), 0, 120));
        $extra = ($service ? "Service: " . $service . "\n" : '') . ($sourceUrl ? "Source URL: " . $sourceUrl . "\n" : '') . ($pageLabel ? "Page: " . $pageLabel . "\n" : '');
        if ($extra) $body = $extra . "\n" . $body;
        /* 1. Back up the full lead privately BEFORE anything is reported as accepted. */
        $leadStore = $leadStore ?: rtrim($storage, '/') . '/leads';
        $leadFields = [];
        foreach ($post as $k => $v) { if (is_string($v) && $k !== 'bot-field' && $k !== 'term_openness' && $k !== 'company') $leadFields[substr((string)$k, 0, 64)] = substr($v, 0, 5000); }
        $lead = ['id' => $id, 'received_at' => gmdate('Y-m-d\TH:i:s\Z'), 'form_name' => $isAudit ? 'audit-popup' : 'contact', 'page' => $pageLabel, 'source_url' => $sourceUrl, 'service' => $service,
            'fields' => $leadFields, 'email_subject' => $subject, 'email_body' => $body, 'email_status' => 'pending', 'email_attempts' => 0];
        $leadPath = $leadStore . '/' . $id . '.json';
        if (!aikxPrivateDir($leadStore) || !aikxWriteJson($leadPath, $lead)) return [503, ['accepted' => false, 'error' => 'Your enquiry could not be accepted. Please email hello@aikonx.com.au.']];
        /* 2. Send by authenticated email. A failure is logged and recorded on the lead, never lost. */
        try { $sent = $sendMail($email, $subject, $body); } catch (Throwable $e) { $sent = 'send_exception'; }
        $lead['email_attempts'] = 1; $lead['email_attempted_at'] = gmdate('Y-m-d\TH:i:s\Z');
        if ($sent === true) { $lead['email_status'] = 'sent'; }
        else {
            $reason = is_string($sent) ? substr(preg_replace('/[\r\n]+/', ' ', $sent), 0, 160) : 'send_failed';
            $lead['email_status'] = 'failed'; $lead['email_error'] = $reason;
            aikxLogEmailFailure($leadStore, $id, $reason);
        }
        aikxWriteJson($leadPath, $lead);
        $path = (string)($post['dapem_path'] ?? '/contact/');
        if (!in_array($path, ['/', '/contact', '/contact/'], true) && !preg_match('#^/services/[a-z0-9-]+/$#', $path)) $path = '/contact/';
        $event = ['eventId' => $id, 'event' => 'enquiry_received', 'path' => $path, 'formId' => $isAudit ? 'audit-popup' : 'contact', 'channel' => 'unknown', 'occurredAt' => gmdate('Y-m-d\TH:i:s\Z')];
        if ($testId) $event['testId'] = $testId;
        $recorded = false;
        if (($post['dapem_analytics_consent'] ?? '') === 'granted') $recorded = (bool)$track($event);
        $result = ['accepted' => true, 'eventId' => $id, 'trackingRecorded' => $recorded];
        $stored = $result;
        if (($post['dapem_analytics_consent'] ?? '') === 'granted' && !$recorded) $stored['trackingEvent'] = $event;
        ftruncate($lock, 0); rewind($lock); fwrite($lock, json_encode($stored)); fflush($lock);
        return [200, $result];
    } finally { flock($lock, LOCK_UN); fclose($lock); }
}
