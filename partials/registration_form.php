<?php
/**
 * partials/registration_form.php — shared markup for both registration forms.
 * Set $formType = 'india' | 'international' before including this file.
 */
require_once __DIR__ . '/../db.php';   // config + helpers + session + workshop test switch

$formType  = (isset($formType) && $formType === 'international') ? 'international' : 'india';
$meta      = reg_form_meta($formType);
$otherMeta = reg_form_meta($formType === 'india' ? 'international' : 'india');
$isUsd     = $meta['currency'] === 'USD';

$slab = reg_active_slab();
if (!$slab) {
    header('Location: ' . $REG_CLOSED_URL);
    exit;
}
$categories = reg_categories_for($formType, $slab);
$accFee     = reg_accompany_fee($formType, $slab);
$couponsOn  = reg_coupons_enabled($formType);
$countries  = reg_countries_for($formType);

$showWorkshops = reg_workshops_during_registration();
$workshops     = $showWorkshops ? reg_workshop_list($conn) : [];
$showWorkshops = $showWorkshops && $workshops;

$pageError = (string)($_SESSION['error'] ?? '');
unset($_SESSION['error']);
$REG_OLD = $_SESSION['reg_old'] ?? [];
unset($_SESSION['reg_old']);

$verifiedMember = reg_get_verified_member();
$prefillMember  = (reg_old('api_member') === 'Yes' && $verifiedMember) ? $verifiedMember : null;

// Past President (complimentary, verified by email) — Indian form only
$ppCategory  = null;
foreach ($categories as $key => $cat) {
    if (($cat['member_type'] ?? null) === 'PP') { $ppCategory = $cat + ['key' => $key]; break; }
}
$showPastPresident = $formType === 'india' && $ppCategory !== null;
$verifiedComp      = $showPastPresident ? reg_get_verified_comp() : null;
$prefillComp       = (reg_old('api_member') === 'PP' && $verifiedComp) ? $verifiedComp : null;

$money = function (float $amount) use ($isUsd): string {
    return $isUsd ? '$' . number_format($amount, (floor($amount) == $amount) ? 0 : 2) : '₹' . number_format($amount);
};
$checked = function (string $key, string $value, string $default = ''): string {
    return reg_old($key, $default) === $value ? ' checked' : '';
};

$defaultCountry = reg_old('country', $formType === 'india' ? 'India' : '');
$defaultDial    = reg_old('mobile_code', $defaultCountry !== '' ? reg_country_dial($defaultCountry) : ($formType === 'india' ? '91' : ''));
$dialCountry    = '';
if ($defaultDial !== '') {
    if ($defaultCountry !== '' && reg_country_dial($defaultCountry) === $defaultDial) {
        $dialCountry = $defaultCountry;
    } else {
        foreach (reg_country_list() as $c) {
            if ($c['dial'] === $defaultDial) { $dialCountry = $c['name']; break; }
        }
    }
}
$accOld         = max(0, min((int)$REG_MAX_ACCOMPANY, (int)reg_old('total_accompany', '0')));
$daysLeft       = (int)floor((strtotime($slab['to'] . ' 23:59:59') - time()) / 86400);

// Tariff table rows (all slabs) for this form
$tariffRows = [];
foreach ($REG_CATEGORIES[$formType] as $key => $cat) {
    if (in_array($cat['member_type'] ?? null, ['EM', 'PP'], true)) {
        continue;   // complimentary categories (Emeritus, Past President) — no fee to list
    }
    $tariffRows[] = ['label' => $cat['label'], 'key' => $key];
}
$tariffRows[] = ['label' => 'Accompanying Person', 'key' => 'accompany'];

$jsConfig = [
    'formType'        => $formType,
    'currency'        => $meta['currency'],
    'gstRate'         => (float)$GST_RATE,
    'rate'            => (float)$dollar_to_inr,
    'accompanyFee'    => $accFee,
    'maxAccompany'    => (int)$REG_MAX_ACCOMPANY,
    'confName'        => CONF_NAME,
    'confWhen'        => CONF_VENUE . ' • ' . CONF_DATES_SHORT,
    'prefilledMember' => $prefillMember ? [
        'membership_no' => $prefillMember['membership_no'],
        'name'          => trim($prefillMember['first_name'] . ' ' . $prefillMember['last_name']),
    ] : null,
    'prefilledComp'   => $prefillComp ? [
        'email' => $prefillComp['email'],
        'name'  => $prefillComp['name'],
        'category' => $prefillComp['category'],
    ] : null,
    'old' => ['reg_cat' => reg_old('reg_cat'), 'workshops' => reg_old_list('workshops')],
    'error' => $pageError,
];

$pageTitle = $meta['title'];
$heroTitle = $formType === 'india' ? 'Delegate Registration' : 'International Delegate Registration';
include __DIR__ . '/../header.php';
?>

<!-- STICKY 3-STEP PROGRESS -->
<nav aria-label="Registration progress" class="sticky top-0 z-30 bg-white/90 backdrop-blur-md border-b border-slate-200 shadow-sm">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-3">
        <ol class="flex items-center justify-between max-w-3xl mx-auto">
            <?php
            $steps = [
                1 => ['Membership', 'Status & Tariff', 'section-membership'],
                2 => ['Delegate Profile', 'Personal & Badge', 'section-personal'],
                3 => ['Pass & Payment', 'Category & Checkout', 'section-registration'],
            ];
            foreach ($steps as $n => [$t, $s, $target]) { ?>
                <li class="flex items-center gap-2.5 cursor-pointer" onclick="document.getElementById('<?= $target ?>').scrollIntoView({behavior:'smooth'})">
                    <span data-step-badge="<?= $n ?>" class="w-7 h-7 sm:w-8 sm:h-8 rounded-full <?= $n === 1 ? 'bg-emerald-700 text-white shadow-sm' : 'bg-slate-200 text-slate-600' ?> font-bold text-xs sm:text-sm flex items-center justify-center transition-colors"><?= $n ?></span>
                    <div>
                        <span data-step-title="<?= $n ?>" class="text-xs sm:text-sm <?= $n === 1 ? 'font-bold text-emerald-800' : 'font-semibold text-slate-600' ?> block leading-tight"><?= $t ?></span>
                        <span class="hidden sm:block text-[11px] text-slate-400"><?= $s ?></span>
                    </div>
                </li>
                <?php if ($n < 3) { ?>
                    <div class="flex-1 h-0.5 bg-slate-200 mx-2 sm:mx-4 rounded-full overflow-hidden">
                        <div data-step-line="<?= $n ?>" class="h-full bg-emerald-600 <?= $n === 1 ? 'w-1/2' : 'w-0' ?> transition-all duration-300"></div>
                    </div>
                <?php } ?>
            <?php } ?>
        </ol>
    </div>
</nav>

<main class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8">

    <?php if ($pageError !== '') { ?>
        <div class="mb-6 flex items-start gap-3 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800">
            <i data-lucide="alert-octagon" class="w-5 h-5 shrink-0 mt-0.5"></i>
            <span><?= reg_h($pageError) ?></span>
        </div>
    <?php } ?>

    <form id="reg-form" action="./controler/registration-ccreg.php" method="post" novalidate
          class="grid grid-cols-1 lg:grid-cols-12 gap-8 items-start">
        <input type="hidden" name="form_type" value="<?= reg_h($formType) ?>">

        <!-- ============================ LEFT ============================ -->
        <div class="lg:col-span-8 space-y-8">

            <!-- Form switch -->
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 rounded-2xl border border-slate-200 bg-white px-5 py-4 shadow-sm">
                <div class="flex items-center gap-3">
                    <div class="w-10 h-10 rounded-xl <?= $isUsd ? 'bg-indigo-100 text-indigo-700' : 'bg-amber-100 text-amber-700' ?> flex items-center justify-center">
                        <i data-lucide="<?= $isUsd ? 'globe-2' : 'indian-rupee' ?>" class="w-5 h-5"></i>
                    </div>
                    <div>
                        <p class="font-display font-bold text-slate-900"><?= reg_h($meta['title']) ?></p>
                        <p class="text-xs text-slate-500"><?= $isUsd ? 'For delegates from outside India • fees in USD' : 'Open to all delegates • fees in INR' ?></p>
                    </div>
                </div>
                <a href="<?= reg_h($otherMeta['page']) ?>" class="inline-flex items-center gap-1.5 text-xs font-semibold text-emerald-700 hover:text-emerald-900 bg-emerald-50 border border-emerald-200 rounded-lg px-3 py-2">
                    <i data-lucide="repeat" class="w-3.5 h-3.5"></i>
                    <?= $isUsd ? 'Registering from India? Indian form (INR)' : 'Outside India? International form (USD)' ?>
                </a>
            </div>

            <!-- ======================= STEP 1: MEMBERSHIP ======================= -->
            <section id="section-membership" class="bg-white rounded-2xl border border-slate-200/90 shadow-sm overflow-hidden scroll-mt-24">
                <div class="px-6 py-5 border-b border-slate-100 flex items-center justify-between bg-slate-50/60">
                    <div class="flex items-center gap-3">
                        <div class="w-9 h-9 rounded-xl bg-emerald-100 text-emerald-700 flex items-center justify-center"><i data-lucide="award" class="w-5 h-5"></i></div>
                        <div>
                            <h2 class="font-display text-lg font-bold text-slate-900">Membership Verification</h2>
                            <p class="text-xs text-slate-500">Select your IRIA membership status to unlock the applicable tariff</p>
                        </div>
                    </div>
                    <span class="hidden sm:inline text-xs font-semibold px-2.5 py-1 rounded-md bg-emerald-50 text-emerald-700 border border-emerald-200">Step 1 of 3</span>
                </div>

                <div class="p-6">
                    <span class="block text-sm font-semibold text-slate-700 mb-3">Are you an IRIA Member? <span class="req">*</span></span>
                    <div class="grid grid-cols-1 <?= $showPastPresident ? 'sm:grid-cols-3' : 'sm:grid-cols-2' ?> gap-4" data-field="api_member">
                        <label class="choice-card card-transition text-left p-4 rounded-xl relative flex items-start gap-3.5">
                            <input type="radio" name="api_member" value="Yes" class="sr-only"<?= $checked('api_member', 'Yes') ?>>
                            <div class="choice-icon w-10 h-10 rounded-xl bg-slate-100 text-slate-600 flex items-center justify-center shrink-0 mt-0.5"><i data-lucide="badge-check" class="w-5 h-5"></i></div>
                            <div class="pr-6">
                                <div class="font-bold text-slate-900 text-sm sm:text-base">Yes, IRIA Member</div>
                                <p class="text-xs text-slate-500 mt-0.5 leading-relaxed"><?= $showPastPresident ? 'Verify with membership no, email or mobile.' : 'Verify with your membership number, email or mobile to unlock the member tariff.' ?></p>
                                <?php if (!$isUsd) { ?>
                                    <span class="inline-block mt-2 text-[11px] font-semibold text-emerald-700 bg-emerald-50 px-2 py-0.5 rounded">Member &amp; PLM tariffs</span>
                                <?php } ?>
                            </div>
                            <span class="choice-dot w-5 h-5 rounded-full absolute top-4 right-4 flex items-center justify-center"></span>
                        </label>
                        <label class="choice-card card-transition text-left p-4 rounded-xl relative flex items-start gap-3.5">
                            <input type="radio" name="api_member" value="No" class="sr-only"<?= $checked('api_member', 'No') ?>>
                            <div class="choice-icon w-10 h-10 rounded-xl bg-slate-100 text-slate-600 flex items-center justify-center shrink-0 mt-0.5"><i data-lucide="<?= $isUsd ? 'globe-2' : 'user' ?>" class="w-5 h-5"></i></div>
                            <div class="pr-6">
                                <div class="font-bold text-slate-900 text-sm sm:text-base"><?= $isUsd ? 'No, Not a Member' : 'Non-Member' ?></div>
                                <p class="text-xs text-slate-500 mt-0.5 leading-relaxed"><?= $isUsd ? 'Standard international registration.' : ($showPastPresident ? 'Radiologists, residents & trade.' : 'Standard registration for non-member radiologists, residents & trade.') ?></p>
                                <span class="inline-block mt-2 text-[11px] font-semibold text-slate-600 bg-slate-100 px-2 py-0.5 rounded"><?= $isUsd ? 'International tariffs' : ($showPastPresident ? 'Non-member tariffs' : 'Non-member & trade tariffs') ?></span>
                            </div>
                            <span class="choice-dot w-5 h-5 rounded-full absolute top-4 right-4 flex items-center justify-center"></span>
                        </label>
                        <?php if ($showPastPresident) { ?>
                            <label class="choice-card card-transition text-left p-4 rounded-xl relative flex items-start gap-3.5">
                                <input type="radio" name="api_member" value="PP" class="sr-only"<?= $checked('api_member', 'PP') ?>>
                                <div class="choice-icon w-10 h-10 rounded-xl bg-slate-100 text-slate-600 flex items-center justify-center shrink-0 mt-0.5"><i data-lucide="crown" class="w-5 h-5"></i></div>
                                <div class="pr-6">
                                    <div class="font-bold text-slate-900 text-sm sm:text-base"><?= reg_h($ppCategory['label']) ?></div>
                                    <p class="text-xs text-slate-500 mt-0.5 leading-relaxed">Verify with the email registered with IRIA.</p>
                                    <span class="inline-block mt-2 text-[11px] font-semibold text-amber-800 bg-amber-100 px-2 py-0.5 rounded">Complimentary</span>
                                </div>
                                <span class="choice-dot w-5 h-5 rounded-full absolute top-4 right-4 flex items-center justify-center"></span>
                            </label>
                        <?php } ?>
                        <p class="field-error <?= $showPastPresident ? 'sm:col-span-3' : 'sm:col-span-2' ?>">Please choose one option.</p>
                    </div>

                    <div id="member-verify-drawer" class="hidden mt-5 pt-5 border-t border-slate-100">
                        <div class="bg-emerald-50/70 border border-emerald-200/80 rounded-xl p-4" data-field="membership">
                            <span class="block text-xs font-bold uppercase tracking-wider text-emerald-900 mb-2">Verify your IRIA membership</span>
                            <div class="flex flex-col sm:flex-row gap-2.5">
                                <select id="verify_by" class="field sm:max-w-[170px] border-emerald-300">
                                    <option value="membership_no">Membership No</option>
                                    <option value="email">Email</option>
                                    <option value="mobile">Mobile</option>
                                </select>
                                <div class="relative flex-1">
                                    <i data-lucide="id-card" class="w-4 h-4 text-emerald-600 absolute left-3.5 top-1/2 -translate-y-1/2"></i>
                                    <input type="text" id="api_membership_no" autocomplete="off" placeholder="Enter Membership No"
                                           class="field pl-10 border-emerald-300 font-medium">
                                </div>
                                <button type="button" id="membershipVerify"
                                        class="px-5 py-2.5 bg-emerald-700 hover:bg-emerald-800 active:scale-[0.99] text-white font-semibold text-sm rounded-xl shadow-sm transition flex items-center justify-center gap-2 shrink-0">
                                    <i data-lucide="sparkles" class="w-4 h-4"></i><span>Verify &amp; Auto-Fill</span>
                                </button>
                            </div>
                            <p id="memberStatus" class="text-xs mt-2 text-emerald-700 flex items-center gap-1.5">
                                <i data-lucide="zap" class="w-3.5 h-3.5"></i><span>Your name and city are filled in automatically after verification.</span>
                            </p>
                            <p class="field-error">Please verify your membership, or select "<?= $isUsd ? 'No, Not a Member' : 'Non-Member' ?>".</p>
                            <input type="hidden" id="membership_no">
                            <input type="hidden" id="membership_verified" value="0">
                        </div>
                    </div>

                    <?php if ($showPastPresident) { ?>
                        <div id="pp-verify-drawer" class="hidden mt-5 pt-5 border-t border-slate-100">
                            <div class="bg-amber-50/70 border border-amber-200/80 rounded-xl p-4" data-field="pp_email">
                                <span class="block text-xs font-bold uppercase tracking-wider text-amber-900 mb-2">Verify as <?= reg_h($ppCategory['label']) ?></span>
                                <div class="flex flex-col sm:flex-row gap-2.5">
                                    <div class="relative flex-1">
                                        <i data-lucide="mail" class="w-4 h-4 text-amber-600 absolute left-3.5 top-1/2 -translate-y-1/2"></i>
                                        <input type="email" id="pp_email" autocomplete="email" placeholder="Enter your email registered with IRIA"
                                               class="field pl-10 border-amber-300 font-medium">
                                    </div>
                                    <button type="button" id="ppVerify"
                                            class="px-5 py-2.5 bg-amber-500 hover:bg-amber-600 active:scale-[0.99] text-white font-semibold text-sm rounded-xl shadow-sm transition flex items-center justify-center gap-2 shrink-0">
                                        <i data-lucide="shield-check" class="w-4 h-4"></i><span>Verify Email</span>
                                    </button>
                                </div>
                                <p id="ppStatus" class="text-xs mt-2 text-amber-800 flex items-center gap-1.5">
                                    <i data-lucide="info" class="w-3.5 h-3.5"></i><span>Your registration fee is waived. Accompanying persons and workshops are charged as usual.</span>
                                </p>
                                <p class="field-error">Please verify your email, or choose another option.</p>
                                <input type="hidden" id="pp_verified" value="0">
                                <input type="hidden" id="pp_category" value="">
                            </div>
                        </div>
                    <?php } ?>
                </div>
            </section>

            <!-- ======================= STEP 2: PERSONAL ======================= -->
            <section id="section-personal" class="bg-white rounded-2xl border border-slate-200/90 shadow-sm overflow-hidden scroll-mt-24">
                <div class="px-6 py-5 border-b border-slate-100 flex items-center justify-between bg-slate-50/60">
                    <div class="flex items-center gap-3">
                        <div class="w-9 h-9 rounded-xl bg-amber-100 text-amber-700 flex items-center justify-center"><i data-lucide="user-check" class="w-5 h-5"></i></div>
                        <div>
                            <h2 class="font-display text-lg font-bold text-slate-900">Personal &amp; Professional Details</h2>
                            <p class="text-xs text-slate-500">Your delegate profile and contact details</p>
                        </div>
                    </div>
                    <span class="hidden sm:inline text-xs font-semibold px-2.5 py-1 rounded-md bg-amber-50 text-amber-800 border border-amber-200">Step 2 of 3</span>
                </div>

                <div class="p-6 space-y-8">
                    <div>
                        <div class="flex items-center gap-2 mb-4">
                            <span class="w-2 h-2 rounded-full bg-emerald-600"></span>
                            <h3 class="text-xs font-bold uppercase tracking-wider text-slate-500">Identity &amp; Contact</h3>
                        </div>
                        <div class="grid grid-cols-1 sm:grid-cols-12 gap-4">
                            <div class="sm:col-span-3" data-field="title">
                                <label for="title" class="field-label">Title <span class="req">*</span></label>
                                <select id="title" name="title" class="field">
                                    <option value="">Select</option>
                                    <?php foreach (['Dr' => 'Dr.', 'Prof' => 'Prof.', 'Mr' => 'Mr.', 'Ms' => 'Ms.', 'Mrs' => 'Mrs.'] as $v => $t) { ?>
                                        <option value="<?= $v ?>"<?= reg_sel('title', $v) ?>><?= $t ?></option>
                                    <?php } ?>
                                </select>
                                <p class="field-error">Select a title.</p>
                            </div>
                            <div class="sm:col-span-5" data-field="fname">
                                <label for="fname" class="field-label">First Name <span class="req">*</span></label>
                                <input type="text" id="fname" name="fname" maxlength="100" class="field" placeholder="e.g., Aarav" value="<?= reg_h(reg_old('fname')) ?>" autocomplete="given-name">
                                <p class="field-error">Enter your first name.</p>
                            </div>
                            <div class="sm:col-span-4" data-field="lname">
                                <label for="lname" class="field-label">Last Name</label>
                                <input type="text" id="lname" name="lname" maxlength="100" class="field" placeholder="e.g., Sharma" value="<?= reg_h(reg_old('lname')) ?>" autocomplete="family-name">
                            </div>

                            <div class="sm:col-span-12" data-field="badgename">
                                <div class="flex items-center justify-between mb-1.5">
                                    <label for="badgename" class="field-label !mb-0">Name on Conference Badge <span class="req">*</span></label>
                                </div>
                                <input type="text" id="badgename" name="badgename" maxlength="40" class="field bg-slate-50/70 font-medium" placeholder="How your name will be printed on the badge" value="<?= reg_h(reg_old('badgename')) ?>">
                                <p class="field-error">Enter the name for your badge.</p>
                            </div>

                            <div class="sm:col-span-6" data-field="email">
                                <label for="email" class="field-label">Email Address <span class="req">*</span></label>
                                <div class="relative">
                                    <i data-lucide="mail" class="w-4 h-4 text-slate-400 absolute left-3.5 top-1/2 -translate-y-1/2"></i>
                                    <input type="email" id="email" name="email" maxlength="100" class="field pl-10" placeholder="doctor@hospital.org" value="<?= reg_h(reg_old('email')) ?>" autocomplete="email">
                                </div>
                                <p class="field-error">Enter a valid email address.</p>
                            </div>

                            <div class="sm:col-span-6" data-field="mobile">
                                <label for="mobile" class="field-label">Mobile Number (WhatsApp / SMS) <span class="req">*</span></label>
                                <div class="flex rounded-xl border border-slate-300 overflow-hidden focus-within:ring-2 focus-within:ring-emerald-600/20 focus-within:border-emerald-600 transition bg-white mobile-group">
                                    <select id="mobile_code" name="mobile_code" aria-label="Country code"
                                            class="bg-slate-50 pl-2.5 pr-7 py-2.5 text-sm font-medium text-slate-700 border-0 border-r border-slate-200 focus:ring-0 max-w-[118px]">
                                        <option value=""<?= $dialCountry === '' ? ' selected' : '' ?>>Code</option>
                                        <?php foreach (reg_country_list() as $c) { ?>
                                            <option value="<?= reg_h($c['dial']) ?>" data-country="<?= reg_h($c['name']) ?>"
                                                <?= $c['name'] === $dialCountry ? ' selected' : '' ?>>
                                                <?= reg_h($c['iso']) ?> +<?= reg_h($c['dial']) ?>
                                            </option>
                                        <?php } ?>
                                    </select>
                                    <input type="tel" id="mobile" name="mobile" maxlength="15" inputmode="numeric" placeholder="<?= $isUsd ? 'Mobile number' : '98101 23456' ?>"
                                           class="w-full px-3.5 py-2.5 text-sm text-slate-900 placeholder:text-slate-400 border-0 focus:ring-0" value="<?= reg_h(reg_old('mobile')) ?>" autocomplete="tel-national">
                                </div>
                                <p class="field-error">Enter a valid mobile number.</p>
                            </div>

                            <div class="sm:col-span-5" data-field="gender">
                                <span class="field-label">Gender <span class="req">*</span></span>
                                <div class="grid grid-cols-3 gap-2" role="radiogroup" aria-label="Gender">
                                    <?php foreach (['Male', 'Female', 'Other'] as $g) { ?>
                                        <label class="pill"><input type="radio" name="gender" value="<?= $g ?>" class="sr-only"<?= $checked('gender', $g) ?>><?= $g ?></label>
                                    <?php } ?>
                                </div>
                                <p class="field-error">Select gender.</p>
                            </div>
                            <div class="sm:col-span-2" data-field="age">
                                <label for="age" class="field-label">Age <span class="req">*</span></label>
                                <input type="number" id="age" name="age" min="18" max="99" class="field px-3" placeholder="34" value="<?= reg_h(reg_old('age')) ?>">
                                <p class="field-error">18 – 99</p>
                            </div>
                            <div class="sm:col-span-5" data-field="meal">
                                <span class="field-label">Meal Preference</span>
                                <div class="grid grid-cols-3 gap-2" role="radiogroup" aria-label="Meal preference">
                                    <?php
                                    $meals = ['Veg.' => ['Veg', 'border-emerald-700', 'bg-emerald-600'], 'Non Veg.' => ['Non-Veg', 'border-rose-700', 'bg-rose-600'], 'Jain Food' => ['Jain', 'border-amber-600', 'bg-amber-500']];
                                    foreach ($meals as $v => [$t, $b, $d]) { ?>
                                        <label class="pill">
                                            <input type="radio" name="meal" value="<?= $v ?>" class="sr-only"<?= $checked('meal', $v, 'Veg.') ?>>
                                            <span class="w-2.5 h-2.5 rounded-sm border <?= $b ?> flex items-center justify-center"><span class="w-1.5 h-1.5 rounded-full <?= $d ?>"></span></span><?= $t ?>
                                        </label>
                                    <?php } ?>
                                </div>
                            </div>
                        </div>
                    </div>

                    <hr class="border-slate-100">

                    <div>
                        <div class="flex items-center gap-2 mb-4">
                            <span class="w-2 h-2 rounded-full bg-amber-500"></span>
                            <h3 class="text-xs font-bold uppercase tracking-wider text-slate-500">Professional &amp; Location</h3>
                        </div>
                        <div class="grid grid-cols-1 sm:grid-cols-12 gap-4">
                            <div class="sm:col-span-6">
                                <label for="medical_council_no" class="field-label">Medical Council Registration No.</label>
                                <input type="text" id="medical_council_no" name="medical_council_no" maxlength="100" class="field" placeholder="e.g., DMC-45892" value="<?= reg_h(reg_old('medical_council_no')) ?>">
                            </div>
                            <div class="sm:col-span-6">
                                <label for="designation" class="field-label">Designation</label>
                                <input type="text" id="designation" name="designation" maxlength="100" class="field" placeholder="e.g., Senior Consultant Radiologist" value="<?= reg_h(reg_old('designation')) ?>">
                            </div>
                            <div class="sm:col-span-12">
                                <label for="institute" class="field-label">Institute / Hospital / Diagnostic Centre</label>
                                <div class="relative">
                                    <i data-lucide="building-2" class="w-4 h-4 text-slate-400 absolute left-3.5 top-1/2 -translate-y-1/2"></i>
                                    <input type="text" id="institute" name="institute" maxlength="500" class="field pl-10" placeholder="e.g., AIIMS Bhopal" value="<?= reg_h(reg_old('institute')) ?>">
                                </div>
                            </div>
                            <div class="sm:col-span-12">
                                <label for="address" class="field-label">Postal Address</label>
                                <textarea id="address" name="address" rows="2" maxlength="1000" class="field resize-none" placeholder="Street address, department, landmark..."><?= reg_h(reg_old('address')) ?></textarea>
                            </div>
                            <div class="sm:col-span-6" data-field="country">
                                <label for="countryId" class="field-label">Country <span class="req">*</span></label>
                                <select id="countryId" name="country" class="field">
                                    <option value="">Select Country</option>
                                    <?php foreach ($countries as $c) { ?>
                                        <option value="<?= reg_h($c['name']) ?>" data-dial="<?= reg_h($c['dial']) ?>"<?= $defaultCountry === $c['name'] ? ' selected' : '' ?>><?= reg_h($c['name']) ?></option>
                                    <?php } ?>
                                </select>
                                <p class="field-error">Select your country.</p>
                            </div>
                            <div class="sm:col-span-6" data-field="state">
                                <label for="stateId" class="field-label">State / Province <span class="req">*</span></label>
                                <input type="text" id="stateId" name="state" maxlength="100" class="field" placeholder="e.g., Madhya Pradesh" value="<?= reg_h(reg_old('state')) ?>">
                                <p class="field-error">Enter your state / province.</p>
                            </div>
                            <div class="sm:col-span-6" data-field="city">
                                <label for="cityId" class="field-label">City <span class="req">*</span></label>
                                <input type="text" id="cityId" name="city" maxlength="100" class="field" placeholder="e.g., Bhopal" value="<?= reg_h(reg_old('city')) ?>">
                                <p class="field-error">Enter your city.</p>
                            </div>
                            <div class="sm:col-span-6" data-field="pincode">
                                <label for="pincode" class="field-label">PIN / ZIP Code <span class="req">*</span></label>
                                <input type="text" id="pincode" name="pincode" maxlength="10" class="field" placeholder="<?= $isUsd ? 'e.g., SW1A 1AA' : 'e.g., 462001' ?>" value="<?= reg_h(reg_old('pincode')) ?>">
                                <p class="field-error">Enter a valid PIN / ZIP code.</p>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            <!-- ======================= STEP 3: CATEGORY & CHECKOUT ======================= -->
            <section id="section-registration" class="bg-white rounded-2xl border border-slate-200/90 shadow-sm overflow-hidden scroll-mt-24">
                <div class="px-6 py-5 border-b border-slate-100 flex flex-wrap items-center justify-between gap-2 bg-slate-50/60">
                    <div class="flex items-center gap-3">
                        <div class="w-9 h-9 rounded-xl bg-emerald-100 text-emerald-700 flex items-center justify-center"><i data-lucide="ticket" class="w-5 h-5"></i></div>
                        <div>
                            <h2 class="font-display text-lg font-bold text-slate-900">Registration Category &amp; Checkout</h2>
                            <p class="text-xs text-slate-500"><?= reg_h($slab['name']) ?> tariff valid till <?= reg_h(date('jS M Y', strtotime($slab['to']))) ?><?= $daysLeft >= 0 && $daysLeft <= 30 ? ' • ' . ($daysLeft === 0 ? 'last day' : $daysLeft . ' day' . ($daysLeft > 1 ? 's' : '') . ' left') : '' ?></p>
                        </div>
                    </div>
                    <span class="hidden sm:inline text-xs font-semibold px-2.5 py-1 rounded-md bg-emerald-50 text-emerald-700 border border-emerald-200">Step 3 of 3</span>
                </div>

                <div class="p-6 space-y-6">
                    <div data-field="reg_cat">
                        <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
                            <span class="block text-sm font-semibold text-slate-700">Select Delegate Category <span class="req">*</span></span>
                            <span id="tariff-mode-label" class="text-xs font-semibold text-slate-500 bg-slate-100 px-2.5 py-1 rounded-full">Choose membership first</span>
                        </div>

                        <div id="category-cards" class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                            <?php foreach ($categories as $key => $cat) { ?>
                                <label class="cat-card choice-card card-transition text-left p-4 rounded-xl flex flex-col justify-between gap-3 relative hidden"
                                       data-key="<?= reg_h($key) ?>" data-price="<?= reg_h($cat['price']) ?>"
                                       data-member-type="<?= reg_h($cat['member_type'] ?? '') ?>"
                                       data-label="<?= reg_h($cat['label']) ?>" data-badge="<?= reg_h($cat['badge']) ?>">
                                    <input type="radio" name="reg_cat" value="<?= reg_h($key) ?>" class="sr-only">
                                    <div>
                                        <div class="flex items-center justify-between gap-2 mb-1.5">
                                            <span class="choice-tag text-[10px] font-bold uppercase tracking-wider px-2 py-0.5 rounded bg-slate-100 text-slate-600"><?= reg_h($slab['name']) ?></span>
                                            <span class="font-display font-extrabold text-base text-slate-900"><?= $cat['price'] > 0 ? reg_h($money($cat['price'])) : 'Complimentary' ?></span>
                                        </div>
                                        <div class="font-bold text-sm text-slate-900"><?= reg_h($cat['label']) ?></div>
                                        <p class="text-xs text-slate-500 mt-1 leading-relaxed"><?= reg_h($cat['desc']) ?></p>
                                    </div>
                                    <div class="text-[11px] font-medium text-slate-400"><?= $cat['price'] > 0 ? '+ 18% GST applicable' : 'No fee • GST not applicable' ?></div>
                                </label>
                            <?php } ?>
                        </div>
                        <div id="category-empty" class="rounded-xl border border-dashed border-slate-300 bg-slate-50 p-5 text-center text-sm text-slate-500">
                            <i data-lucide="lock" class="w-5 h-5 mx-auto mb-1.5 text-slate-400"></i>
                            <span id="category-empty-text">Answer “Are you an IRIA Member?” above to see your categories.</span>
                        </div>
                        <p class="field-error">Select a registration category.</p>

                        <!-- All tariff slabs -->
                        <details class="mt-4 group rounded-xl border border-slate-200 overflow-hidden">
                            <summary class="cursor-pointer list-none px-4 py-3 bg-slate-50 flex items-center justify-between text-sm font-semibold text-slate-700">
                                <span class="flex items-center gap-2"><i data-lucide="table-2" class="w-4 h-4 text-emerald-700"></i> View all registration tariff slabs (<?= reg_h($meta['currency']) ?>)</span>
                                <i data-lucide="chevron-down" class="w-4 h-4 transition group-open:rotate-180"></i>
                            </summary>
                            <div class="overflow-x-auto">
                                <table class="w-full text-sm">
                                    <thead>
                                        <tr class="bg-[#062c43] text-white">
                                            <th class="text-left px-4 py-3 font-semibold">Category</th>
                                            <?php foreach ($REG_SLABS as $s) { $cur = $s['key'] === $slab['key']; ?>
                                                <th class="px-3 py-3 font-semibold text-center whitespace-nowrap <?= $cur ? 'bg-amber-500 text-slate-950' : '' ?>">
                                                    <?= reg_h($s['name']) ?>
                                                    <span class="block text-[10px] font-medium opacity-80">
                                                        <?= $s['from'] <= '2001-01-01' ? 'till ' : date('j M', strtotime($s['from'])) . ' – ' ?><?= reg_h(date('j M Y', strtotime($s['to']))) ?>
                                                    </span>
                                                </th>
                                            <?php } ?>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($tariffRows as $i => $r) { ?>
                                            <tr class="<?= $i % 2 ? 'bg-slate-50/70' : 'bg-white' ?> border-t border-slate-100">
                                                <td class="px-4 py-2.5 font-semibold text-slate-800"><?= reg_h($r['label']) ?></td>
                                                <?php foreach ($REG_SLABS as $s) { $cur = $s['key'] === $slab['key']; ?>
                                                    <td class="px-3 py-2.5 text-center <?= $cur ? 'font-bold text-teal-700 bg-amber-50' : 'text-slate-700 font-medium' ?>">
                                                        <?= isset($s[$formType][$r['key']]) ? reg_h($money((float)$s[$formType][$r['key']])) : '—' ?>
                                                    </td>
                                                <?php } ?>
                                            </tr>
                                        <?php } ?>
                                    </tbody>
                                </table>
                            </div>
                            <p class="px-4 py-2 text-[11px] text-slate-500 bg-slate-50 border-t border-slate-100">
                                All fees + 18% GST. The fee of the slab running on the day of payment applies.<?= $isUsd ? ' International fees are charged in INR at ₹' . (float)$dollar_to_inr . ' per USD.' : '' ?>
                            </p>
                        </details>
                    </div>

                    <!-- Accompanying persons -->
                    <div class="pt-4 border-t border-slate-100" data-field="accompany">
                        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 bg-slate-50 p-4 rounded-xl border border-slate-200/80">
                            <div>
                                <span class="block text-sm font-bold text-slate-800">Accompanying Persons (Spouse / Family)</span>
                                <p class="text-xs text-slate-500 mt-0.5"><span class="font-semibold text-slate-700"><?= reg_h($money($accFee)) ?></span> + GST per person • maximum <?= (int)$REG_MAX_ACCOMPANY ?> • can also be added later</p>
                            </div>
                            <div class="flex items-center gap-3 self-start sm:self-center bg-white px-2 py-1.5 rounded-xl border border-slate-300">
                                <button type="button" id="acc-minus" aria-label="Fewer accompanying persons" class="w-8 h-8 rounded-lg bg-slate-100 hover:bg-slate-200 active:scale-95 text-slate-700 flex items-center justify-center transition"><i data-lucide="minus" class="w-4 h-4"></i></button>
                                <span id="acc-count" class="w-8 text-center font-display font-bold text-base text-slate-900"><?= $accOld ?></span>
                                <button type="button" id="acc-plus" aria-label="More accompanying persons" class="w-8 h-8 rounded-lg bg-emerald-600 hover:bg-emerald-700 active:scale-95 text-white flex items-center justify-center transition"><i data-lucide="plus" class="w-4 h-4"></i></button>
                            </div>
                        </div>
                        <input type="hidden" name="total_accompany" id="total_accompany" value="<?= $accOld ?>">
                        <div id="acc-rows" class="mt-3 space-y-3">
                            <?php for ($i = 1; $i <= $REG_MAX_ACCOMPANY; $i++) { ?>
                                <div id="accRow_<?= $i ?>" class="acc-row <?= $i <= $accOld ? '' : 'hidden' ?> p-3.5 bg-white rounded-xl border border-slate-200 grid grid-cols-1 sm:grid-cols-12 gap-3 items-start">
                                    <div class="sm:col-span-9" data-field="a<?= $i ?>name">
                                        <label for="a<?= $i ?>name" class="block text-[11px] font-bold text-slate-600 mb-1">Guest #<?= $i ?> Full Name <span class="req">*</span></label>
                                        <input type="text" id="a<?= $i ?>name" name="a<?= $i ?>name" maxlength="60" class="field !py-2 text-xs" placeholder="Accompanying person name" value="<?= reg_h(reg_old("a{$i}name")) ?>">
                                        <p class="field-error">Enter the name of guest #<?= $i ?>.</p>
                                    </div>
                                    <div class="sm:col-span-3">
                                        <label for="a<?= $i ?>age" class="block text-[11px] font-bold text-slate-600 mb-1">Age</label>
                                        <input type="number" id="a<?= $i ?>age" name="a<?= $i ?>age" min="0" max="120" class="field !py-2 text-xs" value="<?= reg_h(reg_old("a{$i}age")) ?>">
                                    </div>
                                </div>
                            <?php } ?>
                        </div>
                    </div>

                    <?php if ($showWorkshops) { ?>
                        <div class="pt-4 border-t border-slate-100" data-field="workshops" id="workshop-section">
                            <div class="flex flex-wrap items-center justify-between gap-2 mb-1">
                                <span class="block text-sm font-bold text-slate-800 flex items-center gap-2"><i data-lucide="presentation" class="w-4 h-4 text-emerald-700"></i> Pre-Conference Workshops <span class="text-xs font-medium text-slate-400">(optional)</span></span>
                                <?php if (reg_workshop_is_tester()) { ?>
                                    <span class="text-[11px] font-bold px-2.5 py-1 rounded-full bg-fuchsia-100 text-fuchsia-800 border border-fuchsia-200">TEST MODE — visible only to testers</span>
                                <?php } ?>
                            </div>
                            <p class="text-xs text-slate-500 mb-3">+ 18% GST. One workshop per time slot — a Full Day workshop blocks the whole day. You can also book workshops later from your status page.</p>
                            <?php
                            $byDay = [];
                            foreach ($workshops as $w) { $byDay[$w['workshop_date']][] = $w; }
                            $oldWs = array_map('intval', reg_old_list('workshops'));
                            foreach ($byDay as $date => $list) { ?>
                                <div class="mb-4">
                                    <p class="text-xs font-bold uppercase tracking-wider text-slate-500 mb-2">Day <?= (int)$list[0]['day_no'] ?> • <?= reg_h(date('l, j M Y', strtotime($date))) ?></p>
                                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                                        <?php foreach ($list as $w) { $full = $w['seats_left'] <= 0; $fee = reg_workshop_fee($w, $formType); ?>
                                            <label class="ws-card choice-card card-transition rounded-xl p-3 flex items-start gap-3 <?= $full ? 'opacity-50 cursor-not-allowed' : '' ?>"
                                                   data-id="<?= (int)$w['id'] ?>" data-fee="<?= reg_h($fee) ?>" data-date="<?= reg_h($w['workshop_date']) ?>"
                                                   data-slot="<?= reg_h($w['slot']) ?>" data-name="<?= reg_h($w['workshop_name']) ?>">
                                                <input type="checkbox" name="workshops[]" value="<?= (int)$w['id'] ?>" class="mt-1 w-4 h-4 rounded border-slate-300 text-emerald-600 focus:ring-emerald-600"
                                                       <?= $full ? 'disabled' : '' ?><?= !$full && in_array((int)$w['id'], $oldWs, true) ? ' checked' : '' ?>>
                                                <span class="flex-1 min-w-0">
                                                    <span class="flex items-start justify-between gap-2">
                                                        <span class="font-semibold text-sm text-slate-900 leading-snug"><?= reg_h($w['workshop_name']) ?></span>
                                                        <span class="font-display font-bold text-sm text-slate-900 whitespace-nowrap"><?= reg_h($money($fee)) ?></span>
                                                    </span>
                                                    <span class="mt-1 flex flex-wrap items-center gap-1.5 text-[11px]">
                                                        <span class="px-1.5 py-0.5 rounded <?= $w['slot'] === 'Full Day' ? 'bg-indigo-100 text-indigo-800' : ($w['slot'] === 'Pre Lunch' ? 'bg-sky-100 text-sky-800' : 'bg-amber-100 text-amber-800') ?> font-semibold"><?= reg_h($w['slot']) ?></span>
                                                        <?php if ($full) { ?>
                                                            <span class="px-1.5 py-0.5 rounded bg-rose-100 text-rose-700 font-semibold">Full</span>
                                                        <?php } elseif ($w['seats_left'] <= 10) { ?>
                                                            <span class="px-1.5 py-0.5 rounded bg-rose-50 text-rose-700 font-semibold">Only <?= (int)$w['seats_left'] ?> seats left</span>
                                                        <?php } ?>
                                                        <span class="ws-clash hidden px-1.5 py-0.5 rounded bg-slate-100 text-slate-600 font-medium"></span>
                                                    </span>
                                                </span>
                                            </label>
                                        <?php } ?>
                                    </div>
                                </div>
                            <?php } ?>
                            <p class="field-error">Please review your workshop choice.</p>
                        </div>
                    <?php } ?>

                    <?php if ($couponsOn) { ?>
                        <div class="pt-4 border-t border-slate-100" data-field="coupon">
                            <label for="coupon_code" class="field-label">Have a Promo / Institutional Coupon Code?</label>
                            <div class="flex flex-col sm:flex-row gap-2.5 max-w-md">
                                <div class="relative flex-1">
                                    <i data-lucide="tag" class="w-4 h-4 text-slate-400 absolute left-3.5 top-1/2 -translate-y-1/2"></i>
                                    <input type="text" id="coupon_code" name="coupon_code" maxlength="30" autocomplete="off" placeholder="Enter code"
                                           class="field pl-10 uppercase font-semibold tracking-wider placeholder:normal-case placeholder:font-normal placeholder:tracking-normal">
                                </div>
                                <button type="button" id="verifyCoupon" class="px-5 py-2.5 bg-slate-900 hover:bg-slate-800 text-white text-sm font-semibold rounded-xl transition shrink-0">Verify &amp; Apply</button>
                            </div>
                            <p id="couponStatus" class="text-xs mt-1.5"></p>
                            <input type="hidden" id="coupon_fixed_price" value="0">
                            <input type="hidden" id="coupon_verified" value="0">
                        </div>
                    <?php } ?>

                    <!-- Mobile fee breakdown -->
                    <div class="lg:hidden bg-slate-50 rounded-xl p-4 border border-slate-200 space-y-2.5">
                        <h3 class="text-xs font-bold uppercase tracking-wider text-slate-500">Fee Breakdown (<?= reg_h($meta['currency']) ?>)</h3>
                        <div class="js-summary"></div>
                    </div>

                    <div class="pt-4 border-t border-slate-100" data-field="termsCheck">
                        <label class="flex items-start gap-3 cursor-pointer select-none">
                            <input type="checkbox" id="termsCheck" name="termsCheck" value="1" class="mt-1 w-4 h-4 rounded border-slate-300 text-emerald-600 focus:ring-emerald-600">
                            <span class="text-xs sm:text-sm text-slate-600 leading-relaxed">
                                I confirm that I have read and understood the
                                <button type="button" onclick="IRIA.policy('terms')" class="text-emerald-700 font-semibold underline hover:text-emerald-800">Terms and Conditions</button>,
                                <button type="button" onclick="IRIA.policy('privacy')" class="text-emerald-700 font-semibold underline hover:text-emerald-800">Privacy Policy</button> and the
                                <button type="button" onclick="IRIA.policy('refund')" class="text-emerald-700 font-semibold underline hover:text-emerald-800">Refund and Cancellation Policy</button>,
                                and I consent to the use of my information for conference administration and communication.
                            </span>
                        </label>
                        <p class="field-error">Please accept the terms to continue.</p>
                    </div>

                    <?php if (!$showWorkshops) { ?>
                        <div class="rounded-xl bg-sky-50 border border-sky-200 px-4 py-3 text-xs text-sky-900 flex items-start gap-2">
                            <i data-lucide="calendar-clock" class="w-4 h-4 shrink-0 mt-0.5"></i>
                            <span><strong>Workshops:</strong> workshop registration is not open yet. Registered delegates can book workshops later, once it opens.</span>
                        </div>
                    <?php } ?>

                    <div class="pt-2">
                        <button type="submit" id="submitBtn"
                                class="w-full py-4 px-6 bg-gradient-to-r from-emerald-700 to-emerald-600 hover:from-emerald-800 hover:to-emerald-700 active:scale-[0.995] text-white font-display font-bold text-base rounded-xl shadow-lg shadow-emerald-900/15 transition flex items-center justify-center gap-2.5 disabled:opacity-60">
                            <i data-lucide="lock" class="w-4 h-4"></i>
                            <span>Register &amp; Proceed to Payment</span>
                            <i data-lucide="arrow-right" class="w-4 h-4"></i>
                        </button>
                        <p class="text-center text-[11px] text-slate-400 mt-2.5 flex items-center justify-center gap-1.5">
                            <i data-lucide="shield-check" class="w-3.5 h-3.5 text-emerald-600"></i>
                            Secure payment by Razorpay • Instant receipt &amp; confirmation email
                        </p>
                    </div>
                </div>
            </section>
        </div>

        <!-- ============================ RIGHT ============================ -->
        <aside class="lg:col-span-4 space-y-6 lg:sticky lg:top-20">
            <!-- Fare summary -->
            <div class="hidden lg:block bg-white rounded-2xl border border-slate-200/90 shadow-sm overflow-hidden">
                <div class="px-5 py-4 bg-slate-900 text-white flex items-center justify-between">
                    <div class="flex items-center gap-2">
                        <i data-lucide="receipt" class="w-4 h-4 text-amber-400"></i>
                        <h3 class="font-display font-bold text-sm">Registration Fare Summary</h3>
                    </div>
                    <span class="text-[11px] font-bold px-2 py-0.5 rounded bg-white/15 text-amber-300"><?= $isUsd ? 'USD ($)' : 'INR (₹)' ?></span>
                </div>
                <div class="p-5 js-summary"></div>
            </div>

            <div class="rounded-2xl border border-slate-200 bg-white p-4 text-xs text-slate-600 flex items-start gap-3">
                <i data-lucide="headset" class="w-5 h-5 text-emerald-700 shrink-0"></i>
                <div>
                    <p class="font-semibold text-slate-800">Need help?</p>
                    <p><a class="text-emerald-700 font-semibold" href="mailto:<?= reg_h(HELPDESK_EMAIL) ?>"><?= reg_h(HELPDESK_EMAIL) ?></a> • <?= reg_h(HELPDESK_PHONE) ?></p>
                    <p class="mt-1">Already registered? <a class="text-emerald-700 font-semibold" href="check-registration-status.php">Check your status</a></p>
                </div>
            </div>
        </aside>
    </form>
</main>

<?php
$pageScripts = '<script type="application/json" id="regConfig">'
    . json_encode($jsConfig, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE)
    . '</script>' . "\n"
    . '<script src="./assets/js/registration-form.js?v=4.1"></script>';
include __DIR__ . '/../footer.php';
