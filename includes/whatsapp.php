<?php
/**
 * includes/whatsapp.php — WhatsApp messages through the Meta API (Webglow Solution).
 *
 *   reg_wa_send_confirmation($conn, $row)       after a registration is confirmed
 *   reg_wa_send_addon($conn, $order)            after an add-on payment
 *   reg_wa_send_event($conn, $event, $row, $extra, $eventRef)   any template by event_key
 *   reg_wa_group_for_row($conn, $row)           delegate WhatsApp group for a confirmed delegate
 *
 * Templates live in the `whatsapp_templates` table (template name, language, variables,
 * header image). Every attempt is written to `whatsapp_logs`. Sending never stops a
 * registration: errors are logged and the function returns false.
 *
 * Settings (config.php): WA_ENABLED, WA_API_URL, WA_API_KEY, WA_PHONE_NO_ID,
 * WA_AUTH_HEADER, WA_AUTH_PREFIX, WA_HEADER_MEDIA_KEY, WA_TEST_NUMBERS.
 */

if (!function_exists('reg_wa_enabled')) {

    function reg_wa_conf(string $name, $default)
    {
        return defined($name) ? constant($name) : $default;
    }

    function reg_wa_enabled(): bool
    {
        return (bool)reg_wa_conf('WA_ENABLED', false)
            && (string)reg_wa_conf('WA_API_KEY', '') !== ''
            && (string)reg_wa_conf('WA_PHONE_NO_ID', '') !== '';
    }

    /** Digits only, with country code (registration.mobile is already stored that way). */
    function reg_wa_number(array $row): string
    {
        $num = preg_replace('/\D/', '', (string)($row['mobile'] ?? ''));
        $code = preg_replace('/\D/', '', (string)($row['mobile_code'] ?? ''));
        if ($num !== '' && $code !== '' && strpos($num, $code) !== 0 && strlen($num) <= 10) {
            $num = $code . $num;   // old rows saved without the dial code
        }
        return $num;
    }

    /** When WA_TEST_NUMBERS is set (comma list), only those numbers get messages. */
    function reg_wa_number_allowed(string $number): bool
    {
        $test = trim((string)reg_wa_conf('WA_TEST_NUMBERS', ''));
        if ($test === '') {
            return true;
        }
        $list = array_filter(array_map(function ($n) { return preg_replace('/\D/', '', $n); }, explode(',', $test)));
        return in_array($number, $list, true);
    }

    // ---------------------------------------------------------------------
    // Templates
    // ---------------------------------------------------------------------
    function reg_wa_template(mysqli $conn, string $eventKey): ?array
    {
        static $cache = [];
        if (array_key_exists($eventKey, $cache)) {
            return $cache[$eventKey];
        }
        $k   = reg_esc($conn, $eventKey);
        $res = @mysqli_query($conn, "SELECT * FROM whatsapp_templates WHERE event_key = '{$k}' AND is_active = 1 LIMIT 1");
        $row = $res ? mysqli_fetch_assoc($res) : null;
        return $cache[$eventKey] = ($row ?: null);
    }

    function reg_wa_media_url(string $path): string
    {
        $path = trim($path);
        if ($path === '' || preg_match('#^https?://#i', $path)) {
            return $path;
        }
        return rtrim((string)($GLOBALS['regPath'] ?? ''), '/') . '/' . ltrim($path, '/');
    }

    /** Values for {tokens} from a registration row (+ $extra overrides). */
    function reg_wa_tokens(mysqli $conn, array $row, array $extra = []): array
    {
        $base   = rtrim((string)($GLOBALS['regPath'] ?? ''), '/');
        $name   = trim(($row['fname'] ?? '') . ' ' . ($row['lname'] ?? ''));
        $title  = trim((string)($row['title'] ?? ''));
        $isUsd  = ($row['currency'] ?? 'INR') === 'USD';
        $amount = $isUsd ? (float)($row['usd_gtotal'] ?? 0) : (float)($row['gtotal'] ?? 0);
        $group  = !empty($row['reg_no']) ? reg_wa_group_for_row($conn, $row) : null;
        $form   = (($row['regTyp'] ?? '') === 'International') ? 'international.php' : 'index.php';

        $t = [
            'name'             => $name !== '' ? $name : 'Delegate',
            'first_name'       => trim((string)($row['fname'] ?? '')) ?: 'Delegate',
            'title_name'       => trim(($title !== '' ? $title . (substr($title, -1) === '.' ? ' ' : '. ') : '') . $name),
            'conference'       => defined('CONF_NAME') ? CONF_NAME : 'IRIA',
            'conference_dates' => defined('CONF_DATES') ? CONF_DATES : '',
            'venue'            => defined('CONF_VENUE') ? CONF_VENUE : '',
            'rid'              => (string)($row['rid'] ?? ''),
            'category'         => (string)($row['regCat'] ?? ''),
            'amount'           => $amount > 0 ? ($isUsd ? number_format($amount, 2) : number_format($amount)) : 'Complimentary',
            'currency_amount'  => $amount > 0 ? ($isUsd ? 'USD ' . number_format($amount, 2) : 'INR ' . number_format($amount)) : 'Complimentary',
            'email'            => (string)($row['email'] ?? ''),
            'mobile'           => (string)($row['mobile'] ?? ''),
            'receipt_url'      => !empty($row['srn']) ? reg_receipt_url($row) : $base . '/check-registration-status.php',
            'status_url'       => $base . '/check-registration-status.php',
            'register_url'     => $base . '/' . $form,
            'group_link'       => $group['invite_link'] ?? '',
            'group_name'       => $group['group_name'] ?? '',
            'helpdesk_email'   => defined('HELPDESK_EMAIL') ? HELPDESK_EMAIL : '',
            'helpdesk_phone'   => defined('HELPDESK_PHONE') ? HELPDESK_PHONE : '',
        ];
        $slab = reg_active_slab();
        if ($slab) {
            $t['slab_name'] = (string)$slab['name'];
            $t['slab_end']  = date('j M Y', strtotime((string)$slab['to']));
        }
        return array_merge($t, $extra);
    }

    /** "{name}" -> value. Meta rejects empty variables, so empty becomes "-". */
    function reg_wa_fill(array $params, array $tokens): array
    {
        $out = [];
        foreach ($params as $p) {
            $v = preg_replace_callback('/\{([a-z_]+)\}/', function ($m) use ($tokens) {
                return array_key_exists($m[1], $tokens) ? (string)$tokens[$m[1]] : $m[0];
            }, (string)$p);
            $v = trim(preg_replace('/\s+/', ' ', $v));   // no new lines / tabs in template variables
            $out[] = $v === '' ? '-' : mb_substr($v, 0, 1000);
        }
        return $out;
    }

    // ---------------------------------------------------------------------
    // Groups (filled in order by Registration number)
    // ---------------------------------------------------------------------
    function reg_wa_groups(mysqli $conn): array
    {
        static $groups = null;
        if ($groups !== null) {
            return $groups;
        }
        $groups = [];
        $res = @mysqli_query($conn, "SELECT * FROM whatsapp_groups WHERE is_active = 1 AND invite_link <> '' ORDER BY sort_order, id");
        while ($res && ($g = mysqli_fetch_assoc($res))) {
            $groups[] = $g;
        }
        return $groups;
    }

    /**
     * Group for a confirmed delegate: reg_no 1..800 -> group 1, 801..1600 -> group 2 ...
     * No groups in the table -> WHATSAPP_GROUP_URL from config (if set). Last group full -> null.
     */
    function reg_wa_group_for_row(mysqli $conn, array $row): ?array
    {
        $regNo = (int)($row['reg_no'] ?? 0);
        if ($regNo <= 0) {
            return null;
        }
        $groups = reg_wa_groups($conn);
        if (!$groups) {
            $url = defined('WHATSAPP_GROUP_URL') ? (string)WHATSAPP_GROUP_URL : '';
            return $url !== '' ? ['group_name' => 'Delegate Group', 'invite_link' => $url] : null;
        }
        $upTo = 0;
        foreach ($groups as $g) {
            $upTo += max(1, (int)$g['capacity']);
            if ($regNo <= $upTo) {
                return $g;
            }
        }
        error_log('WhatsApp groups are full: reg_no ' . $regNo . ' has no group. Add a row to whatsapp_groups.');
        return null;
    }

    // ---------------------------------------------------------------------
    // Sending
    // ---------------------------------------------------------------------
    function reg_wa_log(mysqli $conn, array $f): void
    {
        $v = function ($x) use ($conn) { return $x === null ? 'NULL' : "'" . reg_esc($conn, (string)$x) . "'"; };
        @mysqli_query($conn, "INSERT INTO whatsapp_logs (srn, mobile, event_key, event_ref, template_name, request_json, http_code, response, status, error)
            VALUES (" . ($f['srn'] ? (int)$f['srn'] : 'NULL') . ", {$v($f['mobile'])}, {$v($f['event_key'])}, {$v($f['event_ref'] ?? null)},
                    {$v($f['template_name'] ?? null)}, {$v($f['request_json'] ?? null)}, " . (isset($f['http_code']) ? (int)$f['http_code'] : 'NULL') . ",
                    {$v(isset($f['response']) ? mb_substr((string)$f['response'], 0, 4000) : null)}, {$v($f['status'])}, {$v(isset($f['error']) ? mb_substr((string)$f['error'], 0, 250) : null)})");
    }

    /** True if a message with this event_ref was already sent successfully. */
    function reg_wa_already_sent(mysqli $conn, string $eventRef): bool
    {
        $r   = reg_esc($conn, $eventRef);
        $res = @mysqli_query($conn, "SELECT id FROM whatsapp_logs WHERE event_ref = '{$r}' AND status = 'sent' LIMIT 1");
        return $res && mysqli_num_rows($res) > 0;
    }

    /** POST one template message to the API. Returns [ok, http_code, response, error]. */
    function reg_wa_http(array $payload): array
    {
        $url = (string)reg_wa_conf('WA_API_URL', '');
        if ($url === '') {
            return [false, 0, '', 'WA_API_URL is not set'];
        }
        $headers = [
            'Content-Type: application/json',
            'Accept: application/json',
            reg_wa_conf('WA_AUTH_HEADER', 'Authorization') . ': ' . reg_wa_conf('WA_AUTH_PREFIX', 'Bearer ') . reg_wa_conf('WA_API_KEY', ''),
        ];
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT        => 12,
        ]);
        $body = curl_exec($ch);
        $err  = curl_error($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($body === false) {
            return [false, $code, '', 'cURL: ' . $err];
        }
        $json = json_decode((string)$body, true);
        $ok   = $code >= 200 && $code < 300;
        // Vendors often answer 200 with {"status": false} or {"success": false} on errors
        if ($ok && is_array($json)) {
            foreach (['success', 'status'] as $k) {
                if (array_key_exists($k, $json) && ($json[$k] === false || in_array(strtolower((string)$json[$k]), ['false', 'error', 'failed'], true))) {
                    $ok = false;
                }
            }
            if (!empty($json['error'])) {
                $ok = false;
            }
        }
        $error = $ok ? null : (is_array($json) ? (string)($json['message'] ?? json_encode($json['error'] ?? $json)) : 'HTTP ' . $code);
        return [$ok, $code, (string)$body, $error];
    }

    /**
     * Send the template for $eventKey to the registration's mobile.
     * $eventRef: when given and already sent, nothing is sent again (returns true).
     * Returns true when the API accepted the message.
     */
    function reg_wa_send_event(mysqli $conn, string $eventKey, array $row, array $extra = [], ?string $eventRef = null, bool $force = false): bool
    {
        $mobile = reg_wa_number($row);
        $srn    = (int)($row['srn'] ?? 0);
        $base   = ['srn' => $srn, 'mobile' => $mobile !== '' ? $mobile : '-', 'event_key' => $eventKey, 'event_ref' => $eventRef];

        if (!reg_wa_enabled()) {
            return false;   // switched off: nothing logged
        }
        if ($eventRef !== null && !$force && reg_wa_already_sent($conn, $eventRef)) {
            return true;
        }
        $tpl = reg_wa_template($conn, $eventKey);
        if (!$tpl) {
            return false;   // no active template for this event
        }
        if (strlen($mobile) < 10) {
            reg_wa_log($conn, $base + ['template_name' => $tpl['template_name'], 'status' => 'skipped', 'error' => 'No valid mobile number']);
            return false;
        }
        if (!reg_wa_number_allowed($mobile)) {
            reg_wa_log($conn, $base + ['template_name' => $tpl['template_name'], 'status' => 'skipped', 'error' => 'Not in WA_TEST_NUMBERS']);
            return false;
        }

        $tokens = reg_wa_tokens($conn, $row, $extra);
        $params = json_decode((string)$tpl['body_params'], true);
        $data = [
            'to'         => $mobile,
            'phoneNoId'  => (string)reg_wa_conf('WA_PHONE_NO_ID', ''),
            'type'       => 'template',
            'name'       => (string)$tpl['template_name'],
            'language'   => (string)$tpl['language'],
            'bodyParams' => reg_wa_fill(is_array($params) ? $params : [], $tokens),
        ];
        if (!empty($tpl['header_type']) && $tpl['header_type'] !== 'none' && trim((string)$tpl['header_media']) !== '') {
            // Field name for the header media — confirm with Webglow (WA_HEADER_MEDIA_KEY)
            $data[(string)reg_wa_conf('WA_HEADER_MEDIA_KEY', 'mediaUrl')] = reg_wa_media_url((string)$tpl['header_media']);
            $data['mediaType'] = (string)$tpl['header_type'];
        }
        $buttons = json_decode((string)($tpl['button_params'] ?? ''), true);
        if (is_array($buttons) && $buttons) {
            $data['buttonParams'] = reg_wa_fill($buttons, $tokens);
        }

        [$ok, $code, $resp, $error] = reg_wa_http($data);
        reg_wa_log($conn, $base + [
            'template_name' => $tpl['template_name'],
            'request_json'  => json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'http_code'     => $code,
            'response'      => $resp,
            'status'        => $ok ? 'sent' : 'failed',
            'error'         => $error,
        ]);
        if (!$ok) {
            error_log("WhatsApp {$eventKey} to {$mobile} failed: {$error}");
        }
        return $ok;
    }

    /** Registration confirmed (paid or complimentary). Sent once per registration. */
    function reg_wa_send_confirmation(mysqli $conn, array $row, bool $force = false): bool
    {
        if (!reg_is_paid($row)) {
            return false;
        }
        return reg_wa_send_event($conn, 'reg_confirmed', $row, [], 'reg_confirmed:' . (int)$row['srn'], $force);
    }

    /** Add-on payment confirmed. Sent once per add-on order. */
    function reg_wa_send_addon(mysqli $conn, array $order, bool $force = false): bool
    {
        $row = reg_fetch_row($conn, (int)($order['srn'] ?? 0));
        if (!$row) {
            return false;
        }
        $isUsd = ($order['currency'] ?? 'INR') === 'USD';
        $usd   = (float)($order['usd_total'] ?? 0);
        $inr   = (float)($order['total_inr'] ?? 0);
        $extra = [
            'amount'          => $isUsd ? number_format($usd, 2) : number_format($inr),
            'currency_amount' => $isUsd ? 'USD ' . number_format($usd, 2) : 'INR ' . number_format($inr),
            'order_no'        => (string)($order['order_no'] ?? ''),
        ];
        return reg_wa_send_event($conn, 'addon_confirmed', $row, $extra, 'addon_confirmed:' . (int)$order['id'], $force);
    }
}
