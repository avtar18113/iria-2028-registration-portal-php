<?php
/**
 * add-ons.php — after registration: add accompanying persons and/or book workshops.
 * Only for a confirmed (paid) registration opened via the status page.
 */
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/includes/addons.php';

$srn = (int)($_SESSION['status_srn'] ?? 0);
$row = reg_fetch_row($conn, $srn);
if (!$row) {
    reg_redirect('check-registration-status.php');
}
if (!reg_is_paid($row)) {
    reg_flash('warning', 'Please complete your registration payment first.');
    reg_redirect('view-registration-status.php');
}

$formType  = reg_form_type_of($row);
$isUsd     = $formType === 'international';
$slab      = reg_active_slab();
$accSlots  = reg_accompany_slots_left($row);
$accOn     = reg_accompany_addon_enabled() && $slab && $accSlots > 0;
$accFee    = $slab ? reg_accompany_fee($formType, $slab) : 0.0;
$wsOn      = reg_workshops_after_registration();
$workshops = $wsOn ? reg_workshop_list($conn) : [];
$wsOn      = $wsOn && $workshops;
$booked    = reg_workshops_booked_ids($conn, $srn);

if (!$accOn && !$wsOn) {
    reg_flash('info', $accSlots <= 0
        ? 'You already have the maximum of ' . (int)$REG_MAX_ACCOMPANY . ' accompanying persons, and workshop booking is not open yet.'
        : 'Add-ons are not open right now. Please check again later.');
    reg_redirect('view-registration-status.php');
}

$money = function (float $a) use ($isUsd): string {
    return $isUsd ? '$' . number_format($a, (floor($a) == $a) ? 0 : 2) : '₹' . number_format($a);
};
$flash = reg_take_flash();
$focus = (string)($_GET['add'] ?? '');

$bookedRows = [];
foreach ($booked as $bid) {
    $r = mysqli_query($conn, 'SELECT id, workshop_name, workshop_date, slot FROM workshops WHERE id = ' . (int)$bid);
    if ($r && ($b = mysqli_fetch_assoc($r))) {
        $bookedRows[] = $b;
    }
}

$pageTitle   = 'Add Accompanying Persons & Workshops';
$heroTitle   = 'Add-ons';
$heroCompact = true;
include __DIR__ . '/header.php';
?>
<main class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 py-8">
    <div class="mb-6 space-y-4">
        <?php include __DIR__ . '/partials/flash.php'; ?>
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div>
                <p class="text-xs font-bold uppercase tracking-wider text-amber-600">Registration ID <?= reg_h($row['rid']) ?></p>
                <h2 class="font-display text-2xl font-extrabold text-slate-900">Add to your registration</h2>
                <p class="text-sm text-slate-500"><?= reg_h(trim($row['title'] . '. ' . $row['fname'] . ' ' . $row['lname'])) ?> • <?= reg_h($row['regCat']) ?></p>
            </div>
            <a href="view-registration-status.php" class="inline-flex items-center gap-1.5 text-sm font-semibold text-slate-600 hover:text-slate-900"><i data-lucide="arrow-left" class="w-4 h-4"></i> Back to my registration</a>
        </div>
    </div>

    <form id="addon-form" action="controler/addon-save.php" method="POST" novalidate class="grid grid-cols-1 lg:grid-cols-12 gap-8 items-start">
        <div class="lg:col-span-8 space-y-8">

            <?php if ($accOn) { ?>
            <section id="sec-accompany" class="bg-white rounded-2xl border border-slate-200/90 shadow-sm overflow-hidden scroll-mt-6">
                <div class="px-6 py-5 border-b border-slate-100 bg-slate-50/60 flex items-center gap-3">
                    <div class="w-9 h-9 rounded-xl bg-amber-100 text-amber-700 flex items-center justify-center"><i data-lucide="users" class="w-5 h-5"></i></div>
                    <div>
                        <h3 class="font-display text-lg font-bold text-slate-900">Accompanying Persons</h3>
                        <p class="text-xs text-slate-500"><?= reg_h($slab['name']) ?> tariff: <strong><?= reg_h($money($accFee)) ?></strong> + GST per person • you can add <?= $accSlots ?> more (maximum <?= (int)$REG_MAX_ACCOMPANY ?>)</p>
                    </div>
                </div>
                <div class="p-6 space-y-3">
                    <?php if ((int)$row['total_accompany'] > 0) { ?>
                        <p class="text-xs text-slate-500">Already registered:
                            <?php for ($i = 1; $i <= 3; $i++) { if (trim((string)$row["a{$i}name"]) !== '') { ?>
                                <span class="inline-flex items-center gap-1 ml-1 px-2 py-0.5 rounded-full bg-emerald-50 text-emerald-800 font-semibold"><i data-lucide="check" class="w-3 h-3"></i><?= reg_h($row["a{$i}name"]) ?></span>
                            <?php } } ?>
                        </p>
                    <?php } ?>
                    <div class="flex items-center justify-between gap-4 bg-slate-50 p-4 rounded-xl border border-slate-200/80">
                        <span class="text-sm font-bold text-slate-800">Persons to add</span>
                        <div class="flex items-center gap-3 bg-white px-2 py-1.5 rounded-xl border border-slate-300">
                            <button type="button" id="acc-minus" class="w-8 h-8 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 flex items-center justify-center" aria-label="Fewer"><i data-lucide="minus" class="w-4 h-4"></i></button>
                            <span id="acc-count" class="w-8 text-center font-display font-bold">0</span>
                            <button type="button" id="acc-plus" class="w-8 h-8 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white flex items-center justify-center" aria-label="More"><i data-lucide="plus" class="w-4 h-4"></i></button>
                        </div>
                    </div>
                    <input type="hidden" name="acc_count" id="acc_count" value="0">
                    <?php for ($i = 1; $i <= $accSlots; $i++) { ?>
                        <div id="accRow_<?= $i ?>" class="hidden p-3.5 bg-white rounded-xl border border-slate-200 grid grid-cols-1 sm:grid-cols-12 gap-3" data-field="p<?= $i ?>name">
                            <div class="sm:col-span-9">
                                <label for="p<?= $i ?>name" class="block text-[11px] font-bold text-slate-600 mb-1">Person #<?= $i ?> Full Name <span class="req">*</span></label>
                                <input type="text" id="p<?= $i ?>name" name="p<?= $i ?>name" maxlength="60" class="field !py-2 text-xs">
                                <p class="field-error">Enter the name.</p>
                            </div>
                            <div class="sm:col-span-3">
                                <label for="p<?= $i ?>age" class="block text-[11px] font-bold text-slate-600 mb-1">Age</label>
                                <input type="number" id="p<?= $i ?>age" name="p<?= $i ?>age" min="0" max="120" class="field !py-2 text-xs">
                            </div>
                        </div>
                    <?php } ?>
                </div>
            </section>
            <?php } ?>

            <?php if ($wsOn) { ?>
            <section id="sec-workshops" class="bg-white rounded-2xl border border-slate-200/90 shadow-sm overflow-hidden scroll-mt-6">
                <div class="px-6 py-5 border-b border-slate-100 bg-slate-50/60 flex flex-wrap items-center justify-between gap-2">
                    <div class="flex items-center gap-3">
                        <div class="w-9 h-9 rounded-xl bg-emerald-100 text-emerald-700 flex items-center justify-center"><i data-lucide="presentation" class="w-5 h-5"></i></div>
                        <div>
                            <h3 class="font-display text-lg font-bold text-slate-900">Pre-Conference Workshops</h3>
                            <p class="text-xs text-slate-500">+ 18% GST • one workshop per time slot • Full Day blocks the whole day</p>
                        </div>
                    </div>
                    <?php if (reg_workshop_is_tester()) { ?>
                        <span class="text-[11px] font-bold px-2.5 py-1 rounded-full bg-fuchsia-100 text-fuchsia-800 border border-fuchsia-200">TEST MODE — visible only to testers</span>
                    <?php } ?>
                </div>
                <div class="p-6">
                    <?php
                    $byDay = [];
                    foreach ($workshops as $w) { $byDay[$w['workshop_date']][] = $w; }
                    foreach ($byDay as $date => $list) { ?>
                        <div class="mb-5">
                            <p class="text-xs font-bold uppercase tracking-wider text-slate-500 mb-2">Day <?= (int)$list[0]['day_no'] ?> • <?= reg_h(date('l, j M Y', strtotime($date))) ?></p>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                                <?php foreach ($list as $w) {
                                    $isBooked = in_array((int)$w['id'], $booked, true);
                                    $full = !$isBooked && $w['seats_left'] <= 0;
                                    $fee = reg_workshop_fee($w, $formType); ?>
                                    <label class="ws-card choice-card card-transition rounded-xl p-3 flex items-start gap-3 <?= ($full || $isBooked) ? 'cursor-not-allowed' : '' ?> <?= $full ? 'opacity-50' : '' ?> <?= $isBooked ? '!border-emerald-600 !bg-emerald-50' : '' ?>"
                                           data-id="<?= (int)$w['id'] ?>" data-fee="<?= reg_h($fee) ?>" data-date="<?= reg_h($w['workshop_date']) ?>"
                                           data-slot="<?= reg_h($w['slot']) ?>" data-name="<?= reg_h($w['workshop_name']) ?>" data-booked="<?= $isBooked ? 1 : 0 ?>" data-full="<?= $full ? 1 : 0 ?>">
                                        <input type="checkbox" name="workshops[]" value="<?= (int)$w['id'] ?>" class="mt-1 w-4 h-4 rounded border-slate-300 text-emerald-600 focus:ring-emerald-600"
                                               <?= ($full || $isBooked) ? 'disabled' : '' ?><?= $isBooked ? ' checked' : '' ?>>
                                        <span class="flex-1 min-w-0">
                                            <span class="flex items-start justify-between gap-2">
                                                <span class="font-semibold text-sm text-slate-900 leading-snug"><?= reg_h($w['workshop_name']) ?></span>
                                                <span class="font-display font-bold text-sm text-slate-900 whitespace-nowrap"><?= $isBooked ? 'Booked' : reg_h($money($fee)) ?></span>
                                            </span>
                                            <span class="mt-1 flex flex-wrap items-center gap-1.5 text-[11px]">
                                                <span class="px-1.5 py-0.5 rounded <?= $w['slot'] === 'Full Day' ? 'bg-indigo-100 text-indigo-800' : ($w['slot'] === 'Pre Lunch' ? 'bg-sky-100 text-sky-800' : 'bg-amber-100 text-amber-800') ?> font-semibold"><?= reg_h($w['slot']) ?></span>
                                                <?php if ($isBooked) { ?><span class="px-1.5 py-0.5 rounded bg-emerald-100 text-emerald-800 font-semibold">✓ Your workshop</span>
                                                <?php } elseif ($full) { ?><span class="px-1.5 py-0.5 rounded bg-rose-100 text-rose-700 font-semibold">Full</span>
                                                <?php } elseif ($w['seats_left'] <= 10) { ?><span class="px-1.5 py-0.5 rounded bg-rose-50 text-rose-700 font-semibold">Only <?= (int)$w['seats_left'] ?> seats left</span><?php } ?>
                                                <span class="ws-clash hidden px-1.5 py-0.5 rounded bg-slate-100 text-slate-600 font-medium"></span>
                                            </span>
                                        </span>
                                    </label>
                                <?php } ?>
                            </div>
                        </div>
                    <?php } ?>
                </div>
            </section>
            <?php } ?>
        </div>

        <aside class="lg:col-span-4 lg:sticky lg:top-6 space-y-4">
            <div class="bg-white rounded-2xl border border-slate-200/90 shadow-sm overflow-hidden">
                <div class="px-5 py-4 bg-slate-900 text-white flex items-center justify-between">
                    <div class="flex items-center gap-2"><i data-lucide="receipt" class="w-4 h-4 text-amber-400"></i><h3 class="font-display font-bold text-sm">Add-on Summary</h3></div>
                    <span class="text-[11px] font-bold px-2 py-0.5 rounded bg-white/15 text-amber-300"><?= $isUsd ? 'USD ($)' : 'INR (₹)' ?></span>
                </div>
                <div class="p-5" id="addon-summary"></div>
                <div class="px-5 pb-5">
                    <button type="submit" id="addonPay" class="w-full py-3.5 rounded-xl bg-gradient-to-r from-emerald-700 to-emerald-600 hover:from-emerald-800 text-white font-display font-bold flex items-center justify-center gap-2 disabled:opacity-50" disabled>
                        <i data-lucide="lock" class="w-4 h-4"></i> Proceed to Payment
                    </button>
                    <p class="text-center text-[11px] text-slate-400 mt-2">Secure payment by Razorpay<?= $isUsd ? ' • charged in INR @ ₹' . (float)$dollar_to_inr . '/USD' : '' ?></p>
                </div>
            </div>
        </aside>
    </form>
</main>
<?php
$addonCfg = [
    'isUsd'   => $isUsd,
    'rate'    => (float)$dollar_to_inr,
    'gst'     => (float)$GST_RATE,
    'accFee'  => $accFee,
    'accMax'  => $accOn ? $accSlots : 0,
    'focus'   => $focus,
];
$pageScripts = '<script>window.ADDON = ' . json_encode($addonCfg, JSON_HEX_TAG) . ';</script>' . "\n" . <<<'JS'
<script>
(function () {
    "use strict";
    var C = window.ADDON, form = document.getElementById("addon-form");
    var $ = function (s, r) { return (r || document).querySelector(s); };
    var $$ = function (s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); };
    var r2 = function (n) { return Math.round(n * 100) / 100; };
    var fmt = function (n) { return C.isUsd ? "$" + (r2(n) % 1 === 0 ? r2(n) : r2(n).toFixed(2)) : "₹" + Math.round(n).toLocaleString("en-IN"); };

    // accompanying
    var accInput = $("#acc_count"), accCountEl = $("#acc-count");
    function acc() { return accInput ? parseInt(accInput.value || "0", 10) : 0; }
    function setAcc(n) {
        if (!accInput) { return; }
        n = Math.max(0, Math.min(C.accMax, n));
        accInput.value = n; accCountEl.textContent = n;
        for (var i = 1; i <= C.accMax; i++) {
            var row = $("#accRow_" + i);
            row.classList.toggle("hidden", i > n);
            if (i > n) { $$("input", row).forEach(function (f) { f.value = ""; }); row.classList.remove("has-error"); }
        }
        update();
    }
    if (accInput) {
        $("#acc-minus").onclick = function () { setAcc(acc() - 1); };
        $("#acc-plus").onclick = function () {
            if (acc() >= C.accMax) { IRIA.toast("Maximum reached", "You can add " + C.accMax + " more person(s).", "warning"); return; }
            setAcc(acc() + 1); var f = $("#p" + acc() + "name"); if (f) { f.focus(); }
        };
    }

    // workshops
    var cards = $$(".ws-card");
    function clash(a, b) { return a.dataset.date === b.dataset.date && (a.dataset.slot === "Full Day" || b.dataset.slot === "Full Day" || a.dataset.slot === b.dataset.slot); }
    function chosen() { return cards.filter(function (c) { return c.dataset.booked !== "1" && $("input", c).checked; }); }
    function refresh() {
        var taken = cards.filter(function (c) { return c.dataset.booked === "1" || $("input", c).checked; });
        cards.forEach(function (c) {
            if (c.dataset.booked === "1" || c.dataset.full === "1") { return; }
            var input = $("input", c), tag = $(".ws-clash", c);
            if (input.checked) { tag.classList.add("hidden"); c.classList.remove("opacity-50"); return; }
            var w = taken.filter(function (o) { return o !== c && clash(o, c); })[0];
            input.disabled = !!w;
            c.classList.toggle("opacity-50", !!w);
            if (w) { tag.textContent = "Same time as " + w.dataset.name; tag.classList.remove("hidden"); } else { tag.classList.add("hidden"); }
        });
        update();
    }
    cards.forEach(function (c) { $("input", c).addEventListener("change", refresh); });

    function update() {
        var n = acc(), ws = chosen();
        var accTotal = C.isUsd ? r2(C.accFee * n) : Math.round(C.accFee) * n;
        var wsTotal = ws.reduce(function (s, c) { return s + (C.isUsd ? Number(c.dataset.fee) : Math.round(Number(c.dataset.fee))); }, 0);
        var sub = C.isUsd ? r2(accTotal + wsTotal) : accTotal + wsTotal;
        var gst = C.isUsd ? r2(sub * C.gst) : Math.round(sub * C.gst);
        var total = C.isUsd ? r2(sub + gst) : sub + gst;
        var row = function (l, v) { return '<div class="flex justify-between gap-2 text-sm text-slate-600 py-1"><span>' + l + '</span><span class="font-semibold text-slate-900">' + v + "</span></div>"; };
        var h = "";
        if (C.accMax) { h += row("Accompanying Persons (" + n + ")", fmt(accTotal)); }
        if (cards.length) { h += row("Workshops (" + ws.length + ")", fmt(wsTotal)); }
        h += '<div class="flex justify-between text-xs text-slate-500 pt-2 mt-1 border-t border-slate-100"><span>GST (' + Math.round(C.gst * 100) + '%)</span><span class="font-semibold">' + fmt(gst) + "</span></div>";
        h += '<div class="pt-3 mt-2 border-t-2 border-dashed border-slate-200 flex justify-between items-baseline"><span class="font-display font-bold text-slate-900">Total</span><span class="font-display text-2xl font-extrabold text-emerald-700">' + fmt(total) + "</span></div>";
        if (C.isUsd && total > 0) {
            var inrSub = Math.round(C.accFee * C.rate) * n + ws.reduce(function (s, c) { return s + Math.round(Number(c.dataset.fee) * C.rate); }, 0);
            h += '<p class="text-[11px] text-slate-500 mt-2">Charged in INR: <strong>₹' + (inrSub + Math.round(inrSub * C.gst)).toLocaleString("en-IN") + "</strong></p>";
        }
        $("#addon-summary").innerHTML = h;
        $("#addonPay").disabled = total <= 0;
    }

    form.addEventListener("input", function (e) { var b = e.target.closest("[data-field]"); if (b) { b.classList.remove("has-error"); } });
    form.addEventListener("submit", function (e) {
        var bad = null;
        for (var i = 1; i <= acc(); i++) {
            var f = $("#p" + i + "name");
            if (!f.value.trim()) { f.closest("[data-field]").classList.add("has-error"); bad = bad || f; }
        }
        if (bad) { e.preventDefault(); bad.focus(); IRIA.toast("Please check the form", "Enter the name of each accompanying person.", "warning"); return; }
        if (acc() === 0 && chosen().length === 0) { e.preventDefault(); IRIA.toast("Nothing selected", "Add a person or choose a workshop.", "warning"); return; }
        $("#addonPay").disabled = true; $("#addonPay").textContent = "Please wait…";
    });

    refresh(); update();
    if (C.focus === "workshops" && $("#sec-workshops")) { $("#sec-workshops").scrollIntoView({ behavior: "smooth" }); }
    if (C.focus === "accompany" && accInput) { setAcc(1); }
})();
</script>
JS;
include __DIR__ . '/footer.php';
