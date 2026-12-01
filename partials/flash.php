<?php
/** partials/flash.php — shows $flash = ['type' => success|danger|warning|info, 'message' => ...] */
if (!empty($flash)) {
    $__c = ['danger' => 'rose', 'success' => 'emerald', 'warning' => 'amber'][$flash['type']] ?? 'sky';
    $__i = ['danger' => 'alert-octagon', 'success' => 'check-circle-2', 'warning' => 'alert-triangle'][$flash['type']] ?? 'info';
    ?>
    <div class="flex items-start gap-3 rounded-xl border border-<?= $__c ?>-200 bg-<?= $__c ?>-50 px-4 py-3 text-sm text-<?= $__c ?>-800">
        <i data-lucide="<?= $__i ?>" class="w-5 h-5 shrink-0 mt-0.5"></i><span><?= reg_h($flash['message']) ?></span>
    </div>
<?php } ?>
