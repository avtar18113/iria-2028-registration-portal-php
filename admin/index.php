<?php
/**
 * admin/index.php — dashboard. Category-wise, slab-wise and workshop-wise counts.
 * Shows Success registrations by default; the filter bar changes status / form / dates.
 */
require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/_layout.php';

adm_require('view');

$f     = adm_filters();
$where = adm_filter_where($conn, $f);
$fmtUsd = function ($v) { return '$' . number_format((float)$v, 2); };
$fmtInr = function ($v) { return '₹' . number_format((float)$v); };

// Status counts (other filters applied, status ignored)
$fNoStatus = $f; $fNoStatus['status'] = 'all';
$whereAll  = adm_filter_where($conn, $fNoStatus);
$statusCounts = array_fill_keys(array_keys(ADM_STATUSES), 0);
$res = mysqli_query($conn, "SELECT LOWER(COALESCE(NULLIF(r.p_status, ''), 'pending')) AS s, COUNT(*) AS n FROM registration r WHERE {$whereAll} GROUP BY s");
while ($res && ($r = mysqli_fetch_assoc($res))) {
    $k = isset($statusCounts[$r['s']]) ? $r['s'] : 'pending';
    $statusCounts[$k] += (int)$r['n'];
}

// Totals
$t = mysqli_fetch_assoc(mysqli_query($conn, "SELECT
        COUNT(*) AS total,
        SUM(r.regTyp = 'Indian') AS indian,
        SUM(r.regTyp = 'International') AS intl,
        COALESCE(SUM(r.total_accompany), 0) AS acc,
        COALESCE(SUM(CASE WHEN r.currency = 'USD' THEN 0 ELSE r.gtotal END), 0) AS inr_amount,
        COALESCE(SUM(CASE WHEN r.currency = 'USD' THEN r.usd_gtotal ELSE 0 END), 0) AS usd_amount,
        COALESCE(SUM(CASE WHEN r.currency = 'USD' THEN r.gtotal ELSE 0 END), 0) AS usd_in_inr,
        SUM(r.reg_mode = 'Offline') AS offline,
        SUM(COALESCE(r.gtotal, 0) = 0) AS free
    FROM registration r WHERE {$where}"));

// Category-wise
$cats = [];
foreach ($REG_CATEGORIES as $form => $list) {
    foreach ($list as $c) {
        $cats[($form === 'international' ? 'International' : 'Indian') . '|' . $c['label']] = ['n' => 0, 'acc' => 0, 'inr' => 0, 'usd' => 0];
    }
}
$res = mysqli_query($conn, "SELECT r.regTyp, r.regCat, COUNT(*) AS n, COALESCE(SUM(r.total_accompany), 0) AS acc,
        COALESCE(SUM(r.gtotal), 0) AS inr, COALESCE(SUM(r.usd_gtotal), 0) AS usd
    FROM registration r WHERE {$where} GROUP BY r.regTyp, r.regCat");
while ($res && ($r = mysqli_fetch_assoc($res))) {
    $k = ($r['regTyp'] ?: 'Indian') . '|' . ($r['regCat'] ?: '(no category)');
    $cats[$k] = ['n' => (int)$r['n'], 'acc' => (int)$r['acc'], 'inr' => (int)$r['inr'], 'usd' => (float)$r['usd']];
}
$catGroups = ['Indian' => [], 'International' => []];
foreach ($cats as $k => $v) {
    [$typ, $label] = explode('|', $k, 2);
    $catGroups[$typ === 'International' ? 'International' : 'Indian'][$label] = $v;
}
if ($f['form'] === 'india') { unset($catGroups['International']); }
if ($f['form'] === 'international') { unset($catGroups['Indian']); }

// Slab-wise (stored reg_slab, else from the registration date)
$slabCounts = [];
foreach ($REG_SLABS as $s) { $slabCounts[$s['key']] = 0; }
$slabCounts['_none'] = 0;
$slabCol = reg_has_column($conn, 'registration', 'reg_slab') ? 'r.reg_slab' : 'NULL';
$res = mysqli_query($conn, "SELECT {$slabCol} AS reg_slab, DATE(r.dateCreated) AS dateCreated, COUNT(*) AS n
    FROM registration r WHERE {$where} GROUP BY {$slabCol}, DATE(r.dateCreated)");
while ($res && ($r = mysqli_fetch_assoc($res))) {
    $s = adm_slab_of_row($r);
    $slabCounts[$s ? $s['key'] : '_none'] += (int)$r['n'];
}

// Workshop-wise (paid bookings of registrations that are not cancelled)
$workshops = [];
$res = @mysqli_query($conn, "SELECT w.*,
        (SELECT COUNT(*) FROM workshop_registrations wr JOIN registration r ON r.srn = wr.srn AND r.del = 0
          WHERE wr.workshop_id = w.id AND wr.status = 'paid' AND LOWER(COALESCE(r.p_status, '')) <> 'cancelled') AS booked,
        (SELECT COUNT(*) FROM workshop_registrations wr
          WHERE wr.workshop_id = w.id AND wr.status = 'pending' AND wr.hold_expires_at > NOW()) AS holding
    FROM workshops w ORDER BY w.day_no, FIELD(w.slot, 'Full Day', 'Pre Lunch', 'Post Lunch'), w.sort_order, w.id");
while ($res && ($r = mysqli_fetch_assoc($res))) {
    $workshops[] = $r;
}

// Add-on payments (paid)
$addon = @mysqli_fetch_assoc(@mysqli_query($conn, "SELECT COUNT(*) AS n, COALESCE(SUM(total_inr), 0) AS inr FROM addon_orders WHERE payment_status = 'paid'")) ?: ['n' => 0, 'inr' => 0];

$listUrl = function (array $extra = []) use ($f) { return adm_url('registrations.php', array_merge($f, $extra)); };

adm_page_start('Dashboard', 'dashboard');
?>
<!-- Filters -->
<form method="get" class="adm-noprint bg-white rounded-2xl border border-slate-200 shadow-sm p-4 grid grid-cols-2 md:grid-cols-6 gap-3 items-end">
    <div>
        <label class="adm-label">Status</label>
        <select name="status" class="adm-input">
            <?php foreach (ADM_STATUSES + ['all' => 'All statuses'] as $k => $l) { ?>
                <option value="<?= $k ?>"<?= $f['status'] === $k ? ' selected' : '' ?>><?= $l ?></option>
            <?php } ?>
        </select>
    </div>
    <div>
        <label class="adm-label">Form</label>
        <select name="form" class="adm-input">
            <option value="">Indian + International</option>
            <option value="india"<?= $f['form'] === 'india' ? ' selected' : '' ?>>Indian</option>
            <option value="international"<?= $f['form'] === 'international' ? ' selected' : '' ?>>International</option>
        </select>
    </div>
    <div>
        <label class="adm-label">Mode</label>
        <select name="mode" class="adm-input">
            <option value="">Online + Offline</option>
            <option value="online"<?= $f['mode'] === 'online' ? ' selected' : '' ?>>Online</option>
            <option value="offline"<?= $f['mode'] === 'offline' ? ' selected' : '' ?>>Offline</option>
        </select>
    </div>
    <div><label class="adm-label">From</label><input type="date" name="from" value="<?= adm_h($f['from']) ?>" class="adm-input"></div>
    <div><label class="adm-label">To</label><input type="date" name="to" value="<?= adm_h($f['to']) ?>" class="adm-input"></div>
    <div class="flex gap-2">
        <button class="adm-btn bg-slate-900 text-white hover:bg-slate-800 flex-1 justify-center"><i data-lucide="filter" class="w-4 h-4"></i>Apply</button>
        <a href="index.php" class="adm-btn border border-slate-300 text-slate-600 hover:bg-slate-50" title="Reset">↺</a>
    </div>
</form>

<!-- Status chips -->
<div class="flex flex-wrap gap-2">
    <?php foreach ($statusCounts as $k => $n) { ?>
        <a href="<?= adm_h(adm_url('index.php', array_merge($f, ['status' => $k]))) ?>"
           class="px-3 py-1.5 rounded-full text-xs font-semibold border <?= $f['status'] === $k ? 'bg-slate-900 text-white border-slate-900' : 'bg-white text-slate-600 border-slate-200 hover:border-slate-400' ?>">
            <?= ADM_STATUSES[$k] ?> · <?= number_format($n) ?>
        </a>
    <?php } ?>
</div>

<!-- Cards -->
<div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
    <?= adm_card('Registrations', number_format((int)$t['total']), 'users', adm_h(ADM_STATUSES[$f['status']] ?? 'All statuses') . ' · ' . number_format((int)$t['offline']) . ' offline · ' . number_format((int)$t['free']) . ' free', 'royal') ?>
    <?= adm_card('Indian / International', number_format((int)$t['indian']) . ' <span class="text-base font-sans">/</span> ' . number_format((int)$t['intl']), 'globe', 'Indian form / International form', 'teal') ?>
    <?= adm_card('Accompanying Persons', number_format((int)$t['acc']), 'user-plus', 'Including persons added later', 'saffron') ?>
    <?= adm_card('Amount', $fmtInr($t['inr_amount']), 'indian-rupee', 'International: ' . $fmtUsd($t['usd_amount']) . ' (' . $fmtInr($t['usd_in_inr']) . ') · Add-ons: ' . $fmtInr($addon['inr']), 'plain') ?>
</div>

<div class="grid xl:grid-cols-3 gap-5">
    <!-- Category-wise -->
    <section class="xl:col-span-2 bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
        <div class="px-5 py-3.5 border-b border-slate-200 flex items-center justify-between">
            <h2 class="font-display font-bold text-slate-900">Category-wise</h2>
            <a href="<?= adm_h($listUrl()) ?>" class="text-xs font-semibold text-emerald-700 hover:underline">View list →</a>
        </div>
        <div class="overflow-x-auto">
            <table class="adm-table w-full">
                <thead><tr><th>Category</th><th class="text-right">Registrations</th><th class="text-right">Accompanying</th><th class="text-right">Amount</th></tr></thead>
                <?php foreach ($catGroups as $typ => $rows) {
                    $sum = ['n' => 0, 'acc' => 0, 'inr' => 0, 'usd' => 0];
                    foreach ($rows as $v) { foreach ($sum as $k => $_) { $sum[$k] += $v[$k]; } } ?>
                    <tbody>
                        <tr><td colspan="4" class="!bg-slate-100 font-bold text-slate-900 text-xs uppercase tracking-wider"><?= $typ ?> form</td></tr>
                        <?php foreach ($rows as $label => $v) { ?>
                            <tr class="<?= $v['n'] === 0 ? 'text-slate-400' : '' ?>">
                                <td><a class="hover:underline" href="<?= adm_h($listUrl(['cat' => $label, 'form' => $typ === 'International' ? 'international' : 'india'])) ?>"><?= adm_h($label) ?></a></td>
                                <td class="text-right font-semibold"><?= number_format($v['n']) ?></td>
                                <td class="text-right"><?= number_format($v['acc']) ?></td>
                                <td class="text-right whitespace-nowrap"><?= $typ === 'International' ? $fmtUsd($v['usd']) . ' <span class="text-slate-400 text-xs">(' . $fmtInr($v['inr']) . ')</span>' : $fmtInr($v['inr']) ?></td>
                            </tr>
                        <?php } ?>
                        <tr class="font-bold bg-slate-50">
                            <td>Total — <?= $typ ?></td>
                            <td class="text-right"><?= number_format($sum['n']) ?></td>
                            <td class="text-right"><?= number_format($sum['acc']) ?></td>
                            <td class="text-right whitespace-nowrap"><?= $typ === 'International' ? $fmtUsd($sum['usd']) . ' <span class="text-slate-400 text-xs">(' . $fmtInr($sum['inr']) . ')</span>' : $fmtInr($sum['inr']) ?></td>
                        </tr>
                    </tbody>
                <?php } ?>
            </table>
        </div>
    </section>

    <!-- Slab-wise -->
    <section class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden self-start">
        <div class="px-5 py-3.5 border-b border-slate-200"><h2 class="font-display font-bold text-slate-900">Slab-wise</h2></div>
        <table class="adm-table w-full">
            <thead><tr><th>Slab</th><th>Dates</th><th class="text-right">Count</th></tr></thead>
            <tbody>
                <?php $active = reg_active_slab();
                foreach ($REG_SLABS as $s) { ?>
                    <tr>
                        <td class="font-semibold"><?= adm_h($s['name']) ?><?= $active && $active['key'] === $s['key'] ? ' <span class="ml-1 text-[10px] font-bold bg-emerald-100 text-emerald-800 px-1.5 py-0.5 rounded">NOW</span>' : '' ?></td>
                        <td class="text-xs text-slate-500 whitespace-nowrap"><?= $s['from'] > '2001-01-01' ? date('j M', strtotime($s['from'])) . ' – ' : 'till ' ?><?= date('j M Y', strtotime($s['to'])) ?></td>
                        <td class="text-right font-semibold"><?= number_format($slabCounts[$s['key']]) ?></td>
                    </tr>
                <?php } ?>
                <?php if ($slabCounts['_none'] > 0) { ?>
                    <tr><td colspan="2" class="text-slate-500">Outside slab dates</td><td class="text-right"><?= number_format($slabCounts['_none']) ?></td></tr>
                <?php } ?>
            </tbody>
        </table>
    </section>
</div>

<!-- Workshop-wise -->
<?php if ($workshops) { ?>
<section class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
    <div class="px-5 py-3.5 border-b border-slate-200 flex flex-wrap items-center justify-between gap-2">
        <h2 class="font-display font-bold text-slate-900">Workshop-wise</h2>
        <span class="text-xs text-slate-500">Paid bookings (cancelled registrations excluded) · Mode: <?= adm_h(reg_workshop_mode()) ?></span>
    </div>
    <div class="overflow-x-auto">
        <table class="adm-table w-full">
            <thead><tr><th>#</th><th>Workshop</th><th>Day / Slot</th><th class="text-right">Booked</th><th class="text-right">Paying now</th><th class="text-right">Seats</th><th class="text-right">Left</th><th style="width:140px">Fill</th></tr></thead>
            <tbody>
                <?php $totBooked = 0; foreach ($workshops as $i => $w) {
                    $booked = (int)$w['booked']; $totBooked += $booked;
                    $seats  = (int)$w['seat_limit'];
                    $left   = max(0, $seats - $booked - (int)$w['holding']);
                    $pct    = $seats > 0 ? min(100, round($booked * 100 / $seats)) : 0; ?>
                    <tr class="<?= (int)$w['is_active'] !== 1 ? 'text-slate-400' : '' ?>">
                        <td><?= $i + 1 ?></td>
                        <td class="font-medium"><?= adm_h($w['workshop_name']) ?><?= (int)$w['is_active'] !== 1 ? ' <span class="text-[10px]">(inactive)</span>' : '' ?></td>
                        <td class="whitespace-nowrap text-xs">Day <?= (int)$w['day_no'] ?> · <?= adm_h(date('j M', strtotime($w['workshop_date']))) ?> · <?= adm_h($w['slot']) ?></td>
                        <td class="text-right font-bold"><?= $booked ?></td>
                        <td class="text-right text-amber-700"><?= (int)$w['holding'] ?: '' ?></td>
                        <td class="text-right"><?= $seats ?></td>
                        <td class="text-right <?= $left === 0 ? 'text-rose-600 font-bold' : '' ?>"><?= $left ?></td>
                        <td><div class="h-2 rounded-full bg-slate-100 overflow-hidden"><div class="h-full <?= $pct >= 90 ? 'bg-rose-500' : 'bg-emerald-500' ?>" style="width: <?= $pct ?>%"></div></div></td>
                    </tr>
                <?php } ?>
                <tr class="font-bold bg-slate-50"><td></td><td>Total</td><td></td><td class="text-right"><?= $totBooked ?></td><td colspan="4"></td></tr>
            </tbody>
        </table>
    </div>
</section>
<?php } ?>
<?php adm_page_end();
