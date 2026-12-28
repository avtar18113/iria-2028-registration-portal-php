<?php
/**
 * includes/registration_helpers.php
 *
 * Shared logic for the Indian + International registration forms.
 * Every decision about category, price, coupon and membership goes through
 * these functions so the forms, the coupon API and the controller agree.
 * Prices themselves live in slab.php.
 */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../slab.php';
require_once __DIR__ . '/countries.php';
require_once __DIR__ . '/workshops.php';
require_once __DIR__ . '/complimentary.php';
require_once __DIR__ . '/whatsapp.php';

if (!defined('REG_MEMBER_SESSION_TTL')) {
    define('REG_MEMBER_SESSION_TTL', 7200); // a membership verification is valid for 2 hours
}

if (!function_exists('reg_session_start')) {

    // ---------------------------------------------------------------------
    // Basics
    // ---------------------------------------------------------------------
    function reg_session_start(): void
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_set_cookie_params([
                'lifetime' => 0,
                'path'     => '/',
                'secure'   => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
            session_start();
        }
    }

    function reg_h($value): string
    {
        return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
    }

    function reg_esc(mysqli $conn, $value): string
    {
        return mysqli_real_escape_string($conn, trim((string)$value));
    }

    function reg_cut(string $value, int $max): string
    {
        return function_exists('mb_substr') ? mb_substr($value, 0, $max, 'UTF-8') : substr($value, 0, $max);
    }

    // ---------------------------------------------------------------------
    // Forms
    // ---------------------------------------------------------------------
    function reg_form_types(): array
    {
        return ['india', 'international'];
    }

    function reg_form_meta(string $formType): array
    {
        if ($formType === 'international') {
            return [
                'type'     => 'international',
                'label'    => 'International',
                'title'    => 'International Registration Form',
                'currency' => 'USD',
                'symbol'   => '$',
                'page'     => 'international.php',
            ];
        }
        return [
            'type'     => 'india',
            'label'    => 'Indian',
            'title'    => 'Indian Registration Form',
            'currency' => 'INR',
            'symbol'   => '₹',
            'page'     => 'index.php',
        ];
    }

    // ---------------------------------------------------------------------
    // Slab / categories
    // ---------------------------------------------------------------------
    function reg_active_slab(?string $date = null): ?array
    {
        return reg_find_slab($GLOBALS['REG_SLABS'], $date ?? date('Y-m-d'));
    }

    /** Categories of a form with their price in the given slab: key => [label, member_type, price, key] */
    function reg_categories_for(string $formType, array $slab): array
    {
        $out = [];
        foreach ($GLOBALS['REG_CATEGORIES'][$formType] ?? [] as $key => $cat) {
            if (!isset($slab[$formType]) || !array_key_exists($key, $slab[$formType])) {
                continue; // not priced in this slab = not offered
            }
            $out[$key] = $cat + ['key' => $key, 'price' => (float)$slab[$formType][$key]];
        }
        return $out;
    }

    function reg_accompany_fee(string $formType, array $slab): float
    {
        return (float)($slab[$formType]['accompany'] ?? 0);
    }

    /**
     * Membership type from the membership number.
     * PLM anywhere at a word start => Provisional Life Member,
     * EM as its own segment (EM123, IRIA/EM/12) => Emeritus, anything else => regular member.
     */
    function reg_member_type(string $membershipNo): string
    {
        $no = strtoupper(trim($membershipNo));
        if (preg_match('/(^|[^A-Z])PLM/', $no)) {
            return 'PLM';
        }
        if (preg_match('/(^|[^A-Z])EM(?![A-Z])/', $no)) {
            return 'EM';
        }
        return 'MEMBER';
    }

    /** Category keys a delegate may choose. */
    function reg_allowed_category_keys(string $formType, array $categories, bool $isMember, ?string $memberType): array
    {
        $keys = [];
        foreach ($categories as $key => $cat) {
            if ($formType === 'international') {
                $keys[] = $key; // international categories are open to everyone
            } elseif ($isMember) {
                if ($cat['member_type'] === $memberType) {
                    $keys[] = $key;
                }
            } elseif ($cat['member_type'] === null) {
                $keys[] = $key;
            }
        }
        return $keys;
    }

    // ---------------------------------------------------------------------
    // Verified membership (stored by api/verify-membership.php)
    // ---------------------------------------------------------------------
    function reg_remember_verified_member(array $member): void
    {
        reg_session_start();
        $no = trim((string)($member['membership_no'] ?? ''));
        if ($no === '') {
            reg_forget_verified_member();
            return;
        }
        $_SESSION['reg_verified_member'] = [
            'membership_no' => $no,
            'first_name'    => (string)($member['first_name'] ?? ''),
            'last_name'     => (string)($member['last_name'] ?? ''),
            'email'         => (string)($member['email'] ?? ''),
            'verified_at'   => time(),
        ];
    }

    function reg_forget_verified_member(): void
    {
        reg_session_start();
        unset($_SESSION['reg_verified_member']);
    }

    function reg_get_verified_member(): ?array
    {
        reg_session_start();
        $m = $_SESSION['reg_verified_member'] ?? null;
        if (!is_array($m) || empty($m['membership_no'])) {
            return null;
        }
        if ((int)($m['verified_at'] ?? 0) < time() - REG_MEMBER_SESSION_TTL) {
            unset($_SESSION['reg_verified_member']);
            return null;
        }
        return $m;
    }

    // ---------------------------------------------------------------------
    // Coupons
    // ---------------------------------------------------------------------
    function reg_normalize_coupon(string $code): string
    {
        return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $code));
    }

    function reg_coupons_enabled(string $formType): bool
    {
        foreach ($GLOBALS['REG_COUPONS'] as $c) {
            if (!empty($c['active']) && ($c['form'] ?? '') === $formType) {
                return true;
            }
        }
        return false;
    }

    /** @return array{ok:bool, message:string, code:string, price:float} */
    function reg_check_coupon(mysqli $conn, string $rawCode, string $formType, string $catKey, float $categoryPrice): array
    {
        $code = reg_normalize_coupon($rawCode);
        $fail = function (string $msg) use ($code): array {
            return ['ok' => false, 'message' => $msg, 'code' => $code, 'price' => 0.0];
        };

        $c = $GLOBALS['REG_COUPONS'][$code] ?? null;
        if ($code === '' || !is_array($c) || empty($c['active'])) {
            return $fail('Invalid coupon code.');
        }
        if (($c['form'] ?? '') !== $formType) {
            return $fail($formType === 'india'
                ? 'This coupon is valid only on the International registration form.'
                : 'This coupon is valid only on the Indian registration form.');
        }
        if (!empty($c['categories']) && !in_array($catKey, $c['categories'], true)) {
            return $fail('This coupon is not valid for the selected category.');
        }
        $price = (float)($c['price'] ?? 0);
        if ($price <= 0) {
            return $fail('This coupon is not configured correctly. Please contact the registration desk.');
        }
        if ($categoryPrice <= $price) {
            return $fail('This coupon gives no discount on the selected category.');
        }
        if (!empty($c['max_uses'])) {
            $codeEsc = reg_esc($conn, $code);
            $r = mysqli_query($conn, "SELECT COUNT(*) AS n FROM registration WHERE del = 0 AND p_status = 'success' AND coupon_code = '{$codeEsc}'");
            $used = $r ? (int)mysqli_fetch_assoc($r)['n'] : PHP_INT_MAX;
            if ($used >= (int)$c['max_uses']) {
                return $fail('This coupon has reached its usage limit.');
            }
        }
        return ['ok' => true, 'message' => 'Coupon applied.', 'code' => $code, 'price' => $price];
    }

    /** Simple per-session rate limit: at most $max actions per $window seconds. */
    function reg_rate_limit(string $key, int $max, int $window): bool
    {
        reg_session_start();
        $now = time();
        $log = array_values(array_filter(
            (array)($_SESSION['rl_' . $key] ?? []),
            function ($t) use ($now, $window) { return (int)$t > $now - $window; }
        ));
        if (count($log) >= $max) {
            $_SESSION['rl_' . $key] = $log;
            return false;
        }
        $log[] = $now;
        $_SESSION['rl_' . $key] = $log;
        return true;
    }

    /** Max 10 coupon checks per 10 minutes per browser session. */
    function reg_coupon_attempt_allowed(): bool
    {
        return reg_rate_limit('coupon', 10, 600);
    }

    // ---------------------------------------------------------------------
    // Fee calculation (single place)
    // India: everything in whole rupees.
    // International: USD with 2 decimals; the INR amount actually charged is
    // calculated component-wise at $dollar_to_inr.
    // ---------------------------------------------------------------------
    function reg_calculate(string $formType, float $regFee, float $accFeeEach, int $accCount, array $workshopFees = []): array
    {
        $gstRate  = (float)$GLOBALS['GST_RATE'];
        $rate     = (float)$GLOBALS['dollar_to_inr'];
        $accCount = max(0, min((int)$GLOBALS['REG_MAX_ACCOMPANY'], $accCount));
        $workshopFees = array_map('floatval', array_values($workshopFees));

        if ($formType === 'international') {
            $usdAcc = round($accFeeEach * $accCount, 2);
            $usdWs  = round(array_sum($workshopFees), 2);
            $usdSub = round($regFee + $usdAcc + $usdWs, 2);
            $usdGst = round($usdSub * $gstRate, 2);

            $inrReg     = (int)round($regFee * $rate);
            $inrAccEach = (int)round($accFeeEach * $rate);
            $inrAcc     = $inrAccEach * $accCount;
            $inrWsEach  = array_map(function ($f) use ($rate) { return (int)round($f * $rate); }, $workshopFees);
            $inrWs      = array_sum($inrWsEach);
            $inrSub     = $inrReg + $inrAcc + $inrWs;
            $inrGst     = (int)round($inrSub * $gstRate);

            return [
                'currency'      => 'USD',
                'exchange_rate' => $rate,
                'acc_count'     => $accCount,
                'usd' => [
                    'reg_fee'        => round($regFee, 2),
                    'acc_fee_each'   => round($accFeeEach, 2),
                    'acc_total'      => $usdAcc,
                    'workshop_fees'  => $workshopFees,
                    'workshop_total' => $usdWs,
                    'subtotal'       => $usdSub,
                    'gst'            => $usdGst,
                    'gtotal'         => round($usdSub + $usdGst, 2),
                ],
                'inr' => [
                    'reg_fee'        => $inrReg,
                    'acc_fee_each'   => $inrAccEach,
                    'acc_total'      => $inrAcc,
                    'workshop_fees'  => $inrWsEach,
                    'workshop_total' => $inrWs,
                    'subtotal'       => $inrSub,
                    'gst'            => $inrGst,
                    'gtotal'         => $inrSub + $inrGst,
                ],
            ];
        }

        $inrReg     = (int)round($regFee);
        $inrAccEach = (int)round($accFeeEach);
        $inrAcc     = $inrAccEach * $accCount;
        $inrWsEach  = array_map(function ($f) { return (int)round($f); }, $workshopFees);
        $inrWs      = array_sum($inrWsEach);
        $inrSub     = $inrReg + $inrAcc + $inrWs;
        $inrGst     = (int)round($inrSub * $gstRate);

        return [
            'currency'      => 'INR',
            'exchange_rate' => null,
            'acc_count'     => $accCount,
            'usd'           => null,
            'inr' => [
                'reg_fee'        => $inrReg,
                'acc_fee_each'   => $inrAccEach,
                'acc_total'      => $inrAcc,
                'workshop_fees'  => $inrWsEach,
                'workshop_total' => $inrWs,
                'subtotal'       => $inrSub,
                'gst'            => $inrGst,
                'gtotal'         => $inrSub + $inrGst,
            ],
        ];
    }

    /**
     * Fee lines for a saved registration row (check-out page + confirmation email).
     * @return array<int, array{0:string, 1:string, 2:bool}> [label, amount, bold]
     */
    function reg_fee_rows(array $row): array
    {
        $rows   = [];
        // accompanying persons PAID WITH THE REGISTRATION (later add-ons have their own receipts)
        $n      = (int)($row['accPerson'] ?? $row['total_accompany'] ?? 0);
        $wsInr  = (int)($row['workshop_total'] ?? 0);
        $wsUsd  = (float)($row['usd_workshop_total'] ?? 0);
        $coupon = trim((string)($row['coupon_code'] ?? ''));
        $gstPct = rtrim(rtrim(number_format((float)$GLOBALS['GST_RATE'] * 100, 2), '0'), '.');
        $isUsd  = ($row['currency'] ?? 'INR') === 'USD' && isset($row['usd_gtotal']) && $row['usd_gtotal'] !== '';

        if ($isUsd) {
            $f = function ($v): string { return 'USD ' . number_format((float)$v, 2); };
            $rows[] = ['Registration Fee' . ($coupon !== '' ? " (coupon {$coupon})" : ''), $f($row['usd_reg_fee']), false];
            if ($n > 0) {
                $rows[] = ["Accompanying Fee ({$n} × " . $f($row['usd_acc_fee']) . ')', $f((float)$row['usd_acc_fee'] * $n), false];
            }
            if ($wsUsd > 0) {
                $rows[] = ['Workshops', $f($wsUsd), false];
            }
            $rows[] = ['Subtotal', $f($row['usd_total']), false];
            $rows[] = ["GST ({$gstPct}%)", $f($row['usd_gst']), false];
            $rows[] = ['Total', $f($row['usd_gtotal']), true];
            $rows[] = [
                'Amount payable in INR (@ INR ' . rtrim(rtrim((string)$row['exchange_rate'], '0'), '.') . ' per USD)',
                'INR ' . number_format((int)$row['gtotal']),
                true,
            ];
            return $rows;
        }

        $f = function ($v): string { return 'INR ' . number_format((float)$v); };
        $accTotal = $row['accompany_total_fee'] ?? null;
        if ($accTotal === null || $accTotal === '') {
            $accTotal = (int)($row['accFee1'] ?? 0) + (int)($row['accFee2'] ?? 0) + (int)($row['accFee3'] ?? 0);
        }
        $rows[] = ['Registration Fee' . ($coupon !== '' ? " (coupon {$coupon})" : ''), $f($row['reg_fee'] ?? 0), false];
        if ($n > 0) {
            $rows[] = ["Accompanying Fee ({$n} person" . ($n > 1 ? 's' : '') . ')', $f($accTotal), false];
        }
        if ($wsInr > 0) {
            $rows[] = ['Workshops', $f($wsInr), false];
        }
        $rows[] = ['Subtotal', $f($row['total'] ?? 0), false];
        $rows[] = ["GST ({$gstPct}%)", $f($row['gst'] ?? 0), false];
        $rows[] = ['Total Payable', $f($row['gtotal'] ?? 0), true];
        return $rows;
    }

    // ---------------------------------------------------------------------
    // Old input (refill the form after a server-side error)
    // ---------------------------------------------------------------------
    function reg_set_old(array $post): void
    {
        reg_session_start();
        $keep = [];
        foreach ($post as $k => $v) {
            if (is_scalar($v) && !in_array($k, ['coupon_code', 'termsCheck'], true)) {
                $keep[$k] = reg_cut((string)$v, 1000);
            } elseif ($k === 'workshops' && is_array($v)) {
                $keep[$k] = array_slice(array_map('intval', $v), 0, 20);
            }
        }
        $_SESSION['reg_old'] = $keep;
    }

    function reg_old(string $key, string $default = ''): string
    {
        $old = $GLOBALS['REG_OLD'] ?? [];
        return (array_key_exists($key, $old) && is_scalar($old[$key])) ? (string)$old[$key] : $default;
    }

    function reg_old_list(string $key): array
    {
        $old = $GLOBALS['REG_OLD'] ?? [];
        return (isset($old[$key]) && is_array($old[$key])) ? $old[$key] : [];
    }

    function reg_sel(string $key, string $value, string $default = ''): string
    {
        return reg_old($key, $default) === $value ? ' selected' : '';
    }

    /** Controller only: keep input, set error, go back to the form. */
    function reg_controller_fail(string $formType, string $message): void
    {
        reg_set_old($_POST);
        $_SESSION['error'] = $message;
        $meta = reg_form_meta($formType);
        session_write_close();
        header('Location: ../' . $meta['page']);
        exit;
    }

    // ---------------------------------------------------------------------
    // Flash messages (one-time message shown on the next page)
    // ---------------------------------------------------------------------
    function reg_flash(string $type, string $message): void
    {
        reg_session_start();
        $_SESSION['flash'] = ['type' => $type, 'message' => $message];
    }

    function reg_take_flash(): ?array
    {
        reg_session_start();
        $f = $_SESSION['flash'] ?? null;
        unset($_SESSION['flash']);
        return is_array($f) ? $f : null;
    }

    function reg_redirect(string $url): void
    {
        session_write_close();
        header('Location: ' . $url);
        exit;
    }

    // ---------------------------------------------------------------------
    // Registration rows, payment, receipt
    // ---------------------------------------------------------------------
    function reg_fetch_row(mysqli $conn, int $srn): ?array
    {
        if ($srn <= 0) {
            return null;
        }
        $res = mysqli_query($conn, "SELECT * FROM registration WHERE srn = {$srn} AND del = 0 LIMIT 1");
        $row = $res ? mysqli_fetch_assoc($res) : null;
        return $row ?: null;
    }

    function reg_is_paid(array $row): bool
    {
        return strtolower((string)($row['p_status'] ?? '')) === 'success';
    }

    function reg_log_payment(mysqli $conn, int $srn, string $event, ?string $orderId, ?string $paymentId, $payload = null): void
    {
        $p = $payload === null ? 'NULL' : "'" . reg_esc($conn, is_string($payload) ? $payload : json_encode($payload)) . "'";
        $o = $orderId === null ? 'NULL' : "'" . reg_esc($conn, $orderId) . "'";
        $y = $paymentId === null ? 'NULL' : "'" . reg_esc($conn, $paymentId) . "'";
        $e = reg_esc($conn, $event);
        mysqli_query($conn, "INSERT INTO payment_logs (srn, event, order_id, payment_id, payload) VALUES ({$srn}, '{$e}', {$o}, {$y}, {$p})");
    }

    /**
     * Mark a registration as paid and give it a Registration ID (IRIA0001 ...).
     * Safe to call twice (browser callback + webhook): the second call changes nothing.
     *
     * @param array $pay ['method' => 'Razorpay'|'Complimentary', 'order_id' => ?, 'payment_id' => ?]
     * @return array{row: ?array, newly_paid: bool}
     */
    function reg_mark_paid(mysqli $conn, int $srn, array $pay): array
    {
        mysqli_begin_transaction($conn);
        $res = mysqli_query($conn, "SELECT * FROM registration WHERE srn = {$srn} AND del = 0 LIMIT 1 FOR UPDATE");
        $row = $res ? mysqli_fetch_assoc($res) : null;
        if (!$row) {
            mysqli_rollback($conn);
            return ['row' => null, 'newly_paid' => false];
        }
        if (reg_is_paid($row)) {
            mysqli_commit($conn);
            return ['row' => $row, 'newly_paid' => false];
        }

        if ((int)$row['reg_no'] > 0 && (string)$row['rid'] !== '' && (string)$row['rid'] !== '0') {
            // Re-activated (e.g. cancelled then confirmed again): keep the same Registration ID
            $regNo = (int)$row['reg_no'];
            $rid   = (string)$row['rid'];
        } else {
            $r = mysqli_query($conn, 'SELECT COALESCE(MAX(reg_no), 0) + 1 AS n FROM registration FOR UPDATE');
            $regNo = $r ? (int)mysqli_fetch_assoc($r)['n'] : 0;
            if ($regNo <= 0) {
                mysqli_rollback($conn);
                return ['row' => $row, 'newly_paid' => false];
            }
            $rid = REG_ID_PREFIX . str_pad((string)$regNo, 4, '0', STR_PAD_LEFT);
        }

        // $pay: method (Razorpay / Complimentary / Offline), mode (payment_mode text, defaults to method),
        //       payment_id, order_id, reference (UTR / cheque no.), paid_at ('Y-m-d H:i:s')
        $method    = reg_esc($conn, $pay['method'] ?? 'Razorpay');
        $mode      = reg_esc($conn, $pay['mode'] ?? ($pay['method'] ?? 'Razorpay'));
        $paymentId = isset($pay['payment_id']) ? "'" . reg_esc($conn, $pay['payment_id']) . "'" : 'NULL';
        $orderSet  = isset($pay['order_id']) ? ", razorpayOrderId = '" . reg_esc($conn, $pay['order_id']) . "'" : '';
        $refSet    = isset($pay['reference']) ? ", utr_id = '" . reg_esc($conn, $pay['reference']) . "'" : '';
        $paidAt    = (!empty($pay['paid_at']) && strtotime($pay['paid_at'])) ? "'" . date('Y-m-d H:i:s', strtotime($pay['paid_at'])) . "'" : 'NOW()';
        $ridEsc    = reg_esc($conn, $rid);

        $ok = mysqli_query($conn, "UPDATE registration SET
                p_status = 'success', reg_no = {$regNo}, rid = '{$ridEsc}',
                pay_method = '{$method}', payment_mode = '{$mode}', razorpay_payment_id = {$paymentId}
                {$orderSet}{$refSet}, paid_at = {$paidAt}, dateUpdated = NOW()
            WHERE srn = {$srn}");
        if (!$ok) {
            error_log('reg_mark_paid failed for srn ' . $srn . ': ' . mysqli_error($conn));
            mysqli_rollback($conn);
            return ['row' => $row, 'newly_paid' => false];
        }
        mysqli_query($conn, "UPDATE workshop_registrations SET status = 'paid', paid_at = NOW(), hold_expires_at = NULL
            WHERE srn = {$srn} AND source = 'registration' AND status = 'pending'");
        mysqli_commit($conn);
        $paidRow = reg_fetch_row($conn, $srn);
        if ($paidRow && ($paidRow['member_type'] ?? '') === 'PP') {
            reg_comp_mark_registered($conn, $paidRow);   // Past President: link the allow-list row
        }
        return ['row' => $paidRow, 'newly_paid' => true];
    }

    /** "+91 9811111111" from a stored row (mobile = dial code + number). */
    function reg_display_mobile(array $row): string
    {
        $m    = preg_replace('/\D+/', '', (string)($row['mobile'] ?? ''));
        $code = preg_replace('/\D+/', '', (string)($row['mobile_code'] ?? ''));
        if ($code !== '' && strpos($m, $code) === 0) {
            return '+' . $code . ' ' . substr($m, strlen($code));
        }
        return $m;
    }

    /** True on localhost or when SHOW_ERRORS is on — used to show technical details on screen. */
    function reg_debug_mode(): bool
    {
        return (defined('SHOW_ERRORS') && SHOW_ERRORS)
            || in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true);
    }

    /** Columns from $columns that the table does not have. */
    /** True if the table has the column (cached per request). */
    function reg_has_column(mysqli $conn, string $table, string $column): bool
    {
        static $cache = [];
        $key = $table . '.' . $column;
        if (!array_key_exists($key, $cache)) {
            $t = str_replace('`', '', $table);
            $c = reg_esc($conn, $column);
            $res = @mysqli_query($conn, "SHOW COLUMNS FROM `{$t}` LIKE '{$c}'");
            $cache[$key] = $res && mysqli_num_rows($res) > 0;
        }
        return $cache[$key];
    }

    function reg_missing_columns(mysqli $conn, string $table, array $columns): array
    {
        $res = mysqli_query($conn, 'SHOW COLUMNS FROM `' . str_replace('`', '', $table) . '`');
        if (!$res) {
            return [];
        }
        $have = [];
        while ($r = mysqli_fetch_assoc($res)) {
            $have[strtolower($r['Field'])] = true;
        }
        return array_values(array_filter($columns, function ($c) use ($have) { return !isset($have[strtolower($c)]); }));
    }

    function reg_receipt_url(array $row): string
    {
        $base = rtrim((string)($GLOBALS['regPath'] ?? ''), '/');
        return $base . '/receipt.php?srn=' . (int)$row['srn'] . '&ref=' . rawurlencode((string)$row['refid']);
    }
}
