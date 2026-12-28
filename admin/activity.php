<?php

/** admin/activity.php — who did what (Admin only). */
require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/_layout.php';

adm_require('activity');

$action = preg_replace('/[^a-z_]/', '', (string)($_GET['action'] ?? ''));
$who    = (int)($_GET['who'] ?? 0);
$page   = max(1, (int)($_GET['page'] ?? 1));
$w = ['1 = 1'];
if ($action !== '') {
    $w[] = "a.action = '{$action}'";
}
if ($who > 0) {
    $w[] = "a.admin_id = {$who}";
}
$where = implode(' AND ', $w);
$total = (int)(mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) AS n FROM admin_activity_log a WHERE {$where}"))['n'] ?? 0);
$per   = 50;
$pages = max(1, (int)ceil($total / $per));
$off   = (min($page, $pages) - 1) * $per;
$rows  = adm_all("SELECT a.*, r.rid FROM admin_activity_log a LEFT JOIN registration r ON r.srn = a.srn WHERE {$where} ORDER BY a.id DESC LIMIT {$off}, {$per}");
$actions = array_column(adm_all('SELECT DISTINCT action FROM admin_activity_log ORDER BY action'), 'action');
$people  = adm_all('SELECT id, name FROM admin_users ORDER BY name');

adm_page_start('Activity Log', 'activity');
?>
<form method="get" class="bg-white rounded-2xl border border-slate-200 shadow-sm p-4 flex flex-wrap gap-3 items-end">
    <div><label class="adm-label">Action</label><select name="action" class="adm-input">
            <option value="">All</option><?php foreach ($actions as $a) { ?><option<?= $a === $action ? ' selected' : '' ?>><?= adm_h($a) ?></option><?php } ?>
        </select></div>
    <div><label class="adm-label">User</label><select name="who" class="adm-input">
            <option value="">All</option><?php foreach ($people as $p) { ?><option value="<?= (int)$p['id'] ?>" <?= (int)$p['id'] === $who ? ' selected' : '' ?>><?= adm_h($p['name']) ?></option><?php } ?>
        </select></div>
    <button class="adm-btn bg-slate-900 text-white">Filter</button>
    <span class="ml-auto text-sm text-slate-500"><?= number_format($total) ?> entries</span>
</form>
<section class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
    <div class="overflow-x-auto">
        <table class="adm-table w-full">
            <thead>
                <tr>
                    <th>When</th>
                    <th>User</th>
                    <th>Action</th>
                    <th>Registration</th>
                    <th>Summary</th>
                    <th>Details</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($rows as $r) { ?>
                    <tr>
                        <td class="whitespace-nowrap text-xs"><?= adm_h(date('d M Y, H:i:s', strtotime($r['created_at']))) ?><div class="text-slate-400"><?= adm_h($r['ip']) ?></div>
                        </td>
                        <td class="text-xs font-semibold"><?= adm_h($r['admin_name']) ?></td>
                        <td class="text-xs font-mono"><?= adm_h($r['action']) ?></td>
                        <td class="text-xs"><?= $r['srn'] ? '<a class="font-semibold text-emerald-700 hover:underline" href="registration.php?srn=' . (int)$r['srn'] . '">' . adm_h($r['rid'] && $r['rid'] !== '0' ? $r['rid'] : '#' . $r['srn']) . '</a>' : '' ?></td>
                        <td class="text-sm"><?= adm_h($r['summary']) ?></td>
                        <td class="text-xs"><?php if ($r['details']) { ?><details>
                                    <summary class="cursor-pointer text-slate-500">view</summary>
                                    <pre class="mt-1 max-w-md whitespace-pre-wrap break-all text-[11px] bg-slate-50 p-2 rounded"><?= adm_h(json_encode(json_decode($r['details'], true) ?? $r['details'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?></pre>
                                </details><?php } ?></td>
                    </tr>
                <?php } ?>
                <?php if (!$rows) { ?><tr>
                        <td colspan="6" class="text-center text-slate-400 py-8">No activity yet.</td>
                    </tr><?php } ?>
            </tbody>
        </table>
    </div>
    <?php if ($pages > 1) { ?>
        <div class="px-5 py-3 border-t border-slate-200 flex gap-1 text-sm">
            <?php for ($p = max(1, $page - 5); $p <= min($pages, $page + 5); $p++) { ?>
                <a href="<?= adm_h(adm_url('activity.php', ['action' => $action, 'who' => $who ?: '', 'page' => $p])) ?>" class="px-2 py-1 rounded <?= $p === $page ? 'bg-slate-900 text-white' : 'hover:bg-slate-100' ?>"><?= $p ?></a>
            <?php } ?>
        </div>
    <?php } ?>
</section>
<?php adm_page_end();
