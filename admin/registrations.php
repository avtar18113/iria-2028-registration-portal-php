<?php
/** admin/registrations.php — searchable list of registrations (Success by default). */
require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/_layout.php';

adm_require('view');

$f     = adm_filters();
$where = adm_filter_where($conn, $f);
$page  = max(1, (int)($_GET['page'] ?? 1));
$total = (int)mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) AS n FROM registration r WHERE {$where}"))['n'];
$pages = max(1, (int)ceil($total / ADM_PER_PAGE));
$page  = min($page, $pages);
$off   = ($page - 1) * ADM_PER_PAGE;
$order = $f['status'] === 'success' ? 'r.reg_no DESC, r.srn DESC' : 'r.srn DESC';
$rows  = adm_all("SELECT r.* FROM registration r WHERE {$where} ORDER BY {$order} LIMIT {$off}, " . ADM_PER_PAGE);

adm_page_start('Registrations', 'registrations');
include __DIR__ . '/_filters.php';
?>
<section class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
    <div class="px-5 py-3 border-b border-slate-200 flex flex-wrap items-center justify-between gap-2 text-sm">
        <span><strong><?= number_format($total) ?></strong> registration(s) · <?= adm_h(ADM_STATUSES[$f['status']] ?? 'All statuses') ?></span>
        <?php if (adm_can('offline')) { ?>
            <a href="offline.php" class="adm-btn bg-amber-500 hover:bg-amber-600 text-white !py-1.5"><i data-lucide="clipboard-plus" class="w-4 h-4"></i>Offline Registration</a>
        <?php } ?>
    </div>
    <div class="overflow-x-auto">
        <table class="adm-table w-full">
            <thead>
                <tr><th>Reg. ID</th><th>Name</th><th>Contact</th><th>Form / Category</th><th class="text-right">Acc.</th><th class="text-right">Amount</th><th>Status</th><th>Date</th><th></th></tr>
            </thead>
            <tbody>
            <?php if (!$rows) { ?>
                <tr><td colspan="9" class="text-center text-slate-500 py-10">No registrations match these filters.</td></tr>
            <?php } ?>
            <?php foreach ($rows as $r) {
                $st = adm_status_key($r);
                $url = 'registration.php?srn=' . (int)$r['srn']; ?>
                <tr>
                    <td class="whitespace-nowrap font-mono text-xs">
                        <a href="<?= $url ?>" class="font-bold text-slate-900 hover:underline"><?= ($r['rid'] && $r['rid'] !== '0') ? adm_h($r['rid']) : '<span class="text-slate-400">#' . (int)$r['srn'] . '</span>' ?></a>
                        <?php if (($r['reg_mode'] ?? '') === 'Offline') { ?><div class="text-[10px] font-sans font-bold text-amber-700">OFFLINE</div><?php } ?>
                    </td>
                    <td><a href="<?= $url ?>" class="font-semibold hover:underline"><?= adm_h(trim($r['title'] . ' ' . $r['fname'] . ' ' . $r['lname'])) ?></a>
                        <div class="text-xs text-slate-500"><?= adm_h($r['city']) ?><?= $r['city'] && $r['state'] ? ', ' : '' ?><?= adm_h($r['state']) ?></div></td>
                    <td class="text-xs"><div><?= adm_h($r['email']) ?></div><div class="text-slate-500"><?= adm_h(reg_display_mobile($r)) ?></div></td>
                    <td class="text-xs"><div class="font-semibold"><?= adm_h($r['regTyp']) ?></div><div class="text-slate-600"><?= adm_h($r['regCat']) ?></div></td>
                    <td class="text-right"><?= (int)$r['total_accompany'] ?: '' ?></td>
                    <td class="text-right whitespace-nowrap"><?= adm_amount($r) ?></td>
                    <td><?= adm_status_badge($st) ?></td>
                    <td class="text-xs whitespace-nowrap text-slate-500"><?= adm_h(date('d M Y, H:i', strtotime((string)($st === 'success' && $r['paid_at'] ? $r['paid_at'] : $r['dateCreated'])))) ?></td>
                    <td><a href="<?= $url ?>" class="text-emerald-700 hover:text-emerald-900" title="Open"><i data-lucide="chevron-right" class="w-4 h-4"></i></a></td>
                </tr>
            <?php } ?>
            </tbody>
        </table>
    </div>
    <?php if ($pages > 1) { ?>
        <div class="px-5 py-3 border-t border-slate-200 flex flex-wrap items-center gap-1 text-sm">
            <?php $win = 3;
            for ($p = 1; $p <= $pages; $p++) {
                if ($p !== 1 && $p !== $pages && abs($p - $page) > $win) {
                    if ($p === 2 || $p === $pages - 1) { echo '<span class="px-1 text-slate-400">…</span>'; }
                    continue;
                } ?>
                <a href="<?= adm_h(adm_url('registrations.php', $f + ['page' => $p])) ?>"
                   class="min-w-[2rem] text-center px-2 py-1 rounded-md <?= $p === $page ? 'bg-slate-900 text-white font-bold' : 'hover:bg-slate-100' ?>"><?= $p ?></a>
            <?php } ?>
        </div>
    <?php } ?>
</section>
<?php adm_page_end();
