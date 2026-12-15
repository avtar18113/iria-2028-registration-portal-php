<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/slab.php';

$__base      = rtrim($regPath, '/');
$__title     = isset($pageTitle) ? $pageTitle . ' | ' . CONF_NAME : CONF_NAME . ' — Registration';
$__heroTitle = $heroTitle ?? 'Delegate Registration';
$__compact   = !empty($heroCompact);
$__slab      = reg_find_slab($REG_SLABS, date('Y-m-d'));
$__h = function ($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); };
?>
<!DOCTYPE html>
<html lang="en" class="scroll-smooth">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $__h($__title) ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@500;600;700;800&family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
<?php if (defined('TAILWIND_CDN') && TAILWIND_CDN) { ?>
    <!-- Design mode: Tailwind compiles in the browser (do not use on the live site) -->
    <script src="https://cdn.tailwindcss.com?plugins=forms"></script>
    <script>
        tailwind.config = { theme: { extend: {
            colors: {
                emerald: { 50: '#e8f8fa', 100: '#c9eef2', 200: '#98dee6', 300: '#5ccad6', 400: '#12b5c5', 500: '#0e9fae', 600: '#0a8e9c', 700: '#0a7480', 800: '#0c5d67', 900: '#0d4d55', 950: '#053238' },
                amber:   { 50: '#fff6ea', 100: '#ffe9cc', 200: '#ffd199', 300: '#fcb75c', 400: '#f9a43a', 500: '#f7941d', 600: '#e07a0c', 700: '#b95e0b', 800: '#934a10', 900: '#783e11', 950: '#452005' },
                slate:   { 50: '#fff9f1', 100: '#f8f1e6', 200: '#f0e3cc', 300: '#e2d2b6', 400: '#8a98ae', 500: '#5a6b85', 600: '#45577a', 700: '#2b4166', 800: '#0f2a4d', 900: '#072f6b', 950: '#06265a' },
                gold: { DEFAULT: '#f7941d', 100: '#ffe7a3', 600: '#e07a0c' },
                navy: { DEFAULT: '#0b4fa2', dark: '#06265a', deep: '#072f6b', hero: '#0b4fa2' },
                royal: { DEFAULT: '#0b4fa2', deep: '#072f6b' },
                turquoise: { DEFAULT: '#12b5c5', deep: '#0a8e9c' },
                saffron: '#f7941d',
                magenta: '#d81b60',
                ivory: '#fff9f1'
            },
            fontFamily: { sans: ['Poppins', 'Montserrat', 'system-ui', 'sans-serif'], display: ['"Playfair Display"', 'Lora', 'Georgia', 'serif'] }
        } } };
    </script>
<?php } else { ?>
    <link rel="stylesheet" href="<?= $__h($__base) ?>/assets/css/tailwind.css?v=<?= @filemtime(__DIR__ . '/assets/css/tailwind.css') ?: 1 ?>">
<?php } ?>
    <script src="<?= $__h($__base) ?>/assets/js/lucide.min.js"></script>
    <link rel="stylesheet" href="<?= $__h($__base) ?>/assets/css/style.css?v=<?= @filemtime(__DIR__ . '/assets/css/style.css') ?: 1 ?>">
</head>
<body class="bg-slate-50 text-slate-800 antialiased selection:bg-emerald-100 selection:text-emerald-900 <?= $__h($bodyClass ?? '') ?>">

<div id="toast-container" class="fixed top-5 right-5 z-[60] flex flex-col gap-3 max-w-sm w-full pointer-events-none px-4 sm:px-0"></div>

<header class="hero-pattern text-white relative overflow-hidden no-print">
    <div class="brand-bar absolute bottom-0 inset-x-0 h-1"></div>
    <div class="absolute -top-24 -right-24 w-96 h-96 rounded-full bg-amber-500/10 blur-3xl pointer-events-none"></div>
    <div class="absolute -bottom-24 -left-24 w-80 h-80 rounded-full bg-emerald-400/10 blur-3xl pointer-events-none"></div>

    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 <?= $__compact ? 'py-4' : 'py-6 sm:py-8' ?> relative z-10">
        <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-6">
            <a href="<?= $__h($__base) ?>/index.php" class="flex flex-col sm:flex-row items-start sm:items-center gap-5">
                <!-- Conference logo -->
                <div class="bg-white rounded-full p-1.5 shadow-xl ring-4 ring-white/15 shrink-0">
                    <img src="<?= $__h(CONF_LOGO_URL) ?>" alt="<?= $__h(CONF_NAME) ?> logo"
                         class="<?= $__compact ? 'w-14 h-14' : 'w-20 h-20 sm:w-24 sm:h-24' ?> rounded-full object-contain"
                         onerror="this.parentNode.style.display='none'">
                </div>

                <div>
                    <?php if (!$__compact) { ?>
                        <div class="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-white/10 backdrop-blur-md border border-white/20 text-gold text-xs font-bold tracking-[.18em] uppercase mb-2">
                            <i data-lucide="sparkles" class="w-3.5 h-3.5"></i>
                            <span><?= $__h(CONF_EDITION) ?></span>
                        </div>
                    <?php } ?>
                    <h1 class="font-display <?= $__compact ? 'text-xl sm:text-2xl' : 'text-2xl sm:text-3xl lg:text-4xl' ?> font-extrabold tracking-tight text-white">
                        <?= $__h(CONF_NAME) ?>
                        <span class="text-gold font-semibold block sm:inline <?= $__compact ? 'text-base sm:text-lg' : 'text-lg sm:text-2xl lg:text-3xl' ?>"><?= $__h($__heroTitle) ?></span>
                    </h1>
                    <p class="text-emerald-100 text-xs sm:text-sm mt-1 font-medium"><?= $__h(CONF_ORG) ?> • <?= $__h(CONF_CITY_TAG) ?></p>
                </div>
            </a>

            <div class="flex flex-col sm:flex-row lg:flex-col xl:flex-row items-start sm:items-center gap-3 bg-white/10 backdrop-blur-md border border-white/15 rounded-2xl p-4">
                <div class="flex items-center gap-3 pr-2">
                    <div class="w-10 h-10 rounded-xl bg-amber-500/20 border border-amber-400/30 flex items-center justify-center text-amber-300 shrink-0">
                        <i data-lucide="calendar-days" class="w-5 h-5"></i>
                    </div>
                    <div>
                        <p class="text-xs text-emerald-200 font-medium"><?= $__h(CONF_DATES) ?></p>
                        <p class="text-sm font-bold text-white flex items-center gap-1">
                            <i data-lucide="map-pin" class="w-3.5 h-3.5 text-amber-400"></i>
                            <?= $__h(CONF_VENUE) ?>
                        </p>
                    </div>
                </div>

                <div class="h-px w-full sm:h-9 sm:w-px lg:h-px lg:w-full xl:h-9 xl:w-px bg-white/15"></div>

                <div class="flex items-center justify-between w-full sm:w-auto gap-3">
                    <?php if ($__slab) { ?>
                        <div class="bg-amber-500 text-slate-950 px-3.5 py-2 rounded-xl font-bold text-xs shadow-lg shadow-amber-950/20 flex items-center gap-2">
                            <span class="relative flex h-2 w-2">
                                <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-slate-900 opacity-75"></span>
                                <span class="relative inline-flex rounded-full h-2 w-2 bg-slate-900"></span>
                            </span>
                            <div>
                                <div class="uppercase tracking-wider text-[10px] opacity-80"><?= $__h($__slab['name']) ?> Tariff</div>
                                <div>Ends <?= $__h(date('jS M Y', strtotime($__slab['to']))) ?></div>
                            </div>
                        </div>
                    <?php } else { ?>
                        <div class="bg-rose-600 text-white px-3.5 py-2 rounded-xl font-bold text-xs">Registration Closed</div>
                    <?php } ?>

                    <button type="button" onclick="IRIA.toggleNotice()" id="notice-toggle-btn" aria-expanded="false"
                            class="p-2.5 rounded-xl bg-white/10 hover:bg-white/20 border border-white/20 text-white transition flex items-center gap-1.5 text-xs font-medium"
                            title="Important notice & helpdesk">
                        <i data-lucide="info" class="w-4 h-4 text-amber-300"></i>
                        <span class="hidden sm:inline">Guidelines</span>
                    </button>
                </div>
            </div>
        </div>

        <div id="directive-drawer" class="hidden mt-4 bg-amber-50/95 text-slate-800 rounded-xl p-4 border border-amber-200 shadow-lg text-xs sm:text-sm">
            <div class="flex flex-col md:flex-row md:items-center justify-between gap-3">
                <div class="flex items-start gap-2.5">
                    <i data-lucide="alert-circle" class="w-5 h-5 text-amber-600 shrink-0 mt-0.5"></i>
                    <div class="space-y-1">
                        <p class="font-semibold text-slate-900">*Note: As per directive received from MHA, citizens or nationals of Sudan, Afghanistan, Pakistan and Iraq will not be able to attend the conference. Also any person of Pakistan origin will not be able to attend the conference.</p>
                        <p class="text-slate-600">Please provide a valid email &amp; mobile (WhatsApp) number — all conference correspondence is sent by email, SMS and WhatsApp.</p>
                    </div>
                </div>
                <div class="flex flex-wrap items-center gap-3 shrink-0 bg-white px-3.5 py-2.5 rounded-lg border border-amber-200/80">
                    <a href="mailto:<?= $__h(HELPDESK_EMAIL) ?>" class="inline-flex items-center gap-1.5 text-emerald-700 hover:text-emerald-800 font-semibold">
                        <i data-lucide="mail" class="w-4 h-4"></i><?= $__h(HELPDESK_EMAIL) ?>
                    </a>
                    <span class="text-slate-300">|</span>
                    <a href="tel:<?= $__h(preg_replace('/\s+/', '', HELPDESK_PHONE)) ?>" class="inline-flex items-center gap-1.5 text-emerald-700 hover:text-emerald-800 font-semibold">
                        <i data-lucide="phone" class="w-4 h-4"></i><?= $__h(HELPDESK_PHONE) ?>
                    </a>
                </div>
            </div>
        </div>
    </div>
</header>
