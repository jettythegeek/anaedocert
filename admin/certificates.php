<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/Bootstrap.php';

use App\Auth;
use App\CertificateRepository;
use App\Database;

Auth::requireAdmin();

$filterKeys = ['q', 'study_center_id', 'course_id', 'cohort_id', 'status', 'page'];
$buildQueryString = static function (array $overrides = []) use ($filterKeys): string {
    $params = [];
    foreach ($filterKeys as $k) {
        if (isset($_GET[$k]) && $_GET[$k] !== '') {
            $params[$k] = (string) $_GET[$k];
        }
    }
    foreach ($overrides as $k => $v) {
        if ($v === null || $v === '') {
            unset($params[$k]);
        } else {
            $params[$k] = (string) $v;
        }
    }
    return http_build_query($params);
};

$currentQueryString = $buildQueryString();
$redirectTarget = 'certificates.php' . ($currentQueryString !== '' ? '?' . $currentQueryString : '');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');
    $returnQuery = trim((string) ($_POST['return_query'] ?? ''));
    $postRedirect = 'certificates.php' . ($returnQuery !== '' ? '?' . ltrim($returnQuery, '?') : '');

    try {
        if ($action === 'edit_cert') {
            $certId = (int) ($_POST['cert_id'] ?? 0);
            $preset = (string) ($_POST['duration_preset'] ?? '');
            $customDuration = trim((string) ($_POST['duration_custom'] ?? ''));
            $trainingDuration = $preset === '__custom__'
                ? $customDuration
                : (in_array($preset, DURATION_PRESETS, true) ? $preset : trim((string) ($_POST['training_duration'] ?? '')));

            if ($trainingDuration === '') {
                throw new InvalidArgumentException('Training duration cannot be empty.');
            }

            $ok = CertificateRepository::update($certId, [
                'student_name' => (string) ($_POST['student_name'] ?? ''),
                'course_id' => (int) ($_POST['course_id'] ?? 0),
                'study_center_id' => (int) ($_POST['study_center_id'] ?? 0),
                'training_duration' => $trainingDuration,
                'award_date' => (string) ($_POST['award_date'] ?? ''),
                'cohort_id' => (string) ($_POST['cohort_id'] ?? ''),
            ]);

            if ($ok) {
                flash('success', 'Certificate updated and cached renders refreshed.');
            } else {
                flash('error', 'Certificate not found or could not be updated.');
            }
        } elseif ($action === 'revoke_cert') {
            $certId = (int) ($_POST['cert_id'] ?? 0);
            $reason = trim((string) ($_POST['revoked_reason'] ?? ''));
            if (CertificateRepository::revoke($certId, $reason)) {
                flash('success', 'Certificate has been revoked.');
            } else {
                flash('error', 'Certificate not found.');
            }
        } elseif ($action === 'reinstate_cert') {
            $certId = (int) ($_POST['cert_id'] ?? 0);
            if (CertificateRepository::reinstate($certId)) {
                flash('success', 'Certificate has been reinstated.');
            } else {
                flash('error', 'Certificate not found.');
            }
        } elseif ($action === 'delete_cert') {
            $certId = (int) ($_POST['cert_id'] ?? 0);
            if (CertificateRepository::delete($certId)) {
                flash('success', 'Certificate permanently deleted.');
            } else {
                flash('error', 'Certificate not found.');
            }
        } elseif ($action === 'bulk_status') {
            $bulkAction = (string) ($_POST['bulk_action'] ?? '');
            $ids = $_POST['ids'] ?? [];
            $cleanIds = is_array($ids)
                ? array_values(array_unique(array_filter(array_map('intval', $ids), static fn (int $id): bool => $id > 0)))
                : [];
            $reason = trim((string) ($_POST['revoked_reason'] ?? ''));

            if ($cleanIds === []) {
                flash('error', 'No certificates were selected.');
            } elseif ($bulkAction === 'revoke') {
                $count = 0;
                foreach ($cleanIds as $cid) {
                    if (CertificateRepository::revoke($cid, $reason)) {
                        $count++;
                    }
                }
                flash('success', "Revoked {$count} selected certificate(s).");
            } elseif ($bulkAction === 'reinstate') {
                $count = 0;
                foreach ($cleanIds as $cid) {
                    if (CertificateRepository::reinstate($cid)) {
                        $count++;
                    }
                }
                flash('success', "Reinstated {$count} selected certificate(s).");
            } else {
                flash('error', 'Invalid bulk status action.');
            }
        }
    } catch (Throwable $e) {
        flash('error', $e->getMessage());
    }

    redirect($postRedirect);
}

$filters = [
    'q' => trim((string) ($_GET['q'] ?? '')),
    'study_center_id' => !empty($_GET['study_center_id']) ? (int) $_GET['study_center_id'] : null,
    'course_id' => !empty($_GET['course_id']) ? (int) $_GET['course_id'] : null,
    'cohort_id' => !empty($_GET['cohort_id']) ? (int) $_GET['cohort_id'] : null,
    'status' => in_array((string) ($_GET['status'] ?? ''), ['active', 'revoked'], true) ? (string) $_GET['status'] : 'all',
];
$page = max(1, (int) ($_GET['page'] ?? 1));

$searchResult = CertificateRepository::search($filters, $page, 25);
$certificates = $searchResult['items'];
$totalCerts = (int) $searchResult['total'];
$currentPage = (int) $searchResult['page'];
$perPage = (int) $searchResult['per_page'];
$totalPages = (int) $searchResult['total_pages'];

$cohortsWithCounts = Database::fetchAll(<<<'SQL'
    SELECT co.id, co.name, co.award_date, COUNT(c.id) AS cert_count
    FROM cohorts co
    LEFT JOIN certificates c ON c.cohort_id = co.id
    GROUP BY co.id
    ORDER BY co.created_at DESC, co.id DESC
SQL);

$courses = Database::fetchAll(
    'SELECT id, name, code, is_active FROM courses ORDER BY is_active DESC, name ASC'
);
$studyCenters = Database::fetchAll(
    'SELECT id, name, code, is_active FROM study_centers ORDER BY is_active DESC, name ASC'
);

$selectedCohortForBar = $filters['cohort_id'] ?? 0;
if ($selectedCohortForBar <= 0 && $cohortsWithCounts !== []) {
    foreach ($cohortsWithCounts as $co) {
        if ((int) $co['cert_count'] > 0) {
            $selectedCohortForBar = (int) $co['id'];
            break;
        }
    }
    if ($selectedCohortForBar <= 0) {
        $selectedCohortForBar = (int) $cohortsWithCounts[0]['id'];
    }
}

$portalBase = portal_base_url();

$pageTitle = 'Certificates Manager';
$activeNav = 'certificates';
require __DIR__ . '/_layout_top.php';
?>

<div class="space-y-6">
    <!-- Page Header -->
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold text-navy font-serif">Certificates Manager</h1>
            <p class="text-sm text-slate-600 mt-1">
                Search, preview, edit, revoke, or batch-download certificates by cohort or custom selection.
            </p>
        </div>
        <div class="flex items-center gap-2">
            <a href="issue.php"
               style="background-color: #1f1f8a;"
               class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-navy hover:bg-navy-deep text-white text-xs font-semibold shadow-sm transition">
                + Issue Certificate
            </a>
            <a href="bulk-upload.php"
               style="background-color: #f26a2e;"
               class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-solar hover:bg-solar-deep text-white text-xs font-semibold shadow-sm transition">
                Bulk Excel Upload
            </a>
        </div>
    </div>

    <!-- Top "Download by Cohort" Bar -->
    <div class="bg-gradient-to-r from-navy to-navy-deep rounded-2xl p-5 text-white shadow-sm">
        <div class="flex flex-col xl:flex-row xl:items-center xl:justify-between gap-4">
            <div class="flex-1 min-w-0">
                <span class="text-[11px] uppercase tracking-widest text-gold-bright font-semibold block">
                    1-Click Cohort Export
                </span>
                <h2 class="text-base font-bold font-serif">Download Entire Cohort</h2>
                <p class="text-xs text-white/75 mt-0.5">
                    Select any training batch below to download all certificates in one ZIP or combined print-ready PDF.
                </p>
            </div>

            <div class="flex flex-col lg:flex-row items-stretch lg:items-center gap-2.5 xl:min-w-[650px]">
                <select
                    id="cohort-download-select"
                    class="flex-1 rounded-xl border border-white/25 bg-white text-slate-900 px-3.5 py-2.5 text-sm font-medium focus:outline-none focus:ring-2 focus:ring-gold"
                >
                    <?php if ($cohortsWithCounts === []): ?>
                        <option value="" data-count="0">No cohorts created yet</option>
                    <?php else: ?>
                        <?php foreach ($cohortsWithCounts as $co): ?>
                            <option
                                value="<?= (int) $co['id'] ?>"
                                data-count="<?= (int) $co['cert_count'] ?>"
                                <?= (int) $co['id'] === $selectedCohortForBar ? 'selected' : '' ?>
                            >
                                <?= e($co['name']) ?> (<?= (int) $co['cert_count'] ?> certificate<?= (int) $co['cert_count'] === 1 ? '' : 's' ?>)
                            </option>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </select>

                <div class="flex flex-wrap items-center gap-2">
                    <button
                        type="button"
                        data-cohort-format="pdf_zip"
                        class="cohort-download-btn inline-flex items-center justify-center px-3.5 py-2.5 rounded-xl bg-white text-navy hover:bg-cream text-xs font-bold shadow-sm transition cursor-pointer disabled:opacity-45 disabled:cursor-not-allowed"
                    >
                        Download Cohort PDF ZIP
                    </button>
                    <button
                        type="button"
                        data-cohort-format="png_zip"
                        style="background-color: #f26a2e;"
                        class="cohort-download-btn inline-flex items-center justify-center px-3.5 py-2.5 rounded-xl bg-solar hover:bg-solar-deep text-white text-xs font-bold shadow-sm transition cursor-pointer disabled:opacity-45 disabled:cursor-not-allowed"
                    >
                        Download Cohort PNG ZIP
                    </button>
                    <button
                        type="button"
                        data-cohort-format="combined_pdf"
                        class="cohort-download-btn inline-flex items-center justify-center px-3.5 py-2.5 rounded-xl bg-gold text-slate-950 hover:bg-gold-bright text-xs font-bold shadow-sm transition cursor-pointer disabled:opacity-45 disabled:cursor-not-allowed"
                    >
                        Combined Print PDF
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Search & Filter Form -->
    <form method="GET" action="certificates.php" class="bg-white rounded-2xl border border-slate-200 p-4 sm:p-5 shadow-sm">
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-12 gap-3 items-end">
            <div class="lg:col-span-3">
                <label for="filter-q" class="block text-xs font-semibold text-slate-600 mb-1">Search Student or Cert No.</label>
                <input
                    type="text"
                    id="filter-q"
                    name="q"
                    value="<?= e($filters['q']) ?>"
                    placeholder="Name or GSUM/00001/2026..."
                    class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm text-slate-900 focus:border-navy focus:ring-2 focus:ring-navy/20 outline-none"
                >
            </div>

            <div class="lg:col-span-2">
                <label for="filter-center" class="block text-xs font-semibold text-slate-600 mb-1">Study Center</label>
                <select id="filter-center" name="study_center_id" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm text-slate-900 bg-white focus:border-navy outline-none">
                    <option value="">All Centers</option>
                    <?php foreach ($studyCenters as $sc): ?>
                        <option value="<?= (int) $sc['id'] ?>" <?= (int) ($filters['study_center_id'] ?? 0) === (int) $sc['id'] ? 'selected' : '' ?>>
                            <?= e($sc['name']) ?> (<?= e($sc['code']) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="lg:col-span-2">
                <label for="filter-course" class="block text-xs font-semibold text-slate-600 mb-1">Course</label>
                <select id="filter-course" name="course_id" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm text-slate-900 bg-white focus:border-navy outline-none">
                    <option value="">All Courses</option>
                    <?php foreach ($courses as $cr): ?>
                        <option value="<?= (int) $cr['id'] ?>" <?= (int) ($filters['course_id'] ?? 0) === (int) $cr['id'] ? 'selected' : '' ?>>
                            <?= e($cr['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="lg:col-span-2">
                <label for="filter-cohort" class="block text-xs font-semibold text-slate-600 mb-1">Cohort</label>
                <select id="filter-cohort" name="cohort_id" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm text-slate-900 bg-white focus:border-navy outline-none">
                    <option value="">All Cohorts</option>
                    <?php foreach ($cohortsWithCounts as $co): ?>
                        <option value="<?= (int) $co['id'] ?>" <?= (int) ($filters['cohort_id'] ?? 0) === (int) $co['id'] ? 'selected' : '' ?>>
                            <?= e($co['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="lg:col-span-1">
                <label for="filter-status" class="block text-xs font-semibold text-slate-600 mb-1">Status</label>
                <select id="filter-status" name="status" class="w-full rounded-xl border border-slate-300 px-2.5 py-2 text-sm text-slate-900 bg-white focus:border-navy outline-none">
                    <option value="all" <?= $filters['status'] === 'all' ? 'selected' : '' ?>>All</option>
                    <option value="active" <?= $filters['status'] === 'active' ? 'selected' : '' ?>>Active</option>
                    <option value="revoked" <?= $filters['status'] === 'revoked' ? 'selected' : '' ?>>Revoked</option>
                </select>
            </div>

            <div class="lg:col-span-2 flex items-center gap-2">
                <button
                    type="submit"
                    style="background-color: #1f1f8a;"
                    class="flex-1 rounded-xl bg-navy hover:bg-navy-deep text-white text-xs font-semibold px-4 py-2.5 transition cursor-pointer"
                >
                    Filter
                </button>
                <a
                    href="certificates.php"
                    class="rounded-xl border border-slate-300 bg-white hover:bg-slate-50 text-slate-700 text-xs font-semibold px-3.5 py-2.5 transition"
                >
                    Reset
                </a>
            </div>
        </div>
    </form>

    <!-- Sticky/Inline Bulk Action Bar -->
    <div id="bulk-action-bar" class="hidden sticky top-3 z-20 rounded-2xl border border-navy/30 bg-white/95 backdrop-blur px-5 py-3.5 shadow-lg flex flex-col lg:flex-row lg:items-center lg:justify-between gap-3">
        <div class="flex items-center gap-3">
            <span class="inline-flex items-center px-3 py-1 rounded-full bg-navy text-white text-xs font-bold">
                <span id="selected-count">0</span>&nbsp;selected
            </span>
            <button type="button" id="clear-selection-btn" class="text-xs font-medium text-slate-500 hover:text-slate-800 underline cursor-pointer">
                Clear selection
            </button>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <button type="button" data-bulk-download="pdf_zip"
                    style="background-color: #1f1f8a;"
                    class="bulk-download-btn px-3 py-2 rounded-xl bg-navy hover:bg-navy-deep text-white text-xs font-semibold transition cursor-pointer">
                Download Selected (PDF ZIP)
            </button>
            <button type="button" data-bulk-download="png_zip"
                    style="background-color: #f26a2e;"
                    class="bulk-download-btn px-3 py-2 rounded-xl bg-solar hover:bg-solar-deep text-white text-xs font-semibold transition cursor-pointer">
                Download Selected (PNG ZIP)
            </button>
            <button type="button" data-bulk-download="combined_pdf"
                    class="bulk-download-btn px-3 py-2 rounded-xl bg-slate-900 hover:bg-slate-800 text-white text-xs font-semibold transition cursor-pointer">
                Combined Print PDF
            </button>
            <button type="button" id="bulk-revoke-btn"
                    class="px-3 py-2 rounded-xl border border-red-300 bg-red-50 hover:bg-red-100 text-red-700 text-xs font-semibold transition cursor-pointer">
                Revoke Selected
            </button>
            <button type="button" id="bulk-reinstate-btn"
                    class="px-3 py-2 rounded-xl border border-emerald-300 bg-emerald-50 hover:bg-emerald-100 text-emerald-700 text-xs font-semibold transition cursor-pointer">
                Reinstate Selected
            </button>
        </div>
    </div>

    <!-- Certificates Table -->
    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
        <div class="px-5 py-3.5 border-b border-slate-100 bg-slate-50/70 flex items-center justify-between text-xs text-slate-600">
            <span>
                <?php if ($totalCerts === 0): ?>
                    Showing 0 certificates
                <?php else: ?>
                    <?php
                    $from = ($currentPage - 1) * $perPage + 1;
                    $to = min($totalCerts, $currentPage * $perPage);
                    ?>
                    Showing <strong><?= $from ?>–<?= $to ?></strong> of <strong><?= $totalCerts ?></strong> certificate<?= $totalCerts === 1 ? '' : 's' ?>
                <?php endif; ?>
            </span>
            <span>Page <?= $currentPage ?> of <?= $totalPages ?></span>
        </div>

        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-sm">
                <thead class="bg-slate-50 text-xs uppercase tracking-wider text-slate-500">
                    <tr>
                        <th class="px-4 py-3 text-left w-10">
                            <input type="checkbox" id="select-all-certs" class="h-4 w-4 rounded border-slate-300 text-navy focus:ring-navy cursor-pointer">
                        </th>
                        <th class="px-4 py-3 text-left font-semibold">Certificate No</th>
                        <th class="px-4 py-3 text-left font-semibold">Student Name</th>
                        <th class="px-4 py-3 text-left font-semibold">Course &amp; Duration</th>
                        <th class="px-4 py-3 text-left font-semibold">Study Center</th>
                        <th class="px-4 py-3 text-left font-semibold">Cohort</th>
                        <th class="px-4 py-3 text-left font-semibold">Date Awarded</th>
                        <th class="px-4 py-3 text-left font-semibold">Status</th>
                        <th class="px-4 py-3 text-right font-semibold">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <?php if ($certificates === []): ?>
                        <tr>
                            <td colspan="9" class="px-6 py-12 text-center text-slate-500">
                                <p class="text-sm font-medium text-slate-700">No certificates match your current filters.</p>
                                <p class="text-xs mt-1">
                                    Try clearing your search or <a href="issue.php" class="text-navy font-semibold underline">issue a new certificate</a>.
                                </p>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($certificates as $cert): ?>
                            <?php
                            $cid = (int) $cert['id'];
                            $certNo = (string) $cert['certificate_number'];
                            $isRevoked = ($cert['status'] ?? 'active') === 'revoked';
                            $verifyFullUrl = $portalBase . '/verify.php?cert=' . rawurlencode($certNo);
                            $verifyRelUrl = '../verify.php?cert=' . rawurlencode($certNo);
                            ?>
                            <tr class="hover:bg-slate-50/70 transition <?= $isRevoked ? 'bg-red-50/20' : '' ?>">
                                <td class="px-4 py-3.5 align-top">
                                    <input
                                        type="checkbox"
                                        class="cert-checkbox h-4 w-4 rounded border-slate-300 text-navy focus:ring-navy cursor-pointer mt-0.5"
                                        value="<?= $cid ?>"
                                    >
                                </td>

                                <td class="px-4 py-3.5 align-top whitespace-nowrap">
                                    <span class="inline-flex items-center px-2.5 py-1 rounded-lg bg-navy/10 text-navy font-mono text-xs font-bold">
                                        <?= e($certNo) ?>
                                    </span>
                                </td>

                                <td class="px-4 py-3.5 align-top">
                                    <div class="font-semibold text-slate-900">
                                        <?= e(strtoupper((string) $cert['student_name'])) ?>
                                    </div>
                                    <?php if ((int) ($cert['verification_count'] ?? 0) > 0): ?>
                                        <div class="text-[11px] text-slate-500 mt-0.5">
                                            Verified <?= (int) $cert['verification_count'] ?> time<?= (int) $cert['verification_count'] === 1 ? '' : 's' ?>
                                        </div>
                                    <?php endif; ?>
                                </td>

                                <td class="px-4 py-3.5 align-top">
                                    <div class="font-medium text-slate-800"><?= e($cert['course_name']) ?></div>
                                    <div class="text-xs text-slate-500 mt-0.5"><?= e($cert['training_duration']) ?></div>
                                </td>

                                <td class="px-4 py-3.5 align-top whitespace-nowrap">
                                    <div class="font-medium text-slate-800"><?= e($cert['study_center_name']) ?></div>
                                    <div class="text-[11px] font-mono text-slate-500"><?= e($cert['study_center_code']) ?></div>
                                </td>

                                <td class="px-4 py-3.5 align-top">
                                    <?php if (!empty($cert['cohort_id']) && !empty($cert['cohort_name'])): ?>
                                        <a
                                            href="certificates.php?<?= e($buildQueryString(['cohort_id' => (int) $cert['cohort_id'], 'page' => 1])) ?>"
                                            class="inline-flex items-center px-2.5 py-1 rounded-full bg-slate-100 hover:bg-navy/10 text-slate-700 hover:text-navy text-xs font-medium transition"
                                        >
                                            <?= e($cert['cohort_name']) ?>
                                        </a>
                                    <?php else: ?>
                                        <span class="text-xs text-slate-400">—</span>
                                    <?php endif; ?>
                                </td>

                                <td class="px-4 py-3.5 align-top whitespace-nowrap text-xs text-slate-700">
                                    <?= e(format_human_date((string) $cert['award_date'])) ?>
                                </td>

                                <td class="px-4 py-3.5 align-top whitespace-nowrap">
                                    <?php if ($isRevoked): ?>
                                        <span
                                            class="inline-flex items-center px-2.5 py-1 rounded-full bg-red-100 text-red-800 text-xs font-semibold"
                                            title="<?= e((string) ($cert['revoked_reason'] ?? 'Revoked')) ?>"
                                        >
                                            Revoked
                                        </span>
                                        <?php if (!empty($cert['revoked_reason'])): ?>
                                            <div class="text-[11px] text-red-700 mt-0.5 max-w-[140px] truncate" title="<?= e($cert['revoked_reason']) ?>">
                                                <?= e($cert['revoked_reason']) ?>
                                            </div>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <span class="inline-flex items-center px-2.5 py-1 rounded-full bg-emerald-100 text-emerald-800 text-xs font-semibold">
                                            Active
                                        </span>
                                    <?php endif; ?>
                                </td>

                                <td class="px-4 py-3.5 align-top text-right whitespace-nowrap">
                                    <div class="inline-flex flex-wrap items-center justify-end gap-1.5">
                                        <button
                                            type="button"
                                            class="preview-cert-btn px-2.5 py-1 rounded-lg border border-slate-300 bg-white hover:bg-slate-50 text-slate-700 text-xs font-semibold transition cursor-pointer"
                                            data-id="<?= $cid ?>"
                                            data-cert-no="<?= e($certNo) ?>"
                                            data-student="<?= e(strtoupper((string) $cert['student_name'])) ?>"
                                            data-course="<?= e($cert['course_name']) ?>"
                                            data-duration="<?= e($cert['training_duration']) ?>"
                                            data-center="<?= e($cert['study_center_name']) ?>"
                                            data-award-human="<?= e(format_human_date((string) $cert['award_date'])) ?>"
                                            data-status="<?= e($cert['status']) ?>"
                                            data-verify-url="<?= e($verifyFullUrl) ?>"
                                            data-verify-rel="<?= e($verifyRelUrl) ?>"
                                        >
                                            Preview
                                        </button>

                                        <a href="download.php?type=single&id=<?= $cid ?>&format=pdf"
                                           class="px-2.5 py-1 rounded-lg bg-navy/10 hover:bg-navy/20 text-navy text-xs font-semibold transition">
                                            PDF
                                        </a>
                                        <a href="download.php?type=single&id=<?= $cid ?>&format=png"
                                           class="px-2.5 py-1 rounded-lg bg-solar/10 hover:bg-solar/20 text-solar-deep text-xs font-semibold transition">
                                            PNG
                                        </a>

                                        <button
                                            type="button"
                                            class="edit-cert-btn px-2.5 py-1 rounded-lg border border-slate-300 bg-white hover:bg-slate-50 text-slate-700 text-xs font-semibold transition cursor-pointer"
                                            data-id="<?= $cid ?>"
                                            data-cert-no="<?= e($certNo) ?>"
                                            data-student="<?= e((string) $cert['student_name']) ?>"
                                            data-course-id="<?= (int) $cert['course_id'] ?>"
                                            data-center-id="<?= (int) $cert['study_center_id'] ?>"
                                            data-duration="<?= e((string) $cert['training_duration']) ?>"
                                            data-award-date="<?= e((string) $cert['award_date']) ?>"
                                            data-cohort-id="<?= !empty($cert['cohort_id']) ? (int) $cert['cohort_id'] : '' ?>"
                                        >
                                            Edit
                                        </button>

                                        <?php if ($isRevoked): ?>
                                            <form method="POST" action="certificates.php" class="inline" onsubmit="return confirm('Reinstate certificate <?= e($certNo) ?>?');">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="action" value="reinstate_cert">
                                                <input type="hidden" name="cert_id" value="<?= $cid ?>">
                                                <input type="hidden" name="return_query" value="<?= e($currentQueryString) ?>">
                                                <button type="submit" class="px-2.5 py-1 rounded-lg border border-emerald-300 bg-emerald-50 hover:bg-emerald-100 text-emerald-700 text-xs font-semibold transition cursor-pointer">
                                                    Reinstate
                                                </button>
                                            </form>
                                        <?php else: ?>
                                            <button
                                                type="button"
                                                class="revoke-cert-btn px-2.5 py-1 rounded-lg border border-amber-300 bg-amber-50 hover:bg-amber-100 text-amber-800 text-xs font-semibold transition cursor-pointer"
                                                data-id="<?= $cid ?>"
                                                data-cert-no="<?= e($certNo) ?>"
                                                data-student="<?= e(strtoupper((string) $cert['student_name'])) ?>"
                                            >
                                                Revoke
                                            </button>
                                        <?php endif; ?>

                                        <form method="POST" action="certificates.php" class="inline" onsubmit="return confirm('Permanently delete certificate <?= e($certNo) ?>? This cannot be undone.');">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="delete_cert">
                                            <input type="hidden" name="cert_id" value="<?= $cid ?>">
                                            <input type="hidden" name="return_query" value="<?= e($currentQueryString) ?>">
                                            <button type="submit" class="px-2.5 py-1 rounded-lg border border-red-200 bg-white hover:bg-red-50 text-red-600 text-xs font-semibold transition cursor-pointer">
                                                Delete
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <!-- Pagination -->
        <?php if ($totalPages > 1): ?>
            <div class="px-5 py-4 border-t border-slate-100 bg-slate-50/70 flex flex-wrap items-center justify-between gap-3">
                <div class="text-xs text-slate-600">
                    Page <strong><?= $currentPage ?></strong> of <strong><?= $totalPages ?></strong>
                </div>
                <div class="flex flex-wrap items-center gap-1.5">
                    <?php if ($currentPage > 1): ?>
                        <a href="certificates.php?<?= e($buildQueryString(['page' => $currentPage - 1])) ?>"
                           class="px-3 py-1.5 rounded-lg border border-slate-300 bg-white text-xs font-semibold text-slate-700 hover:bg-slate-50">
                            ← Prev
                        </a>
                    <?php endif; ?>

                    <?php
                    $startPage = max(1, $currentPage - 2);
                    $endPage = min($totalPages, $currentPage + 2);
                    if ($startPage > 1): ?>
                        <a href="certificates.php?<?= e($buildQueryString(['page' => 1])) ?>"
                           class="px-3 py-1.5 rounded-lg border border-slate-300 bg-white text-xs font-semibold text-slate-700 hover:bg-slate-50">1</a>
                        <?php if ($startPage > 2): ?>
                            <span class="px-1 text-slate-400 text-xs">…</span>
                        <?php endif; ?>
                    <?php endif; ?>

                    <?php for ($p = $startPage; $p <= $endPage; $p++): ?>
                        <a href="certificates.php?<?= e($buildQueryString(['page' => $p])) ?>"
                           class="px-3 py-1.5 rounded-lg border text-xs font-semibold <?= $p === $currentPage ? 'border-navy bg-navy text-white' : 'border-slate-300 bg-white text-slate-700 hover:bg-slate-50' ?>">
                            <?= $p ?>
                        </a>
                    <?php endfor; ?>

                    <?php if ($endPage < $totalPages): ?>
                        <?php if ($endPage < $totalPages - 1): ?>
                            <span class="px-1 text-slate-400 text-xs">…</span>
                        <?php endif; ?>
                        <a href="certificates.php?<?= e($buildQueryString(['page' => $totalPages])) ?>"
                           class="px-3 py-1.5 rounded-lg border border-slate-300 bg-white text-xs font-semibold text-slate-700 hover:bg-slate-50"><?= $totalPages ?></a>
                    <?php endif; ?>

                    <?php if ($currentPage < $totalPages): ?>
                        <a href="certificates.php?<?= e($buildQueryString(['page' => $currentPage + 1])) ?>"
                           class="px-3 py-1.5 rounded-lg border border-slate-300 bg-white text-xs font-semibold text-slate-700 hover:bg-slate-50">
                            Next →
                        </a>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- Hidden Bulk Download Form -->
<form method="POST" action="download.php" id="bulk-download-form" class="hidden">
    <input type="hidden" name="type" value="bulk">
    <input type="hidden" name="format" id="bulk-download-format" value="pdf_zip">
    <div id="bulk-download-ids"></div>
</form>

<!-- Hidden Bulk Status Form -->
<form method="POST" action="certificates.php" id="bulk-status-form" class="hidden">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="bulk_status">
    <input type="hidden" name="bulk_action" id="bulk-status-action" value="">
    <input type="hidden" name="revoked_reason" id="bulk-status-reason" value="">
    <input type="hidden" name="return_query" value="<?= e($currentQueryString) ?>">
    <div id="bulk-status-ids"></div>
</form>

<!-- Single Preview Modal -->
<div id="preview-modal" class="hidden fixed inset-0 z-50 bg-slate-950/65 backdrop-blur-xs flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-2xl max-w-3xl w-full overflow-hidden border border-slate-200 max-h-[92vh] flex flex-col">
        <div class="px-6 py-4 border-b border-slate-100 flex items-center justify-between gap-3 bg-slate-50">
            <div>
                <span id="modal-preview-cert-no" class="font-mono text-xs font-bold text-navy bg-navy/10 px-2.5 py-0.5 rounded"></span>
                <h3 id="modal-preview-student" class="text-base font-bold text-slate-900 mt-1"></h3>
            </div>
            <button type="button" data-close-modal="preview-modal" class="h-8 w-8 rounded-lg border border-slate-200 text-slate-500 hover:text-slate-900 hover:bg-white font-bold cursor-pointer">
                ✕
            </button>
        </div>

        <div class="p-6 overflow-y-auto space-y-4">
            <div class="rounded-xl border border-slate-200 bg-slate-100 overflow-hidden aspect-[1.414/1] flex items-center justify-center">
                <img id="modal-preview-img" src="" alt="Certificate Preview" class="w-full h-full object-contain">
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 text-xs bg-slate-50 rounded-xl p-3.5 border border-slate-200">
                <div>
                    <span class="text-slate-500 block">Course &amp; Duration</span>
                    <strong id="modal-preview-course" class="text-slate-900"></strong>
                </div>
                <div>
                    <span class="text-slate-500 block">Study Center</span>
                    <strong id="modal-preview-center" class="text-slate-900"></strong>
                </div>
                <div>
                    <span class="text-slate-500 block">Date Awarded</span>
                    <strong id="modal-preview-award" class="text-slate-900"></strong>
                </div>
            </div>

            <div class="flex flex-col sm:flex-row sm:items-center gap-2">
                <input type="text" id="modal-preview-verify-input" readonly class="flex-1 rounded-xl border border-slate-300 bg-slate-50 px-3 py-2 text-xs font-mono text-slate-700">
                <button type="button" id="modal-copy-verify-btn" class="px-3.5 py-2 rounded-xl border border-slate-300 bg-white hover:bg-slate-50 text-xs font-semibold text-slate-700 cursor-pointer">
                    Copy Verification URL
                </button>
                <a id="modal-open-verify-link" href="#" target="_blank" rel="noopener" class="px-3.5 py-2 rounded-xl border border-slate-300 bg-white hover:bg-slate-50 text-xs font-semibold text-slate-700 text-center">
                    Open Page
                </a>
            </div>
        </div>

        <div class="px-6 py-4 border-t border-slate-100 bg-slate-50 flex flex-wrap items-center justify-end gap-2.5">
            <a id="modal-download-pdf" href="#" style="background-color: #1f1f8a;" class="px-4 py-2 rounded-xl bg-navy hover:bg-navy-deep text-white text-xs font-semibold">
                Download PDF
            </a>
            <a id="modal-download-png" href="#" style="background-color: #f26a2e;" class="px-4 py-2 rounded-xl bg-solar hover:bg-solar-deep text-white text-xs font-semibold">
                Download PNG
            </a>
            <button type="button" data-close-modal="preview-modal" class="px-4 py-2 rounded-xl border border-slate-300 bg-white hover:bg-slate-100 text-slate-700 text-xs font-semibold cursor-pointer">
                Close
            </button>
        </div>
    </div>
</div>

<!-- Edit Certificate Modal -->
<div id="edit-modal" class="hidden fixed inset-0 z-50 bg-slate-950/65 backdrop-blur-xs flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-2xl max-w-lg w-full overflow-hidden border border-slate-200">
        <div class="px-6 py-4 border-b border-slate-100 bg-slate-50 flex items-center justify-between">
            <div>
                <h3 class="text-base font-bold text-navy font-serif">Edit Certificate</h3>
                <p id="edit-modal-cert-no" class="text-xs font-mono text-slate-600 mt-0.5"></p>
            </div>
            <button type="button" data-close-modal="edit-modal" class="h-8 w-8 rounded-lg border border-slate-200 text-slate-500 hover:text-slate-900 hover:bg-white font-bold cursor-pointer">
                ✕
            </button>
        </div>

        <form method="POST" action="certificates.php" class="p-6 space-y-4">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="edit_cert">
            <input type="hidden" name="cert_id" id="edit-cert-id" value="">
            <input type="hidden" name="return_query" value="<?= e($currentQueryString) ?>">

            <div>
                <label for="edit-student-name" class="block text-xs font-semibold text-slate-700 mb-1">Student Full Name</label>
                <input type="text" id="edit-student-name" name="student_name" required
                       class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm text-slate-900 focus:border-navy outline-none">
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label for="edit-course-id" class="block text-xs font-semibold text-slate-700 mb-1">Course</label>
                    <select id="edit-course-id" name="course_id" required class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm text-slate-900 bg-white focus:border-navy outline-none">
                        <?php foreach ($courses as $cr): ?>
                            <option value="<?= (int) $cr['id'] ?>"><?= e($cr['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div>
                    <label for="edit-center-id" class="block text-xs font-semibold text-slate-700 mb-1">Study Center</label>
                    <select id="edit-center-id" name="study_center_id" required class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm text-slate-900 bg-white focus:border-navy outline-none">
                        <?php foreach ($studyCenters as $sc): ?>
                            <option value="<?= (int) $sc['id'] ?>"><?= e($sc['name']) ?> (<?= e($sc['code']) ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div>
                <label for="edit-duration-preset" class="block text-xs font-semibold text-slate-700 mb-1">Training Duration</label>
                <select id="edit-duration-preset" name="duration_preset" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm text-slate-900 bg-white focus:border-navy outline-none">
                    <?php foreach (DURATION_PRESETS as $preset): ?>
                        <option value="<?= e($preset) ?>"><?= e($preset) ?></option>
                    <?php endforeach; ?>
                    <option value="__custom__">Custom duration...</option>
                </select>
                <div id="edit-duration-custom-wrap" class="hidden mt-2">
                    <input type="text" id="edit-duration-custom" name="duration_custom" placeholder="e.g. five (5) months"
                           class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm text-slate-900 focus:border-navy outline-none">
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label for="edit-award-date" class="block text-xs font-semibold text-slate-700 mb-1">Date Awarded</label>
                    <input type="date" id="edit-award-date" name="award_date" required
                           class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm text-slate-900 focus:border-navy outline-none">
                </div>

                <div>
                    <label for="edit-cohort-id" class="block text-xs font-semibold text-slate-700 mb-1">Cohort</label>
                    <select id="edit-cohort-id" name="cohort_id" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm text-slate-900 bg-white focus:border-navy outline-none">
                        <option value="">None</option>
                        <?php foreach ($cohortsWithCounts as $co): ?>
                            <option value="<?= (int) $co['id'] ?>"><?= e($co['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="pt-2 flex items-center justify-end gap-2.5">
                <button type="button" data-close-modal="edit-modal" class="px-4 py-2 rounded-xl border border-slate-300 bg-white hover:bg-slate-50 text-xs font-semibold text-slate-700 cursor-pointer">
                    Cancel
                </button>
                <button type="submit" style="background-color: #1f1f8a;" class="px-5 py-2 rounded-xl bg-navy hover:bg-navy-deep text-white text-xs font-semibold cursor-pointer">
                    Save Changes
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Revoke Reason Modal (Single & Bulk) -->
<div id="revoke-modal" class="hidden fixed inset-0 z-50 bg-slate-950/65 backdrop-blur-xs flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-2xl max-w-md w-full overflow-hidden border border-slate-200">
        <div class="px-6 py-4 border-b border-slate-100 bg-red-50 flex items-center justify-between">
            <div>
                <h3 class="text-base font-bold text-red-900">Revoke Certificate</h3>
                <p id="revoke-modal-subtitle" class="text-xs text-red-700 mt-0.5"></p>
            </div>
            <button type="button" data-close-modal="revoke-modal" class="h-8 w-8 rounded-lg border border-red-200 text-red-700 hover:bg-white font-bold cursor-pointer">
                ✕
            </button>
        </div>

        <form method="POST" action="certificates.php" id="revoke-modal-form" class="p-6 space-y-4">
            <?= csrf_field() ?>
            <input type="hidden" name="action" id="revoke-form-action" value="revoke_cert">
            <input type="hidden" name="cert_id" id="revoke-cert-id" value="">
            <input type="hidden" name="bulk_action" value="revoke">
            <input type="hidden" name="return_query" value="<?= e($currentQueryString) ?>">
            <div id="revoke-bulk-ids"></div>

            <div>
                <label for="revoke-reason-input" class="block text-xs font-semibold text-slate-700 mb-1">
                    Reason for Revocation (Optional)
                </label>
                <textarea
                    id="revoke-reason-input"
                    name="revoked_reason"
                    rows="3"
                    placeholder="e.g. Issued in error / superseded by replacement certificate"
                    class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm text-slate-900 focus:border-red-500 outline-none"
                ></textarea>
            </div>

            <div class="flex items-center justify-end gap-2.5">
                <button type="button" data-close-modal="revoke-modal" class="px-4 py-2 rounded-xl border border-slate-300 bg-white hover:bg-slate-50 text-xs font-semibold text-slate-700 cursor-pointer">
                    Cancel
                </button>
                <button type="submit" class="px-5 py-2 rounded-xl bg-red-600 hover:bg-red-700 text-white text-xs font-semibold cursor-pointer">
                    Confirm Revoke
                </button>
            </div>
        </form>
    </div>
</div>

<script>
(function () {
    // 1. Cohort Download Bar
    const cohortSelect = document.getElementById('cohort-download-select');
    const cohortBtns = document.querySelectorAll('.cohort-download-btn');

    function syncCohortBarButtons() {
        if (!cohortSelect) return;
        const opt = cohortSelect.selectedOptions[0];
        const hasCerts = opt && opt.value !== '' && Number(opt.dataset.count || 0) > 0;
        cohortBtns.forEach(btn => {
            btn.disabled = !hasCerts;
        });
    }

    if (cohortSelect) {
        cohortSelect.addEventListener('change', syncCohortBarButtons);
        syncCohortBarButtons();
    }

    cohortBtns.forEach(btn => {
        btn.addEventListener('click', function () {
            if (!cohortSelect || !cohortSelect.value) return;
            const opt = cohortSelect.selectedOptions[0];
            if (!opt || Number(opt.dataset.count || 0) <= 0) {
                alert('Selected cohort has no certificates to download.');
                return;
            }
            const format = btn.dataset.cohortFormat;
            window.location.href = 'download.php?type=cohort&cohort_id=' + encodeURIComponent(cohortSelect.value) +
                                   '&format=' + encodeURIComponent(format);
        });
    });

    // 2. Bulk Selection Bar
    const selectAllCheckbox = document.getElementById('select-all-certs');
    const rowCheckboxes = Array.from(document.querySelectorAll('.cert-checkbox'));
    const bulkBar = document.getElementById('bulk-action-bar');
    const selectedCountEl = document.getElementById('selected-count');
    const clearSelectionBtn = document.getElementById('clear-selection-btn');

    function getSelectedIds() {
        return rowCheckboxes.filter(cb => cb.checked).map(cb => cb.value);
    }

    function syncBulkBar() {
        const ids = getSelectedIds();
        if (selectedCountEl) selectedCountEl.textContent = String(ids.length);
        if (bulkBar) bulkBar.classList.toggle('hidden', ids.length === 0);
        if (selectAllCheckbox) {
            selectAllCheckbox.checked = rowCheckboxes.length > 0 && ids.length === rowCheckboxes.length;
            selectAllCheckbox.indeterminate = ids.length > 0 && ids.length < rowCheckboxes.length;
        }
    }

    if (selectAllCheckbox) {
        selectAllCheckbox.addEventListener('change', function () {
            rowCheckboxes.forEach(cb => { cb.checked = selectAllCheckbox.checked; });
            syncBulkBar();
        });
    }
    rowCheckboxes.forEach(cb => cb.addEventListener('change', syncBulkBar));

    if (clearSelectionBtn) {
        clearSelectionBtn.addEventListener('click', function () {
            rowCheckboxes.forEach(cb => { cb.checked = false; });
            syncBulkBar();
        });
    }

    // Bulk Download Form Submission
    const bulkDownloadForm = document.getElementById('bulk-download-form');
    const bulkDownloadFormat = document.getElementById('bulk-download-format');
    const bulkDownloadIds = document.getElementById('bulk-download-ids');

    document.querySelectorAll('.bulk-download-btn').forEach(btn => {
        btn.addEventListener('click', function () {
            const ids = getSelectedIds();
            if (ids.length === 0) return;
            bulkDownloadFormat.value = btn.dataset.bulkDownload;
            bulkDownloadIds.innerHTML = '';
            ids.forEach(id => {
                const inp = document.createElement('input');
                inp.type = 'hidden';
                inp.name = 'ids[]';
                inp.value = id;
                bulkDownloadIds.appendChild(inp);
            });
            bulkDownloadForm.submit();
        });
    });

    // Bulk Reinstate
    const bulkReinstateBtn = document.getElementById('bulk-reinstate-btn');
    const bulkStatusForm = document.getElementById('bulk-status-form');
    const bulkStatusAction = document.getElementById('bulk-status-action');
    const bulkStatusReason = document.getElementById('bulk-status-reason');
    const bulkStatusIds = document.getElementById('bulk-status-ids');

    if (bulkReinstateBtn) {
        bulkReinstateBtn.addEventListener('click', function () {
            const ids = getSelectedIds();
            if (ids.length === 0) return;
            if (!confirm('Reinstate ' + ids.length + ' selected certificate(s)?')) return;
            bulkStatusAction.value = 'reinstate';
            bulkStatusReason.value = '';
            bulkStatusIds.innerHTML = '';
            ids.forEach(id => {
                const inp = document.createElement('input');
                inp.type = 'hidden';
                inp.name = 'ids[]';
                inp.value = id;
                bulkStatusIds.appendChild(inp);
            });
            bulkStatusForm.submit();
        });
    }

    // Modal Helpers
    function openModal(id) {
        const el = document.getElementById(id);
        if (el) el.classList.remove('hidden');
    }
    function closeModal(id) {
        const el = document.getElementById(id);
        if (el) el.classList.add('hidden');
    }

    document.querySelectorAll('[data-close-modal]').forEach(btn => {
        btn.addEventListener('click', () => closeModal(btn.dataset.closeModal));
    });
    ['preview-modal', 'edit-modal', 'revoke-modal'].forEach(modalId => {
        const modal = document.getElementById(modalId);
        if (modal) {
            modal.addEventListener('click', (e) => {
                if (e.target === modal) closeModal(modalId);
            });
        }
    });

    // 3. Preview Modal
    const previewImg = document.getElementById('modal-preview-img');
    const previewCertNo = document.getElementById('modal-preview-cert-no');
    const previewStudent = document.getElementById('modal-preview-student');
    const previewCourse = document.getElementById('modal-preview-course');
    const previewCenter = document.getElementById('modal-preview-center');
    const previewAward = document.getElementById('modal-preview-award');
    const previewVerifyInput = document.getElementById('modal-preview-verify-input');
    const previewOpenVerify = document.getElementById('modal-open-verify-link');
    const previewDownloadPdf = document.getElementById('modal-download-pdf');
    const previewDownloadPng = document.getElementById('modal-download-png');
    const modalCopyVerifyBtn = document.getElementById('modal-copy-verify-btn');

    document.querySelectorAll('.preview-cert-btn').forEach(btn => {
        btn.addEventListener('click', function () {
            const d = btn.dataset;
            previewCertNo.textContent = d.certNo || '';
            previewStudent.textContent = d.student || '';
            previewCourse.textContent = (d.course || '') + ' (' + (d.duration || '') + ')';
            previewCenter.textContent = d.center || '';
            previewAward.textContent = d.awardHuman || '';
            previewVerifyInput.value = d.verifyUrl || '';
            previewOpenVerify.href = d.verifyRel || '#';
            previewDownloadPdf.href = 'download.php?type=single&id=' + encodeURIComponent(d.id) + '&format=pdf';
            previewDownloadPng.href = 'download.php?type=single&id=' + encodeURIComponent(d.id) + '&format=png';
            previewImg.src = '../cert-preview.php?id=' + encodeURIComponent(d.id) + '&thumb=1&v=' + Date.now();
            openModal('preview-modal');
        });
    });

    if (modalCopyVerifyBtn) {
        modalCopyVerifyBtn.addEventListener('click', async function () {
            const val = previewVerifyInput.value;
            if (!val) return;
            const orig = modalCopyVerifyBtn.textContent;
            try {
                await navigator.clipboard.writeText(val);
            } catch (e) {
                previewVerifyInput.select();
                document.execCommand('copy');
            }
            modalCopyVerifyBtn.textContent = 'Copied!';
            setTimeout(() => { modalCopyVerifyBtn.textContent = orig; }, 1800);
        });
    }

    // 4. Edit Modal
    const editDurationPreset = document.getElementById('edit-duration-preset');
    const editDurationCustomWrap = document.getElementById('edit-duration-custom-wrap');
    const editDurationCustom = document.getElementById('edit-duration-custom');

    function syncEditDurationUI() {
        const isCustom = editDurationPreset && editDurationPreset.value === '__custom__';
        if (editDurationCustomWrap) {
            editDurationCustomWrap.classList.toggle('hidden', !isCustom);
        }
    }
    if (editDurationPreset) {
        editDurationPreset.addEventListener('change', syncEditDurationUI);
    }

    document.querySelectorAll('.edit-cert-btn').forEach(btn => {
        btn.addEventListener('click', function () {
            const d = btn.dataset;
            document.getElementById('edit-cert-id').value = d.id || '';
            document.getElementById('edit-modal-cert-no').textContent = d.certNo || '';
            document.getElementById('edit-student-name').value = d.student || '';
            document.getElementById('edit-course-id').value = d.courseId || '';
            document.getElementById('edit-center-id').value = d.centerId || '';
            document.getElementById('edit-award-date').value = d.awardDate || '';
            document.getElementById('edit-cohort-id').value = d.cohortId || '';

            const dur = d.duration || '';
            const hasPreset = Array.from(editDurationPreset.options).some(opt => opt.value === dur);
            if (hasPreset) {
                editDurationPreset.value = dur;
                editDurationCustom.value = '';
            } else {
                editDurationPreset.value = '__custom__';
                editDurationCustom.value = dur;
            }
            syncEditDurationUI();
            openModal('edit-modal');
        });
    });

    // 5. Revoke Modal (Single + Bulk)
    const revokeSubtitle = document.getElementById('revoke-modal-subtitle');
    const revokeFormAction = document.getElementById('revoke-form-action');
    const revokeCertId = document.getElementById('revoke-cert-id');
    const revokeBulkIds = document.getElementById('revoke-bulk-ids');
    const revokeReasonInput = document.getElementById('revoke-reason-input');

    document.querySelectorAll('.revoke-cert-btn').forEach(btn => {
        btn.addEventListener('click', function () {
            const d = btn.dataset;
            revokeFormAction.value = 'revoke_cert';
            revokeCertId.value = d.id || '';
            revokeBulkIds.innerHTML = '';
            revokeReasonInput.value = '';
            revokeSubtitle.textContent = (d.certNo || '') + ' — ' + (d.student || '');
            openModal('revoke-modal');
        });
    });

    const bulkRevokeBtn = document.getElementById('bulk-revoke-btn');
    if (bulkRevokeBtn) {
        bulkRevokeBtn.addEventListener('click', function () {
            const ids = getSelectedIds();
            if (ids.length === 0) return;
            revokeFormAction.value = 'bulk_status';
            revokeCertId.value = '';
            revokeBulkIds.innerHTML = '';
            ids.forEach(id => {
                const inp = document.createElement('input');
                inp.type = 'hidden';
                inp.name = 'ids[]';
                inp.value = id;
                revokeBulkIds.appendChild(inp);
            });
            revokeReasonInput.value = '';
            revokeSubtitle.textContent = 'Revoking ' + ids.length + ' selected certificate(s)';
            openModal('revoke-modal');
        });
    }
})();
</script>

<?php require __DIR__ . '/_layout_bottom.php'; ?>
