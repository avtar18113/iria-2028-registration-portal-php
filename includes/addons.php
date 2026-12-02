<?php
/**
 * includes/addons.php — payments made AFTER registration:
 * extra accompanying persons and/or workshops (tables addon_orders, addon_order_items).
 */
require_once __DIR__ . '/registration_helpers.php';

if (!function_exists('reg_addon_create')) {

    function reg_form_type_of(array $row): string
    {
        return (($row['regTyp'] ?? '') === 'International' || ($row['currency'] ?? '') === 'USD') ? 'international' : 'india';
    }

    /** How many more accompanying persons this delegate may add. */
    function reg_accompany_slots_left(array $row): int
    {
        return max(0, (int)$GLOBALS['REG_MAX_ACCOMPANY'] - (int)($row['total_accompany'] ?? 0));
    }

    /**
     * Create a pending add-on order with its items and hold workshop seats.
     * @param array $persons  [['name' => , 'age' => ], ...]
     * @param array $wsItems  workshop rows from reg_validate_workshops()
     * @return array{ok:bool, message:string, order_id:int}
     */
    function reg_addon_create(mysqli $conn, array $row, array $persons, array $wsItems, array $slab): array
    {
        $srn      = (int)$row['srn'];
        $formType = reg_form_type_of($row);
        $accFee   = reg_accompany_fee($formType, $slab);
        $wsFees   = array_map(function ($w) use ($formType) { return reg_workshop_fee($w, $formType); }, $wsItems);
        $calc     = reg_calculate($formType, 0, $accFee, count($persons), $wsFees);
        $inr      = $calc['inr'];
        $usd      = $calc['usd'];

        if ($inr['gtotal'] <= 0) {
            return ['ok' => false, 'message' => 'Nothing to pay for this selection.', 'order_id' => 0];
        }

        $orderNo = REG_ID_PREFIX . '-AD-' . strtoupper(bin2hex(random_bytes(4)));
        $token   = bin2hex(random_bytes(12));
        $hold    = reg_hold_minutes();
        $cur     = $calc['currency'];
        $rate    = $calc['exchange_rate'] === null ? 'NULL' : sprintf('%.4F', $calc['exchange_rate']);
        $uBase   = $usd ? sprintf('%.2F', $usd['subtotal']) : 'NULL';
        $uGst    = $usd ? sprintf('%.2F', $usd['gst']) : 'NULL';
        $uTot    = $usd ? sprintf('%.2F', $usd['gtotal']) : 'NULL';

        mysqli_begin_transaction($conn);
        $ok = mysqli_query($conn, "INSERT INTO addon_orders
            (order_no, ref_token, srn, currency, exchange_rate, base_inr, gst_inr, total_inr, usd_base, usd_gst, usd_total, hold_expires_at)
            VALUES ('{$orderNo}', '{$token}', {$srn}, '{$cur}', {$rate}, {$inr['subtotal']}, {$inr['gst']}, {$inr['gtotal']},
                    {$uBase}, {$uGst}, {$uTot}, NOW() + INTERVAL {$hold} MINUTE)");
        if (!$ok) {
            error_log('addon order insert failed: ' . mysqli_error($conn));
            mysqli_rollback($conn);
            return ['ok' => false, 'message' => 'Could not create the order. Please try again.', 'order_id' => 0];
        }
        $orderId = (int)mysqli_insert_id($conn);

        $uAcc = $usd ? sprintf('%.2F', $usd['acc_fee_each']) : 'NULL';
        foreach ($persons as $p) {
            $n = reg_esc($conn, reg_cut($p['name'], 60));
            $a = reg_esc($conn, substr(preg_replace('/\D+/', '', (string)$p['age']), 0, 3));
            mysqli_query($conn, "INSERT INTO addon_order_items (order_id, item_type, label, person_name, person_age, fee_inr, fee_usd)
                VALUES ({$orderId}, 'accompany', 'Accompanying Person', '{$n}', '{$a}', {$inr['acc_fee_each']}, {$uAcc})");
        }
        foreach ($wsItems as $i => $w) {
            $wid    = (int)$w['id'];
            $label  = reg_esc($conn, $w['workshop_name']);
            $feeInr = (int)$inr['workshop_fees'][$i];
            $feeUsd = $usd ? sprintf('%.2F', $usd['workshop_fees'][$i]) : 'NULL';
            mysqli_query($conn, "INSERT INTO addon_order_items (order_id, item_type, workshop_id, label, fee_inr, fee_usd)
                VALUES ({$orderId}, 'workshop', {$wid}, '{$label}', {$feeInr}, {$feeUsd})");
            mysqli_query($conn, "INSERT INTO workshop_registrations (srn, workshop_id, source, addon_order_id, status, fee_inr, fee_usd, hold_expires_at)
                VALUES ({$srn}, {$wid}, 'addon', {$orderId}, 'pending', {$feeInr}, {$feeUsd}, NOW() + INTERVAL {$hold} MINUTE)");
        }
        mysqli_commit($conn);
        return ['ok' => true, 'message' => '', 'order_id' => $orderId];
    }

    function reg_addon_fetch(mysqli $conn, int $orderId): ?array
    {
        $res = mysqli_query($conn, "SELECT * FROM addon_orders WHERE id = {$orderId} LIMIT 1");
        $o = $res ? mysqli_fetch_assoc($res) : null;
        return $o ?: null;
    }

    function reg_addon_items(mysqli $conn, int $orderId): array
    {
        $res = mysqli_query($conn, "SELECT * FROM addon_order_items WHERE order_id = {$orderId} ORDER BY item_type, id");
        $out = [];
        while ($res && ($r = mysqli_fetch_assoc($res))) {
            $out[] = $r;
        }
        return $out;
    }

    function reg_addon_orders_paid(mysqli $conn, int $srn): array
    {
        $res = mysqli_query($conn, "SELECT * FROM addon_orders WHERE srn = {$srn} AND payment_status = 'paid' ORDER BY paid_at");
        $out = [];
        while ($res && ($r = mysqli_fetch_assoc($res))) {
            $out[] = $r;
        }
        return $out;
    }

    /**
     * Mark an add-on order paid: workshop seats become paid, accompanying persons are
     * added to the registration (free a1/a2/a3 slots). Safe to call twice.
     * @return array{order: ?array, newly_paid: bool}
     */
    function reg_addon_mark_paid(mysqli $conn, int $orderId, array $pay): array
    {
        mysqli_begin_transaction($conn);
        $res = mysqli_query($conn, "SELECT * FROM addon_orders WHERE id = {$orderId} LIMIT 1 FOR UPDATE");
        $o = $res ? mysqli_fetch_assoc($res) : null;
        if (!$o) {
            mysqli_rollback($conn);
            return ['order' => null, 'newly_paid' => false];
        }
        if ($o['payment_status'] === 'paid') {
            mysqli_commit($conn);
            return ['order' => $o, 'newly_paid' => false];
        }
        $srn = (int)$o['srn'];
        $pid = isset($pay['payment_id']) ? "'" . reg_esc($conn, $pay['payment_id']) . "'" : 'NULL';

        mysqli_query($conn, "UPDATE addon_orders SET payment_status = 'paid', razorpay_payment_id = {$pid}, paid_at = NOW(), hold_expires_at = NULL WHERE id = {$orderId}");
        mysqli_query($conn, "UPDATE workshop_registrations SET status = 'paid', paid_at = NOW(), hold_expires_at = NULL WHERE addon_order_id = {$orderId}");

        // add accompanying persons into free slots of the registration
        $r = mysqli_query($conn, "SELECT * FROM registration WHERE srn = {$srn} LIMIT 1 FOR UPDATE");
        $reg = $r ? mysqli_fetch_assoc($r) : null;
        if ($reg) {
            $sets  = [];
            $added = 0;
            foreach (reg_addon_items($conn, $orderId) as $it) {
                if ($it['item_type'] !== 'accompany') {
                    continue;
                }
                for ($i = 1; $i <= 3; $i++) {
                    if (trim((string)$reg["a{$i}name"]) === '' && !isset($sets["a{$i}name"])) {
                        $sets["a{$i}name"] = $it['person_name'];
                        $sets["a{$i}age"]  = $it['person_age'];
                        $added++;
                        break;
                    }
                }
            }
            if ($added > 0) {
                $parts = ['total_accompany = LEAST(3, COALESCE(total_accompany, 0) + ' . $added . ')', 'dateUpdated = NOW()'];
                foreach ($sets as $col => $val) {
                    $parts[] = "`{$col}` = '" . reg_esc($conn, $val) . "'";
                }
                mysqli_query($conn, 'UPDATE registration SET ' . implode(', ', $parts) . " WHERE srn = {$srn}");
            }
        }
        mysqli_commit($conn);
        return ['order' => reg_addon_fetch($conn, $orderId), 'newly_paid' => true];
    }

    /** Fee lines for an add-on order (same format as reg_fee_rows). */
    function reg_addon_fee_rows(array $o, array $items): array
    {
        $isUsd = ($o['currency'] ?? 'INR') === 'USD' && $o['usd_total'] !== null;
        $f = $isUsd
            ? function ($v) { return 'USD ' . number_format((float)$v, 2); }
            : function ($v) { return 'INR ' . number_format((float)$v); };
        $rows = [];
        foreach ($items as $it) {
            $label = $it['item_type'] === 'accompany'
                ? 'Accompanying Person — ' . $it['person_name']
                : 'Workshop — ' . $it['label'];
            $rows[] = [$label, $f($isUsd ? $it['fee_usd'] : $it['fee_inr']), false];
        }
        $gstPct = rtrim(rtrim(number_format((float)$GLOBALS['GST_RATE'] * 100, 2), '0'), '.');
        $rows[] = ['Subtotal', $f($isUsd ? $o['usd_base'] : $o['base_inr']), false];
        $rows[] = ["GST ({$gstPct}%)", $f($isUsd ? $o['usd_gst'] : $o['gst_inr']), false];
        $rows[] = ['Total', $f($isUsd ? $o['usd_total'] : $o['total_inr']), true];
        if ($isUsd) {
            $rows[] = ['Amount charged in INR (@ INR ' . rtrim(rtrim((string)$o['exchange_rate'], '0'), '.') . ' per USD)', 'INR ' . number_format((int)$o['total_inr']), true];
        }
        return $rows;
    }

    function reg_addon_receipt_url(array $o): string
    {
        $base = rtrim((string)($GLOBALS['regPath'] ?? ''), '/');
        return $base . '/addon-receipt.php?id=' . (int)$o['id'] . '&ref=' . rawurlencode((string)$o['ref_token']);
    }
}
