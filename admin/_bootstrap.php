<?php
/**
 * admin/_bootstrap.php — loaded by every admin page.
 *
 * Roles
 *   admin    everything: change status, edit contact details, offline registration,
 *            resend confirmation, manage users, activity log
 *   manager  dashboard, registration list and details, export, resend confirmation
 *
 * Tables: admin_users, admin_activity_log (sql/admin.sql)
 */
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../includes/mailer.php';
require_once __DIR__ . '/../includes/addons.php';

header('X-Frame-Options: SAMEORIGIN');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header('Cache-Control: no-store, no-cache, must-revalidate');

const ADM_IDLE_SECONDS   = 7200;   // log out after 2 hours without activity
const ADM_MAX_ATTEMPTS   = 5;      // wrong passwords before the account is locked
const ADM_LOCK_MINUTES   = 15;
const ADM_PER_PAGE       = 25;

const ADM_STATUSES = [
    'success'   => 'Success',
    'pending'   => 'Pending',
    'failed'    => 'Failed',
    'cancelled' => 'Cancelled',
];

const ADM_PAYMENT_MODES = ['Cash', 'Cheque', 'Demand Draft', 'NEFT / RTGS', 'UPI', 'Card (POS)', 'Bank Transfer', 'Complimentary'];

/** What each role may do. */
const ADM_PERMISSIONS = [
    'admin'   => ['view', 'export', 'resend', 'status', 'edit', 'offline', 'users', 'activity'],
    'manager' => ['view', 'export', 'resend'],
];

// -----------------------------------------------------------------------------
// Helpers
// -----------------------------------------------------------------------------
function adm_h($v): string
{
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
}

/** All rows of a query (empty array if the query fails, e.g. a table not imported yet). */
function adm_all(string $sql): array
{
    global $conn;
    $res = @mysqli_query($conn, $sql);
    return $res ? mysqli_fetch_all($res, MYSQLI_ASSOC) : [];
}

function adm_ip(): string
{
    return substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
}

function adm_url(string $page = 'index.php', array $query = []): string
{
    $q = array_filter($query, function ($v) { return $v !== '' && $v !== null; });
    return $page . ($q ? '?' . http_build_query($q) : '');
}

function adm_redirect(string $to): void
{
    header('Location: ' . $to);
    exit;
}

function adm_flash(string $type, string $message): void
{
    $_SESSION['adm_flash'][] = ['type' => $type, 'message' => $message];
}

function adm_take_flash(): array
{
    $f = $_SESSION['adm_flash'] ?? [];
    unset($_SESSION['adm_flash']);
    return $f;
}

// -----------------------------------------------------------------------------
// CSRF
// -----------------------------------------------------------------------------
function adm_csrf_token(): string
{
    if (empty($_SESSION['adm_csrf'])) {
        $_SESSION['adm_csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['adm_csrf'];
}

function adm_csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . adm_h(adm_csrf_token()) . '">';
}

function adm_check_csrf(): void
{
    $sent = (string)($_POST['csrf'] ?? $_GET['csrf'] ?? '');
    if ($sent === '' || !hash_equals(adm_csrf_token(), $sent)) {
        http_response_code(400);
        exit('Your session form has expired. Please go back, reload the page and try again.');
    }
}

// -----------------------------------------------------------------------------
// Login / roles
// -----------------------------------------------------------------------------
/** Logged-in admin user (fresh from the database), or null. */
function adm_user(): ?array
{
    static $user = false;
    if ($user !== false) {
        return $user;
    }
    global $conn;
    $user = null;
    $id = (int)($_SESSION['adm_id'] ?? 0);
    if ($id <= 0) {
        return null;
    }
    if ((int)($_SESSION['adm_seen'] ?? 0) < time() - ADM_IDLE_SECONDS) {
        adm_logout_session();
        adm_flash('warning', 'You were logged out after 2 hours without activity.');
        return null;
    }
    $res = mysqli_query($conn, "SELECT * FROM admin_users WHERE id = {$id} LIMIT 1");
    $row = $res ? mysqli_fetch_assoc($res) : null;
    if (!$row || (int)$row['is_active'] !== 1 || (string)($_SESSION['adm_pw'] ?? '') !== substr(hash('sha256', $row['password_hash']), 0, 16)) {
        adm_logout_session();   // blocked, deleted, or password changed elsewhere
        return null;
    }
    $_SESSION['adm_seen'] = time();
    return $user = $row;
}

function adm_login_session(array $row): void
{
    session_regenerate_id(true);
    $_SESSION['adm_id']   = (int)$row['id'];
    $_SESSION['adm_seen'] = time();
    $_SESSION['adm_pw']   = substr(hash('sha256', $row['password_hash']), 0, 16);
    unset($_SESSION['adm_csrf']);
}

function adm_logout_session(): void
{
    unset($_SESSION['adm_id'], $_SESSION['adm_seen'], $_SESSION['adm_pw'], $_SESSION['adm_csrf']);
}

function adm_can(string $permission): bool
{
    $u = adm_user();
    return $u && in_array($permission, ADM_PERMISSIONS[$u['role']] ?? [], true);
}

/** Use at the top of every page. Sends to login; then to the password page if a change is due. */
function adm_require(string $permission = 'view'): array
{
    $u = adm_user();
    if (!$u) {
        $back = basename((string)($_SERVER['SCRIPT_NAME'] ?? 'index.php'));
        $qs   = (string)($_SERVER['QUERY_STRING'] ?? '');
        adm_redirect('login.php?next=' . rawurlencode($back . ($qs !== '' ? '?' . $qs : '')));
    }
    if ((int)$u['must_change_password'] === 1 && basename((string)$_SERVER['SCRIPT_NAME']) !== 'change-password.php') {
        adm_flash('warning', 'Please set a new password to continue.');
        adm_redirect('change-password.php');
    }
    if (!adm_can($permission)) {
        http_response_code(403);
        adm_flash('danger', 'Your role (' . $u['role'] . ') cannot do that.');
        adm_redirect('index.php');
    }
    return $u;
}

/** Write to admin_activity_log. $details: array (before/after) or string. */
function adm_log(string $action, ?int $srn = null, string $summary = '', $details = null): void
{
    global $conn;
    $u = adm_user();
    $id    = $u ? (int)$u['id'] : 'NULL';
    $name  = $u ? "'" . reg_esc($conn, $u['name']) . "'" : 'NULL';
    $srnV  = $srn ? (int)$srn : 'NULL';
    $sum   = reg_esc($conn, mb_substr($summary, 0, 250));
    $det   = $details === null ? 'NULL' : "'" . reg_esc($conn, is_string($details) ? $details : json_encode($details, JSON_UNESCAPED_UNICODE)) . "'";
    $act   = reg_esc($conn, $action);
    $ip    = reg_esc($conn, adm_ip());
    @mysqli_query($conn, "INSERT INTO admin_activity_log (admin_id, admin_name, action, srn, summary, details, ip)
                          VALUES ({$id}, {$name}, '{$act}', {$srnV}, '{$sum}', {$det}, '{$ip}')");
}

// -----------------------------------------------------------------------------
// Registration helpers
// -----------------------------------------------------------------------------
function adm_status_key(array $row): string
{
    $s = strtolower(trim((string)($row['p_status'] ?? '')));
    return array_key_exists($s, ADM_STATUSES) ? $s : 'pending';
}

function adm_status_badge(string $key): string
{
    $map = [
        'success'   => 'bg-emerald-100 text-emerald-800 ring-emerald-200',
        'pending'   => 'bg-amber-100 text-amber-800 ring-amber-200',
        'failed'    => 'bg-rose-100 text-rose-700 ring-rose-200',
        'cancelled' => 'bg-slate-200 text-slate-700 ring-slate-300',
    ];
    return '<span class="inline-flex items-center px-2 py-0.5 rounded-md text-[11px] font-bold ring-1 ' . ($map[$key] ?? $map['pending']) . '">'
        . adm_h(ADM_STATUSES[$key] ?? ucfirst($key)) . '</span>';
}

/** "₹11,800" or "$354.00 (₹34,338)" */
function adm_amount(array $row): string
{
    if (($row['currency'] ?? 'INR') === 'USD') {
        return '$' . number_format((float)$row['usd_gtotal'], 2) . ' <span class="text-slate-400">(₹' . number_format((int)$row['gtotal']) . ')</span>';
    }
    return (int)$row['gtotal'] > 0 ? '₹' . number_format((int)$row['gtotal']) : '<span class="text-emerald-700 font-semibold">Free</span>';
}

/** Slab of a registration: stored reg_slab, else worked out from the date it was made. */
function adm_slab_of_row(array $row): ?array
{
    $slabs = $GLOBALS['REG_SLABS'];
    if (!empty($row['reg_slab'])) {
        foreach ($slabs as $s) {
            if ($s['key'] === $row['reg_slab']) {
                return $s;
            }
        }
    }
    $date = substr((string)($row['dateCreated'] ?? ''), 0, 10);
    return $date !== '' ? reg_find_slab($slabs, $date) : null;
}

function adm_slab_by_key(string $key): ?array
{
    foreach ($GLOBALS['REG_SLABS'] as $s) {
        if ($s['key'] === $key) {
            return $s;
        }
    }
    return null;
}

/**
 * WHERE clause for the list, export and dashboard from GET filters.
 * Default status filter is "success"; status=all shows every status.
 */
function adm_filter_where(mysqli $conn, array $f): string
{
    $w = ['r.del = 0'];
    $status = $f['status'] ?? 'success';
    if ($status === 'pending') {
        $w[] = "(r.p_status IS NULL OR r.p_status = '' OR LOWER(r.p_status) = 'pending')";
    } elseif (isset(ADM_STATUSES[$status])) {
        $w[] = "LOWER(r.p_status) = '" . reg_esc($conn, $status) . "'";
    }
    if (($f['form'] ?? '') === 'india') {
        $w[] = "r.regTyp = 'Indian'";
    } elseif (($f['form'] ?? '') === 'international') {
        $w[] = "r.regTyp = 'International'";
    }
    if (!empty($f['cat'])) {
        $w[] = "r.regCat = '" . reg_esc($conn, (string)$f['cat']) . "'";
    }
    if (!empty($f['mode'])) {
        $w[] = $f['mode'] === 'offline' ? "r.reg_mode = 'Offline'" : "(r.reg_mode IS NULL OR r.reg_mode <> 'Offline')";
    }
    $dateCol = $status === 'success' ? 'COALESCE(r.paid_at, r.dateCreated)' : 'r.dateCreated';
    if (!empty($f['from']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $f['from'])) {
        $w[] = "DATE({$dateCol}) >= '{$f['from']}'";
    }
    if (!empty($f['to']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $f['to'])) {
        $w[] = "DATE({$dateCol}) <= '{$f['to']}'";
    }
    $q = trim((string)($f['q'] ?? ''));
    if ($q !== '') {
        $e = reg_esc($conn, $q);
        $digits = preg_replace('/\D/', '', $q);
        $or = ["r.rid LIKE '%{$e}%'", "r.email LIKE '%{$e}%'", "CONCAT_WS(' ', r.fname, r.lname) LIKE '%{$e}%'",
               "r.membership_no LIKE '%{$e}%'", "r.razorpay_payment_id LIKE '%{$e}%'", "r.utr_id LIKE '%{$e}%'"];
        if (strlen($digits) >= 4) {
            $or[] = "r.mobile LIKE '%" . reg_esc($conn, $digits) . "%'";
        }
        if (ctype_digit($q)) {
            $or[] = 'r.srn = ' . (int)$q;
        }
        $w[] = '(' . implode(' OR ', $or) . ')';
    }
    return implode(' AND ', $w);
}

/** Filters from $_GET (status defaults to success). */
function adm_filters(): array
{
    $status = (string)($_GET['status'] ?? 'success');
    if ($status !== 'all' && !isset(ADM_STATUSES[$status])) {
        $status = 'success';
    }
    return [
        'status' => $status,
        'form'   => in_array($_GET['form'] ?? '', ['india', 'international'], true) ? $_GET['form'] : '',
        'cat'    => trim((string)($_GET['cat'] ?? '')),
        'mode'   => in_array($_GET['mode'] ?? '', ['online', 'offline'], true) ? $_GET['mode'] : '',
        'from'   => (string)($_GET['from'] ?? ''),
        'to'     => (string)($_GET['to'] ?? ''),
        'q'      => mb_substr(trim((string)($_GET['q'] ?? '')), 0, 100),
    ];
}

/** Every category label used in the forms (Indian + International), for filter dropdowns. */
function adm_category_labels(): array
{
    $out = [];
    foreach ($GLOBALS['REG_CATEGORIES'] as $form => $cats) {
        foreach ($cats as $c) {
            $out[$c['label']] = ($form === 'international' ? 'International — ' : 'Indian — ') . $c['label'];
        }
    }
    return $out;
}
