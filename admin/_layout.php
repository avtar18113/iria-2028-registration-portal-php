<?php

/**
 * admin/_layout.php — page frame for the admin portal.
 *   adm_page_start('Dashboard', 'dashboard');  ...page...  adm_page_end();
 */

function adm_page_start(string $title, string $active = ''): void
{
    $u   = adm_user();
    $css = '../assets/css/tailwind.css?v=' . @filemtime(__DIR__ . '/../assets/css/tailwind.css');
    $nav = [
        ['dashboard',     'index.php',         'layout-dashboard', 'Dashboard',            'view'],
        ['registrations', 'registrations.php', 'users',            'Registrations',        'view'],
        ['offline',       'offline.php',       'clipboard-plus',   'Offline Registration', 'offline'],
        ['users',         'users.php',         'shield-check',     'Admin Users',          'users'],
        ['activity',      'activity.php',      'history',          'Activity Log',         'activity'],
    ];
?>
    <!DOCTYPE html>
    <html lang="en">

    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <meta name="robots" content="noindex, nofollow">
        <title><?= adm_h($title) ?> · <?= adm_h(CONF_NAME) ?> Admin</title>
        <link rel="preconnect" href="https://fonts.googleapis.com">
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
        <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@600;700&family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
        <link rel="stylesheet" href="<?= adm_h($css) ?>">
        <link rel="stylesheet" href="../assets/css/style.css">
        <style>
            .adm-table th {
                font-size: 11px;
                text-transform: uppercase;
                letter-spacing: .04em;
                color: #5a6b85;
                font-weight: 700;
                text-align: left;
                padding: .6rem .75rem;
                background: #fbf6ee;
                border-bottom: 1px solid #f0e3cc;
                white-space: nowrap;
            }

            .adm-table td {
                padding: .6rem .75rem;
                border-bottom: 1px solid #f4ebdc;
                font-size: 13px;
                vertical-align: top;
            }

            .adm-table tbody tr:hover td {
                background: #fffcf7;
            }

            .adm-input {
                width: 100%;
                border: 1px solid #e2d2b6;
                border-radius: .6rem;
                padding: .5rem .7rem;
                font-size: 13px;
                background: #fff;
                color: #0f2a4d;
            }

            .adm-input:focus {
                outline: none;
                border-color: #0a8e9c;
                box-shadow: 0 0 0 3px rgba(10, 142, 156, .15);
            }

            .adm-label {
                display: block;
                font-size: 11px;
                font-weight: 700;
                color: #45577a;
                margin-bottom: .3rem;
                text-transform: uppercase;
                letter-spacing: .03em;
            }

            .adm-btn {
                display: inline-flex;
                align-items: center;
                gap: .4rem;
                padding: .5rem 1rem;
                border-radius: .6rem;
                font-size: 13px;
                font-weight: 600;
                transition: all .15s;
            }

            @media print {
                .adm-noprint {
                    display: none !important;
                }
            }
        </style>
    </head>

    <body class="bg-slate-50 text-slate-800 font-sans min-h-screen">
        <div class="flex min-h-screen">
            <?php if ($u) { ?>
                <aside id="admSide" class="adm-noprint fixed lg:sticky top-0 left-0 z-40 h-screen w-64 shrink-0 bg-slate-900 text-white flex flex-col -translate-x-full lg:translate-x-0 transition-transform">
                    <div class="px-5 py-5 border-b border-white/10 flex items-center gap-3">
                        <img src="<?= adm_h(defined('CONF_LOGO_URL') ? CONF_LOGO_URL : '') ?>" alt="" class="w-10 h-10 rounded-full bg-white p-0.5" onerror="this.style.display='none'">
                        <div>
                            <div class="font-display font-bold leading-tight"><?= adm_h(CONF_NAME) ?></div>
                            <div class="text-[11px] text-amber-300 font-semibold uppercase tracking-wider">Admin Portal</div>
                        </div>
                    </div>
                    <nav class="flex-1 px-3 py-4 space-y-1 overflow-y-auto">
                        <?php foreach ($nav as [$key, $href, $icon, $label, $perm]) {
                            if (!adm_can($perm)) {
                                continue;
                            }
                            $on = $key === $active; ?>
                            <a href="<?= $href ?>" class="flex items-center gap-3 px-3 py-2.5 rounded-lg text-sm font-medium <?= $on ? 'bg-white/15 text-white' : 'text-slate-300 hover:bg-white/10 hover:text-white' ?>">
                                <i data-lucide="<?= $icon ?>" class="w-4 h-4"></i><?= $label ?>
                            </a>
                        <?php } ?>
                    </nav>
                    <div class="px-3 py-4 border-t border-white/10 space-y-1">
                        <a href="change-password.php" class="flex items-center gap-3 px-3 py-2 rounded-lg text-sm text-slate-300 hover:bg-white/10 hover:text-white"><i data-lucide="key-round" class="w-4 h-4"></i>Change Password</a>
                        <a href="logout.php?csrf=<?= adm_h(adm_csrf_token()) ?>" class="flex items-center gap-3 px-3 py-2 rounded-lg text-sm text-slate-300 hover:bg-white/10 hover:text-white"><i data-lucide="log-out" class="w-4 h-4"></i>Logout</a>
                    </div>
                </aside>
                <div id="admShade" class="adm-noprint hidden fixed inset-0 bg-black/40 z-30 lg:hidden" onclick="admMenu(false)"></div>
            <?php } ?>

            <div class="flex-1 min-w-0 flex flex-col">
                <?php if ($u) { ?>
                    <header class="adm-noprint sticky top-0 z-20 bg-white/95 backdrop-blur border-b border-slate-200">
                        <div class="brand-bar h-1"></div>
                        <div class="px-4 sm:px-6 py-3 flex items-center gap-3">
                            <button type="button" class="lg:hidden p-2 -ml-2 rounded-lg hover:bg-slate-100" onclick="admMenu(true)" aria-label="Menu"><i data-lucide="menu" class="w-5 h-5"></i></button>
                            <h1 class="font-display text-lg sm:text-xl font-bold text-slate-900 truncate"><?= adm_h($title) ?></h1>
                            <div class="ml-auto flex items-center gap-3">
                                <div class="text-right hidden sm:block">
                                    <div class="text-sm font-semibold text-slate-800 leading-tight"><?= adm_h($u['name']) ?></div>
                                    <div class="text-[11px] text-slate-500"><?= adm_h($u['email']) ?></div>
                                </div>
                                <span class="px-2 py-1 rounded-md text-[11px] font-bold uppercase tracking-wider <?= $u['role'] === 'admin' ? 'bg-slate-900 text-amber-300' : 'bg-emerald-100 text-emerald-800' ?>"><?= adm_h($u['role']) ?></span>
                            </div>
                        </div>
                    </header>
                <?php } ?>
                <main class="flex-1 px-4 sm:px-6 py-6 space-y-5">
                    <?php foreach (adm_take_flash() as $f) {
                        $c = [
                            'success' => 'bg-emerald-50 border-emerald-200 text-emerald-800',
                            'danger' => 'bg-rose-50 border-rose-200 text-rose-800',
                            'warning' => 'bg-amber-50 border-amber-200 text-amber-900',
                            'info' => 'bg-slate-100 border-slate-200 text-slate-700'
                        ][$f['type']] ?? 'bg-slate-100 border-slate-200'; ?>
                        <div class="adm-noprint border rounded-xl px-4 py-3 text-sm font-medium <?= $c ?>"><?= adm_h($f['message']) ?></div>
                    <?php } ?>
                <?php
            }

            function adm_page_end(string $scripts = ''): void
            {
                ?>
                </main>
                <footer class="adm-noprint px-6 py-4 text-[11px] text-slate-400"><?= adm_h(CONF_NAME) ?> · <?= adm_h(CONF_EDITION) ?> · Registration Admin</footer>
            </div>
        </div>
        <script src="../assets/js/lucide.min.js"></script>
        <script>
            function admMenu(open) {
                var s = document.getElementById('admSide'),
                    sh = document.getElementById('admShade');
                if (!s) {
                    return;
                }
                s.classList.toggle('-translate-x-full', !open);
                sh.classList.toggle('hidden', !open);
            }
            if (window.lucide) {
                lucide.createIcons();
            }
            document.querySelectorAll('form[data-confirm]').forEach(function(f) {
                f.addEventListener('submit', function(e) {
                    if (!confirm(f.getAttribute('data-confirm'))) {
                        e.preventDefault();
                    }
                });
            });
        </script>
        <?= $scripts ?>
    </body>

    </html>
<?php
            }

            /** Small stat card for the dashboard. */
            function adm_card(string $label, string $value, string $icon, string $sub = '', string $tone = 'royal'): string
            {
                $tones = [
                    'royal'  => 'bg-slate-900 text-white',
                    'teal'   => 'bg-emerald-600 text-white',
                    'saffron' => 'bg-amber-500 text-white',
                    'plain'  => 'bg-white text-slate-900 border border-slate-200',
                ];
                $iconBg = $tone === 'plain' ? 'bg-slate-100 text-slate-700' : 'bg-white/15 text-white';
                $subC   = $tone === 'plain' ? 'text-slate-500' : 'text-white/75';
                return '<div class="rounded-2xl p-4 shadow-sm ' . ($tones[$tone] ?? $tones['plain']) . '">'
                    . '<div class="flex items-start justify-between gap-3"><div class="text-[11px] font-bold uppercase tracking-wider ' . $subC . '">' . adm_h($label) . '</div>'
                    . '<span class="w-8 h-8 rounded-lg flex items-center justify-center ' . $iconBg . '"><i data-lucide="' . adm_h($icon) . '" class="w-4 h-4"></i></span></div>'
                    . '<div class="font-display text-2xl font-bold mt-1">' . $value . '</div>'
                    . ($sub !== '' ? '<div class="text-xs mt-1 ' . $subC . '">' . $sub . '</div>' : '')
                    . '</div>';
            }
