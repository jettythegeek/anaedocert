<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/Bootstrap.php';
\App\Auth::requireAdmin();

$pageTitle = $pageTitle ?? 'Admin Portal';
$activeNav = $activeNav ?? 'dashboard';
$adminUser = \App\Auth::user();
$flashes = get_flashes();

$navItems = [
    [
        'key' => 'dashboard',
        'label' => 'Dashboard',
        'href' => 'index.php',
        'icon' => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/>',
    ],
    [
        'key' => 'issue',
        'label' => 'Issue Single',
        'href' => 'issue.php',
        'icon' => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 4v16m8-8H4"/>',
    ],
    [
        'key' => 'bulk',
        'label' => 'Bulk Excel Upload',
        'href' => 'bulk-upload.php',
        'icon' => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12"/>',
    ],
    [
        'key' => 'certificates',
        'label' => 'Certificates',
        'href' => 'certificates.php',
        'icon' => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M9 12l2 2 4-4M7.835 4.697a3.42 3.42 0 001.946-.806 3.42 3.42 0 014.438 0 3.42 3.42 0 001.946.806 3.42 3.42 0 013.138 3.138 3.42 3.42 0 00.806 1.946 3.42 3.42 0 010 4.438 3.42 3.42 0 00-.806 1.946 3.42 3.42 0 01-3.138 3.138 3.42 3.42 0 00-1.946.806 3.42 3.42 0 01-4.438 0 3.42 3.42 0 00-1.946-.806 3.42 3.42 0 01-3.138-3.138 3.42 3.42 0 00-.806-1.946 3.42 3.42 0 010-4.438 3.42 3.42 0 00.806-1.946 3.42 3.42 0 013.138-3.138z"/>',
    ],
    [
        'key' => 'cohorts',
        'label' => 'Cohorts',
        'href' => 'cohorts.php',
        'icon' => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"/>',
    ],
    [
        'key' => 'courses',
        'label' => 'Courses',
        'href' => 'courses.php',
        'icon' => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253"/>',
    ],
    [
        'key' => 'centers',
        'label' => 'Study Centers',
        'href' => 'study-centers.php',
        'icon' => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/>',
    ],
    [
        'key' => 'settings',
        'label' => 'Settings',
        'href' => 'settings.php',
        'icon' => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>',
    ],
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle) ?> — GLAD Academy Admin</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@400;500;600;700;800&family=Playfair+Display:wght@600;700&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    colors: {
                        navy: '#1f1f8a',
                        'navy-deep': '#1a237e',
                        'navy-dark': '#16166b',
                        solar: '#f26a2e',
                        'solar-deep': '#e0561c',
                        gold: '#f2b705',
                        'gold-bright': '#ffe800',
                        cream: '#fcfbf7',
                    },
                    fontFamily: {
                        sans: ['Montserrat', 'ui-sans-serif', 'system-ui', 'sans-serif'],
                        serif: ['Playfair Display', 'Georgia', 'serif'],
                    }
                }
            }
        }
    </script>
    <link rel="stylesheet" href="../assets/css/app.css">
    <style>
        .tri-stripe-right {
            background: linear-gradient(180deg, #f26a2e 0%, #f26a2e 33.3%, #ffe800 33.3%, #ffe800 66.6%, #f26a2e 66.6%, #f26a2e 100%);
        }
    </style>
</head>
<body class="bg-cream text-slate-800 font-sans antialiased min-h-screen">
<div class="min-h-screen flex">
    <!-- Mobile backdrop -->
    <div id="sidebar-backdrop" class="fixed inset-0 bg-slate-900/60 backdrop-blur-xs z-30 hidden lg:hidden" aria-hidden="true"></div>

    <!-- Left Sidebar -->
    <aside id="admin-sidebar" class="fixed inset-y-0 left-0 z-40 w-64 bg-navy text-white flex flex-col transform -translate-x-full transition-transform duration-200 ease-out lg:translate-x-0 lg:static lg:inset-auto lg:shrink-0 shadow-xl relative">
        <!-- Tri-stripe accent edge -->
        <div class="hidden sm:block absolute inset-y-0 right-0 w-1.5 tri-stripe-right opacity-95 pointer-events-none"></div>

        <!-- Brand Header -->
        <div class="px-5 py-5 border-b border-white/15 flex items-center justify-between gap-3 bg-navy-dark/60">
            <a href="index.php" class="flex items-center gap-3 min-w-0">
                <img src="../assets/img/logo_round.png" alt="GLAD Academy Logo" class="w-11 h-11 rounded-full bg-white p-0.5 object-contain shadow ring-2 ring-gold-bright/70 shrink-0">
                <div class="min-w-0">
                    <div class="font-serif font-bold text-sm tracking-wide text-white truncate">GLAD ACADEMY</div>
                    <div class="text-[11px] font-medium text-gold-bright/90 tracking-wider uppercase truncate">Certificate Portal</div>
                </div>
            </a>
            <button type="button" id="sidebar-close-btn" class="lg:hidden p-1.5 rounded-lg text-white/80 hover:text-white hover:bg-white/10" aria-label="Close navigation">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
        </div>

        <!-- Nav Links -->
        <nav class="flex-1 overflow-y-auto px-3 py-4 space-y-1" aria-label="Admin Navigation">
            <?php foreach ($navItems as $item):
                $isActive = ($activeNav === $item['key']);
                $linkClass = $isActive
                    ? 'bg-white/15 text-white shadow-sm ring-1 ring-gold/50 font-semibold'
                    : 'text-indigo-100/85 hover:bg-white/10 hover:text-white font-medium';
                $iconClass = $isActive ? 'text-gold-bright' : 'text-indigo-200/80 group-hover:text-gold-bright';
            ?>
                <a href="<?= e($item['href']) ?>" class="group flex items-center gap-3 px-3.5 py-2.5 rounded-xl text-sm transition-colors <?= $linkClass ?>">
                    <svg class="w-5 h-5 shrink-0 transition-colors <?= $iconClass ?>" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <?= $item['icon'] ?>
                    </svg>
                    <span class="truncate"><?= e($item['label']) ?></span>
                </a>
            <?php endforeach; ?>
        </nav>

        <!-- Bottom Links -->
        <div class="p-3 border-t border-white/15 bg-navy-dark/40 space-y-1">
            <a href="../index.php" target="_blank" rel="noopener noreferrer" class="flex items-center justify-between gap-2 px-3.5 py-2.5 rounded-xl text-xs font-medium text-indigo-100 hover:bg-white/10 hover:text-white transition-colors">
                <span class="flex items-center gap-2.5">
                    <svg class="w-4 h-4 text-gold-bright shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M21 12a9 9 0 01-9 9m9-9a9 9 0 00-9-9m9 9H3m9 9a9 9 0 01-9-9m9 9c1.657 0 3-4.03 3-9s-1.343-9-3-9m0 18c-1.657 0-3-4.03-3-9s1.343-9 3-9m-9 9a9 9 0 019-9"/></svg>
                    Public Verification Portal
                </span>
                <svg class="w-3.5 h-3.5 opacity-75 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"/></svg>
            </a>
            <a href="logout.php" class="flex items-center gap-2.5 px-3.5 py-2.5 rounded-xl text-xs font-medium text-orange-200 hover:bg-solar/20 hover:text-white transition-colors">
                <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/></svg>
                Logout
            </a>
        </div>
    </aside>

    <!-- Main Content Column -->
    <div class="flex-1 flex flex-col min-w-0">
        <!-- Top Header Bar -->
        <header class="sticky top-0 z-20 bg-white/95 backdrop-blur border-b border-slate-200/80 shadow-xs">
            <div class="px-4 sm:px-6 lg:px-8 h-16 flex items-center justify-between gap-4">
                <div class="flex items-center gap-3 min-w-0">
                    <button type="button" id="sidebar-open-btn" class="lg:hidden p-2 -ml-2 rounded-lg text-navy hover:bg-slate-100" aria-label="Open navigation">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/></svg>
                    </button>
                    <h1 class="font-serif text-xl sm:text-2xl font-bold text-navy-deep truncate"><?= e($pageTitle) ?></h1>
                </div>

                <div class="flex items-center gap-2 sm:gap-3 shrink-0">
                    <a href="issue.php" class="inline-flex items-center gap-1.5 px-3 py-2 rounded-lg bg-solar hover:bg-solar-deep text-white text-xs sm:text-sm font-semibold shadow-xs transition-colors">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M12 4v16m8-8H4"/></svg>
                        <span class="hidden sm:inline">Issue Single</span>
                        <span class="sm:hidden">Issue</span>
                    </a>
                    <a href="bulk-upload.php" class="inline-flex items-center gap-1.5 px-3 py-2 rounded-lg bg-navy hover:bg-navy-deep text-white text-xs sm:text-sm font-semibold shadow-xs transition-colors">
                        <svg class="w-4 h-4 text-gold-bright" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12"/></svg>
                        <span class="hidden sm:inline">Bulk Upload</span>
                        <span class="sm:hidden">Bulk</span>
                    </a>
                    <div class="hidden md:flex items-center gap-2 pl-3 ml-1 border-l border-slate-200">
                        <div class="w-8 h-8 rounded-full bg-navy/10 text-navy font-bold text-xs flex items-center justify-center uppercase">
                            <?= e(substr((string) ($adminUser['name'] ?? 'A'), 0, 2)) ?>
                        </div>
                        <div class="text-left leading-tight">
                            <div class="text-xs font-semibold text-slate-800"><?= e($adminUser['name'] ?? 'Administrator') ?></div>
                            <div class="text-[11px] text-slate-500">Admin</div>
                        </div>
                    </div>
                </div>
            </div>
        </header>

        <!-- Page Body -->
        <main class="flex-1 p-4 sm:p-6 lg:p-8 max-w-7xl w-full mx-auto">
            <?php if ($flashes !== []): ?>
                <div class="space-y-3 mb-6" id="flash-container">
                    <?php foreach ($flashes as $flash):
                        $type = $flash['type'] ?? 'info';
                        $styles = match ($type) {
                            'success' => 'bg-emerald-50 border-emerald-200 text-emerald-900',
                            'error'   => 'bg-red-50 border-red-200 text-red-900',
                            'warning' => 'bg-amber-50 border-amber-200 text-amber-900',
                            default   => 'bg-indigo-50 border-indigo-200 text-navy-deep',
                        };
                        $badgeColor = match ($type) {
                            'success' => 'text-emerald-600',
                            'error'   => 'text-red-600',
                            'warning' => 'text-amber-600',
                            default   => 'text-navy',
                        };
                    ?>
                        <div class="flash-banner flex items-start justify-between gap-3 px-4 py-3 rounded-xl border shadow-xs <?= $styles ?>" role="alert">
                            <div class="flex items-start gap-2.5 text-sm font-medium">
                                <svg class="w-5 h-5 shrink-0 mt-0.5 <?= $badgeColor ?>" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <?php if ($type === 'success'): ?>
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>
                                    <?php elseif ($type === 'error'): ?>
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                                    <?php elseif ($type === 'warning'): ?>
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/>
                                    <?php else: ?>
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                                    <?php endif; ?>
                                </svg>
                                <span><?= e($flash['message'] ?? '') ?></span>
                            </div>
                            <button type="button" class="flash-dismiss p-1 rounded-lg opacity-70 hover:opacity-100 transition-opacity" aria-label="Dismiss alert">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                            </button>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
