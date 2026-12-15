<?php
/**
 * includes/complimentary.php — complimentary (free) registrations from the
 * `complementary_person_allow` table, e.g. IRIA Past Presidents.
 *
 * Flow: the delegate chooses "Past President" on the Indian form and verifies with
 * their email (api/verify-complimentary.php). A match for the current conference
 * year is stored in the session; the controller trusts only that session value.
 * The row's `category` decides which category in slab.php unlocks.
 */

if (!function_exists('reg_conf_year')) {

    /** Conference year: CONF_YEAR if defined, else the 4-digit year in CONF_NAME ("IRIA 2028"). */
    function reg_conf_year(): int
    {
        if (defined('CONF_YEAR')) {
            return (int)CONF_YEAR;
        }
        if (defined('CONF_NAME') && preg_match('/(20\d{2})/', CONF_NAME, $m)) {
            return (int)$m[1];
        }
        return (int)date('Y');
    }

    /** Active row for this email in the current conference year, or null. */
    function reg_comp_lookup(mysqli $conn, string $email): ?array
    {
        $email = strtolower(trim($email));
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return null;
        }
        $e    = reg_esc($conn, $email);
        $year = reg_conf_year();
        $res  = mysqli_query($conn, "SELECT * FROM complementary_person_allow
                                     WHERE is_active = 1 AND `year` = {$year} AND LOWER(TRIM(email)) = '{$e}'
                                     ORDER BY id LIMIT 1");
        if (!$res) {
            error_log('Complimentary lookup failed: ' . mysqli_error($conn));
            return null;
        }
        $row = mysqli_fetch_assoc($res);
        return $row ?: null;
    }

    /**
     * Confirmed registration that already used this complimentary entry, or null.
     * Checks registered_srn first, then any paid Past President registration with the same email.
     */
    function reg_comp_used_registration(mysqli $conn, array $comp): ?array
    {
        $srn = (int)($comp['registered_srn'] ?? 0);
        if ($srn > 0) {
            $row = reg_fetch_row($conn, $srn);
            if ($row && reg_is_paid($row)) {
                return $row;
            }
        }
        $e   = reg_esc($conn, strtolower(trim((string)$comp['email'])));
        $res = mysqli_query($conn, "SELECT * FROM registration
                                    WHERE del = 0 AND p_status = 'success' AND member_type = 'PP'
                                      AND LOWER(email) = '{$e}' LIMIT 1");
        $row = $res ? mysqli_fetch_assoc($res) : null;
        return $row ?: null;
    }

    /** Category key of the row if it exists in the Indian categories with member_type 'PP'. */
    function reg_comp_category_key(array $comp): ?string
    {
        $key = (string)($comp['category'] ?? '');
        $cat = $GLOBALS['REG_CATEGORIES']['india'][$key] ?? null;
        return ($cat && ($cat['member_type'] ?? null) === 'PP') ? $key : null;
    }

    /** "Dr. Ram Kumar Sharma" -> ['Ram Kumar', 'Sharma'] */
    function reg_comp_split_name(string $name): array
    {
        $name  = trim(preg_replace('/\s+/', ' ', $name));
        $name  = trim(preg_replace('/^(dr|prof|mr|mrs|ms|col|brig|lt|gen)\.?\s+/i', '', $name));
        $parts = $name === '' ? [] : explode(' ', $name);
        if (count($parts) <= 1) {
            return [$name, ''];
        }
        $last = array_pop($parts);
        return [implode(' ', $parts), $last];
    }

    // ---------------------------------------------------------------------
    // Session
    // ---------------------------------------------------------------------
    function reg_remember_verified_comp(array $comp): void
    {
        reg_session_start();
        $_SESSION['reg_verified_comp'] = [
            'id'          => (int)$comp['id'],
            'year'        => (int)$comp['year'],
            'email'       => strtolower(trim((string)$comp['email'])),
            'name'        => (string)$comp['name'],
            'folio_no'    => (string)($comp['folio_no'] ?? ''),
            'category'    => (string)$comp['category'],
            'verified_at' => time(),
        ];
    }

    function reg_forget_verified_comp(): void
    {
        reg_session_start();
        unset($_SESSION['reg_verified_comp']);
    }

    function reg_get_verified_comp(): ?array
    {
        reg_session_start();
        $c = $_SESSION['reg_verified_comp'] ?? null;
        if (!is_array($c) || empty($c['email'])) {
            return null;
        }
        if ((int)($c['verified_at'] ?? 0) < time() - REG_MEMBER_SESSION_TTL) {
            unset($_SESSION['reg_verified_comp']);
            return null;
        }
        return $c;
    }

    // ---------------------------------------------------------------------
    // Registrations
    // ---------------------------------------------------------------------

    /** True for a verified free category (Emeritus or Past President) — registration fee 0. */
    function reg_is_complimentary_row(array $row): bool
    {
        if ((int)($row['verified_member_id'] ?? 0) !== 1) {
            return false;
        }
        $type = (string)($row['member_type'] ?? '');
        foreach ($GLOBALS['REG_CATEGORIES']['india'] as $key => $cat) {
            if (in_array($cat['member_type'], ['EM', 'PP'], true)
                && $cat['member_type'] === $type
                && $cat['label'] === (string)$row['regCat']) {
                return true;
            }
        }
        return false;
    }

    /** After a Past President registration is confirmed: link it to the allow-list row. */
    function reg_comp_mark_registered(mysqli $conn, array $row): void
    {
        if (($row['member_type'] ?? '') !== 'PP') {
            return;
        }
        $srn  = (int)$row['srn'];
        $e    = reg_esc($conn, strtolower(trim((string)$row['email'])));
        $year = reg_conf_year();
        $ok = mysqli_query($conn, "UPDATE complementary_person_allow
                                   SET registered_srn = {$srn}, registered_at = NOW()
                                   WHERE `year` = {$year} AND LOWER(TRIM(email)) = '{$e}'
                                     AND (registered_srn IS NULL OR registered_srn = {$srn})");
        if (!$ok) {
            error_log('Could not link complimentary row for srn ' . $srn . ': ' . mysqli_error($conn));
        }
    }
}
