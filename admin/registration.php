<?php
/**
 * admin/registration.php?srn=123 — one registration.
 *   Everyone:  details, fee summary, payments, workshops, add-ons, history
 *   Manager+:  resend confirmation (email, optional WhatsApp)
 *   Admin:     change status, edit contact details
 */
require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/_layout.php';
require_once __DIR__ . '/_actions.php';

adm_require('view');

$srn = (int)($_GET['srn'] ?? $_POST['srn'] ?? 0);
$row = reg_fetch_row($conn, $srn);
if (!$row) {
    adm_flash('danger', 'Registration not found.');
    adm_redirect('registrations.php');
}
$back     = 'registration.php?srn=' . $srn;
$formType = ($row['regTyp'] ?? '') === 'International' ? 'international' : 'india';
$status   = adm_status_key($row);
$paid     = $status === 'success';
$accSlots = max(0, min(3, (int)$row['total_accompany']));

// -----------------------------------------------------------------------------
// Actions
// -----------------------------------------------------------------------------
$editErrors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    adm_check_csrf();
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'resend') {
        adm_require('resend');
        if (!$paid) {
            adm_flash('danger', 'Only Success registrations have a confirmation to resend.');
            adm_redirect($back);
        }
        $out = [];
        if (!empty($_POST['send_email'])) {
            $out[] = reg_send_confirmation($conn, $row) ? 'Email sent to ' . $row['email'] : 'Email FAILED (check the SMTP settings / PHP error log)';
        }
        if (!empty($_POST['send_wa'])) {
            $out[] = reg_wa_send_confirmation($conn, $row, true) ? 'WhatsApp sent to ' . reg_display_mobile($row) : 'WhatsApp not sent (see the WhatsApp log below)';
        }
        if (!$out) {
            adm_flash('warning', 'Tick email and/or WhatsApp to resend.');
            adm_redirect($back);
        }
        adm_log('resend_confirmation', $srn, implode(' · ', $out));
        adm_flash(strpos(implode('', $out), 'FAILED') !== false || strpos(implode('', $out), 'not sent') !== false ? 'warning' : 'success', implode(' · ', $out));
        adm_redirect($back);
    }

    if ($action === 'status') {
        adm_require('status');
        [$ok, $msg] = adm_change_status($conn, $row, (string)($_POST['new_status'] ?? ''), [
            'mode'       => (string)($_POST['mode'] ?? ''),
            'reference'  => (string)($_POST['reference'] ?? ''),
            'paid_at'    => (string)($_POST['paid_at'] ?? ''),
            'note'       => (string)($_POST['note'] ?? ''),
            'send_email' => !empty($_POST['send_email']),
            'send_wa'    => !empty($_POST['send_wa']),
        ]);
        adm_flash($ok ? 'success' : 'danger', $msg);
        adm_redirect($back . ($ok ? '' : '#status'));
    }

    if ($action === 'contact') {
        adm_require('edit');
        [$data, $editErrors] = adm_read_contact($_POST, $formType, $accSlots);
        if (!$editErrors) {
            $changes = [];
            foreach ($data as $k => $v) {
                if ((string)($row[$k] ?? '') !== (string)$v) {
                    $changes[$k] = ['from' => $row[$k] ?? null, 'to' => $v];
                }
            }
            if (!$changes) {
                adm_flash('info', 'Nothing was changed.');
                adm_redirect($back);
            }
            if (adm_update_registration($conn, $srn, array_intersect_key($data, $changes))) {
                adm_log('edit_contact', $srn, 'Edited: ' . implode(', ', array_keys($changes)), $changes);
                adm_flash('success', 'Contact details saved (' . implode(', ', array_keys($changes)) . ').');
            } else {
                adm_flash('danger', 'Could not save: ' . mysqli_error($conn));
            }
            adm_redirect($back);
        }
        $row = array_merge($row, $data);   // show the typed values again with the errors
    }
}

// -----------------------------------------------------------------------------
// Data for the page
// -----------------------------------------------------------------------------
$slab      = adm_slab_of_row($row);
$workshops = @reg_delegate_workshops($conn, $srn, ['paid', 'pending', 'cancelled']) ?: [];
$addons    = adm_all("SELECT * FROM addon_orders WHERE srn = {$srn} ORDER BY id DESC");
$payLogs = adm_all("SELECT * FROM payment_logs WHERE srn = {$srn} ORDER BY id DESC LIMIT 30");
$history = adm_all("SELECT * FROM admin_activity_log WHERE srn = {$srn} ORDER BY id DESC LIMIT 50");
$waLogs  = adm_all("SELECT * FROM whatsapp_logs WHERE srn = {$srn} ORDER BY id DESC LIMIT 20");
[$mCode, $mNum] = adm_split_mobile($row);

$dl = function (string $label, $value) {
    $v = trim((string)$value);
    return '<div class="py-2 grid grid-cols-3 gap-3 border-b border-slate-100 last:border-0"><dt class="text-xs font-semibold text-slate-500">' . adm_h($label)
        . '</dt><dd class="col-span-2 text-sm text-slate-900 break-words">' . ($v !== '' ? adm_h($v) : '<span class="text-slate-300">—</span>') . '</dd></div>';
};
$card = function (string $title, string $icon, string $body, string $extra = '') {
    return '<section class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">'
        . '<div class="px-5 py-3 border-b border-slate-200 flex items-center gap-2"><i data-lucide="' . $icon . '" class="w-4 h-4 text-emerald-700"></i>'
        . '<h2 class="font-display font-bold text-slate-900">' . adm_h($title) . '</h2>' . $extra . '</div><div class="px-5 py-2">' . $body . '</div></section>';
};

adm_page_start(($row['rid'] && $row['rid'] !== '0' ? $row['rid'] . ' · ' : '') . trim($row['fname'] . ' ' . $row['lname']), 'registrations');
?>
<a href="registrations.php" class="adm-noprint inline-flex items-center gap-1 text-sm text-slate-500 hover:text-slate-800"><i data-lucide="arrow-left" class="w-4 h-4"></i>Back to list</a>

<!-- Summary -->
<div class="bg-slate-900 text-white rounded-2xl p-5 flex flex-wrap items-center gap-x-8 gap-y-3 shadow-sm">
    <div>
        <div class="text-[11px] uppercase tracking-wider text-slate-300 font-bold">Registration ID</div>
        <div class="font-display text-2xl font-bold"><?= ($row['rid'] && $row['rid'] !== '0') ? adm_h($row['rid']) : '<span class="text-slate-400 text-lg">Not confirmed · #' . $srn . '</span>' ?></div>
    </div>
    <div>
        <div class="text-[11px] uppercase tracking-wider text-slate-300 font-bold">Delegate</div>
        <div class="font-semibold"><?= adm_h(trim((ADM_TITLES[(string)$row['title']] ?? (string)$row['title']) . ' ' . $row['fname'] . ' ' . $row['lname'])) ?></div>
        <div class="text-xs text-slate-300"><?= adm_h($row['regTyp'] . ' · ' . $row['regCat']) ?></div>
    </div>
    <div>
        <div class="text-[11px] uppercase tracking-wider text-slate-300 font-bold">Amount</div>
        <div class="font-semibold"><?= adm_amount($row) ?></div>
    </div>
    <div>
        <div class="text-[11px] uppercase tracking-wider text-slate-300 font-bold">Status</div>
        <div><?= adm_status_badge($status) ?> <?= ($row['reg_mode'] ?? '') === 'Offline' ? '<span class="ml-1 text-[10px] font-bold bg-amber-400 text-slate-900 px-1.5 py-0.5 rounded">OFFLINE</span>' : '' ?></div>
    </div>
    <?php if ($paid) { ?>
        <a target="_blank" href="<?= adm_h(reg_receipt_url($row)) ?>" class="adm-noprint ml-auto adm-btn bg-white/15 hover:bg-white/25 text-white"><i data-lucide="file-text" class="w-4 h-4"></i>Receipt</a>
    <?php } ?>
</div>
<?php if (!empty($row['admin_note'])) { ?>
    <div class="bg-amber-50 border border-amber-200 text-amber-900 text-sm rounded-xl px-4 py-2.5"><strong>Admin note:</strong> <?= adm_h($row['admin_note']) ?></div>
<?php } ?>

<div class="grid xl:grid-cols-3 gap-5 items-start">
    <div class="xl:col-span-2 space-y-5">
        <?= $card('Delegate', 'user',
            '<dl>' . $dl('Name', trim((ADM_TITLES[(string)$row['title']] ?? (string)$row['title']) . ' ' . $row['fname'] . ' ' . $row['lname'])) . $dl('Badge name', $row['badgename'])
            . $dl('Email', $row['email']) . $dl('Mobile', reg_display_mobile($row)) . $dl('Gender / Age', trim($row['gender'] . ' / ' . $row['age'], ' /'))
            . $dl('Meal', $row['meal']) . $dl('Designation', $row['designation']) . $dl('Institute', $row['institute'])
            . $dl('Medical council no.', $row['medical_council_no']) . $dl('Address', $row['address'])
            . $dl('City / State', trim($row['city'] . ', ' . $row['state'], ', ')) . $dl('Country / Pincode', trim($row['country'] . ' ' . $row['pincode'])) . '</dl>') ?>

        <?= $card('Registration', 'badge-check',
            '<dl>' . $dl('Form / Category', $row['regTyp'] . ' · ' . $row['regCat']) . $dl('Slab', $slab ? $slab['name'] : '')
            . $dl('Member', ($row['api_member'] === 'PP' ? 'Past President' : ($row['api_member'] === 'Yes' ? 'IRIA member' : 'Non-member')) . ($row['membership_no'] ? ' · ' . $row['membership_no'] : '') . ($row['member_type'] ? ' (' . $row['member_type'] . ')' : ''))
            . $dl('Mode', $row['reg_mode']) . $dl('Coupon', $row['coupon_code'])
            . $dl('Accompanying', (int)$row['total_accompany'] . ' person(s)' . ((int)$row['total_accompany'] > (int)$row['accPerson'] ? ' — ' . ((int)$row['total_accompany'] - (int)$row['accPerson']) . ' added later' : ''))
            . implode('', array_map(function ($i) use ($row, $dl) { return $row["a{$i}name"] ? $dl('Accompanying #' . $i, $row["a{$i}name"] . ($row["a{$i}age"] ? ' (' . $row["a{$i}age"] . ' yrs)' : '')) : ''; }, [1, 2, 3]))
            . $dl('Created', date('d M Y, h:i A', strtotime($row['dateCreated']))) . $dl('Updated', $row['dateUpdated'] ? date('d M Y, h:i A', strtotime($row['dateUpdated'])) : '') . '</dl>') ?>

        <?php
        $fee = '<div class="py-2 space-y-1.5 text-sm">';
        foreach (reg_fee_rows($row) as $fr) {
            [$l, $a, $bold] = array_pad($fr, 3, false);
            $fee .= '<div class="flex justify-between gap-3 ' . ($bold ? 'pt-2 border-t border-dashed border-slate-200 font-bold' : 'text-slate-600') . '"><span>' . adm_h($l) . '</span><span class="whitespace-nowrap font-semibold text-slate-900">' . adm_h($a) . '</span></div>';
        }
        $fee .= '</div><dl class="border-t border-slate-100 mt-2">' . $dl('Payment mode', $row['payment_mode']) . $dl('Method', $row['pay_method'])
            . $dl('Razorpay order', $row['razorpayOrderId']) . $dl('Payment ID', $row['razorpay_payment_id']) . $dl('Reference / UTR', $row['utr_id'])
            . $dl('Paid at', $row['paid_at'] ? date('d M Y, h:i A', strtotime($row['paid_at'])) : '') . '</dl>';
        echo $card('Fee & Payment', 'indian-rupee', $fee);
        ?>

        <?php if ($workshops) {
            $b = '<table class="adm-table w-full -mx-5" style="width:calc(100% + 2.5rem)"><thead><tr><th>Workshop</th><th>When</th><th>Source</th><th>Status</th><th class="text-right">Fee</th></tr></thead><tbody>';
            foreach ($workshops as $w) {
                $b .= '<tr><td>' . adm_h($w['workshop_name']) . '</td><td class="text-xs whitespace-nowrap">' . adm_h(reg_workshop_when($w)) . '</td><td class="text-xs">' . adm_h($w['source']) . '</td><td class="text-xs font-semibold">' . adm_h($w['status']) . '</td><td class="text-right">₹' . number_format((int)$w['fee_inr']) . '</td></tr>';
            }
            echo $card('Workshops', 'presentation', $b . '</tbody></table>');
        } ?>

        <?php if ($addons) {
            $b = '<table class="adm-table w-full -mx-5" style="width:calc(100% + 2.5rem)"><thead><tr><th>Order</th><th>Status</th><th class="text-right">Amount</th><th>Paid</th></tr></thead><tbody>';
            foreach ($addons as $a) {
                $b .= '<tr><td class="font-mono text-xs">' . adm_h($a['order_no']) . '</td><td class="text-xs font-semibold">' . adm_h($a['payment_status']) . '</td><td class="text-right">₹' . number_format((int)$a['total_inr']) . ($a['currency'] === 'USD' ? ' <span class="text-xs text-slate-400">($' . number_format((float)$a['usd_total'], 2) . ')</span>' : '') . '</td><td class="text-xs">' . ($a['paid_at'] ? adm_h(date('d M Y', strtotime($a['paid_at']))) : '') . '</td></tr>';
            }
            echo $card('Add-on Orders', 'receipt', $b . '</tbody></table>');
        } ?>

        <?php
        $h = '';
        foreach ($history as $x) {
            $h .= '<div class="py-2 border-b border-slate-100 last:border-0 text-sm"><div class="flex justify-between gap-3"><span class="font-semibold">' . adm_h($x['summary'] ?: $x['action']) . '</span>'
                . '<span class="text-xs text-slate-400 whitespace-nowrap">' . adm_h(date('d M Y, H:i', strtotime($x['created_at']))) . '</span></div><div class="text-xs text-slate-500">' . adm_h($x['admin_name']) . ' · ' . adm_h($x['action']) . '</div></div>';
        }
        foreach ($payLogs as $x) {
            $h .= '<div class="py-2 border-b border-slate-100 last:border-0 text-sm"><div class="flex justify-between gap-3"><span class="text-slate-700">Payment: ' . adm_h($x['event']) . '</span>'
                . '<span class="text-xs text-slate-400 whitespace-nowrap">' . adm_h(date('d M Y, H:i', strtotime($x['created_at']))) . '</span></div>' . ($x['payment_id'] ? '<div class="text-xs text-slate-500 font-mono">' . adm_h($x['payment_id']) . '</div>' : '') . '</div>';
        }
        foreach ($waLogs as $x) {
            $h .= '<div class="py-2 border-b border-slate-100 last:border-0 text-sm"><div class="flex justify-between gap-3"><span class="text-slate-700">WhatsApp ' . adm_h($x['event_key']) . ': <strong class="' . ($x['status'] === 'sent' ? 'text-emerald-700' : 'text-rose-600') . '">' . adm_h($x['status']) . '</strong></span>'
                . '<span class="text-xs text-slate-400 whitespace-nowrap">' . adm_h(date('d M Y, H:i', strtotime($x['created_at']))) . '</span></div>' . ($x['error'] ? '<div class="text-xs text-rose-600">' . adm_h($x['error']) . '</div>' : '') . '</div>';
        }
        echo $card('History', 'history', $h !== '' ? $h : '<p class="py-3 text-sm text-slate-400">No activity yet.</p>');
        ?>
    </div>

    <!-- Actions -->
    <div class="space-y-5 adm-noprint">
        <?php if (adm_can('resend')) { ?>
        <section class="bg-white rounded-2xl border border-slate-200 shadow-sm p-5">
            <h2 class="font-display font-bold text-slate-900 flex items-center gap-2"><i data-lucide="send" class="w-4 h-4 text-emerald-700"></i>Resend Confirmation</h2>
            <?php if ($paid) { ?>
                <form method="post" class="mt-3 space-y-3">
                    <?= adm_csrf_field() ?><input type="hidden" name="action" value="resend"><input type="hidden" name="srn" value="<?= $srn ?>">
                    <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="send_email" value="1" checked class="rounded border-slate-300 text-emerald-600"> Email to <?= adm_h($row['email']) ?></label>
                    <label class="flex items-center gap-2 text-sm <?= reg_wa_enabled() ? '' : 'opacity-50' ?>"><input type="checkbox" name="send_wa" value="1" class="rounded border-slate-300 text-emerald-600" <?= reg_wa_enabled() ? '' : 'disabled' ?>> WhatsApp to <?= adm_h(reg_display_mobile($row)) ?><?= reg_wa_enabled() ? '' : ' (off)' ?></label>
                    <button class="adm-btn bg-emerald-600 hover:bg-emerald-700 text-white"><i data-lucide="send" class="w-4 h-4"></i>Resend</button>
                </form>
            <?php } else { ?>
                <p class="mt-2 text-sm text-slate-500">Available once the registration is Success.</p>
            <?php } ?>
        </section>
        <?php } ?>

        <?php if (adm_can('status')) { $next = adm_next_statuses($status); ?>
        <section id="status" class="bg-white rounded-2xl border border-slate-200 shadow-sm p-5">
            <h2 class="font-display font-bold text-slate-900 flex items-center gap-2"><i data-lucide="refresh-cw" class="w-4 h-4 text-emerald-700"></i>Change Status</h2>
            <p class="text-xs text-slate-500 mt-1">Now: <?= adm_status_badge($status) ?></p>
            <form method="post" class="mt-3 space-y-3" data-confirm="Change the status of this registration?">
                <?= adm_csrf_field() ?><input type="hidden" name="action" value="status"><input type="hidden" name="srn" value="<?= $srn ?>">
                <div>
                    <label class="adm-label">New status</label>
                    <select name="new_status" id="newStatus" class="adm-input" required>
                        <option value="">Choose…</option>
                        <?php foreach ($next as $k) { ?><option value="<?= $k ?>"><?= ADM_STATUSES[$k] ?></option><?php } ?>
                    </select>
                </div>
                <div id="payFields" class="space-y-3 hidden">
                    <div class="grid grid-cols-2 gap-3">
                        <div><label class="adm-label">Payment mode</label>
                            <select name="mode" class="adm-input"><option value="">Choose…</option><?php foreach (ADM_PAYMENT_MODES as $m) { ?><option><?= $m ?></option><?php } ?></select></div>
                        <div><label class="adm-label">Payment date</label><input type="datetime-local" name="paid_at" value="<?= date('Y-m-d\TH:i') ?>" class="adm-input"></div>
                    </div>
                    <div><label class="adm-label">Reference (UTR / cheque / receipt no.)</label><input name="reference" class="adm-input" maxlength="100"></div>
                    <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="send_email" value="1" checked class="rounded border-slate-300"> Send confirmation email</label>
                    <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="send_wa" value="1" <?= reg_wa_enabled() ? 'checked' : 'disabled' ?> class="rounded border-slate-300"> Send WhatsApp<?= reg_wa_enabled() ? '' : ' (off)' ?></label>
                    <p class="text-[11px] text-slate-500"><?= $status === 'cancelled' ? 'The same Registration ID is kept. Cancelled workshop seats are not restored.' : 'A Registration ID is given on confirmation.' ?></p>
                </div>
                <p id="cancelNote" class="hidden text-[11px] text-rose-600">Cancelling releases this delegate's workshop seats (and a Past President entry). The Registration ID is kept.</p>
                <div><label class="adm-label">Reason / remark <span class="text-rose-500">*</span></label><textarea name="note" rows="2" class="adm-input" required maxlength="250"></textarea></div>
                <button class="adm-btn bg-slate-900 hover:bg-slate-800 text-white"><i data-lucide="check" class="w-4 h-4"></i>Update status</button>
            </form>
        </section>
        <?php } ?>

        <?php if (adm_can('edit')) { ?>
        <section id="edit" class="bg-white rounded-2xl border border-slate-200 shadow-sm p-5">
            <h2 class="font-display font-bold text-slate-900 flex items-center gap-2"><i data-lucide="pencil" class="w-4 h-4 text-emerald-700"></i>Edit Contact Details</h2>
            <?php foreach ($editErrors as $e) { ?><div class="mt-2 bg-rose-50 border border-rose-200 text-rose-700 text-xs rounded-lg px-3 py-2"><?= adm_h($e) ?></div><?php } ?>
            <p class="text-[11px] text-slate-500 mt-1">Fees, category and payment details cannot be changed here.</p>
            <form method="post" class="mt-3 grid grid-cols-2 gap-3">
                <?= adm_csrf_field() ?><input type="hidden" name="action" value="contact"><input type="hidden" name="srn" value="<?= $srn ?>">
                <?php include __DIR__ . '/_contact_fields.php'; ?>
                <div class="col-span-2"><button class="adm-btn bg-slate-900 hover:bg-slate-800 text-white"><i data-lucide="save" class="w-4 h-4"></i>Save details</button></div>
            </form>
        </section>
        <?php } ?>
    </div>
</div>
<?php
adm_page_end(<<<'JS'
<script>
(function () {
    var s = document.getElementById('newStatus');
    if (!s) { return; }
    function sync() {
        document.getElementById('payFields').classList.toggle('hidden', s.value !== 'success');
        document.getElementById('cancelNote').classList.toggle('hidden', s.value !== 'cancelled');
    }
    s.addEventListener('change', sync); sync();
})();
</script>
JS
);
