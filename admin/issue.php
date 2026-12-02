<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/Bootstrap.php';

use App\Auth;
use App\CertificateNumberService;
use App\CertificateRepository;
use App\Database;
use App\Settings;

Auth::requireAdmin();

$courses = Database::fetchAll(
    'SELECT id, name, code, default_duration FROM courses WHERE is_active = 1 ORDER BY name ASC'
);
$studyCenters = Database::fetchAll(
    'SELECT id, name, code, location, next_sequence FROM study_centers WHERE is_active = 1 ORDER BY name ASC'
);
$cohorts = Database::fetchAll(
    'SELECT id, name, award_date, training_duration FROM cohorts ORDER BY created_at DESC, id DESC'
);

$defaultDuration = Settings::get('default_duration', 'four (4) months');
$today = date('Y-m-d');

$firstCourseId = $courses !== [] ? (int) $courses[0]['id'] : 0;
$firstCourseDuration = $courses !== [] ? (string) $courses[0]['default_duration'] : $defaultDuration;
$firstCenterId = $studyCenters !== [] ? (int) $studyCenters[0]['id'] : 0;

$initialPreset = in_array($firstCourseDuration, DURATION_PRESETS, true) ? $firstCourseDuration : '__custom__';
$initialCustomDuration = $initialPreset === '__custom__' ? $firstCourseDuration : '';

$form = [
    'student_name' => '',
    'course_id' => $firstCourseId,
    'study_center_id' => $firstCenterId,
    'use_custom_cert_no' => false,
    'custom_cert_no' => '',
    'duration_preset' => $initialPreset,
    'duration_custom' => $initialCustomDuration,
    'award_date' => $today,
    'cohort_mode' => 'none',
    'cohort_id' => '',
    'new_cohort_name' => '',
    'new_cohort_description' => '',
];

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $form['student_name'] = trim((string) ($_POST['student_name'] ?? ''));
    $form['course_id'] = (int) ($_POST['course_id'] ?? 0);
    $form['study_center_id'] = (int) ($_POST['study_center_id'] ?? 0);
    $form['use_custom_cert_no'] = !empty($_POST['use_custom_cert_no']);
    $form['custom_cert_no'] = trim((string) ($_POST['custom_cert_no'] ?? ''));
    $form['duration_preset'] = (string) ($_POST['duration_preset'] ?? '');
    $form['duration_custom'] = trim((string) ($_POST['duration_custom'] ?? ''));
    $form['award_date'] = trim((string) ($_POST['award_date'] ?? $today));
    $form['cohort_mode'] = (string) ($_POST['cohort_mode'] ?? 'none');
    $form['cohort_id'] = (string) ($_POST['cohort_id'] ?? '');
    $form['new_cohort_name'] = trim((string) ($_POST['new_cohort_name'] ?? ''));
    $form['new_cohort_description'] = trim((string) ($_POST['new_cohort_description'] ?? ''));

    if ($form['student_name'] === '') {
        $errors[] = 'Student full name is required.';
    }

    $validCourseIds = array_column($courses, 'id');
    if ($form['course_id'] <= 0 || !in_array($form['course_id'], array_map('intval', $validCourseIds), true)) {
        $errors[] = 'Please select a valid active course.';
    }

    $validCenterIds = array_column($studyCenters, 'id');
    if ($form['study_center_id'] <= 0 || !in_array($form['study_center_id'], array_map('intval', $validCenterIds), true)) {
        $errors[] = 'Please select a valid active study center.';
    }

    $dt = DateTimeImmutable::createFromFormat('Y-m-d', $form['award_date']);
    if (!$dt || $dt->format('Y-m-d') !== $form['award_date']) {
        $errors[] = 'Please provide a valid date awarded (YYYY-MM-DD).';
    }

    if ($form['duration_preset'] === '__custom__') {
        $resolvedDuration = $form['duration_custom'];
        if ($resolvedDuration === '') {
            $errors[] = 'Please enter a custom training duration.';
        }
    } elseif (in_array($form['duration_preset'], DURATION_PRESETS, true)) {
        $resolvedDuration = $form['duration_preset'];
    } else {
        $resolvedDuration = $defaultDuration;
    }

    if ($form['use_custom_cert_no'] && $form['custom_cert_no'] === '') {
        $errors[] = 'Please enter the custom certificate number or uncheck the custom number option.';
    }

    if (!in_array($form['cohort_mode'], ['none', 'existing', 'new'], true)) {
        $form['cohort_mode'] = 'none';
    }
    if ($form['cohort_mode'] === 'existing' && (int) $form['cohort_id'] <= 0) {
        $errors[] = 'Please choose an existing cohort or select another cohort option.';
    }
    if ($form['cohort_mode'] === 'new' && $form['new_cohort_name'] === '') {
        $errors[] = 'Please enter a name for the new cohort.';
    }

    if ($errors === []) {
        try {
            $issued = CertificateRepository::issueSingle([
                'student_name' => $form['student_name'],
                'course_id' => $form['course_id'],
                'study_center_id' => $form['study_center_id'],
                'training_duration' => $resolvedDuration,
                'award_date' => $form['award_date'],
                'custom_cert_no' => $form['use_custom_cert_no'] ? $form['custom_cert_no'] : '',
                'cohort_mode' => $form['cohort_mode'],
                'cohort_id' => $form['cohort_mode'] === 'existing' ? (int) $form['cohort_id'] : null,
                'new_cohort_name' => $form['cohort_mode'] === 'new' ? $form['new_cohort_name'] : '',
                'new_cohort_description' => $form['cohort_mode'] === 'new' ? $form['new_cohort_description'] : '',
            ], (int) Auth::id());

            $_SESSION['last_issued_cert_id'] = (int) ($issued['id'] ?? 0);
            flash('success', 'Certificate ' . ($issued['certificate_number'] ?? '') . ' issued successfully.');
            redirect('issue.php?issued=1');
        } catch (Throwable $e) {
            $errors[] = $e->getMessage();
        }
    }
}

$lastIssuedCert = null;
if (!empty($_GET['issued']) && !empty($_SESSION['last_issued_cert_id'])) {
    $lastIssuedCert = CertificateRepository::findById((int) $_SESSION['last_issued_cert_id']);
}

$initialNextNumber = [
    'certificate_number' => 'GSUM/00001/' . substr($form['award_date'], 0, 4),
    'center_name' => '',
];
if ((int) $form['study_center_id'] > 0 && preg_match('/^\d{4}-\d{2}-\d{2}$/', $form['award_date'])) {
    try {
        $initialNextNumber = CertificateNumberService::previewNext(
            (int) $form['study_center_id'],
            (int) substr($form['award_date'], 0, 4)
        );
    } catch (Throwable) {
        // Fallback already set
    }
}

$resolvedPreviewDuration = $form['duration_preset'] === '__custom__'
    ? ($form['duration_custom'] !== '' ? $form['duration_custom'] : $defaultDuration)
    : (in_array($form['duration_preset'], DURATION_PRESETS, true) ? $form['duration_preset'] : $defaultDuration);

$pageTitle = 'Issue Certificate';
$activeNav = 'issue';
require __DIR__ . '/_layout_top.php';
?>

<div class="space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold text-navy font-serif">Issue Single Certificate</h1>
            <p class="text-sm text-slate-600 mt-1">
                Generate a verified certificate with automatic study-center numbering, QR code, and instant PDF/PNG downloads.
            </p>
        </div>
        <div class="flex items-center gap-2">
            <a href="bulk-upload.php"
               class="inline-flex items-center gap-2 px-4 py-2 rounded-lg border border-slate-300 bg-white text-slate-700 text-sm font-medium hover:bg-slate-50 transition">
                <span>Bulk Excel Upload</span>
            </a>
            <a href="certificates.php"
               class="inline-flex items-center gap-2 px-4 py-2 rounded-lg border border-slate-300 bg-white text-slate-700 text-sm font-medium hover:bg-slate-50 transition">
                <span>All Certificates</span>
            </a>
        </div>
    </div>

    <?php if ($courses === [] || $studyCenters === []): ?>
        <div class="rounded-xl border border-amber-300 bg-amber-50 p-4 text-amber-900 text-sm">
            <strong>Setup required:</strong> At least one active Course and one active Study Center are required before issuing certificates.
            Please check <a href="courses.php" class="underline font-semibold">Courses</a> and
            <a href="study-centers.php" class="underline font-semibold">Study Centers</a>.
        </div>
    <?php endif; ?>

    <?php if ($errors !== []): ?>
        <div class="rounded-xl border border-red-200 bg-red-50 p-4 text-red-800 text-sm">
            <p class="font-semibold mb-1">Please fix the following before issuing:</p>
            <ul class="list-disc pl-5 space-y-0.5">
                <?php foreach ($errors as $err): ?>
                    <li><?= e($err) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
        <!-- Left Card: Issue Form -->
        <div class="lg:col-span-7 bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
            <div class="px-6 py-4 border-b border-slate-100 bg-slate-50/70 flex items-center justify-between">
                <div>
                    <h2 class="text-base font-semibold text-slate-900">Certificate Details</h2>
                    <p class="text-xs text-slate-500">All fields update the live preview in real time.</p>
                </div>
                <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-medium bg-navy/10 text-navy">
                    Auto-Numbered
                </span>
            </div>

            <form method="POST" action="issue.php" id="issue-cert-form" class="p-6 space-y-5">
                <?= csrf_field() ?>

                <!-- Student Full Name -->
                <div>
                    <label for="student_name" class="block text-sm font-semibold text-slate-800 mb-1.5">
                        Student Full Name <span class="text-red-500">*</span>
                    </label>
                    <input
                        type="text"
                        id="student_name"
                        name="student_name"
                        value="<?= e($form['student_name']) ?>"
                        required
                        autocomplete="off"
                        placeholder="e.g. CHUKWUDI EMMANUEL OKAFOR"
                        class="w-full rounded-xl border border-slate-300 px-4 py-2.5 text-sm text-slate-900 focus:border-navy focus:ring-2 focus:ring-navy/20 outline-none transition"
                    >
                    <p class="text-xs text-slate-500 mt-1">Displayed in uppercase on the certificate.</p>
                </div>

                <!-- Course & Study Center -->
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label for="course_id" class="block text-sm font-semibold text-slate-800 mb-1.5">
                            Course <span class="text-red-500">*</span>
                        </label>
                        <select
                            id="course_id"
                            name="course_id"
                            required
                            class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm text-slate-900 bg-white focus:border-navy focus:ring-2 focus:ring-navy/20 outline-none transition"
                        >
                            <?php foreach ($courses as $course): ?>
                                <option
                                    value="<?= (int) $course['id'] ?>"
                                    data-duration="<?= e($course['default_duration']) ?>"
                                    data-name="<?= e($course['name']) ?>"
                                    <?= (int) $form['course_id'] === (int) $course['id'] ? 'selected' : '' ?>
                                >
                                    <?= e($course['name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div>
                        <label for="study_center_id" class="block text-sm font-semibold text-slate-800 mb-1.5">
                            Study Center <span class="text-red-500">*</span>
                        </label>
                        <select
                            id="study_center_id"
                            name="study_center_id"
                            required
                            class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm text-slate-900 bg-white focus:border-navy focus:ring-2 focus:ring-navy/20 outline-none transition"
                        >
                            <?php foreach ($studyCenters as $center): ?>
                                <option
                                    value="<?= (int) $center['id'] ?>"
                                    data-code="<?= e($center['code']) ?>"
                                    data-name="<?= e($center['name']) ?>"
                                    <?= (int) $form['study_center_id'] === (int) $center['id'] ? 'selected' : '' ?>
                                >
                                    <?= e($center['name']) ?> (<?= e($center['code']) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <!-- Custom / Existing Registration Number Toggle -->
                <div class="rounded-xl border border-slate-200 bg-slate-50/70 p-4 space-y-3">
                    <label class="inline-flex items-center gap-2.5 cursor-pointer select-none">
                        <input
                            type="checkbox"
                            id="use_custom_cert_no"
                            name="use_custom_cert_no"
                            value="1"
                            <?= $form['use_custom_cert_no'] ? 'checked' : '' ?>
                            class="h-4 w-4 rounded border-slate-300 text-navy focus:ring-navy"
                        >
                        <span class="text-sm font-medium text-slate-800">Use custom / existing registration number</span>
                    </label>
                    <div id="custom_cert_wrap" class="<?= $form['use_custom_cert_no'] ? '' : 'hidden' ?>">
                        <input
                            type="text"
                            id="custom_cert_no"
                            name="custom_cert_no"
                            value="<?= e($form['custom_cert_no']) ?>"
                            placeholder="e.g. GSUM/00019/2026"
                            class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2 text-sm font-mono uppercase text-slate-900 focus:border-navy focus:ring-2 focus:ring-navy/20 outline-none"
                        >
                        <p class="text-xs text-slate-500 mt-1">
                            Leave unchecked to automatically allocate the next sequential number for the selected study center and award year.
                        </p>
                    </div>
                </div>

                <!-- Training Duration Selector -->
                <div class="rounded-xl border border-slate-200 p-4 space-y-3">
                    <div class="flex items-center justify-between gap-2">
                        <label for="duration_preset" class="block text-sm font-semibold text-slate-800">
                            Training Duration <span class="text-red-500">*</span>
                        </label>
                        <span class="text-xs text-slate-500">Syncs with course default until customized</span>
                    </div>

                    <select
                        id="duration_preset"
                        name="duration_preset"
                        class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm text-slate-900 bg-white focus:border-navy focus:ring-2 focus:ring-navy/20 outline-none"
                    >
                        <?php foreach (DURATION_PRESETS as $preset): ?>
                            <option value="<?= e($preset) ?>" <?= $form['duration_preset'] === $preset ? 'selected' : '' ?>>
                                <?= e($preset) ?>
                            </option>
                        <?php endforeach; ?>
                        <option value="__custom__" <?= $form['duration_preset'] === '__custom__' ? 'selected' : '' ?>>
                            Custom duration...
                        </option>
                    </select>

                    <div id="duration_custom_wrap" class="<?= $form['duration_preset'] === '__custom__' ? '' : 'hidden' ?>">
                        <input
                            type="text"
                            id="duration_custom"
                            name="duration_custom"
                            value="<?= e($form['duration_custom']) ?>"
                            placeholder="e.g. five (5) months"
                            class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm text-slate-900 focus:border-navy focus:ring-2 focus:ring-navy/20 outline-none"
                        >
                    </div>

                    <div class="rounded-lg bg-cream border border-gold/40 px-3.5 py-2.5 text-xs text-slate-700">
                        <span class="uppercase tracking-wider text-[10px] font-semibold text-slate-500 block mb-0.5">Duration Line Preview</span>
                        <span class="italic font-medium text-slate-900">
                            has successfully completed <span id="duration-line-preview" class="text-navy font-semibold not-italic"><?= e($resolvedPreviewDuration) ?></span> of intensive training in
                        </span>
                    </div>
                </div>

                <!-- Date Awarded -->
                <div>
                    <label for="award_date" class="block text-sm font-semibold text-slate-800 mb-1.5">
                        Date Awarded <span class="text-red-500">*</span>
                    </label>
                    <input
                        type="date"
                        id="award_date"
                        name="award_date"
                        value="<?= e($form['award_date']) ?>"
                        required
                        class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm text-slate-900 focus:border-navy focus:ring-2 focus:ring-navy/20 outline-none"
                    >
                    <p class="text-xs text-slate-600 mt-1.5">
                        Certificate text:
                        <span id="award-date-text-preview" class="font-medium text-navy"><?= e(format_award_date($form['award_date'])) ?></span>
                    </p>
                </div>

                <!-- Cohort (Optional) -->
                <div class="rounded-xl border border-slate-200 p-4 space-y-3">
                    <span class="block text-sm font-semibold text-slate-800">Cohort (Optional)</span>
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5">
                        <label class="flex items-center gap-2 rounded-lg border border-slate-200 px-3 py-2 cursor-pointer hover:bg-slate-50">
                            <input type="radio" name="cohort_mode" value="none" <?= $form['cohort_mode'] === 'none' ? 'checked' : '' ?> class="text-navy focus:ring-navy">
                            <span class="text-xs font-medium text-slate-700">None</span>
                        </label>
                        <label class="flex items-center gap-2 rounded-lg border border-slate-200 px-3 py-2 cursor-pointer hover:bg-slate-50">
                            <input type="radio" name="cohort_mode" value="existing" <?= $form['cohort_mode'] === 'existing' ? 'checked' : '' ?> class="text-navy focus:ring-navy">
                            <span class="text-xs font-medium text-slate-700">Existing Cohort</span>
                        </label>
                        <label class="flex items-center gap-2 rounded-lg border border-slate-200 px-3 py-2 cursor-pointer hover:bg-slate-50">
                            <input type="radio" name="cohort_mode" value="new" <?= $form['cohort_mode'] === 'new' ? 'checked' : '' ?> class="text-navy focus:ring-navy">
                            <span class="text-xs font-medium text-slate-700">Create New Cohort</span>
                        </label>
                    </div>

                    <div id="cohort_existing_wrap" class="<?= $form['cohort_mode'] === 'existing' ? '' : 'hidden' ?>">
                        <select
                            id="cohort_id"
                            name="cohort_id"
                            class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm text-slate-900 bg-white focus:border-navy focus:ring-2 focus:ring-navy/20 outline-none"
                        >
                            <option value="">-- Select a Cohort --</option>
                            <?php foreach ($cohorts as $cohort): ?>
                                <option value="<?= (int) $cohort['id'] ?>" <?= (string) $form['cohort_id'] === (string) $cohort['id'] ? 'selected' : '' ?>>
                                    <?= e($cohort['name']) ?>
                                    <?php if (!empty($cohort['award_date'])): ?>
                                        (<?= e(format_human_date((string) $cohort['award_date'])) ?>)
                                    <?php endif; ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div id="cohort_new_wrap" class="<?= $form['cohort_mode'] === 'new' ? '' : 'hidden' ?> space-y-2.5">
                        <input
                            type="text"
                            id="new_cohort_name"
                            name="new_cohort_name"
                            value="<?= e($form['new_cohort_name']) ?>"
                            placeholder="e.g. Umuahia Solar Batch - <?= e(date('M Y')) ?>"
                            class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm text-slate-900 focus:border-navy focus:ring-2 focus:ring-navy/20 outline-none"
                        >
                        <input
                            type="text"
                            id="new_cohort_description"
                            name="new_cohort_description"
                            value="<?= e($form['new_cohort_description']) ?>"
                            placeholder="Optional cohort description or notes"
                            class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm text-slate-900 focus:border-navy focus:ring-2 focus:ring-navy/20 outline-none"
                        >
                    </div>
                </div>

                <div class="pt-2">
                    <button
                        type="submit"
                        <?= ($courses === [] || $studyCenters === []) ? 'disabled' : '' ?>
                        style="background-color: #1f1f8a;"
                        class="w-full inline-flex items-center justify-center gap-2 rounded-xl bg-navy hover:bg-navy-deep disabled:opacity-50 disabled:cursor-not-allowed text-white font-semibold px-5 py-3 text-sm shadow-sm transition cursor-pointer"
                    >
                        <span>Issue &amp; Generate Certificate</span>
                    </button>
                </div>
            </form>
        </div>

        <!-- Right Card: Last Issued Preview & Live Certificate Summary -->
        <div class="lg:col-span-5 space-y-6">
            <?php if ($lastIssuedCert): ?>
                <?php
                $issuedId = (int) $lastIssuedCert['id'];
                $issuedNo = (string) $lastIssuedCert['certificate_number'];
                $verifyUrl = portal_base_url() . '/verify.php?cert=' . rawurlencode($issuedNo);
                $verifyRel = '../verify.php?cert=' . rawurlencode($issuedNo);
                ?>
                <div class="bg-white rounded-2xl border-2 border-emerald-400 shadow-sm overflow-hidden">
                    <div class="bg-emerald-50 border-b border-emerald-200 px-5 py-4 flex items-start justify-between gap-3">
                        <div>
                            <span class="inline-flex items-center gap-1.5 text-xs font-bold uppercase tracking-wider text-emerald-700">
                                <span class="h-2 w-2 rounded-full bg-emerald-500"></span>
                                Certificate Issued Successfully
                            </span>
                            <h3 class="text-base font-bold text-slate-900 mt-1"><?= e(strtoupper((string) $lastIssuedCert['student_name'])) ?></h3>
                            <p class="text-xs font-mono font-semibold text-navy mt-0.5"><?= e($issuedNo) ?></p>
                        </div>
                        <a href="issue.php" class="text-xs font-medium text-emerald-800 hover:underline whitespace-nowrap">
                            New Entry
                        </a>
                    </div>

                    <div class="p-5 space-y-4">
                        <div class="rounded-xl border border-slate-200 bg-slate-100 overflow-hidden aspect-[1.414/1] flex items-center justify-center">
                            <img
                                src="../cert-preview.php?id=<?= $issuedId ?>&thumb=1&v=<?= time() ?>"
                                alt="Certificate preview for <?= e($issuedNo) ?>"
                                class="w-full h-full object-contain"
                            >
                        </div>

                        <div class="grid grid-cols-2 gap-2.5">
                            <a
                                href="download.php?type=single&id=<?= $issuedId ?>&format=pdf"
                                style="background-color: #1f1f8a;"
                                class="inline-flex items-center justify-center gap-1.5 rounded-xl bg-navy hover:bg-navy-deep text-white text-xs font-semibold px-3.5 py-2.5 transition"
                            >
                                Download PDF
                            </a>
                            <a
                                href="download.php?type=single&id=<?= $issuedId ?>&format=png"
                                style="background-color: #f26a2e;"
                                class="inline-flex items-center justify-center gap-1.5 rounded-xl bg-solar hover:bg-solar-deep text-white text-xs font-semibold px-3.5 py-2.5 transition"
                            >
                                Download PNG
                            </a>
                            <button
                                type="button"
                                id="copy-verify-link-btn"
                                data-url="<?= e($verifyUrl) ?>"
                                class="inline-flex items-center justify-center gap-1.5 rounded-xl border border-slate-300 bg-white hover:bg-slate-50 text-slate-700 text-xs font-semibold px-3.5 py-2.5 transition cursor-pointer"
                            >
                                Copy Verification Link
                            </button>
                            <a
                                href="<?= e($verifyRel) ?>"
                                target="_blank"
                                rel="noopener"
                                class="inline-flex items-center justify-center gap-1.5 rounded-xl border border-slate-300 bg-white hover:bg-slate-50 text-slate-700 text-xs font-semibold px-3.5 py-2.5 transition"
                            >
                                Open Verification Page
                            </a>
                        </div>
                    </div>
                </div>
            <?php endif; ?>

            <!-- Live Certificate Summary Card -->
            <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
                <div class="px-5 py-4 border-b border-slate-100 bg-gradient-to-r from-navy to-navy-deep text-white flex items-center justify-between">
                    <div>
                        <span class="text-[11px] uppercase tracking-widest text-gold-bright font-semibold block">Live Summary</span>
                        <h2 class="text-base font-bold font-serif">Certificate Draft Preview</h2>
                    </div>
                    <span id="preview-cert-no" class="font-mono text-xs font-bold px-2.5 py-1 rounded-lg bg-white/15 text-white border border-white/20">
                        <?= e($initialNextNumber['certificate_number']) ?>
                    </span>
                </div>

                <div class="p-6 bg-cream/60">
                    <div class="rounded-xl border-2 border-gold/60 bg-white p-5 text-center space-y-3 shadow-inner">
                        <div class="text-[10px] font-bold tracking-[0.2em] uppercase text-solar">
                            GLAD Solar &amp; CCTV Academy
                        </div>
                        <div class="text-xs uppercase tracking-widest text-slate-500">Certificate of Completion</div>

                        <div class="py-2 border-y border-slate-100">
                            <p class="text-[11px] text-slate-500 mb-1">This is to certify that</p>
                            <p id="preview-student-name" class="text-lg font-bold text-navy font-serif tracking-wide break-words">
                                <?= $form['student_name'] !== '' ? e(strtoupper($form['student_name'])) : 'STUDENT FULL NAME' ?>
                            </p>
                        </div>

                        <p class="text-xs text-slate-600 leading-relaxed">
                            has successfully completed
                            <span id="preview-duration" class="font-semibold text-slate-900"><?= e($resolvedPreviewDuration) ?></span>
                            of intensive training in
                        </p>

                        <p id="preview-course-name" class="text-sm font-bold text-slate-900">
                            <?= e($courses[0]['name'] ?? 'Select a course') ?>
                        </p>

                        <p id="preview-award-date" class="text-xs text-slate-600 italic pt-1">
                            <?= e(format_award_date($form['award_date'])) ?>
                        </p>

                        <div class="pt-3 border-t border-slate-100 grid grid-cols-2 gap-3 text-left text-xs">
                            <div>
                                <span class="text-[10px] uppercase tracking-wider text-slate-400 block">Study Center</span>
                                <span id="preview-study-center" class="font-semibold text-slate-800">
                                    <?= e($studyCenters[0]['name'] ?? '—') ?>
                                </span>
                            </div>
                            <div>
                                <span class="text-[10px] uppercase tracking-wider text-slate-400 block">Certificate No.</span>
                                <span id="preview-cert-no-inline" class="font-mono font-semibold text-navy">
                                    <?= e($initialNextNumber['certificate_number']) ?>
                                </span>
                            </div>
                        </div>

                        <div id="preview-cohort-row" class="hidden pt-2 border-t border-slate-100 text-xs text-slate-600">
                            Cohort: <span id="preview-cohort-name" class="font-semibold text-slate-900"></span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
(function () {
    const studentInput = document.getElementById('student_name');
    const courseSelect = document.getElementById('course_id');
    const centerSelect = document.getElementById('study_center_id');
    const useCustomCheckbox = document.getElementById('use_custom_cert_no');
    const customCertWrap = document.getElementById('custom_cert_wrap');
    const customCertInput = document.getElementById('custom_cert_no');
    const durationPreset = document.getElementById('duration_preset');
    const durationCustomWrap = document.getElementById('duration_custom_wrap');
    const durationCustomInput = document.getElementById('duration_custom');
    const awardDateInput = document.getElementById('award_date');
    const cohortRadios = document.querySelectorAll('input[name="cohort_mode"]');
    const cohortExistingWrap = document.getElementById('cohort_existing_wrap');
    const cohortExistingSelect = document.getElementById('cohort_id');
    const cohortNewWrap = document.getElementById('cohort_new_wrap');
    const cohortNewInput = document.getElementById('new_cohort_name');

    const previewStudent = document.getElementById('preview-student-name');
    const previewCourse = document.getElementById('preview-course-name');
    const previewCenter = document.getElementById('preview-study-center');
    const previewCertTop = document.getElementById('preview-cert-no');
    const previewCertInline = document.getElementById('preview-cert-no-inline');
    const previewDuration = document.getElementById('preview-duration');
    const durationLinePreview = document.getElementById('duration-line-preview');
    const previewAwardDate = document.getElementById('preview-award-date');
    const awardDateTextPreview = document.getElementById('award-date-text-preview');
    const previewCohortRow = document.getElementById('preview-cohort-row');
    const previewCohortName = document.getElementById('preview-cohort-name');

    let durationTouchedByUser = <?= $_SERVER['REQUEST_METHOD'] === 'POST' ? 'true' : 'false' ?>;
    let latestAutoNumber = <?= json_encode($initialNextNumber['certificate_number']) ?>;

    function formatAwardDateJS(ymd) {
        if (!/^\d{4}-\d{2}-\d{2}$/.test(ymd)) {
            return 'Awarded on ' + ymd;
        }
        const parts = ymd.split('-').map(Number);
        const dt = new Date(parts[0], parts[1] - 1, parts[2]);
        if (Number.isNaN(dt.getTime())) {
            return 'Awarded on ' + ymd;
        }
        const months = [
            'January', 'February', 'March', 'April', 'May', 'June',
            'July', 'August', 'September', 'October', 'November', 'December'
        ];
        const day = dt.getDate();
        let suffix = 'th';
        if (![11, 12, 13].includes(day % 100)) {
            if (day % 10 === 1) suffix = 'st';
            else if (day % 10 === 2) suffix = 'nd';
            else if (day % 10 === 3) suffix = 'rd';
        }
        return 'Awarded this ' + day + suffix + ' day of ' + months[dt.getMonth()] + ', ' + dt.getFullYear();
    }

    function getResolvedDuration() {
        if (!durationPreset) return '';
        if (durationPreset.value === '__custom__') {
            return (durationCustomInput?.value || '').trim() || 'custom duration';
        }
        return durationPreset.value;
    }

    function syncDurationUI() {
        const isCustom = durationPreset && durationPreset.value === '__custom__';
        if (durationCustomWrap) {
            durationCustomWrap.classList.toggle('hidden', !isCustom);
        }
        const text = getResolvedDuration();
        if (previewDuration) previewDuration.textContent = text;
        if (durationLinePreview) durationLinePreview.textContent = text;
    }

    function applyDurationValue(val) {
        if (!durationPreset || !val) return;
        const hasPreset = Array.from(durationPreset.options).some(opt => opt.value === val);
        if (hasPreset) {
            durationPreset.value = val;
        } else {
            durationPreset.value = '__custom__';
            if (durationCustomInput) durationCustomInput.value = val;
        }
        syncDurationUI();
    }

    function syncCertNumberDisplay() {
        const useCustom = useCustomCheckbox && useCustomCheckbox.checked;
        if (customCertWrap) {
            customCertWrap.classList.toggle('hidden', !useCustom);
        }
        let num = latestAutoNumber;
        if (useCustom) {
            const val = (customCertInput?.value || '').trim().toUpperCase();
            num = val !== '' ? val : 'CUSTOM NUMBER';
        }
        if (previewCertTop) previewCertTop.textContent = num;
        if (previewCertInline) previewCertInline.textContent = num;
    }

    async function fetchNextNumber() {
        if (!centerSelect || !centerSelect.value || !awardDateInput || !awardDateInput.value) return;
        try {
            const url = 'api/next-number.php?study_center_id=' + encodeURIComponent(centerSelect.value) +
                        '&award_date=' + encodeURIComponent(awardDateInput.value);
            const res = await fetch(url, { headers: { 'Accept': 'application/json' } });
            if (!res.ok) return;
            const data = await res.json();
            if (data && data.certificate_number) {
                latestAutoNumber = data.certificate_number;
                syncCertNumberDisplay();
            }
        } catch (err) {
            // Keep existing preview number if offline/error
        }
    }

    function syncStudentAndCourse() {
        if (previewStudent && studentInput) {
            const val = studentInput.value.trim();
            previewStudent.textContent = val !== '' ? val.toUpperCase() : 'STUDENT FULL NAME';
        }
        if (previewCourse && courseSelect && courseSelect.selectedOptions.length > 0) {
            const opt = courseSelect.selectedOptions[0];
            previewCourse.textContent = opt.dataset.name || opt.textContent.trim();
        }
        if (previewCenter && centerSelect && centerSelect.selectedOptions.length > 0) {
            const opt = centerSelect.selectedOptions[0];
            previewCenter.textContent = opt.dataset.name || opt.textContent.trim();
        }
    }

    function syncAwardDate() {
        if (!awardDateInput) return;
        const formatted = formatAwardDateJS(awardDateInput.value);
        if (previewAwardDate) previewAwardDate.textContent = formatted;
        if (awardDateTextPreview) awardDateTextPreview.textContent = formatted;
    }

    function syncCohortUI() {
        const selected = document.querySelector('input[name="cohort_mode"]:checked')?.value || 'none';
        if (cohortExistingWrap) cohortExistingWrap.classList.toggle('hidden', selected !== 'existing');
        if (cohortNewWrap) cohortNewWrap.classList.toggle('hidden', selected !== 'new');

        let cohortLabel = '';
        if (selected === 'existing' && cohortExistingSelect && cohortExistingSelect.value) {
            cohortLabel = cohortExistingSelect.selectedOptions[0]?.textContent.trim() || '';
        } else if (selected === 'new' && cohortNewInput && cohortNewInput.value.trim() !== '') {
            cohortLabel = cohortNewInput.value.trim();
        }
        if (previewCohortRow && previewCohortName) {
            previewCohortRow.classList.toggle('hidden', cohortLabel === '');
            previewCohortName.textContent = cohortLabel;
        }
    }

    if (studentInput) studentInput.addEventListener('input', syncStudentAndCourse);

    if (courseSelect) {
        courseSelect.addEventListener('change', function () {
            syncStudentAndCourse();
            if (!durationTouchedByUser && courseSelect.selectedOptions.length > 0) {
                const def = courseSelect.selectedOptions[0].dataset.duration || '';
                if (def) applyDurationValue(def);
            }
        });
    }

    if (centerSelect) {
        centerSelect.addEventListener('change', function () {
            syncStudentAndCourse();
            fetchNextNumber();
        });
    }

    if (awardDateInput) {
        awardDateInput.addEventListener('change', function () {
            syncAwardDate();
            fetchNextNumber();
        });
        awardDateInput.addEventListener('input', syncAwardDate);
    }

    if (useCustomCheckbox) useCustomCheckbox.addEventListener('change', syncCertNumberDisplay);
    if (customCertInput) customCertInput.addEventListener('input', syncCertNumberDisplay);

    if (durationPreset) {
        durationPreset.addEventListener('change', function () {
            durationTouchedByUser = true;
            syncDurationUI();
        });
    }
    if (durationCustomInput) {
        durationCustomInput.addEventListener('input', function () {
            durationTouchedByUser = true;
            syncDurationUI();
        });
    }

    cohortRadios.forEach(r => r.addEventListener('change', syncCohortUI));
    if (cohortExistingSelect) cohortExistingSelect.addEventListener('change', syncCohortUI);
    if (cohortNewInput) cohortNewInput.addEventListener('input', syncCohortUI);

    const copyBtn = document.getElementById('copy-verify-link-btn');
    if (copyBtn) {
        copyBtn.addEventListener('click', async function () {
            const url = copyBtn.dataset.url || '';
            if (!url) return;
            const orig = copyBtn.textContent;
            try {
                await navigator.clipboard.writeText(url);
                copyBtn.textContent = 'Copied Link!';
            } catch (e) {
                const temp = document.createElement('input');
                temp.value = url;
                document.body.appendChild(temp);
                temp.select();
                document.execCommand('copy');
                document.body.removeChild(temp);
                copyBtn.textContent = 'Copied Link!';
            }
            setTimeout(() => { copyBtn.textContent = orig; }, 2000);
        });
    }

    syncStudentAndCourse();
    syncDurationUI();
    syncAwardDate();
    syncCertNumberDisplay();
    syncCohortUI();
})();
</script>

<?php require __DIR__ . '/_layout_bottom.php'; ?>
