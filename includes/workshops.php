<?php
/**
 * includes/workshops.php — workshop list, seats, slot conflicts, on/off/test switch.
 */
require_once __DIR__ . '/../config.php';

if (!function_exists('reg_workshop_mode')) {

    function reg_workshop_mode(): string
    {
        $m = defined('WORKSHOP_MODE') ? strtolower((string)WORKSHOP_MODE) : 'off';
        return in_array($m, ['off', 'test', 'on'], true) ? $m : 'off';
    }

    /** Call once per request (db.php does): ?wstest=<key> starts, ?wstest=off ends a tester session. */
    function reg_workshop_handle_test_switch(): void
    {
        if (!isset($_GET['wstest'])) {
            return;
        }
        $v = (string)$_GET['wstest'];
        if ($v === 'off') {
            unset($_SESSION['ws_tester']);
        } elseif (defined('WORKSHOP_TEST_KEY') && WORKSHOP_TEST_KEY !== '' && hash_equals(WORKSHOP_TEST_KEY, $v)) {
            $_SESSION['ws_tester'] = 1;
        }
    }

    function reg_workshop_is_tester(): bool
    {
        return reg_workshop_mode() === 'test' && !empty($_SESSION['ws_tester']);
    }

    function reg_workshops_open(): bool
    {
        $m = reg_workshop_mode();
        return $m === 'on' || ($m === 'test' && !empty($_SESSION['ws_tester']));
    }

    function reg_workshops_during_registration(): bool
    {
        return reg_workshops_open() && defined('WORKSHOP_DURING_REGISTRATION') && WORKSHOP_DURING_REGISTRATION;
    }

    function reg_workshops_after_registration(): bool
    {
        return reg_workshops_open() && defined('WORKSHOP_AFTER_REGISTRATION') && WORKSHOP_AFTER_REGISTRATION;
    }

    function reg_accompany_addon_enabled(): bool
    {
        return defined('ACCOMPANY_ADDON_ENABLED') && ACCOMPANY_ADDON_ENABLED;
    }

    function reg_hold_minutes(): int
    {
        return defined('WORKSHOP_HOLD_MINUTES') ? max(5, (int)WORKSHOP_HOLD_MINUTES) : 30;
    }

    /** Seats taken per workshop: paid + pending holds not yet expired (optionally ignoring one delegate's own pending rows). */
    function reg_workshop_seats_used(mysqli $conn, int $excludeSrn = 0): array
    {
        $ex = $excludeSrn > 0 ? " AND NOT (srn = {$excludeSrn} AND status = 'pending')" : '';
        $res = mysqli_query($conn, "SELECT workshop_id, COUNT(*) AS n FROM workshop_registrations
            WHERE (status = 'paid' OR (status = 'pending' AND hold_expires_at > NOW())){$ex}
            GROUP BY workshop_id");
        $used = [];
        while ($res && ($r = mysqli_fetch_assoc($res))) {
            $used[(int)$r['workshop_id']] = (int)$r['n'];
        }
        return $used;
    }

    /** Active workshops with seats_left, keyed by id, ordered by day/slot. */
    function reg_workshop_list(mysqli $conn, int $excludeSrn = 0): array
    {
        $res = mysqli_query($conn, "SELECT * FROM workshops WHERE is_active = 1
            ORDER BY day_no, FIELD(slot, 'Full Day', 'Pre Lunch', 'Post Lunch'), sort_order, id");
        if (!$res) {
            return [];   // table missing -> no workshops
        }
        $used = reg_workshop_seats_used($conn, $excludeSrn);
        $out = [];
        while ($w = mysqli_fetch_assoc($res)) {
            $id = (int)$w['id'];
            $w['id'] = $id;
            $w['day_no'] = (int)$w['day_no'];
            $w['seats_used'] = $used[$id] ?? 0;
            $w['seats_left'] = max(0, (int)$w['seat_limit'] - $w['seats_used']);
            $out[$id] = $w;
        }
        return $out;
    }

    function reg_workshop_fee(array $w, string $formType): float
    {
        return $formType === 'international' ? (float)$w['fee_usd'] : (float)$w['fee_inr'];
    }

    /** Two workshops clash if on the same day and the slots overlap (Full Day overlaps both). */
    function reg_workshops_clash(array $a, array $b): bool
    {
        if ((string)$a['workshop_date'] !== (string)$b['workshop_date']) {
            return false;
        }
        return $a['slot'] === 'Full Day' || $b['slot'] === 'Full Day' || $a['slot'] === $b['slot'];
    }

    /** Workshop ids already booked (paid) by a delegate. */
    function reg_workshops_booked_ids(mysqli $conn, int $srn): array
    {
        $res = mysqli_query($conn, "SELECT workshop_id FROM workshop_registrations WHERE srn = {$srn} AND status = 'paid'");
        $ids = [];
        while ($res && ($r = mysqli_fetch_assoc($res))) {
            $ids[] = (int)$r['workshop_id'];
        }
        return $ids;
    }

    /**
     * Validate a selection. $bookedIds = workshops the delegate already has (paid).
     * @return array{ok:bool, message:string, items:array}
     */
    function reg_validate_workshops(mysqli $conn, array $ids, array $bookedIds, int $srn = 0): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if (!$ids) {
            return ['ok' => true, 'message' => '', 'items' => []];
        }
        if (count($ids) > 12) {
            return ['ok' => false, 'message' => 'Too many workshops selected.', 'items' => []];
        }
        $all = reg_workshop_list($conn, $srn);
        $items = [];
        foreach ($ids as $id) {
            if (!isset($all[$id])) {
                return ['ok' => false, 'message' => 'A selected workshop is no longer available. Please review your workshop choice.', 'items' => []];
            }
            if (in_array($id, $bookedIds, true)) {
                return ['ok' => false, 'message' => 'You have already booked "' . $all[$id]['workshop_name'] . '".', 'items' => []];
            }
            if ($all[$id]['seats_left'] <= 0) {
                return ['ok' => false, 'message' => '"' . $all[$id]['workshop_name'] . '" is full. Please choose another workshop.', 'items' => []];
            }
            $items[] = $all[$id];
        }
        // clashes among the selection and with already booked workshops
        $booked = [];
        foreach ($bookedIds as $b) {
            if (isset($all[$b])) {
                $booked[] = $all[$b];
            } else {
                $r = mysqli_query($conn, 'SELECT * FROM workshops WHERE id = ' . (int)$b);
                if ($r && ($row = mysqli_fetch_assoc($r))) {
                    $booked[] = $row;
                }
            }
        }
        foreach ($items as $i => $a) {
            foreach (array_merge(array_slice($items, $i + 1), $booked) as $b) {
                if (reg_workshops_clash($a, $b)) {
                    return ['ok' => false, 'message' => '"' . $a['workshop_name'] . '" and "' . $b['workshop_name'] . '" are at the same time (' . date('j M', strtotime($a['workshop_date'])) . ', ' . $a['slot'] . '). Please choose one.', 'items' => []];
                }
            }
        }
        return ['ok' => true, 'message' => '', 'items' => $items];
    }

    /** Workshops of a delegate with status, for display. */
    function reg_delegate_workshops(mysqli $conn, int $srn, array $statuses = ['paid']): array
    {
        $in = implode(',', array_map(function ($s) { return "'" . preg_replace('/[^a-z]/', '', $s) . "'"; }, $statuses));
        $res = mysqli_query($conn, "SELECT wr.*, w.workshop_name, w.workshop_date, w.slot, w.day_no
            FROM workshop_registrations wr JOIN workshops w ON w.id = wr.workshop_id
            WHERE wr.srn = {$srn} AND wr.status IN ({$in})
            ORDER BY w.workshop_date, FIELD(w.slot, 'Full Day', 'Pre Lunch', 'Post Lunch')");
        $out = [];
        while ($res && ($r = mysqli_fetch_assoc($res))) {
            $out[] = $r;
        }
        return $out;
    }

    function reg_workshop_when(array $w): string
    {
        return 'Day ' . (int)$w['day_no'] . ' • ' . date('D, j M', strtotime((string)$w['workshop_date'])) . ' • ' . $w['slot'];
    }
}
