<?php
/**
 * cron/whatsapp_reminders.php — daily WhatsApp reminders. Run once a day.
 *
 *   1. slab_ending      2 days and 1 day before the current tariff slab ends (WA_SLAB_REMIND_DAYS),
 *                       to everyone with an unpaid registration.
 *   2. payment_pending  to unpaid / failed registrations: first after WA_PENDING_FIRST_AFTER_HOURS,
 *                       then every WA_PENDING_EVERY_DAYS days, at most WA_PENDING_MAX times.
 *
 * "Unpaid" = latest registration per mobile number that is not paid, and the same mobile
 * or email has no confirmed registration. Nobody gets two reminders on the same day.
 *
 * Run (cPanel cron, every day 10:30 AM):
 *   30 10 * * *  /usr/local/bin/php /home/USER/public_html/app.iria2028.com/cron/whatsapp_reminders.php
 * XAMPP test:
 *   E:\xampp\php\php.exe E:\xampp\htdocs\2028\app.iria2028.com\cron\whatsapp_reminders.php --dry-run
 * Browser (needs the key):  cron/whatsapp_reminders.php?key=<WA_CRON_KEY>&dry=1
 *
 * Options: --dry-run (list only, send nothing)   --only=slab | --only=pending
 */

$isCli = PHP_SAPI === 'cli';
if ($isCli) {
    $_SERVER['HTTP_HOST']   = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $_SERVER['REQUEST_URI'] = $_SERVER['REQUEST_URI'] ?? '/cron';
}
require_once __DIR__ . '/../db.php';

if (!$isCli) {
    header('Content-Type: text/plain; charset=utf-8');
    $cronKey = defined('WA_CRON_KEY') ? (string)WA_CRON_KEY : '';
    if ($cronKey === '' || $cronKey === 'change-this-cron-key' || !hash_equals($cronKey, (string)($_GET['key'] ?? ''))) {
        http_response_code(403);
        exit('Not allowed.');
    }
}
@set_time_limit(0);

$args   = $isCli ? array_slice($argv, 1) : [];
$dryRun = in_array('--dry-run', $args, true) || (!$isCli && !empty($_GET['dry']));
$only   = '';
foreach ($args as $a) {
    if (strpos($a, '--only=') === 0) { $only = substr($a, 7); }
}
if (!$isCli && isset($_GET['only'])) { $only = (string)$_GET['only']; }

$conf = function (string $name, $default) { return defined($name) ? constant($name) : $default; };
$say  = function (string $msg) { echo '[' . date('Y-m-d H:i:s') . '] ' . $msg . PHP_EOL; };

$say('WhatsApp reminders' . ($dryRun ? ' (DRY RUN — nothing is sent)' : ''));
if (!$dryRun && !reg_wa_enabled()) {
    $say('WhatsApp is switched off (WA_ENABLED / WA_API_KEY / WA_PHONE_NO_ID). Nothing to do.');
    exit(0);
}

$slab = reg_active_slab();
if (!$slab) {
    $say('No running tariff slab — registration is closed. No reminders.');
    exit(0);
}

// ---------------------------------------------------------------------------
// Helpers
// ---------------------------------------------------------------------------
/** Latest unpaid registration per mobile, where that mobile/email has no paid registration. */
function wa_unpaid_registrations(mysqli $conn, int $minAgeHours): array
{
    $sql = "SELECT r.* FROM registration r
            INNER JOIN (
                SELECT mobile, MAX(srn) AS srn FROM registration
                WHERE del = 0 AND (p_status IS NULL OR p_status <> 'success') AND mobile IS NOT NULL AND mobile <> ''
                GROUP BY mobile
            ) last ON last.srn = r.srn
            WHERE r.dateCreated <= NOW() - INTERVAL {$minAgeHours} HOUR
              AND NOT EXISTS (
                SELECT 1 FROM registration p
                WHERE p.del = 0 AND p.p_status = 'success'
                  AND (p.mobile = r.mobile OR LOWER(p.email) = LOWER(r.email))
              )
            ORDER BY r.srn";
    $res = mysqli_query($conn, $sql);
    if (!$res) {
        error_log('wa_unpaid_registrations: ' . mysqli_error($conn));
        return [];
    }
    return mysqli_fetch_all($res, MYSQLI_ASSOC);
}

/** Pending-reminder history for a mobile: [count, last sent unix time]. */
function wa_pending_history(mysqli $conn, string $mobile): array
{
    $m   = reg_esc($conn, $mobile);
    $res = mysqli_query($conn, "SELECT COUNT(*) AS n, MAX(created_at) AS last FROM whatsapp_logs
                                WHERE mobile = '{$m}' AND event_key = 'payment_pending' AND status = 'sent'");
    $r = $res ? mysqli_fetch_assoc($res) : null;
    return [(int)($r['n'] ?? 0), !empty($r['last']) ? strtotime($r['last']) : 0];
}

/** Any WhatsApp message already sent to this mobile today? */
function wa_sent_today(mysqli $conn, string $mobile): bool
{
    $m   = reg_esc($conn, $mobile);
    $res = mysqli_query($conn, "SELECT id FROM whatsapp_logs WHERE mobile = '{$m}' AND status = 'sent' AND DATE(created_at) = CURDATE() LIMIT 1");
    return $res && mysqli_num_rows($res) > 0;
}

/** Fee of the registration's category in a slab, e.g. "INR 10,000 + GST". */
function wa_category_fee(array $row, ?array $slab): string
{
    if (!$slab) {
        return '-';
    }
    $form = ($row['regTyp'] ?? '') === 'International' ? 'international' : 'india';
    foreach (reg_categories_for($form, $slab) as $cat) {
        if ($cat['label'] === (string)$row['regCat']) {
            if ($cat['price'] <= 0) {
                return 'Complimentary';
            }
            return ($form === 'international' ? 'USD ' . number_format($cat['price'], 2) : 'INR ' . number_format($cat['price'])) . ' + GST';
        }
    }
    return '-';
}

function wa_next_slab(array $slabs, array $current): ?array
{
    $found = false;
    foreach ($slabs as $s) {
        if ($found) {
            return $s;
        }
        if ($s['key'] === $current['key']) {
            $found = true;
        }
    }
    return null;
}

$sent = $failed = $skipped = 0;
$maxRun = (int)$conf('WA_MAX_PER_RUN', 1000);
$pause  = (int)$conf('WA_PAUSE_MS', 300) * 1000;

$send = function (string $event, array $row, array $extra, string $ref, string $why) use ($conn, $dryRun, $say, &$sent, &$failed, $pause, $maxRun) {
    if ($sent + $failed >= $maxRun) {
        return;
    }
    $mobile = reg_wa_number($row);
    if ($dryRun) {
        $say("  would send {$event} to {$mobile} (srn {$row['srn']}, {$row['fname']} {$row['lname']}) — {$why}");
        $sent++;
        return;
    }
    $ok = reg_wa_send_event($conn, $event, $row, $extra, $ref);
    $ok ? $sent++ : $failed++;
    $say(($ok ? '  sent ' : '  FAILED ') . "{$event} to {$mobile} (srn {$row['srn']}) — {$why}");
    usleep($pause);
};

// ---------------------------------------------------------------------------
// 1. Slab ending: 2 days and 1 day before the current slab ends
// ---------------------------------------------------------------------------
$today    = new DateTime('today');
$slabEnd  = new DateTime($slab['to']);
$daysLeft = (int)$today->diff($slabEnd)->format('%r%a');
$remind   = array_map('intval', explode(',', (string)$conf('WA_SLAB_REMIND_DAYS', '2,1')));
$nextSlab = wa_next_slab($GLOBALS['REG_SLABS'], $slab);

if ($only === '' || $only === 'slab') {
    $say("Slab: {$slab['name']} ends {$slab['to']} ({$daysLeft} day(s) left)" . ($nextSlab ? ", next: {$nextSlab['name']}" : ', no next slab'));
    if (in_array($daysLeft, $remind, true) && $nextSlab && reg_wa_template($conn, 'slab_ending')) {
        foreach (wa_unpaid_registrations($conn, 0) as $row) {
            $mobile = reg_wa_number($row);
            $ref    = "slab_ending:{$slab['key']}:d{$daysLeft}:{$mobile}";
            if ($mobile === '' || reg_wa_already_sent($conn, $ref) || wa_sent_today($conn, $mobile)) {
                $skipped++;
                continue;
            }
            $extra = [
                'slab_name'      => $slab['name'],
                'slab_end'       => date('j M Y', strtotime($slab['to'])),
                'next_slab_name' => $nextSlab['name'],
                'days_left'      => (string)$daysLeft,
                'current_fee'    => wa_category_fee($row, $slab),
                'next_fee'       => wa_category_fee($row, $nextSlab),
            ];
            $send('slab_ending', $row, $extra, $ref, "{$daysLeft} day(s) before {$slab['name']} ends");
        }
    } elseif (!reg_wa_template($conn, 'slab_ending')) {
        $say('  slab_ending template is not active — skipped.');
    } else {
        $say('  not a reminder day (' . implode(',', $remind) . ' days before) — skipped.');
    }
}

// ---------------------------------------------------------------------------
// 2. Payment pending: every N days, at most M times
// ---------------------------------------------------------------------------
if ($only === '' || $only === 'pending') {
    $firstAfter = (int)$conf('WA_PENDING_FIRST_AFTER_HOURS', 24);
    $everyDays  = (int)$conf('WA_PENDING_EVERY_DAYS', 5);
    $maxTimes   = (int)$conf('WA_PENDING_MAX', 4);
    $say("Payment pending: first after {$firstAfter}h, then every {$everyDays} days, max {$maxTimes}");

    if (reg_wa_template($conn, 'payment_pending')) {
        foreach (wa_unpaid_registrations($conn, $firstAfter) as $row) {
            $mobile = reg_wa_number($row);
            if ($mobile === '') {
                $skipped++;
                continue;
            }
            [$count, $last] = wa_pending_history($conn, $mobile);
            if ($count >= $maxTimes || ($last && $last > time() - $everyDays * 86400 + 3600) || wa_sent_today($conn, $mobile)) {
                $skipped++;
                continue;
            }
            $extra = ['current_fee' => wa_category_fee($row, $slab), 'slab_name' => $slab['name'], 'slab_end' => date('j M Y', strtotime($slab['to']))];
            $send('payment_pending', $row, $extra, 'payment_pending:' . $mobile . ':' . ($count + 1), 'reminder ' . ($count + 1) . " of {$maxTimes}");
        }
    } else {
        $say('  payment_pending template is not active — skipped.');
    }
}

$say("Done. " . ($dryRun ? 'Would send' : 'Sent') . ": {$sent}, failed: {$failed}, skipped: {$skipped}");
