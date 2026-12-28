<?php
/**
 * admin/offline.php — Admin registers a delegate offline at ANY slab.
 * Fee always comes from slab.php for the chosen slab (no manual amount).
 * Saved as Success with a Registration ID; confirmation email / WhatsApp optional.
 */
require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/_layout.php';
require_once __DIR__ . '/_actions.php';

adm_require('offline');

$activeSlab = reg_active_slab();
$wsAll      = @reg_workshop_list($conn) ?: [];
$errors     = [];
$row        = ['title' => 'Dr', 'country' => 'India', 'meal' => ''];
$post       = ['form' => 'india', 'slab' => $activeSlab['key'] ?? $REG_SLABS[0]['key'], 'cat' => '', 'acc' => 0, 'mode' => '', 'reference' => '',
               'paid_at' => date('Y-m-d\TH:i'), 'note' => '', 'membership_no' => '', 'workshops' => [], 'send_email' => 1, 'send_wa' => 1];
$mCode = '91'; $mNum = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    adm_check_csrf();
    $formType = ($_POST['form'] ?? '') === 'international' ? 'international' : 'india';
    $slab     = adm_slab_by_key((string)($_POST['slab'] ?? ''));
    $catKey   = (string)($_POST['cat'] ?? '');
    $accCount = max(0, min((int)$REG_MAX_ACCOMPANY, (int)($_POST['acc'] ?? 0)));
    $mode     = (string)($_POST['mode'] ?? '');
    $ref      = trim(mb_substr((string)($_POST['reference'] ?? ''), 0, 100));
    $paidAt   = (string)($_POST['paid_at'] ?? '');
    $note     = trim(mb_substr((string)($_POST['note'] ?? ''), 0, 250));
    $memNo    = strtoupper(trim(mb_substr((string)($_POST['membership_no'] ?? ''), 0, 50)));
    $wsIds    = array_values(array_filter(array_map('intval', (array)($_POST['workshops'] ?? []))));

    $post = ['form' => $formType, 'slab' => $slab['key'] ?? '', 'cat' => $catKey, 'acc' => $accCount, 'mode' => $mode, 'reference' => $ref,
             'paid_at' => $paidAt, 'note' => $note, 'membership_no' => $memNo, 'workshops' => $wsIds,
             'send_email' => !empty($_POST['send_email']), 'send_wa' => !empty($_POST['send_wa'])];

    [$data, $errors] = adm_read_contact($_POST, $formType, $accCount);
    $row = array_merge($row, $data);
    [$mCode, $mNum] = adm_split_mobile($data);

    if (!$slab) { $errors[] = 'Choose a slab.'; }
    $category = $slab ? (reg_categories_for($formType, $slab)[$catKey] ?? null) : null;
    if (!$category) { $errors[] = 'Choose a category.'; }
    $memberType = $category['member_type'] ?? null;
    if (in_array($memberType, ['MEMBER', 'PLM', 'EM'], true) && $memNo === '') {
        $errors[] = 'Enter the IRIA membership number for a member category.';
    }
    if ($note === '') { $errors[] = 'Write a remark (e.g. "Spot registration, desk 2").'; }

    // Workshops (seat limits and time clashes are checked)
    $wsItems = [];
    if ($wsIds) {
        $wsCheck = reg_validate_workshops($conn, $wsIds, [], 0);
        if (!$wsCheck['ok']) { $errors[] = $wsCheck['message']; } else { $wsItems = $wsCheck['items']; }
    }

    // Same email already confirmed?
    if (!$errors && empty($_POST['allow_duplicate'])) {
        $e   = reg_esc($conn, $data['email']);
        $dup = @mysqli_fetch_assoc(mysqli_query($conn, "SELECT srn, rid FROM registration WHERE del = 0 AND p_status = 'success' AND LOWER(email) = '{$e}' LIMIT 1"));
        if ($dup) { $errors[] = 'This email already has a confirmed registration (' . $dup['rid'] . '). Tick "Allow a second registration" if this is intended.'; }
    }

    if (!$errors) {
        $wsFees = array_map(function ($w) use ($formType) { return reg_workshop_fee($w, $formType); }, $wsItems);
        $calc   = reg_calculate($formType, (float)$category['price'], reg_accompany_fee($formType, $slab), $accCount, $wsFees);
        $inr    = $calc['inr'];
        $usd    = $calc['usd'];
        if (!in_array($mode, ADM_PAYMENT_MODES, true)) { $errors[] = 'Choose the payment mode.'; }
        elseif ($mode === 'Complimentary' && $inr['gtotal'] > 0) { $errors[] = 'Complimentary mode is only for a total of 0. This registration costs ₹' . number_format($inr['gtotal']) . '.'; }
        elseif ($inr['gtotal'] > 0 && $ref === '') { $errors[] = 'Enter the payment reference (UTR / cheque / receipt no.).'; }
        if ($paidAt === '' || !strtotime($paidAt) || strtotime($paidAt) > time() + 86400) { $errors[] = 'Enter a valid payment date.'; }
    }

    if (!$errors) {
        $meta  = reg_form_meta($formType);
        $refid = strtoupper(bin2hex(random_bytes(4)));
        $ins = $data + [
            'api_member'          => $memberType === 'PP' ? 'PP' : ($memberType ? 'Yes' : 'No'),
            'membership_no'       => $memNo,
            'verified_member_id'  => $memberType ? 1 : 0,
            'member_type'         => $memberType,
            'regTyp'              => $meta['label'],
            'regCat'              => $category['label'],
            'reg_fee'             => $inr['reg_fee'],
            'total_accompany'     => $accCount,
            'accPerson'           => $accCount,
            'accFee1'             => $accCount >= 1 ? $inr['acc_fee_each'] : 0,
            'accFee2'             => $accCount >= 2 ? $inr['acc_fee_each'] : 0,
            'accFee3'             => $accCount >= 3 ? $inr['acc_fee_each'] : 0,
            'accompany_fee'       => (string)$inr['acc_fee_each'],
            'accompany_total_fee' => (string)$inr['acc_total'],
            'acc_total'           => $inr['acc_total'],
            'workshop_total'      => $inr['workshop_total'],
            'usd_workshop_total'  => $usd['workshop_total'] ?? null,
            'total'               => $inr['subtotal'],
            'gst'                 => $inr['gst'],
            'gtotal'              => $inr['gtotal'],
            'currency'            => $calc['currency'],
            'exchange_rate'       => $calc['exchange_rate'],
            'usd_reg_fee'         => $usd['reg_fee'] ?? null,
            'usd_acc_fee'         => $usd['acc_fee_each'] ?? null,
            'usd_total'           => $usd['subtotal'] ?? null,
            'usd_gst'             => $usd['gst'] ?? null,
            'usd_gtotal'          => $usd['gtotal'] ?? null,
            'refid'               => $refid,
            'p_status'            => 'Pending',
            'ref'                 => CONF_NAME,
            'reg_mode'            => 'Offline',
            'payment_mode'        => $mode,
            'sendmail'            => '0',
            'dateCreated'         => date('Y-m-d H:i:s'),
            'dateUpdated'         => date('Y-m-d H:i:s'),
        ];
        if (reg_has_column($conn, 'registration', 'reg_slab'))   { $ins['reg_slab']   = $slab['key']; }
        if (reg_has_column($conn, 'registration', 'admin_note')) { $ins['admin_note'] = $note; }

        $set = [];
        foreach ($ins as $col => $val) {
            $set[] = $val === null ? "`{$col}` = NULL" : (is_int($val) ? "`{$col}` = {$val}" : (is_float($val) ? "`{$col}` = " . sprintf('%.4F', $val) : "`{$col}` = '" . reg_esc($conn, (string)$val) . "'"));
        }
        if (!mysqli_query($conn, 'INSERT INTO registration SET ' . implode(', ', $set))) {
            $missing = reg_missing_columns($conn, 'registration', array_keys($ins));
            $errors[] = 'Could not save: ' . ($missing ? 'missing column(s) ' . implode(', ', $missing) . ' — run sql/upgrade_add_missing_columns.sql' : mysqli_error($conn));
        } else {
            $srn = (int)mysqli_insert_id($conn);
            foreach ($wsItems as $i => $w) {
                $wid = (int)$w['id']; $feeInr = (int)$inr['workshop_fees'][$i];
                $feeUsd = $usd ? sprintf('%.2F', $usd['workshop_fees'][$i]) : 'NULL';
                mysqli_query($conn, "INSERT INTO workshop_registrations (srn, workshop_id, source, status, fee_inr, fee_usd, hold_expires_at)
                                     VALUES ({$srn}, {$wid}, 'registration', 'pending', {$feeInr}, {$feeUsd}, NOW() + INTERVAL 30 MINUTE)");
            }
            $result = reg_mark_paid($conn, $srn, [
                'method' => 'Offline', 'mode' => $mode, 'reference' => $ref !== '' ? $ref : $mode,
                'paid_at' => date('Y-m-d H:i:s', strtotime($paidAt)),
            ]);
            $paidRow = $result['row'];
            $sent = [];
            if ($paidRow && reg_is_paid($paidRow)) {
                reg_log_payment($conn, $srn, 'admin_offline_registration', null, null, ['mode' => $mode, 'reference' => $ref, 'slab' => $slab['key'], 'by' => adm_user()['name']]);
                if ($post['send_email'] && reg_send_confirmation($conn, $paidRow)) { $sent[] = 'email'; }
                if ($post['send_wa'] && reg_wa_send_confirmation($conn, $paidRow, true)) { $sent[] = 'WhatsApp'; }
            }
            adm_log('offline_registration', $srn, 'Offline registration ' . ($paidRow['rid'] ?? '') . ' · ' . $slab['name'] . ' · ' . $category['label'], [
                'slab' => $slab['key'], 'category' => $catKey, 'acc' => $accCount, 'workshops' => $wsIds, 'mode' => $mode, 'reference' => $ref,
                'amount_inr' => $inr['gtotal'], 'amount_usd' => $usd['gtotal'] ?? null, 'note' => $note, 'sent' => $sent,
            ]);
            adm_flash('success', 'Registered ' . ($paidRow['rid'] ?? '#' . $srn) . ' (' . ($calc['currency'] === 'USD' ? '$' . number_format($usd['gtotal'], 2) . ' / ' : '') . '₹' . number_format($inr['gtotal']) . ').' . ($sent ? ' Confirmation sent by ' . implode(' and ', $sent) . '.' : ''));
            adm_redirect('registration.php?srn=' . $srn);
        }
    }
}

// Data for the fee preview in the browser
$feeData = ['gst' => (float)$GST_RATE, 'rate' => (float)$dollar_to_inr, 'slabs' => [], 'workshops' => []];
foreach ($REG_SLABS as $s) {
    foreach (['india', 'international'] as $ft) {
        $cats = [];
        foreach (reg_categories_for($ft, $s) as $k => $c) {
            $cats[] = ['key' => $k, 'label' => $c['label'], 'price' => (float)$c['price'], 'member' => $c['member_type']];
        }
        $feeData['slabs'][$s['key']][$ft] = ['cats' => $cats, 'acc' => reg_accompany_fee($ft, $s)];
    }
}
foreach ($wsAll as $w) {
    $feeData['workshops'][(int)$w['id']] = ['inr' => (float)$w['fee_inr'], 'usd' => (float)$w['fee_usd']];
}

$formType = $post['form'];
$accSlots = 0;   // accompanying names are below, shown by the count
adm_page_start('Offline Registration', 'offline');
?>
<form method="post" id="offForm" class="grid xl:grid-cols-3 gap-5 items-start" data-confirm="Save this offline registration as Success?">
    <?= adm_csrf_field() ?>
    <div class="xl:col-span-2 space-y-5">
        <?php if ($errors) { ?>
            <div class="bg-rose-50 border border-rose-200 text-rose-800 text-sm rounded-xl px-4 py-3"><strong>Please fix:</strong><ul class="list-disc ml-5 mt-1"><?php foreach ($errors as $e) { ?><li><?= adm_h($e) ?></li><?php } ?></ul></div>
        <?php } ?>

        <section class="bg-white rounded-2xl border border-slate-200 shadow-sm p-5">
            <h2 class="font-display font-bold text-slate-900 mb-4">1. Registration</h2>
            <div class="grid sm:grid-cols-2 gap-3">
                <div><label class="adm-label">Form</label>
                    <select name="form" id="fForm" class="adm-input"><option value="india"<?= $formType === 'india' ? ' selected' : '' ?>>Indian (INR)</option><option value="international"<?= $formType === 'international' ? ' selected' : '' ?>>International (USD)</option></select></div>
                <div><label class="adm-label">Slab (fee is taken from this slab)</label>
                    <select name="slab" id="fSlab" class="adm-input">
                        <?php foreach ($REG_SLABS as $s) { ?>
                            <option value="<?= adm_h($s['key']) ?>"<?= $post['slab'] === $s['key'] ? ' selected' : '' ?>><?= adm_h($s['name']) ?><?= $activeSlab && $activeSlab['key'] === $s['key'] ? ' (current)' : '' ?> — till <?= date('j M Y', strtotime($s['to'])) ?></option>
                        <?php } ?>
                    </select></div>
                <div class="sm:col-span-2"><label class="adm-label">Category</label>
                    <select name="cat" id="fCat" class="adm-input" required data-old="<?= adm_h($post['cat']) ?>"></select></div>
                <div id="memBox"><label class="adm-label">IRIA membership no. <span id="memReq" class="text-rose-500 hidden">*</span></label><input name="membership_no" value="<?= adm_h($post['membership_no']) ?>" class="adm-input" maxlength="50" placeholder="e.g. IRIA/1234"></div>
                <div><label class="adm-label">Accompanying persons</label>
                    <select name="acc" id="fAcc" class="adm-input"><?php for ($i = 0; $i <= $REG_MAX_ACCOMPANY; $i++) { ?><option value="<?= $i ?>"<?= (int)$post['acc'] === $i ? ' selected' : '' ?>><?= $i ?></option><?php } ?></select></div>
            </div>
            <div class="grid sm:grid-cols-2 gap-3 mt-3">
                <?php for ($i = 1; $i <= $REG_MAX_ACCOMPANY; $i++) { ?>
                    <div class="acc-row" data-i="<?= $i ?>"><label class="adm-label">Accompanying #<?= $i ?> name</label><input name="a<?= $i ?>name" value="<?= adm_h($row["a{$i}name"] ?? '') ?>" class="adm-input" maxlength="60"></div>
                    <div class="acc-row" data-i="<?= $i ?>"><label class="adm-label">Accompanying #<?= $i ?> age</label><input type="number" name="a<?= $i ?>age" value="<?= adm_h($row["a{$i}age"] ?? '') ?>" class="adm-input" min="0" max="110"></div>
                <?php } ?>
            </div>
        </section>

        <section class="bg-white rounded-2xl border border-slate-200 shadow-sm p-5">
            <h2 class="font-display font-bold text-slate-900 mb-4">2. Delegate</h2>
            <div class="grid grid-cols-2 gap-3"><?php include __DIR__ . '/_contact_fields.php'; ?></div>
        </section>

        <?php if ($wsAll) { ?>
        <section class="bg-white rounded-2xl border border-slate-200 shadow-sm p-5">
            <h2 class="font-display font-bold text-slate-900 mb-1">3. Workshops <span class="text-xs font-sans font-normal text-slate-500">(optional · seat limits and time clashes are checked)</span></h2>
            <div class="grid md:grid-cols-2 gap-2 mt-3">
                <?php foreach ($wsAll as $w) { $full = (int)$w['seats_left'] <= 0; ?>
                    <label class="flex items-start gap-2 p-2.5 rounded-lg border <?= $full ? 'border-slate-100 opacity-50' : 'border-slate-200 hover:border-emerald-400' ?> text-sm">
                        <input type="checkbox" name="workshops[]" value="<?= (int)$w['id'] ?>" class="ws mt-0.5 rounded border-slate-300" <?= in_array((int)$w['id'], $post['workshops'], true) ? 'checked' : '' ?> <?= $full ? 'disabled' : '' ?>>
                        <span><span class="font-semibold"><?= adm_h($w['workshop_name']) ?></span>
                            <span class="block text-xs text-slate-500"><?= adm_h(reg_workshop_when($w)) ?> · ₹<?= number_format((float)$w['fee_inr']) ?> / $<?= number_format((float)$w['fee_usd'], 2) ?> · <?= $full ? 'FULL' : (int)$w['seats_left'] . ' left' ?></span></span>
                    </label>
                <?php } ?>
            </div>
        </section>
        <?php } ?>
    </div>

    <div class="space-y-5 xl:sticky xl:top-20">
        <section class="bg-white rounded-2xl border border-slate-200 shadow-sm p-5 space-y-3">
            <h2 class="font-display font-bold text-slate-900">Payment</h2>
            <div id="feeBox" class="rounded-xl bg-slate-900 text-white p-4 text-sm space-y-1"></div>
            <div><label class="adm-label">Payment mode</label>
                <select name="mode" class="adm-input" required><option value="">Choose…</option><?php foreach (ADM_PAYMENT_MODES as $m) { ?><option<?= $post['mode'] === $m ? ' selected' : '' ?>><?= $m ?></option><?php } ?></select></div>
            <div><label class="adm-label">Reference (UTR / cheque / receipt no.)</label><input name="reference" value="<?= adm_h($post['reference']) ?>" class="adm-input" maxlength="100"></div>
            <div><label class="adm-label">Payment date</label><input type="datetime-local" name="paid_at" value="<?= adm_h($post['paid_at']) ?>" class="adm-input" required></div>
            <div><label class="adm-label">Remark <span class="text-rose-500">*</span></label><input name="note" value="<?= adm_h($post['note']) ?>" class="adm-input" maxlength="250" required placeholder="e.g. Spot registration, desk 2"></div>
            <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="send_email" value="1" <?= $post['send_email'] ? 'checked' : '' ?> class="rounded border-slate-300"> Send confirmation email</label>
            <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="send_wa" value="1" <?= reg_wa_enabled() ? ($post['send_wa'] ? 'checked' : '') : 'disabled' ?> class="rounded border-slate-300"> Send WhatsApp<?= reg_wa_enabled() ? '' : ' (off)' ?></label>
            <label class="flex items-center gap-2 text-sm text-slate-500"><input type="checkbox" name="allow_duplicate" value="1" class="rounded border-slate-300"> Allow a second registration for the same email</label>
            <button class="adm-btn w-full justify-center bg-amber-500 hover:bg-amber-600 text-white py-2.5"><i data-lucide="check-circle-2" class="w-4 h-4"></i>Save as Success</button>
            <p class="text-[11px] text-slate-500">The fee is worked out on the server from the chosen slab. The preview above is for checking only.</p>
        </section>
    </div>
</form>
<?php
adm_page_end('<script>window.ADM_FEES = ' . json_encode($feeData) . ';</script>' . <<<'JS'
<script>
(function () {
    var D = window.ADM_FEES, $ = function (id) { return document.getElementById(id); };
    var form = $('fForm'), slab = $('fSlab'), cat = $('fCat'), acc = $('fAcc'), box = $('feeBox');
    function inr(n) { return '₹' + Math.round(n).toLocaleString('en-IN'); }
    function usd(n) { return '$' + n.toFixed(2); }
    function cats() {
        var d = D.slabs[slab.value][form.value], old = cat.value || cat.getAttribute('data-old');
        cat.innerHTML = '<option value="">Choose…</option>' + d.cats.map(function (c) {
            var price = c.price > 0 ? (form.value === 'international' ? usd(c.price) : inr(c.price)) : 'Free';
            return '<option value="' + c.key + '" data-member="' + (c.member || '') + '">' + c.label + ' — ' + price + '</option>';
        }).join('');
        if (old) { cat.value = old; }
        cat.setAttribute('data-old', '');
    }
    function calc() {
        var d = D.slabs[slab.value][form.value], intl = form.value === 'international';
        var c = d.cats.filter(function (x) { return x.key === cat.value; })[0];
        var n = parseInt(acc.value, 10) || 0;
        document.querySelectorAll('.acc-row').forEach(function (r) {
            var on = parseInt(r.getAttribute('data-i'), 10) <= n;
            r.classList.toggle('hidden', !on);
            r.querySelectorAll('input[name$="name"]').forEach(function (i) { i.required = on; });
        });
        var mt = c ? c.member : '';
        $('memReq').classList.toggle('hidden', ['MEMBER', 'PLM', 'EM'].indexOf(mt) < 0);
        if (!c) { box.innerHTML = '<span class="text-slate-300">Choose a category to see the fee.</span>'; return; }
        var ws = 0;
        document.querySelectorAll('input.ws:checked').forEach(function (w) { var x = D.workshops[w.value]; if (x) { ws += intl ? x.usd : x.inr; } });
        var reg = c.price, accT = d.acc * n, sub = reg + accT + ws, gst = sub * D.gst, tot = sub + gst;
        var f = intl ? usd : inr;
        var line = function (l, v, b) { return '<div class="flex justify-between gap-3' + (b ? ' pt-2 mt-1 border-t border-white/20 font-bold text-base' : ' text-slate-300') + '"><span>' + l + '</span><span>' + v + '</span></div>'; };
        box.innerHTML = line('Registration', f(reg)) + (n ? line('Accompanying × ' + n, f(accT)) : '') + (ws ? line('Workshops', f(ws)) : '')
            + line('GST ' + Math.round(D.gst * 100) + '%', f(gst)) + line('Total', f(tot), true) + (intl ? line('Charged in INR', inr(Math.round(tot * D.rate))) : '');
    }
    form.addEventListener('change', function () { cats(); calc(); });
    slab.addEventListener('change', function () { cats(); calc(); });
    [cat, acc].forEach(function (x) { x.addEventListener('change', calc); });
    document.querySelectorAll('input.ws').forEach(function (x) { x.addEventListener('change', calc); });
    cats(); calc();
})();
</script>
JS
);
