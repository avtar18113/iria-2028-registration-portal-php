<?php
/**
 * footer.php — footer, policy modal, toast/modal helpers, closes </body></html>.
 */
require_once __DIR__ . '/config.php';
$__base = htmlspecialchars(rtrim($regPath, '/'), ENT_QUOTES, 'UTF-8');
?>
<footer class="bg-white border-t border-slate-200 mt-12 no-print">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8">
        <div class="flex flex-col md:flex-row items-center justify-between gap-4">
            <div class="flex flex-wrap items-center justify-center gap-x-4 gap-y-2 text-xs font-semibold text-slate-600">
                <a href="<?= $__base ?>/index.php" class="hover:text-emerald-700 transition">INDIAN REGISTRATION</a>
                <span class="text-slate-300">•</span>
                <a href="<?= $__base ?>/international.php" class="hover:text-emerald-700 transition">INTERNATIONAL</a>
                <span class="text-slate-300">•</span>
                <a href="<?= $__base ?>/check-registration-status.php" class="hover:text-emerald-700 transition">CHECK STATUS</a>
                <span class="text-slate-300">•</span>
                <button type="button" onclick="IRIA.policy('privacy')" class="hover:text-emerald-700 transition">PRIVACY</button>
                <span class="text-slate-300">•</span>
                <button type="button" onclick="IRIA.policy('terms')" class="hover:text-emerald-700 transition">TERMS</button>
                <span class="text-slate-300">•</span>
                <button type="button" onclick="IRIA.policy('refund')" class="hover:text-emerald-700 transition">REFUND &amp; CANCELLATION</button>
                <span class="text-slate-300">•</span>
                <button type="button" onclick="IRIA.policy('dispute')" class="hover:text-emerald-700 transition">DISPUTE RESOLUTION</button>
            </div>
            <div class="text-center md:text-right text-xs text-slate-500 space-y-1">
                <p class="font-semibold text-slate-700">Copyright © <?= htmlspecialchars(CONF_NAME) ?></p>
                <p>Designed and Developed by <span class="text-amber-600 font-semibold">Concept Conferences Pvt Ltd</span></p>
            </div>
        </div>
    </div>
</footer>

<!-- Modal -->
<div id="modal-backdrop" class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm z-50 hidden items-center justify-center p-4" onclick="if (event.target === this) IRIA.closeModal()">
    <div class="bg-white rounded-2xl max-w-lg w-full shadow-2xl border border-slate-200 overflow-hidden modal-pop">
        <div class="px-6 py-4 bg-slate-50 border-b border-slate-200 flex items-center justify-between">
            <h3 id="modal-title" class="font-display font-bold text-lg text-slate-900">Details</h3>
            <button type="button" onclick="IRIA.closeModal()" class="p-1.5 rounded-lg text-slate-400 hover:text-slate-700 hover:bg-slate-200/70 transition" aria-label="Close">
                <i data-lucide="x" class="w-5 h-5"></i>
            </button>
        </div>
        <div id="modal-body" class="p-6 text-sm text-slate-600 space-y-3 max-h-[70vh] overflow-y-auto"></div>
        <div id="modal-actions" class="px-6 py-3.5 bg-slate-50 border-t border-slate-200 flex justify-end gap-2">
            <button type="button" onclick="IRIA.closeModal()" class="px-5 py-2 bg-emerald-700 hover:bg-emerald-800 text-white text-sm font-semibold rounded-xl transition">Close</button>
        </div>
    </div>
</div>

<script>
window.IRIA = (function () {
    var POLICIES = {
        terms: {
            title: 'Terms & Conditions — <?= htmlspecialchars(CONF_NAME, ENT_QUOTES) ?>',
            body: '<p>1. Registration is non-transferable and valid only for the named delegate at <?= htmlspecialchars(CONF_VENUE, ENT_QUOTES) ?> (<?= htmlspecialchars(CONF_DATES_SHORT, ENT_QUOTES) ?>).</p>' +
                  '<p>2. Residents / PG students must present a Bonafide Certificate signed by their Head of Department at the registration counter.</p>' +
                  '<p>3. Foreign nationals from restricted countries must obtain Ministry of Home Affairs (MHA) clearance before travel.</p>' +
                  '<p>4. Fees are charged as per the tariff slab running on the day of payment. 18% GST is applicable.</p>'
        },
        privacy: {
            title: 'Privacy Policy',
            body: '<p>Your personal and medical council information is collected only for issuing <?= htmlspecialchars(CONF_NAME, ENT_QUOTES) ?> conference credentials, CME accreditation and official event communication (email, SMS, WhatsApp) managed by Concept Conferences Pvt. Ltd. It is not sold or shared for marketing.</p>'
        },
        refund: {
            title: 'Refund & Cancellation Policy',
            body: '<p>• Cancellations must be requested in writing to <?= htmlspecialchars(HELPDESK_EMAIL, ENT_QUOTES) ?>.</p>' +
                  '<p>• Refund percentage depends on the date of the request as notified by the organising committee.</p>' +
                  '<p>• GST and payment gateway charges are non-refundable.</p>'
        },
        dispute: {
            title: 'Dispute Resolution',
            body: '<p>All disputes arising out of registration or participation in <?= htmlspecialchars(CONF_NAME, ENT_QUOTES) ?> are subject to the exclusive jurisdiction of the courts in <?= htmlspecialchars(defined('CONF_JURISDICTION') ? CONF_JURISDICTION : 'India', ENT_QUOTES) ?>, India.</p>'
        }
    };

    function icons() { if (window.lucide) { lucide.createIcons(); } }

    function esc(v) {
        return String(v == null ? '' : v).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }

    function toast(title, message, type) {
        var styles = { info: 'bg-slate-900 border-slate-700', success: 'bg-emerald-900 border-emerald-700', warning: 'bg-amber-900 border-amber-700', error: 'bg-rose-900 border-rose-700' };
        var iconsMap = { info: ['info', 'text-sky-400'], success: ['check-circle-2', 'text-emerald-400'], warning: ['alert-triangle', 'text-amber-400'], error: ['x-circle', 'text-rose-300'] };
        type = styles[type] ? type : 'info';
        var t = document.createElement('div');
        t.className = 'pointer-events-auto flex items-start gap-3 p-4 rounded-xl border shadow-xl text-white transition-all duration-300 translate-x-4 opacity-0 ' + styles[type];
        t.innerHTML = '<i data-lucide="' + iconsMap[type][0] + '" class="w-5 h-5 ' + iconsMap[type][1] + ' shrink-0 mt-0.5"></i>' +
            '<div class="flex-1 text-xs"><p class="font-bold text-sm">' + esc(title) + '</p>' +
            (message ? '<p class="opacity-90 mt-0.5 leading-relaxed">' + esc(message) + '</p>' : '') + '</div>';
        document.getElementById('toast-container').appendChild(t);
        icons();
        requestAnimationFrame(function () { t.classList.remove('translate-x-4', 'opacity-0'); });
        setTimeout(function () { t.classList.add('opacity-0', 'translate-x-4'); setTimeout(function () { t.remove(); }, 300); }, 4200);
    }

    var defaultActions = null;
    function openModal(title, bodyHtml, actionsHtml) {
        var actions = document.getElementById('modal-actions');
        if (defaultActions === null) { defaultActions = actions.innerHTML; }
        document.getElementById('modal-title').textContent = title;
        document.getElementById('modal-body').innerHTML = bodyHtml;
        actions.innerHTML = actionsHtml || defaultActions;
        var b = document.getElementById('modal-backdrop');
        b.classList.remove('hidden');
        b.classList.add('flex');
        icons();
    }

    function closeModal() {
        var b = document.getElementById('modal-backdrop');
        b.classList.add('hidden');
        b.classList.remove('flex');
    }

    function policy(type) {
        var p = POLICIES[type] || POLICIES.terms;
        openModal(p.title, p.body);
    }

    function toggleNotice() {
        var d = document.getElementById('directive-drawer');
        var hidden = d.classList.toggle('hidden');
        document.getElementById('notice-toggle-btn').setAttribute('aria-expanded', hidden ? 'false' : 'true');
    }

    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') { closeModal(); } });
    document.addEventListener('DOMContentLoaded', icons);

    return { toast: toast, openModal: openModal, closeModal: closeModal, policy: policy, toggleNotice: toggleNotice, esc: esc, icons: icons };
})();
</script>
<?php if (!empty($pageScripts)) { echo $pageScripts; } ?>
</body>
</html>
