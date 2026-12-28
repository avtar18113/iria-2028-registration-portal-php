<?php

/** admin/_filters.php — filter bar shared by registrations.php (needs $f). */
?>
<form method="get" class="adm-noprint bg-white rounded-2xl border border-slate-200 shadow-sm p-4 grid grid-cols-2 md:grid-cols-4 xl:grid-cols-8 gap-3 items-end">
    <div class="col-span-2">
        <label class="adm-label">Search</label>
        <input type="search" name="q" value="<?= adm_h($f['q']) ?>" class="adm-input" placeholder="Name, email, mobile, Reg. ID, payment ID">
    </div>
    <div>
        <label class="adm-label">Status</label>
        <select name="status" class="adm-input">
            <?php foreach (ADM_STATUSES + ['all' => 'All statuses'] as $k => $l) { ?>
                <option value="<?= $k ?>" <?= $f['status'] === $k ? ' selected' : '' ?>><?= $l ?></option>
            <?php } ?>
        </select>
    </div>
    <div>
        <label class="adm-label">Form</label>
        <select name="form" class="adm-input">
            <option value="">Both</option>
            <option value="india" <?= $f['form'] === 'india' ? ' selected' : '' ?>>Indian</option>
            <option value="international" <?= $f['form'] === 'international' ? ' selected' : '' ?>>International</option>
        </select>
    </div>
    <div>
        <label class="adm-label">Category</label>
        <select name="cat" class="adm-input">
            <option value="">All</option>
            <?php foreach (adm_category_labels() as $label => $text) { ?>
                <option value="<?= adm_h($label) ?>" <?= $f['cat'] === $label ? ' selected' : '' ?>><?= adm_h($text) ?></option>
            <?php } ?>
        </select>
    </div>
    <div>
        <label class="adm-label">Mode</label>
        <select name="mode" class="adm-input">
            <option value="">Both</option>
            <option value="online" <?= $f['mode'] === 'online' ? ' selected' : '' ?>>Online</option>
            <option value="offline" <?= $f['mode'] === 'offline' ? ' selected' : '' ?>>Offline</option>
        </select>
    </div>
    <div><label class="adm-label">From</label><input type="date" name="from" value="<?= adm_h($f['from']) ?>" class="adm-input"></div>
    <div><label class="adm-label">To</label><input type="date" name="to" value="<?= adm_h($f['to']) ?>" class="adm-input"></div>
    <div class="col-span-2 md:col-span-4 xl:col-span-8 flex flex-wrap gap-2">
        <button class="adm-btn bg-slate-900 text-white hover:bg-slate-800"><i data-lucide="search" class="w-4 h-4"></i>Search</button>
        <a href="registrations.php" class="adm-btn border border-slate-300 text-slate-600 hover:bg-slate-50">Reset</a>
        <?php if (adm_can('export')) { ?>
            <a href="<?= adm_h(adm_url('export.php', $f)) ?>" class="adm-btn ml-auto bg-emerald-600 hover:bg-emerald-700 text-white"><i data-lucide="file-spreadsheet" class="w-4 h-4"></i>Export to Excel (CSV)</a>
        <?php } ?>
    </div>
</form>