<?php

declare(strict_types=1);

require_once __DIR__ . '/src/Bootstrap.php';

use App\CertificateNumberService;
use App\CertificateRepository;
use App\Settings;

$settings = [];
try {
    $settings = Settings::all();
} catch (\Throwable) {
    $settings = [];
}

$academyName = ($settings['academy_name'] ?? '') !== '' ? $settings['academy_name'] : 'GLAD SOLAR & CCTV ACADEMY';
$academySubtitle = ($settings['academy_subtitle'] ?? '') !== '' ? $settings['academy_subtitle'] : 'A Vocational Arm of ANAEDO UNIVERSAL SOLUTIONS LTD.';
$academyAddress = ($settings['academy_address'] ?? '') !== '' ? $settings['academy_address'] : 'No. 14 Aba Road by Azikiwe Junction, Umuahia, Abia State';
$academyPhone = ($settings['academy_phone'] ?? '') !== '' ? $settings['academy_phone'] : '08032033756, 08033605520';
$academyWebsite = ($settings['academy_website'] ?? '') !== '' ? $settings['academy_website'] : 'www.anaedogroup.net';
$websiteHref = preg_match('#^https?://#i', $academyWebsite) ? $academyWebsite : 'https://' . $academyWebsite;

$basePrefix = rtrim(base_url(), '/') . '/';

$rawQueryCert = trim((string) ($_GET['cert'] ?? ''));
if (str_contains($rawQueryCert, '%')) {
    $rawQueryCert = rawurldecode($rawQueryCert);
}
$initialCertInput = CertificateNumberService::normalize($rawQueryCert);
$initialResult = null;

if ($initialCertInput !== '') {
    $rawMethod = strtolower(trim((string) ($_GET['method'] ?? 'manual')));
    $method = in_array($rawMethod, ['manual', 'qr', 'direct'], true) ? $rawMethod : 'manual';

    try {
        $certRow = CertificateRepository::findByNumber($initialCertInput);
        CertificateRepository::logVerification(
            $certRow !== null ? (int) $certRow['id'] : null,
            $rawQueryCert,
            $method,
            $certRow !== null
        );

        if ($certRow === null) {
            $initialResult = [
                'found' => false,
                'status' => 'not_found',
                'queried' => $initialCertInput,
                'message' => 'No certificate matching that number was found in our official registry.',
            ];
        } else {
            $status = (string) ($certRow['status'] ?? 'active');
            $initialResult = [
                'found' => true,
                'status' => $status,
                'certificate' => [
                    'certificate_number' => (string) $certRow['certificate_number'],
                    'student_name' => (string) $certRow['student_name'],
                    'course_name' => (string) $certRow['course_name'],
                    'study_center_name' => (string) $certRow['study_center_name'],
                    'study_center_code' => (string) $certRow['study_center_code'],
                    'training_duration' => (string) $certRow['training_duration'],
                    'award_date' => (string) $certRow['award_date'],
                    'award_date_formatted' => format_award_date((string) $certRow['award_date']),
                    'award_year' => (int) $certRow['award_year'],
                    'cohort_name' => ($certRow['cohort_name'] ?? '') !== '' ? (string) $certRow['cohort_name'] : null,
                    'status' => $status,
                    'revoked_reason' => ($certRow['revoked_reason'] ?? '') !== '' ? (string) $certRow['revoked_reason'] : null,
                    'revoked_at' => ($certRow['revoked_at'] ?? '') !== '' ? (string) $certRow['revoked_at'] : null,
                    'verification_count' => ((int) ($certRow['verification_count'] ?? 0)) + 1,
                    'preview_url' => $status === 'active'
                        ? 'cert-preview.php?cert=' . rawurlencode((string) $certRow['certificate_number']) . '&thumb=1'
                        : null,
                ],
            ];
        }
    } catch (\Throwable) {
        $initialResult = [
            'found' => false,
            'status' => 'error',
            'queried' => $initialCertInput,
            'message' => 'Unable to verify certificate right now. Please try again shortly.',
        ];
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Certificate Verification Portal — <?= e($academyName) ?></title>
    <meta name="description" content="Official Certificate Verification Portal for <?= e($academyName) ?>. Verify graduate certificates instantly by number or QR code.">
    <link rel="icon" type="image/png" href="<?= e($basePrefix . 'assets/img/logo_round.png') ?>">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@400;500;600;700;800&family=Playfair+Display:ital,wght@0,600;0,700;0,800;1,600;1,700&display=swap" rel="stylesheet">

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
                        'cream-soft': '#f5f2e8',
                        'cream-border': '#e5e0d0',
                    },
                    fontFamily: {
                        serif: ['Playfair Display', 'Georgia', 'serif'],
                        sans: ['Montserrat', 'system-ui', 'sans-serif'],
                    },
                },
            },
        };
    </script>
    <link rel="stylesheet" href="<?= e($basePrefix . 'assets/css/app.css') ?>">
</head>
<body class="glad-pattern-bg min-h-screen flex flex-col font-sans text-[#1b2238]">

    <!-- Top Tri-Color Certificate Sash -->
    <div class="glad-tri-stripe" aria-hidden="true"></div>

    <!-- Top Navigation Bar -->
    <header class="bg-navy text-white border-b border-gold/40 shadow-md">
        <div class="max-w-6xl mx-auto px-4 sm:px-6 py-3.5 flex items-center justify-between gap-4">
            <a href="<?= e($basePrefix . 'index.php') ?>" class="flex items-center gap-3.5 group glad-focus rounded-lg">
                <span class="shrink-0 w-12 h-12 sm:w-14 sm:h-14 rounded-full bg-cream p-1 shadow-md ring-2 ring-gold/70 flex items-center justify-center transition-transform group-hover:scale-105">
                    <img src="<?= e($basePrefix . 'assets/img/logo_round.png') ?>" alt="<?= e($academyName) ?> Logo" class="w-full h-full object-contain rounded-full">
                </span>
                <div class="min-w-0">
                    <span class="block font-serif font-extrabold text-sm sm:text-lg tracking-wide text-white leading-tight truncate">
                        <?= e($academyName) ?>
                    </span>
                    <span class="block text-[11px] sm:text-xs font-medium text-gold-bright/95 tracking-wide truncate mt-0.5">
                        <?= e($academySubtitle) ?>
                    </span>
                </div>
            </a>

            <nav aria-label="Portal Navigation" class="shrink-0 flex items-center gap-3">
                <a href="<?= e($basePrefix . 'admin/login.php') ?>" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-semibold text-white/90 hover:text-white bg-navy-dark/70 hover:bg-navy-dark border border-white/20 transition-colors glad-focus">
                    <svg class="w-3.5 h-3.5 text-gold-bright" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z" />
                    </svg>
                    <span>Admin Portal</span>
                </a>
            </nav>
        </div>
    </header>

    <!-- Main Content -->
    <main class="flex-1">
        <!-- Hero & Verification Lookup Section -->
        <section class="pt-10 pb-8 sm:pt-14 sm:pb-10 px-4 sm:px-6">
            <div class="max-w-4xl mx-auto text-center">
                <div class="inline-flex items-center gap-2 px-3.5 py-1 rounded-full bg-cream-soft border border-gold/50 text-navy text-[11px] font-bold uppercase tracking-[0.18em] mb-4 shadow-sm">
                    <span class="w-2 h-2 rounded-full bg-solar" aria-hidden="true"></span>
                    Official Registry &amp; Verification
                </div>

                <h1 class="font-serif font-extrabold text-3xl sm:text-4xl md:text-[2.65rem] text-navy leading-tight tracking-tight">
                    Certificate Verification Portal
                </h1>

                <p class="mt-3.5 text-sm sm:text-base text-[#444c66] max-w-2xl mx-auto leading-relaxed">
                    Welcome to the official verification portal of <strong class="text-navy font-semibold"><?= e($academyName) ?></strong>. Employers, institutions, and graduates can instantly confirm the authenticity of any issued training certificate.
                </p>

                <div class="glad-divider my-6" aria-hidden="true">
                    <span class="glad-divider-diamond">◆</span>
                </div>
            </div>

            <!-- Verification Lookup Card -->
            <div class="max-w-3xl mx-auto">
                <div class="glad-card p-5 sm:p-8 relative overflow-hidden">
                    <form id="verifyForm" action="<?= e($basePrefix . 'verify.php') ?>" method="get" class="space-y-4" novalidate>
                        <div>
                            <label for="certInput" class="block text-xs sm:text-sm font-bold uppercase tracking-[0.1em] text-navy mb-2">
                                Enter Certificate / Registration Number
                            </label>

                            <div class="flex flex-col md:flex-row gap-3">
                                <div class="relative flex-1">
                                    <input
                                        type="text"
                                        id="certInput"
                                        name="cert"
                                        value="<?= e($initialCertInput) ?>"
                                        placeholder="e.g. GSUM/00019/2026"
                                        autocomplete="off"
                                        spellcheck="false"
                                        aria-describedby="certFormatHint"
                                        class="w-full h-12 sm:h-13 pl-4 pr-10 rounded-xl border-2 border-cream-border bg-cream focus:bg-white focus:border-navy focus:ring-4 focus:ring-navy/10 outline-none text-sm sm:text-base font-bold uppercase tracking-wider text-navy placeholder:font-medium placeholder:normal-case placeholder:tracking-normal placeholder:text-slate-400 transition-all"
                                    >
                                    <button
                                        type="button"
                                        id="clearCertBtn"
                                        aria-label="Clear certificate number"
                                        class="<?= $initialCertInput !== '' ? '' : 'hidden ' ?>absolute right-2.5 top-1/2 -translate-y-1/2 w-7 h-7 rounded-full text-slate-400 hover:text-navy hover:bg-cream-soft flex items-center justify-center transition-colors glad-focus"
                                    >
                                        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2" aria-hidden="true">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                                        </svg>
                                    </button>
                                </div>

                                <div class="flex flex-col sm:flex-row gap-2.5 shrink-0">
                                    <button
                                        type="submit"
                                        id="verifySubmitBtn"
                                        class="h-12 sm:h-13 px-6 rounded-xl bg-navy hover:bg-navy-deep active:bg-navy-dark text-white font-bold text-sm tracking-wide shadow-sm hover:shadow transition-all inline-flex items-center justify-center gap-2 cursor-pointer glad-focus disabled:opacity-65 disabled:cursor-wait"
                                    >
                                        <svg id="verifyBtnIcon" class="w-4 h-4 text-gold-bright" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.4" aria-hidden="true">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z" />
                                        </svg>
                                        <svg id="verifyBtnSpinner" class="hidden w-4 h-4 animate-spin text-gold-bright" fill="none" viewBox="0 0 24 24" aria-hidden="true">
                                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"></path>
                                        </svg>
                                        <span id="verifyBtnLabel">Verify Certificate</span>
                                    </button>

                                    <button
                                        type="button"
                                        id="openQrModalBtn"
                                        class="h-12 sm:h-13 px-5 rounded-xl bg-solar hover:bg-solar-deep text-white font-bold text-sm tracking-wide shadow-sm hover:shadow transition-all inline-flex items-center justify-center gap-2 cursor-pointer glad-focus"
                                    >
                                        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2" aria-hidden="true">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M3 4a1 1 0 011-1h4a1 1 0 011 1v4a1 1 0 01-1 1H4a1 1 0 01-1-1V4zm12 0a1 1 0 011-1h4a1 1 0 011 1v4a1 1 0 01-1 1h-4a1 1 0 01-1-1V4zM3 16a1 1 0 011-1h4a1 1 0 011 1v4a1 1 0 01-1 1H4a1 1 0 01-1-1v-4zm13 0h2m2 0h1m-5 4h2m2 0h1m-5-2h4m-1-2v4" />
                                        </svg>
                                        <span>Scan QR Code</span>
                                    </button>
                                </div>
                            </div>
                        </div>

                        <p id="certFormatHint" class="text-xs text-[#525b76] flex flex-wrap items-center gap-x-3 gap-y-1 pt-1">
                            <span class="font-semibold text-navy">Accepted study center formats:</span>
                            <span><code class="px-1.5 py-0.5 rounded bg-cream-soft border border-cream-border text-navy font-semibold">GSUM/.../2026</code> Umuahia</span>
                            <span><code class="px-1.5 py-0.5 rounded bg-cream-soft border border-cream-border text-navy font-semibold">GSNNE/.../2026</code> Nnewi</span>
                            <span><code class="px-1.5 py-0.5 rounded bg-cream-soft border border-cream-border text-navy font-semibold">GSOW/.../2026</code> Owerri</span>
                        </p>
                    </form>
                </div>
            </div>
        </section>

        <!-- Dynamic Verification Result Container -->
        <section id="verifyResult" aria-live="polite" class="px-4 sm:px-6 pb-10 <?= $initialResult === null ? 'hidden' : '' ?>">
            <div class="max-w-4xl mx-auto">
                <?php if ($initialResult !== null): ?>
                    <?php if (($initialResult['status'] ?? '') === 'active' && !empty($initialResult['certificate'])):
                        $c = $initialResult['certificate'];
                        $previewFullUrl = $basePrefix . 'cert-preview.php?cert=' . rawurlencode($c['certificate_number']);
                        $previewThumbUrl = $basePrefix . $c['preview_url'];
                    ?>
                        <article class="glad-animate-in bg-white rounded-2xl border border-emerald-200 shadow-lg overflow-hidden">
                            <div class="bg-gradient-to-r from-emerald-700 via-emerald-600 to-teal-700 text-white px-5 sm:px-7 py-4 flex flex-wrap items-center justify-between gap-3">
                                <div class="flex items-center gap-3">
                                    <span class="w-10 h-10 rounded-full bg-white/15 ring-1 ring-white/30 flex items-center justify-center shrink-0">
                                        <svg class="w-6 h-6 text-emerald-100" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.4" aria-hidden="true">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z" />
                                        </svg>
                                    </span>
                                    <div>
                                        <p class="text-[11px] font-bold uppercase tracking-[0.18em] text-emerald-100">Registry Confirmation</p>
                                        <h2 class="text-base sm:text-lg font-extrabold tracking-wide">AUTHENTIC &amp; VERIFIED CERTIFICATE</h2>
                                    </div>
                                </div>
                                <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-white/15 text-xs font-semibold text-white">
                                    Verified <?= e((string) $c['verification_count']) ?> <?= (int) $c['verification_count'] === 1 ? 'time' : 'times' ?>
                                </span>
                            </div>

                            <div class="p-5 sm:p-7 grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
                                <div class="lg:col-span-7 space-y-5">
                                    <div class="pb-4 border-b border-cream-border">
                                        <p class="text-[11px] font-bold uppercase tracking-[0.14em] text-[#525b76]">Awarded To</p>
                                        <p class="mt-1 font-serif font-extrabold text-2xl sm:text-3xl text-solar-deep uppercase tracking-wide leading-snug">
                                            <?= e($c['student_name']) ?>
                                        </p>
                                    </div>

                                    <dl class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-sm">
                                        <div class="p-3.5 rounded-xl bg-cream border border-cream-border">
                                            <dt class="text-[11px] font-bold uppercase tracking-wider text-[#525b76]">Certificate / Reg No</dt>
                                            <dd class="mt-1 font-extrabold text-navy tracking-wider"><?= e($c['certificate_number']) ?></dd>
                                        </div>
                                        <div class="p-3.5 rounded-xl bg-cream border border-cream-border">
                                            <dt class="text-[11px] font-bold uppercase tracking-wider text-[#525b76]">Study Center</dt>
                                            <dd class="mt-1 font-bold text-[#1b2238]">
                                                <?= e($c['study_center_name']) ?>
                                                <span class="text-xs font-semibold text-navy/75">(<?= e($c['study_center_code']) ?>)</span>
                                            </dd>
                                        </div>
                                        <div class="sm:col-span-2 p-3.5 rounded-xl bg-navy text-white">
                                            <dt class="text-[11px] font-bold uppercase tracking-wider text-gold-bright/90">Course Completed</dt>
                                            <dd class="mt-1 font-extrabold text-base tracking-wide text-gold-bright uppercase"><?= e($c['course_name']) ?></dd>
                                        </div>
                                        <div class="p-3.5 rounded-xl bg-cream border border-cream-border">
                                            <dt class="text-[11px] font-bold uppercase tracking-wider text-[#525b76]">Training Duration</dt>
                                            <dd class="mt-1 font-semibold text-[#1b2238] capitalize"><?= e($c['training_duration']) ?></dd>
                                        </div>
                                        <div class="p-3.5 rounded-xl bg-cream border border-cream-border">
                                            <dt class="text-[11px] font-bold uppercase tracking-wider text-[#525b76]">Date Awarded</dt>
                                            <dd class="mt-1 font-semibold text-navy italic font-serif"><?= e($c['award_date_formatted']) ?></dd>
                                        </div>
                                        <?php if (!empty($c['cohort_name'])): ?>
                                            <div class="sm:col-span-2 p-3.5 rounded-xl bg-cream-soft border border-cream-border">
                                                <dt class="text-[11px] font-bold uppercase tracking-wider text-[#525b76]">Graduating Cohort</dt>
                                                <dd class="mt-1 font-semibold text-navy"><?= e($c['cohort_name']) ?></dd>
                                            </div>
                                        <?php endif; ?>
                                    </dl>
                                </div>

                                <div class="lg:col-span-5">
                                    <div class="glad-card-parchment rounded-xl p-3.5 text-center">
                                        <p class="text-[11px] font-bold uppercase tracking-[0.14em] text-navy mb-2.5">Official Certificate Preview</p>
                                        <button
                                            type="button"
                                            class="js-open-lightbox group relative block w-full rounded-lg overflow-hidden border border-cream-border glad-thumb-wrap shadow-sm cursor-pointer glad-focus"
                                            data-full-src="<?= e($previewFullUrl) ?>"
                                            data-title="<?= e($c['student_name'] . ' — ' . $c['certificate_number']) ?>"
                                            aria-label="Enlarge certificate preview for <?= e($c['student_name']) ?>"
                                        >
                                            <img
                                                src="<?= e($previewThumbUrl) ?>"
                                                alt="Official Certificate for <?= e($c['student_name']) ?>"
                                                class="w-full h-auto object-contain transition-transform duration-300 group-hover:scale-[1.02]"
                                            >
                                            <span class="absolute inset-x-0 bottom-0 py-2 px-3 bg-navy/85 text-white text-xs font-semibold flex items-center justify-center gap-1.5 opacity-95 group-hover:bg-navy">
                                                <svg class="w-3.5 h-3.5 text-gold-bright" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2" aria-hidden="true">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0zM10 7v3m0 0v3m0-3h3m-3 0H7" />
                                                </svg>
                                                Click to Enlarge Certificate
                                            </span>
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </article>
                    <?php elseif (($initialResult['status'] ?? '') === 'revoked' && !empty($initialResult['certificate'])):
                        $c = $initialResult['certificate'];
                    ?>
                        <article class="glad-animate-in bg-white rounded-2xl border-2 border-red-300 shadow-lg overflow-hidden">
                            <div class="bg-gradient-to-r from-red-700 via-red-600 to-amber-700 text-white px-5 sm:px-7 py-4 flex items-center gap-3">
                                <span class="w-10 h-10 rounded-full bg-white/15 ring-1 ring-white/30 flex items-center justify-center shrink-0">
                                    <svg class="w-6 h-6 text-amber-100" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.3" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                                    </svg>
                                </span>
                                <div>
                                    <p class="text-[11px] font-bold uppercase tracking-[0.18em] text-amber-100">Registry Alert</p>
                                    <h2 class="text-base sm:text-lg font-extrabold tracking-wide">CERTIFICATE REVOKED</h2>
                                </div>
                            </div>

                            <div class="p-5 sm:p-7 space-y-5">
                                <div class="p-4 rounded-xl bg-red-50 border border-red-200 text-red-900 text-sm leading-relaxed">
                                    <strong>Warning to Employers &amp; Institutions:</strong> This certificate record exists in our registry, but it has been officially <strong>revoked</strong> and is <strong>no longer valid</strong> for employment, accreditation, or verification purposes.
                                </div>

                                <dl class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-sm">
                                    <div class="p-3.5 rounded-xl bg-cream border border-cream-border">
                                        <dt class="text-[11px] font-bold uppercase tracking-wider text-[#525b76]">Certificate Number</dt>
                                        <dd class="mt-1 font-extrabold text-navy"><?= e($c['certificate_number']) ?></dd>
                                    </div>
                                    <div class="p-3.5 rounded-xl bg-cream border border-cream-border">
                                        <dt class="text-[11px] font-bold uppercase tracking-wider text-[#525b76]">Holder Name</dt>
                                        <dd class="mt-1 font-bold text-[#1b2238]"><?= e($c['student_name']) ?></dd>
                                    </div>
                                    <div class="p-3.5 rounded-xl bg-cream border border-cream-border">
                                        <dt class="text-[11px] font-bold uppercase tracking-wider text-[#525b76]">Course</dt>
                                        <dd class="mt-1 font-semibold text-[#1b2238]"><?= e($c['course_name']) ?></dd>
                                    </div>
                                    <div class="p-3.5 rounded-xl bg-cream border border-cream-border">
                                        <dt class="text-[11px] font-bold uppercase tracking-wider text-[#525b76]">Revoked Date</dt>
                                        <dd class="mt-1 font-semibold text-red-700"><?= e($c['revoked_at'] ?? 'Recorded') ?></dd>
                                    </div>
                                    <?php if (!empty($c['revoked_reason'])): ?>
                                        <div class="sm:col-span-2 p-3.5 rounded-xl bg-amber-50 border border-amber-200">
                                            <dt class="text-[11px] font-bold uppercase tracking-wider text-amber-900">Revocation Reason</dt>
                                            <dd class="mt-1 font-medium text-amber-950"><?= e($c['revoked_reason']) ?></dd>
                                        </div>
                                    <?php endif; ?>
                                </dl>
                            </div>
                        </article>
                    <?php else: ?>
                        <article class="glad-animate-in bg-white rounded-2xl border-2 border-red-200 shadow-lg overflow-hidden">
                            <div class="bg-red-700 text-white px-5 sm:px-7 py-4 flex items-center gap-3">
                                <span class="w-10 h-10 rounded-full bg-white/15 flex items-center justify-center shrink-0">
                                    <svg class="w-6 h-6 text-red-100" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.3" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M10 14l2-2m0 0l2-2m-2 2l-2-2m2 2l2 2m7-2a9 9 0 11-18 0 9 9 0 0118 0z" />
                                    </svg>
                                </span>
                                <div>
                                    <p class="text-[11px] font-bold uppercase tracking-[0.18em] text-red-100">Lookup Result</p>
                                    <h2 class="text-base sm:text-lg font-extrabold tracking-wide">CERTIFICATE NOT FOUND</h2>
                                </div>
                            </div>
                            <div class="p-5 sm:p-7 space-y-3 text-sm text-[#39415a]">
                                <p>
                                    <?= e($initialResult['message'] ?? 'No certificate matching that number was found in our official registry.') ?>
                                    <?php if (!empty($initialResult['queried'])): ?>
                                        <span class="block mt-1.5">Queried Number: <code class="px-2 py-0.5 rounded bg-red-50 border border-red-200 font-bold text-red-800"><?= e($initialResult['queried']) ?></code></span>
                                    <?php endif; ?>
                                </p>
                                <ul class="list-disc pl-5 space-y-1 text-xs sm:text-sm text-[#525b76]">
                                    <li>Double-check similar characters such as zero (<code class="font-semibold">0</code>) vs. letter <code class="font-semibold">O</code>, and ensure slashes (<code class="font-semibold">/</code>) are included.</li>
                                    <li>Verify the study center prefix (<code class="font-semibold">GSUM</code>, <code class="font-semibold">GSNNE</code>, or <code class="font-semibold">GSOW</code>) and graduation year.</li>
                                    <li>For manual verification assistance, contact the Academy office using the phone numbers below.</li>
                                </ul>
                            </div>
                        </article>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        </section>

        <!-- How Verification Works -->
        <section class="py-10 sm:py-12 px-4 sm:px-6 border-t border-cream-border bg-cream-soft/55">
            <div class="max-w-5xl mx-auto">
                <div class="text-center mb-8">
                    <h2 class="font-serif font-bold text-2xl sm:text-3xl text-navy">How Verification Works</h2>
                    <p class="mt-1.5 text-xs sm:text-sm text-[#525b76]">Three simple steps to confirm any GLAD Solar &amp; CCTV Academy credential</p>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-3 gap-5">
                    <div class="glad-card p-6">
                        <div class="w-10 h-10 rounded-xl bg-navy text-gold-bright font-extrabold text-sm flex items-center justify-center mb-4 shadow-sm">01</div>
                        <h3 class="font-bold text-base text-navy mb-2">Enter Number or Scan QR</h3>
                        <p class="text-xs sm:text-sm text-[#525b76] leading-relaxed">
                            Type the unique certificate number printed on the certificate, or click <strong>Scan QR Code</strong> to scan via webcam, phone camera, or uploaded image.
                        </p>
                    </div>

                    <div class="glad-card p-6" style="border-top-color: var(--solar);">
                        <div class="w-10 h-10 rounded-xl bg-solar text-white font-extrabold text-sm flex items-center justify-center mb-4 shadow-sm">02</div>
                        <h3 class="font-bold text-base text-navy mb-2">Live Registry Lookup</h3>
                        <p class="text-xs sm:text-sm text-[#525b76] leading-relaxed">
                            Our system queries the official Academy graduate database in real time and checks whether the certificate is active or revoked.
                        </p>
                    </div>

                    <div class="glad-card p-6" style="border-top-color: var(--gold);">
                        <div class="w-10 h-10 rounded-xl bg-gold text-navy-dark font-extrabold text-sm flex items-center justify-center mb-4 shadow-sm">03</div>
                        <h3 class="font-bold text-base text-navy mb-2">Visual Confirmation</h3>
                        <p class="text-xs sm:text-sm text-[#525b76] leading-relaxed">
                            Compare the graduate's name, course completed, training duration, study center, and click the preview to inspect the official certificate copy.
                        </p>
                    </div>
                </div>
            </div>
        </section>
    </main>

    <!-- Official Academy Footer -->
    <footer class="bg-navy-dark text-white mt-auto">
        <div class="glad-tri-stripe" aria-hidden="true"></div>
        <div class="max-w-6xl mx-auto px-4 sm:px-6 py-8 sm:py-10">
            <div class="grid grid-cols-1 md:grid-cols-3 gap-8 items-start">
                <div>
                    <h3 class="font-serif font-extrabold text-lg text-white"><?= e($academyName) ?></h3>
                    <p class="mt-1 text-xs text-gold-bright font-medium"><?= e($academySubtitle) ?></p>
                    <p class="mt-3 text-xs italic font-serif text-white/80 tracking-wide">“…value unending”</p>
                </div>

                <div class="space-y-2 text-xs text-white/85">
                    <p class="font-bold uppercase tracking-wider text-gold-bright">Head Office &amp; Umuahia Center</p>
                    <p class="leading-relaxed"><?= e($academyAddress) ?></p>
                    <p>
                        <span class="text-white/65">Phone:</span>
                        <span class="font-semibold text-white"><?= e($academyPhone) ?></span>
                    </p>
                </div>

                <div class="space-y-2 text-xs text-white/85 md:text-right">
                    <p class="font-bold uppercase tracking-wider text-gold-bright">Official Website &amp; Centers</p>
                    <p>
                        <a href="<?= e($websiteHref) ?>" target="_blank" rel="noopener noreferrer" class="underline decoration-gold/60 hover:text-gold-bright transition-colors">
                            <?= e($academyWebsite) ?>
                        </a>
                    </p>
                    <p class="text-white/75">Umuahia (GSUM) · Nnewi (GSNNE) · Owerri (GSOW)</p>
                </div>
            </div>

            <div class="mt-8 pt-5 border-t border-white/15 flex flex-col sm:flex-row items-center justify-between gap-2 text-[11px] text-white/65">
                <p>&copy; <?= date('Y') ?> <?= e($academyName) ?>. All rights reserved.</p>
                <p>Official Digital Certificate Verification Registry</p>
            </div>
        </div>
    </footer>

    <!-- QR Code Scanner Modal (<dialog>) -->
    <dialog id="qrScannerDialog" closedby="any" aria-labelledby="qrDialogTitle" class="glad-dialog w-full max-w-lg">
        <div class="glad-tri-stripe" aria-hidden="true"></div>
        <div class="p-5 sm:p-6">
            <div class="flex items-center justify-between gap-3 pb-4 border-b border-cream-border">
                <div class="flex items-center gap-2.5">
                    <span class="w-9 h-9 rounded-lg bg-solar/15 text-solar-deep flex items-center justify-center shrink-0">
                        <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M3 4a1 1 0 011-1h4a1 1 0 011 1v4a1 1 0 01-1 1H4a1 1 0 01-1-1V4zm12 0a1 1 0 011-1h4a1 1 0 011 1v4a1 1 0 01-1 1h-4a1 1 0 01-1-1V4zM3 16a1 1 0 011-1h4a1 1 0 011 1v4a1 1 0 01-1 1H4a1 1 0 01-1-1v-4zm13 0h2m2 0h1m-5 4h2m2 0h1m-5-2h4m-1-2v4" />
                        </svg>
                    </span>
                    <div>
                        <h1 id="qrDialogTitle" class="font-serif font-bold text-lg text-navy leading-tight">Scan Certificate QR Code</h1>
                        <p class="text-xs text-[#525b76]">Use your device camera or upload a QR image</p>
                    </div>
                </div>
                <button type="button" id="qrCloseBtn" aria-label="Close QR scanner" class="w-8 h-8 rounded-lg text-slate-500 hover:text-navy hover:bg-cream-soft flex items-center justify-center transition-colors glad-focus cursor-pointer">
                    <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>

            <!-- Scanner Tabs -->
            <div role="tablist" aria-label="QR Scan Method" class="grid grid-cols-2 gap-2 p-1 rounded-xl bg-cream-soft border border-cream-border mt-4">
                <button type="button" role="tab" id="tabCameraBtn" aria-selected="true" aria-controls="panelCamera" class="py-2 px-3 rounded-lg text-xs sm:text-sm font-bold bg-navy text-white shadow-sm transition-all cursor-pointer glad-focus">
                    Live Camera
                </button>
                <button type="button" role="tab" id="tabUploadBtn" aria-selected="false" aria-controls="panelUpload" class="py-2 px-3 rounded-lg text-xs sm:text-sm font-bold text-navy hover:bg-white/70 transition-all cursor-pointer glad-focus">
                    Upload QR Image
                </button>
            </div>

            <!-- Tab Panel 1: Live Camera -->
            <div id="panelCamera" role="tabpanel" aria-labelledby="tabCameraBtn" class="mt-4 space-y-3">
                <div id="qr-reader" class="w-full min-h-[260px] flex items-center justify-center text-white/70 text-xs">
                    <span>Initializing camera…</span>
                </div>
                <div id="qrCameraStatus" class="hidden p-3.5 rounded-xl bg-amber-50 border border-amber-200 text-xs text-amber-950 space-y-2">
                    <p id="qrCameraErrorText" class="font-medium"></p>
                    <button type="button" id="switchToUploadBtn" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-solar hover:bg-solar-deep text-white font-bold text-xs cursor-pointer transition-colors">
                        Switch to Upload QR Image
                    </button>
                </div>
                <p class="text-[11px] text-[#525b76] text-center">
                    Point your camera at the QR code on the bottom of the certificate.
                </p>
            </div>

            <!-- Tab Panel 2: Upload QR Image -->
            <div id="panelUpload" role="tabpanel" aria-labelledby="tabUploadBtn" class="hidden mt-4 space-y-3">
                <label for="qrFileInput" class="block rounded-xl border-2 border-dashed border-navy/30 hover:border-solar bg-cream hover:bg-cream-soft/70 p-6 text-center cursor-pointer transition-colors">
                    <svg class="w-9 h-9 mx-auto text-solar mb-2" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z" />
                    </svg>
                    <span class="block text-sm font-bold text-navy">Choose Certificate QR Photo or Screenshot</span>
                    <span class="block text-xs text-[#525b76] mt-1">Supports PNG, JPG, WEBP</span>
                    <input type="file" id="qrFileInput" accept="image/*" class="sr-only">
                </label>

                <div id="qr-upload-preview" class="hidden rounded-xl border border-cream-border bg-cream p-3 text-center"></div>
                <p id="qrUploadMessage" class="hidden text-xs font-medium text-center p-2.5 rounded-lg"></p>
            </div>
        </div>
    </dialog>

    <!-- Certificate Full-Resolution Lightbox Modal (<dialog>) -->
    <dialog id="certLightboxDialog" closedby="any" aria-labelledby="lightboxTitle" class="glad-dialog w-full max-w-5xl">
        <div class="glad-tri-stripe" aria-hidden="true"></div>
        <div class="px-5 py-3.5 border-b border-cream-border flex items-center justify-between gap-3 bg-cream">
            <h1 id="lightboxTitle" class="font-serif font-bold text-sm sm:text-base text-navy truncate">Official Certificate Preview</h1>
            <button type="button" id="lightboxCloseBtn" aria-label="Close certificate preview" class="px-3 py-1.5 rounded-lg bg-navy hover:bg-navy-deep text-white text-xs font-bold transition-colors cursor-pointer glad-focus">
                Close
            </button>
        </div>
        <div class="p-3 sm:p-5 bg-cream-soft flex items-center justify-center max-h-[82dvh] overflow-auto">
            <img id="lightboxImage" src="" alt="Full resolution official certificate" class="max-w-full max-h-[75dvh] w-auto h-auto rounded-lg shadow-md border border-cream-border">
        </div>
    </dialog>

    <script src="https://unpkg.com/html5-qrcode@2.3.8/html5-qrcode.min.js"></script>
    <script>
        (() => {
            const BASE_URL = <?= json_encode($basePrefix, JSON_UNESCAPED_SLASHES) ?>;
            const API_VERIFY_URL = BASE_URL + 'api/verify.php';

            const verifyForm = document.getElementById('verifyForm');
            const certInput = document.getElementById('certInput');
            const clearCertBtn = document.getElementById('clearCertBtn');
            const verifySubmitBtn = document.getElementById('verifySubmitBtn');
            const verifyBtnIcon = document.getElementById('verifyBtnIcon');
            const verifyBtnSpinner = document.getElementById('verifyBtnSpinner');
            const verifyBtnLabel = document.getElementById('verifyBtnLabel');
            const verifyResult = document.getElementById('verifyResult');

            const qrDialog = document.getElementById('qrScannerDialog');
            const openQrModalBtn = document.getElementById('openQrModalBtn');
            const qrCloseBtn = document.getElementById('qrCloseBtn');
            const tabCameraBtn = document.getElementById('tabCameraBtn');
            const tabUploadBtn = document.getElementById('tabUploadBtn');
            const panelCamera = document.getElementById('panelCamera');
            const panelUpload = document.getElementById('panelUpload');
            const qrCameraStatus = document.getElementById('qrCameraStatus');
            const qrCameraErrorText = document.getElementById('qrCameraErrorText');
            const switchToUploadBtn = document.getElementById('switchToUploadBtn');
            const qrFileInput = document.getElementById('qrFileInput');
            const qrUploadPreview = document.getElementById('qr-upload-preview');
            const qrUploadMessage = document.getElementById('qrUploadMessage');

            const lightboxDialog = document.getElementById('certLightboxDialog');
            const lightboxTitle = document.getElementById('lightboxTitle');
            const lightboxImage = document.getElementById('lightboxImage');
            const lightboxCloseBtn = document.getElementById('lightboxCloseBtn');

            let html5QrCode = null;
            let isScanningCamera = false;

            function escapeHtml(val) {
                return String(val ?? '')
                    .replace(/&/g, '&amp;')
                    .replace(/</g, '&lt;')
                    .replace(/>/g, '&gt;')
                    .replace(/"/g, '&quot;')
                    .replace(/'/g, '&#39;');
            }

            function decodeSafe(str) {
                try {
                    return decodeURIComponent(str);
                } catch (_) {
                    return str;
                }
            }

            function extractCertFromQr(rawText) {
                const trimmed = String(rawText || '').trim();
                if (!trimmed) return '';

                try {
                    if (/^https?:\/\//i.test(trimmed) || trimmed.includes('/v/') || trimmed.includes('cert=')) {
                        const parsed = new URL(
                            /^https?:\/\//i.test(trimmed)
                                ? trimmed
                                : 'https://placeholder.local/' + trimmed.replace(/^\/+/, '')
                        );
                        const certParam = parsed.searchParams.get('cert');
                        if (certParam && certParam.trim()) {
                            return decodeSafe(certParam.trim()).toUpperCase();
                        }
                        const vMatch = parsed.pathname.match(/\/v\/(.+)$/i);
                        if (vMatch && vMatch[1]) {
                            return decodeSafe(vMatch[1].replace(/\/+$/, '')).toUpperCase();
                        }
                    }
                } catch (_) {}

                const queryMatch = trimmed.match(/[?&]cert=([^&#]+)/i);
                if (queryMatch && queryMatch[1]) {
                    return decodeSafe(queryMatch[1]).toUpperCase();
                }
                const pathMatch = trimmed.match(/\/v\/([^\s?#]+)/i);
                if (pathMatch && pathMatch[1]) {
                    return decodeSafe(pathMatch[1].replace(/\/+$/, '')).toUpperCase();
                }

                return trimmed.toUpperCase();
            }

            // Light-dismiss fallback for browsers without <dialog closedby="any">
            if (!('closedBy' in HTMLDialogElement.prototype)) {
                for (const dlg of document.querySelectorAll('dialog[closedby="any"]')) {
                    let pressedOutside = false;
                    const isOutside = (e) => {
                        const r = dlg.getBoundingClientRect();
                        return e.clientX < r.left || e.clientX > r.right || e.clientY < r.top || e.clientY > r.bottom;
                    };
                    dlg.addEventListener('pointerdown', (e) => {
                        pressedOutside = isOutside(e);
                    });
                    dlg.addEventListener('pointerup', (e) => {
                        if (pressedOutside && isOutside(e)) {
                            dlg.close();
                        }
                    });
                }
            }

            function syncClearButton() {
                if (!clearCertBtn) return;
                clearCertBtn.classList.toggle('hidden', certInput.value.trim() === '');
            }

            certInput.addEventListener('input', syncClearButton);
            clearCertBtn?.addEventListener('click', () => {
                certInput.value = '';
                syncClearButton();
                certInput.focus();
            });

            function setLoading(loading) {
                verifySubmitBtn.disabled = loading;
                verifyBtnIcon.classList.toggle('hidden', loading);
                verifyBtnSpinner.classList.toggle('hidden', !loading);
                verifyBtnLabel.textContent = loading ? 'Verifying…' : 'Verify Certificate';
            }

            function renderResult(data, queriedFallback = '') {
                const container = verifyResult.querySelector('.max-w-4xl') || verifyResult;
                verifyResult.classList.remove('hidden');

                if (data.found && data.status === 'active' && data.certificate) {
                    const c = data.certificate;
                    const fullUrl = BASE_URL + 'cert-preview.php?cert=' + encodeURIComponent(c.certificate_number);
                    const thumbUrl = c.preview_url
                        ? BASE_URL + c.preview_url.replace(/^\/+/, '')
                        : fullUrl + '&thumb=1';
                    const countLabel = Number(c.verification_count) === 1 ? 'time' : 'times';
                    const cohortHtml = c.cohort_name
                        ? `<div class="sm:col-span-2 p-3.5 rounded-xl bg-cream-soft border border-cream-border">
                               <dt class="text-[11px] font-bold uppercase tracking-wider text-[#525b76]">Graduating Cohort</dt>
                               <dd class="mt-1 font-semibold text-navy">${escapeHtml(c.cohort_name)}</dd>
                           </div>`
                        : '';

                    container.innerHTML = `
                        <article class="glad-animate-in bg-white rounded-2xl border border-emerald-200 shadow-lg overflow-hidden">
                            <div class="bg-gradient-to-r from-emerald-700 via-emerald-600 to-teal-700 text-white px-5 sm:px-7 py-4 flex flex-wrap items-center justify-between gap-3">
                                <div class="flex items-center gap-3">
                                    <span class="w-10 h-10 rounded-full bg-white/15 ring-1 ring-white/30 flex items-center justify-center shrink-0">
                                        <svg class="w-6 h-6 text-emerald-100" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.4" aria-hidden="true">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z" />
                                        </svg>
                                    </span>
                                    <div>
                                        <p class="text-[11px] font-bold uppercase tracking-[0.18em] text-emerald-100">Registry Confirmation</p>
                                        <h2 class="text-base sm:text-lg font-extrabold tracking-wide">AUTHENTIC &amp; VERIFIED CERTIFICATE</h2>
                                    </div>
                                </div>
                                <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-white/15 text-xs font-semibold text-white">
                                    Verified ${escapeHtml(c.verification_count)} ${countLabel}
                                </span>
                            </div>

                            <div class="p-5 sm:p-7 grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
                                <div class="lg:col-span-7 space-y-5">
                                    <div class="pb-4 border-b border-cream-border">
                                        <p class="text-[11px] font-bold uppercase tracking-[0.14em] text-[#525b76]">Awarded To</p>
                                        <p class="mt-1 font-serif font-extrabold text-2xl sm:text-3xl text-solar-deep uppercase tracking-wide leading-snug">
                                            ${escapeHtml(c.student_name)}
                                        </p>
                                    </div>

                                    <dl class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-sm">
                                        <div class="p-3.5 rounded-xl bg-cream border border-cream-border">
                                            <dt class="text-[11px] font-bold uppercase tracking-wider text-[#525b76]">Certificate / Reg No</dt>
                                            <dd class="mt-1 font-extrabold text-navy tracking-wider">${escapeHtml(c.certificate_number)}</dd>
                                        </div>
                                        <div class="p-3.5 rounded-xl bg-cream border border-cream-border">
                                            <dt class="text-[11px] font-bold uppercase tracking-wider text-[#525b76]">Study Center</dt>
                                            <dd class="mt-1 font-bold text-[#1b2238]">
                                                ${escapeHtml(c.study_center_name)}
                                                <span class="text-xs font-semibold text-navy/75">(${escapeHtml(c.study_center_code)})</span>
                                            </dd>
                                        </div>
                                        <div class="sm:col-span-2 p-3.5 rounded-xl bg-navy text-white">
                                            <dt class="text-[11px] font-bold uppercase tracking-wider text-gold-bright/90">Course Completed</dt>
                                            <dd class="mt-1 font-extrabold text-base tracking-wide text-gold-bright uppercase">${escapeHtml(c.course_name)}</dd>
                                        </div>
                                        <div class="p-3.5 rounded-xl bg-cream border border-cream-border">
                                            <dt class="text-[11px] font-bold uppercase tracking-wider text-[#525b76]">Training Duration</dt>
                                            <dd class="mt-1 font-semibold text-[#1b2238] capitalize">${escapeHtml(c.training_duration)}</dd>
                                        </div>
                                        <div class="p-3.5 rounded-xl bg-cream border border-cream-border">
                                            <dt class="text-[11px] font-bold uppercase tracking-wider text-[#525b76]">Date Awarded</dt>
                                            <dd class="mt-1 font-semibold text-navy italic font-serif">${escapeHtml(c.award_date_formatted)}</dd>
                                        </div>
                                        ${cohortHtml}
                                    </dl>
                                </div>

                                <div class="lg:col-span-5">
                                    <div class="glad-card-parchment rounded-xl p-3.5 text-center">
                                        <p class="text-[11px] font-bold uppercase tracking-[0.14em] text-navy mb-2.5">Official Certificate Preview</p>
                                        <button
                                            type="button"
                                            class="js-open-lightbox group relative block w-full rounded-lg overflow-hidden border border-cream-border glad-thumb-wrap shadow-sm cursor-pointer glad-focus"
                                            data-full-src="${escapeHtml(fullUrl)}"
                                            data-title="${escapeHtml(c.student_name + ' — ' + c.certificate_number)}"
                                            aria-label="Enlarge certificate preview for ${escapeHtml(c.student_name)}"
                                        >
                                            <img
                                                src="${escapeHtml(thumbUrl)}"
                                                alt="Official Certificate for ${escapeHtml(c.student_name)}"
                                                class="w-full h-auto object-contain transition-transform duration-300 group-hover:scale-[1.02]"
                                            >
                                            <span class="absolute inset-x-0 bottom-0 py-2 px-3 bg-navy/85 text-white text-xs font-semibold flex items-center justify-center gap-1.5 opacity-95 group-hover:bg-navy">
                                                <svg class="w-3.5 h-3.5 text-gold-bright" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2" aria-hidden="true">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0zM10 7v3m0 0v3m0-3h3m-3 0H7" />
                                                </svg>
                                                Click to Enlarge Certificate
                                            </span>
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </article>
                    `;
                } else if (data.found && data.status === 'revoked' && data.certificate) {
                    const c = data.certificate;
                    const reasonHtml = c.revoked_reason
                        ? `<div class="sm:col-span-2 p-3.5 rounded-xl bg-amber-50 border border-amber-200">
                               <dt class="text-[11px] font-bold uppercase tracking-wider text-amber-900">Revocation Reason</dt>
                               <dd class="mt-1 font-medium text-amber-950">${escapeHtml(c.revoked_reason)}</dd>
                           </div>`
                        : '';

                    container.innerHTML = `
                        <article class="glad-animate-in bg-white rounded-2xl border-2 border-red-300 shadow-lg overflow-hidden">
                            <div class="bg-gradient-to-r from-red-700 via-red-600 to-amber-700 text-white px-5 sm:px-7 py-4 flex items-center gap-3">
                                <span class="w-10 h-10 rounded-full bg-white/15 ring-1 ring-white/30 flex items-center justify-center shrink-0">
                                    <svg class="w-6 h-6 text-amber-100" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.3" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                                    </svg>
                                </span>
                                <div>
                                    <p class="text-[11px] font-bold uppercase tracking-[0.18em] text-amber-100">Registry Alert</p>
                                    <h2 class="text-base sm:text-lg font-extrabold tracking-wide">CERTIFICATE REVOKED</h2>
                                </div>
                            </div>

                            <div class="p-5 sm:p-7 space-y-5">
                                <div class="p-4 rounded-xl bg-red-50 border border-red-200 text-red-900 text-sm leading-relaxed">
                                    <strong>Warning to Employers &amp; Institutions:</strong> This certificate record exists in our registry, but it has been officially <strong>revoked</strong> and is <strong>no longer valid</strong> for employment, accreditation, or verification purposes.
                                </div>

                                <dl class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-sm">
                                    <div class="p-3.5 rounded-xl bg-cream border border-cream-border">
                                        <dt class="text-[11px] font-bold uppercase tracking-wider text-[#525b76]">Certificate Number</dt>
                                        <dd class="mt-1 font-extrabold text-navy">${escapeHtml(c.certificate_number)}</dd>
                                    </div>
                                    <div class="p-3.5 rounded-xl bg-cream border border-cream-border">
                                        <dt class="text-[11px] font-bold uppercase tracking-wider text-[#525b76]">Holder Name</dt>
                                        <dd class="mt-1 font-bold text-[#1b2238]">${escapeHtml(c.student_name)}</dd>
                                    </div>
                                    <div class="p-3.5 rounded-xl bg-cream border border-cream-border">
                                        <dt class="text-[11px] font-bold uppercase tracking-wider text-[#525b76]">Course</dt>
                                        <dd class="mt-1 font-semibold text-[#1b2238]">${escapeHtml(c.course_name)}</dd>
                                    </div>
                                    <div class="p-3.5 rounded-xl bg-cream border border-cream-border">
                                        <dt class="text-[11px] font-bold uppercase tracking-wider text-[#525b76]">Revoked Date</dt>
                                        <dd class="mt-1 font-semibold text-red-700">${escapeHtml(c.revoked_at || 'Recorded')}</dd>
                                    </div>
                                    ${reasonHtml}
                                </dl>
                            </div>
                        </article>
                    `;
                } else {
                    const queried = data.queried || queriedFallback;
                    const queriedBadge = queried
                        ? `<span class="block mt-1.5">Queried Number: <code class="px-2 py-0.5 rounded bg-red-50 border border-red-200 font-bold text-red-800">${escapeHtml(queried)}</code></span>`
                        : '';

                    container.innerHTML = `
                        <article class="glad-animate-in bg-white rounded-2xl border-2 border-red-200 shadow-lg overflow-hidden">
                            <div class="bg-red-700 text-white px-5 sm:px-7 py-4 flex items-center gap-3">
                                <span class="w-10 h-10 rounded-full bg-white/15 flex items-center justify-center shrink-0">
                                    <svg class="w-6 h-6 text-red-100" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.3" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M10 14l2-2m0 0l2-2m-2 2l-2-2m2 2l2 2m7-2a9 9 0 11-18 0 9 9 0 0118 0z" />
                                    </svg>
                                </span>
                                <div>
                                    <p class="text-[11px] font-bold uppercase tracking-[0.18em] text-red-100">Lookup Result</p>
                                    <h2 class="text-base sm:text-lg font-extrabold tracking-wide">CERTIFICATE NOT FOUND</h2>
                                </div>
                            </div>
                            <div class="p-5 sm:p-7 space-y-3 text-sm text-[#39415a]">
                                <p>
                                    ${escapeHtml(data.message || 'No certificate matching that number was found in our official registry.')}
                                    ${queriedBadge}
                                </p>
                                <ul class="list-disc pl-5 space-y-1 text-xs sm:text-sm text-[#525b76]">
                                    <li>Double-check similar characters such as zero (<code class="font-semibold">0</code>) vs. letter <code class="font-semibold">O</code>, and ensure slashes (<code class="font-semibold">/</code>) are included.</li>
                                    <li>Verify the study center prefix (<code class="font-semibold">GSUM</code>, <code class="font-semibold">GSNNE</code>, or <code class="font-semibold">GSOW</code>) and graduation year.</li>
                                    <li>For manual verification assistance, contact the Academy office using the phone numbers below.</li>
                                </ul>
                            </div>
                        </article>
                    `;
                }

                verifyResult.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
            }

            async function performVerify(rawCert, method = 'manual') {
                const trimmed = String(rawCert || '').trim();
                if (!trimmed) {
                    renderResult({
                        found: false,
                        status: 'not_found',
                        queried: '',
                        message: 'Please enter a certificate or registration number to verify.',
                    });
                    certInput.focus();
                    return;
                }

                setLoading(true);
                try {
                    const response = await fetch(API_VERIFY_URL, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                        },
                        body: JSON.stringify({ cert: trimmed, method }),
                    });
                    const data = await response.json();
                    renderResult(data, trimmed.toUpperCase());

                    const url = new URL(window.location.href);
                    url.searchParams.set('cert', data.certificate?.certificate_number || trimmed.toUpperCase());
                    window.history.replaceState(null, '', url.toString());
                } catch (_) {
                    renderResult({
                        found: false,
                        status: 'error',
                        queried: trimmed.toUpperCase(),
                        message: 'Network error while verifying certificate. Please check your connection and try again.',
                    });
                } finally {
                    setLoading(false);
                }
            }

            verifyForm.addEventListener('submit', (e) => {
                e.preventDefault();
                performVerify(certInput.value, 'manual');
            });

            // Lightbox delegation
            document.addEventListener('click', (e) => {
                const trigger = e.target.closest('.js-open-lightbox');
                if (!trigger) return;
                const fullSrc = trigger.getAttribute('data-full-src') || '';
                const title = trigger.getAttribute('data-title') || 'Official Certificate Preview';
                if (!fullSrc) return;
                lightboxTitle.textContent = title;
                lightboxImage.src = fullSrc;
                lightboxDialog.showModal();
            });

            lightboxCloseBtn.addEventListener('click', () => lightboxDialog.close());
            lightboxDialog.addEventListener('close', () => {
                lightboxImage.src = '';
            });

            // QR Scanner Modal & Camera / File Upload Logic
            async function stopQrCamera() {
                if (html5QrCode && isScanningCamera) {
                    try {
                        await html5QrCode.stop();
                    } catch (_) {}
                    try {
                        html5QrCode.clear();
                    } catch (_) {}
                }
                isScanningCamera = false;
            }

            function showCameraError(msg) {
                qrCameraErrorText.textContent = msg;
                qrCameraStatus.classList.remove('hidden');
            }

            async function startQrCamera() {
                qrCameraStatus.classList.add('hidden');
                if (typeof Html5Qrcode === 'undefined') {
                    showCameraError('QR scanner library could not load. Please switch to Upload QR Image or enter the certificate number manually.');
                    return;
                }

                await stopQrCamera();
                const readerEl = document.getElementById('qr-reader');
                readerEl.innerHTML = '';
                html5QrCode = new Html5Qrcode('qr-reader');

                try {
                    await html5QrCode.start(
                        { facingMode: 'environment' },
                        { fps: 10, qrbox: { width: 240, height: 240 }, aspectRatio: 1.0 },
                        async (decodedText) => {
                            const certNo = extractCertFromQr(decodedText);
                            await stopQrCamera();
                            qrDialog.close();
                            if (certNo) {
                                certInput.value = certNo;
                                syncClearButton();
                                performVerify(certNo, 'qr');
                            }
                        },
                        () => {}
                    );
                    isScanningCamera = true;
                } catch (err) {
                    isScanningCamera = false;
                    const errStr = String(err || '');
                    if (/NotAllowedError|Permission/i.test(errStr)) {
                        showCameraError('Camera access was denied. Grant camera permission or switch to the Upload QR Image tab.');
                    } else if (/NotFoundError|Requested device not found/i.test(errStr)) {
                        showCameraError('No camera was detected on this device. Switch to the Upload QR Image tab to scan a saved image or photo.');
                    } else {
                        showCameraError('Could not start camera (' + (err?.message || 'camera unavailable') + '). Try uploading a QR image instead.');
                    }
                }
            }

            async function switchQrTab(tab) {
                const isCamera = tab === 'camera';
                tabCameraBtn.setAttribute('aria-selected', isCamera ? 'true' : 'false');
                tabUploadBtn.setAttribute('aria-selected', isCamera ? 'false' : 'true');

                tabCameraBtn.className = isCamera
                    ? 'py-2 px-3 rounded-lg text-xs sm:text-sm font-bold bg-navy text-white shadow-sm transition-all cursor-pointer glad-focus'
                    : 'py-2 px-3 rounded-lg text-xs sm:text-sm font-bold text-navy hover:bg-white/70 transition-all cursor-pointer glad-focus';
                tabUploadBtn.className = !isCamera
                    ? 'py-2 px-3 rounded-lg text-xs sm:text-sm font-bold bg-navy text-white shadow-sm transition-all cursor-pointer glad-focus'
                    : 'py-2 px-3 rounded-lg text-xs sm:text-sm font-bold text-navy hover:bg-white/70 transition-all cursor-pointer glad-focus';

                panelCamera.classList.toggle('hidden', !isCamera);
                panelUpload.classList.toggle('hidden', isCamera);

                if (isCamera) {
                    await startQrCamera();
                } else {
                    await stopQrCamera();
                }
            }

            openQrModalBtn.addEventListener('click', () => {
                qrUploadPreview.classList.add('hidden');
                qrUploadPreview.innerHTML = '';
                qrUploadMessage.classList.add('hidden');
                qrFileInput.value = '';
                qrDialog.showModal();
                switchQrTab('camera');
            });

            qrCloseBtn.addEventListener('click', () => qrDialog.close());
            qrDialog.addEventListener('close', () => {
                stopQrCamera();
            });

            tabCameraBtn.addEventListener('click', () => switchQrTab('camera'));
            tabUploadBtn.addEventListener('click', () => switchQrTab('upload'));
            switchToUploadBtn.addEventListener('click', () => switchQrTab('upload'));

            qrFileInput.addEventListener('change', async (e) => {
                const file = e.target.files?.[0];
                if (!file) return;

                if (typeof Html5Qrcode === 'undefined') {
                    qrUploadMessage.textContent = 'QR scanner library could not load. Please enter the certificate number manually.';
                    qrUploadMessage.className = 'text-xs font-medium text-center p-2.5 rounded-lg bg-red-50 text-red-800 border border-red-200';
                    return;
                }

                await stopQrCamera();
                qrUploadPreview.classList.remove('hidden');
                qrUploadPreview.innerHTML = '';
                qrUploadMessage.textContent = 'Scanning uploaded image…';
                qrUploadMessage.className = 'text-xs font-medium text-center p-2.5 rounded-lg bg-cream-soft text-navy border border-cream-border';

                const fileScanner = new Html5Qrcode('qr-upload-preview');
                try {
                    const decodedText = await fileScanner.scanFile(file, true);
                    const certNo = extractCertFromQr(decodedText);
                    try {
                        fileScanner.clear();
                    } catch (_) {}
                    qrDialog.close();
                    if (certNo) {
                        certInput.value = certNo;
                        syncClearButton();
                        performVerify(certNo, 'qr');
                    }
                } catch (_) {
                    qrUploadMessage.textContent = 'No QR code detected in that image. Try a clearer crop of the QR code or enter the number manually.';
                    qrUploadMessage.className = 'text-xs font-medium text-center p-2.5 rounded-lg bg-red-50 text-red-800 border border-red-200';
                }
            });
        })();
    </script>
</body>
</html>
