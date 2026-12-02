<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/Bootstrap.php';

use App\Auth;
use App\CertificateNumberService;
use App\CertificateRepository;
use App\Database;
use App\ExcelImportService;
use App\Settings;

Auth::requireAdmin();

$courses = Database::fetchAll(
    'SELECT id, name, code, default_duration FROM courses WHERE is_active = 1 ORDER BY name ASC'
);
$studyCenters = Database::fetchAll(
    'SELECT id, name, code, location FROM study_centers WHERE is_active = 1 ORDER BY name ASC'
);
$cohorts = Database::fetchAll(
    'SELECT id, name, award_date FROM cohorts ORDER BY created_at DESC, id DESC'
);

$courseMap = [];
foreach ($courses as $c) {
    $courseMap[(int) $c['id']] = $c;
}
$centerMap = [];
foreach ($studyCenters as $sc) {
    $centerMap[(int) $sc['id']] = $sc;
}

$defaultDuration = Settings::get('default_duration', 'four (4) months');
$defaultDurationPreset = in_array($defaultDuration, DURATION_PRESETS, true) ? $defaultDuration : '__custom__';
$defaultDurationCustom = $defaultDurationPreset === '__custom__' ? $defaultDuration : '';

$today = date('Y-m-d');

$step = (string) ($_GET['step'] ?? 'upload');
if (!in_array($step, ['upload', 'review', 'done'], true)) {
    $step = 'upload';
}

$draftToken = (string) ($_GET['token'] ?? $_POST['token'] ?? '');
$doneToken = (string) ($_GET['done'] ?? '');
$errors = [];

$batchForm = [
    'cohort_mode' => 'new',
    'cohort_id' => '',
    'new_cohort_name' => 'Batch - ' . date('M Y'),
    'new_cohort_description' => '',
    'duration_preset' => $defaultDurationPreset,
    'duration_custom' => $defaultDurationCustom,
    'award_date' => $today,
];

$draftData = null;
if ($draftToken !== '' && isset($_SESSION['bulk_upload_drafts'][$draftToken])) {
    $draftData = $_SESSION['bulk_upload_drafts'][$draftToken];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'parse') {
        $step = 'upload';
        if (empty($_FILES['spreadsheet']) || !is_array($_FILES['spreadsheet'])) {
            $errors[] = 'Please choose an Excel (.xlsx, .xls) or CSV (.csv) file to upload.';
        } else {
            $file = $_FILES['spreadsheet'];
            $errCode = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
            if ($errCode !== UPLOAD_ERR_OK) {
                $errors[] = match ($errCode) {
                    UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'Uploaded file exceeds the maximum allowed size.',
                    UPLOAD_ERR_NO_FILE => 'Please select a spreadsheet file before uploading.',
                    default => 'File upload failed (error code ' . $errCode . '). Please try again.',
                };
            } else {
                $origName = (string) ($file['name'] ?? 'upload.xlsx');
                $tmpPath = (string) ($file['tmp_name'] ?? '');
                $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
                $fileSize = (int) ($file['size'] ?? 0);

                if (!in_array($ext, ['xlsx', 'xls', 'csv'], true)) {
                    $errors[] = 'Unsupported file format. Please upload a .xlsx, .xls, or .csv file.';
                } elseif ($fileSize <= 0 || $fileSize > 10 * 1024 * 1024) {
                    $errors[] = 'Spreadsheet file must be non-empty and smaller than 10 MB.';
                } elseif (!is_uploaded_file($tmpPath)) {
                    $errors[] = 'Invalid uploaded file reference.';
                } else {
                    try {
                        $parsed = ExcelImportService::parseFile($tmpPath, $origName);
                        $rows = $parsed['rows'] ?? [];
                        if ($rows === []) {
                            $errors[] = 'No student rows were found in the uploaded spreadsheet.';
                        } else {
                            $token = bin2hex(random_bytes(16));
                            if (!isset($_SESSION['bulk_upload_drafts']) || !is_array($_SESSION['bulk_upload_drafts'])) {
                                $_SESSION['bulk_upload_drafts'] = [];
                            }
                            // Keep at most 5 recent drafts in session
                            if (count($_SESSION['bulk_upload_drafts']) >= 5) {
                                array_shift($_SESSION['bulk_upload_drafts']);
                            }
                            $_SESSION['bulk_upload_drafts'][$token] = [
                                'orig_name' => $origName,
                                'headers_found' => $parsed['headers_found'] ?? [],
                                'rows' => $rows,
                                'created_at' => time(),
                            ];
                            redirect('bulk-upload.php?step=review&token=' . urlencode($token));
                        }
                    } catch (Throwable $e) {
                        $errors[] = 'Could not read spreadsheet: ' . $e->getMessage();
                    }
                }
            }
        }
    } elseif ($action === 'issue') {
        $step = 'review';

        $batchForm['cohort_mode'] = (string) ($_POST['cohort_mode'] ?? 'new');
        $batchForm['cohort_id'] = (string) ($_POST['cohort_id'] ?? '');
        $batchForm['new_cohort_name'] = trim((string) ($_POST['new_cohort_name'] ?? ''));
        $batchForm['new_cohort_description'] = trim((string) ($_POST['new_cohort_description'] ?? ''));
        $batchForm['duration_preset'] = (string) ($_POST['duration_preset'] ?? $defaultDurationPreset);
        $batchForm['duration_custom'] = trim((string) ($_POST['duration_custom'] ?? ''));
        $batchForm['award_date'] = trim((string) ($_POST['award_date'] ?? $today));

        if (!in_array($batchForm['cohort_mode'], ['new', 'existing', 'none'], true)) {
            $batchForm['cohort_mode'] = 'new';
        }
        if ($batchForm['cohort_mode'] === 'new' && $batchForm['new_cohort_name'] === '') {
            $errors[] = 'Please enter a name for the new cohort, or choose "Existing Cohort" / "No Cohort".';
        }
        if ($batchForm['cohort_mode'] === 'existing' && (int) $batchForm['cohort_id'] <= 0) {
            $errors[] = 'Please select an existing cohort.';
        }

        $dt = DateTimeImmutable::createFromFormat('Y-m-d', $batchForm['award_date']);
        if (!$dt || $dt->format('Y-m-d') !== $batchForm['award_date']) {
            $errors[] = 'Please select a valid date awarded (YYYY-MM-DD).';
        }

        if ($batchForm['duration_preset'] === '__custom__') {
            $resolvedDuration = $batchForm['duration_custom'];
            if ($resolvedDuration === '') {
                $errors[] = 'Please specify a custom training duration.';
            }
        } elseif (in_array($batchForm['duration_preset'], DURATION_PRESETS, true)) {
            $resolvedDuration = $batchForm['duration_preset'];
        } else {
            $resolvedDuration = $defaultDuration;
        }

        $postedRows = $_POST['rows'] ?? [];
        if (!is_array($postedRows) || $postedRows === []) {
            $errors[] = 'At least one valid student row is required to issue certificates.';
        }

        $originalByRowNum = [];
        if ($draftData && !empty($draftData['rows'])) {
            foreach ($draftData['rows'] as $dr) {
                $originalByRowNum[(int) ($dr['row_num'] ?? 0)] = $dr;
            }
        }

        $rehydratedRows = [];
        $validatedRows = [];
        $seenCustomInBatch = [];
        $customCertsToCheck = [];

        if (is_array($postedRows)) {
            foreach ($postedRows as $idx => $r) {
                if (!is_array($r)) {
                    continue;
                }
                $rowNum = (int) ($r['row_num'] ?? ($idx + 2));
                $orig = $originalByRowNum[$rowNum] ?? [];

                $studentName = trim((string) ($r['student_name'] ?? ''));
                $courseId = (int) ($r['course_id'] ?? 0);
                $studyCenterId = (int) ($r['study_center_id'] ?? 0);
                $customCertNo = CertificateNumberService::normalize((string) ($r['custom_cert_no'] ?? ''));

                $rowErrors = [];
                if ($studentName === '') {
                    $rowErrors[] = 'Student name is required';
                }
                if ($courseId <= 0 || !isset($courseMap[$courseId])) {
                    $rowErrors[] = 'Select a valid course';
                    $courseId = 0;
                }
                if ($studyCenterId <= 0 || !isset($centerMap[$studyCenterId])) {
                    $rowErrors[] = 'Select a valid study center';
                    $studyCenterId = 0;
                }
                if ($customCertNo !== '') {
                    if (isset($seenCustomInBatch[$customCertNo])) {
                        $rowErrors[] = "Duplicate custom number {$customCertNo} in batch";
                    } else {
                        $seenCustomInBatch[$customCertNo] = true;
                        $customCertsToCheck[] = $customCertNo;
                    }
                }

                $rehydratedRows[] = [
                    'row_num' => $rowNum,
                    'student_name' => $studentName,
                    'raw_course' => (string) ($orig['raw_course'] ?? ''),
                    'course_id' => $courseId > 0 ? $courseId : null,
                    'raw_center' => (string) ($orig['raw_center'] ?? ''),
                    'study_center_id' => $studyCenterId > 0 ? $studyCenterId : null,
                    'custom_cert_no' => $customCertNo,
                    'errors' => $rowErrors,
                    'status' => $rowErrors === [] ? 'valid' : 'flagged',
                ];

                $validatedRows[] = [
                    'student_name' => $studentName,
                    'course_id' => $courseId,
                    'study_center_id' => $studyCenterId,
                    'custom_cert_no' => $customCertNo,
                ];
            }
        }

        // Check existing certificate numbers in DB for any custom numbers
        if ($customCertsToCheck !== []) {
            $placeholders = implode(',', array_fill(0, count($customCertsToCheck), '?'));
            $existingRows = Database::fetchAll(
                "SELECT certificate_number FROM certificates WHERE certificate_number IN ({$placeholders})",
                $customCertsToCheck
            );
            $existingSet = [];
            foreach ($existingRows as $er) {
                $existingSet[(string) $er['certificate_number']] = true;
            }
            if ($existingSet !== []) {
                foreach ($rehydratedRows as &$rr) {
                    if ($rr['custom_cert_no'] !== '' && isset($existingSet[$rr['custom_cert_no']])) {
                        $rr['errors'][] = "Certificate number {$rr['custom_cert_no']} already exists in system";
                        $rr['status'] = 'flagged';
                    }
                }
                unset($rr);
            }
        }

        $flaggedCount = 0;
        foreach ($rehydratedRows as $rr) {
            if ($rr['status'] !== 'valid') {
                $flaggedCount++;
            }
        }
        if ($flaggedCount > 0) {
            $errors[] = "{$flaggedCount} row(s) still need correction before the batch can be issued.";
        }

        // Persist updated rows in draft so state isn't lost on error
        if ($draftToken === '') {
            $draftToken = bin2hex(random_bytes(16));
        }
        $_SESSION['bulk_upload_drafts'][$draftToken] = [
            'orig_name' => (string) ($draftData['orig_name'] ?? 'Uploaded Spreadsheet'),
            'headers_found' => $draftData['headers_found'] ?? [],
            'rows' => $rehydratedRows,
            'created_at' => time(),
        ];
        $draftData = $_SESSION['bulk_upload_drafts'][$draftToken];

        if ($errors === []) {
            try {
                $result = CertificateRepository::issueBulk($validatedRows, [
                    'cohort_mode' => $batchForm['cohort_mode'],
                    'cohort_id' => $batchForm['cohort_mode'] === 'existing' ? (int) $batchForm['cohort_id'] : null,
                    'new_cohort_name' => $batchForm['cohort_mode'] === 'new' ? $batchForm['new_cohort_name'] : '',
                    'new_cohort_description' => $batchForm['cohort_mode'] === 'new' ? $batchForm['new_cohort_description'] : '',
                    'training_duration' => $resolvedDuration,
                    'award_date' => $batchForm['award_date'],
                ], (int) Auth::id());

                unset($_SESSION['bulk_upload_drafts'][$draftToken]);

                $newDoneToken = bin2hex(random_bytes(16));
                if (!isset($_SESSION['bulk_issued_results']) || !is_array($_SESSION['bulk_issued_results'])) {
                    $_SESSION['bulk_issued_results'] = [];
                }
                if (count($_SESSION['bulk_issued_results']) >= 5) {
                    array_shift($_SESSION['bulk_issued_results']);
                }
                $_SESSION['bulk_issued_results'][$newDoneToken] = [
                    'cohort_id' => $result['cohort_id'] ?? null,
                    'cohort_name' => $result['cohort_name'] ?? null,
                    'issued_count' => (int) ($result['issued_count'] ?? 0),
                    'certificates' => $result['certificates'] ?? [],
                    'award_date' => $batchForm['award_date'],
                    'training_duration' => $resolvedDuration,
                ];

                flash('success', sprintf('Successfully issued %d certificate(s).', (int) ($result['issued_count'] ?? 0)));
                redirect('bulk-upload.php?step=done&done=' . urlencode($newDoneToken));
            } catch (Throwable $e) {
                $errors[] = $e->getMessage();
            }
        }
    }
}

$doneResult = null;
if ($step === 'done' && $doneToken !== '' && isset($_SESSION['bulk_issued_results'][$doneToken])) {
    $doneResult = $_SESSION['bulk_issued_results'][$doneToken];
}

if ($step === 'review' && (!$draftData || empty($draftData['rows']))) {
    $step = 'upload';
    if ($draftToken !== '') {
        $errors[] = 'Your bulk upload draft session has expired or could not be found. Please upload the spreadsheet again.';
    }
}

if ($step === 'done' && !$doneResult) {
    $step = 'upload';
    if ($doneToken !== '') {
        $errors[] = 'The batch summary has expired. You can view and download issued cohorts in the Certificates Manager.';
    }
}

$stepIndex = match ($step) {
    'upload' => 1,
    'review' => 2,
    'done' => 3,
};

$pageTitle = 'Bulk Excel Upload';
$activeNav = 'bulk';
require __DIR__ . '/_layout_top.php';
?>

<div class="space-y-6">
    <!-- Header + Stepper -->
    <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold text-navy font-serif">Bulk Certificate Issuance</h1>
            <p class="text-sm text-slate-600 mt-1">
                Upload an Excel/CSV roster, correct any unrecognized courses or study centers inline, and download the full cohort in one click.
            </p>
        </div>
        <div class="flex items-center gap-2">
            <a href="issue.php"
               class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-lg border border-slate-300 bg-white text-slate-700 text-sm font-medium hover:bg-slate-50 transition">
                Single Issuance
            </a>
            <a href="certificates.php"
               class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-lg border border-slate-300 bg-white text-slate-700 text-sm font-medium hover:bg-slate-50 transition">
                Certificates Manager
            </a>
        </div>
    </div>

    <!-- 3-Step Progress Stepper -->
    <div class="bg-white rounded-2xl border border-slate-200 p-4 sm:p-5 shadow-sm">
        <ol class="grid grid-cols-1 sm:grid-cols-3 gap-4">
            <?php
            $steps = [
                1 => ['title' => '1. Upload Excel', 'desc' => 'Import .xlsx, .xls, or .csv roster'],
                2 => ['title' => '2. Review & Fix Data', 'desc' => 'Fix flagged rows & set cohort options'],
                3 => ['title' => '3. Issue & Download Cohort', 'desc' => 'One-click ZIP & combined PDF'],
            ];
            foreach ($steps as $num => $meta):
                $isCompleted = $stepIndex > $num;
                $isCurrent = $stepIndex === $num;
            ?>
                <li class="flex items-center gap-3 rounded-xl px-3.5 py-2.5 border <?= $isCurrent ? 'border-navy bg-navy/5' : ($isCompleted ? 'border-emerald-200 bg-emerald-50/70' : 'border-slate-200 bg-slate-50/60') ?>">
                    <span class="h-8 w-8 rounded-full flex items-center justify-center text-xs font-bold shrink-0 <?= $isCurrent ? 'bg-navy text-white' : ($isCompleted ? 'bg-emerald-600 text-white' : 'bg-slate-200 text-slate-600') ?>">
                        <?= $isCompleted ? '✓' : $num ?>
                    </span>
                    <div class="min-w-0">
                        <p class="text-sm font-semibold <?= $isCurrent ? 'text-navy' : ($isCompleted ? 'text-emerald-800' : 'text-slate-600') ?>">
                            <?= e($meta['title']) ?>
                        </p>
                        <p class="text-xs text-slate-500 truncate"><?= e($meta['desc']) ?></p>
                    </div>
                </li>
            <?php endforeach; ?>
        </ol>
    </div>

    <?php if ($errors !== []): ?>
        <div class="rounded-xl border border-red-200 bg-red-50 p-4 text-red-800 text-sm">
            <p class="font-semibold mb-1">Action needed:</p>
            <ul class="list-disc pl-5 space-y-0.5">
                <?php foreach ($errors as $err): ?>
                    <li><?= e($err) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <?php if ($step === 'upload'): ?>
        <!-- STEP 1: UPLOAD -->
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
            <div class="lg:col-span-7 bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
                <div class="px-6 py-4 border-b border-slate-100 bg-slate-50/70">
                    <h2 class="text-base font-semibold text-slate-900">Upload Student Spreadsheet</h2>
                    <p class="text-xs text-slate-500 mt-0.5">Supports Excel (.xlsx, .xls) and CSV (.csv) files up to 10 MB.</p>
                </div>

                <form method="POST" action="bulk-upload.php" enctype="multipart/form-data" id="upload-form" class="p-6 space-y-5">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="parse">

                    <label
                        for="spreadsheet-input"
                        id="dropzone"
                        class="flex flex-col items-center justify-center rounded-2xl border-2 border-dashed border-slate-300 bg-slate-50/70 hover:bg-navy/5 hover:border-navy/60 px-6 py-12 text-center cursor-pointer transition"
                    >
                        <div class="h-12 w-12 rounded-2xl bg-navy/10 text-navy flex items-center justify-center mb-3 text-xl font-bold">
                            ↑
                        </div>
                        <p class="text-sm font-semibold text-slate-800">
                            Drag &amp; drop your Excel file here, or <span class="text-navy underline">browse computer</span>
                        </p>
                        <p class="text-xs text-slate-500 mt-1">Accepted formats: .xlsx, .xls, .csv</p>
                        <p id="selected-file-label" class="hidden mt-3 px-3 py-1 rounded-full bg-emerald-100 text-emerald-800 text-xs font-semibold"></p>
                        <input
                            id="spreadsheet-input"
                            type="file"
                            name="spreadsheet"
                            accept=".xlsx,.xls,.csv"
                            required
                            class="sr-only"
                        >
                    </label>

                    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 pt-1">
                        <p class="text-xs text-slate-500">
                            Course &amp; Study Center names are matched automatically (fuzzy/case-insensitive). Unmatched rows will be flagged for inline correction.
                        </p>
                        <button
                            type="submit"
                            style="background-color: #1f1f8a;"
                            class="shrink-0 inline-flex items-center justify-center gap-2 rounded-xl bg-navy hover:bg-navy-deep text-white font-semibold px-6 py-2.5 text-sm shadow-sm transition cursor-pointer"
                        >
                            Parse &amp; Preview Roster →
                        </button>
                    </div>
                </form>
            </div>

            <!-- Right Panel: Sample Template & Reference -->
            <div class="lg:col-span-5 space-y-5">
                <div class="bg-gradient-to-br from-navy to-navy-deep rounded-2xl p-6 text-white shadow-sm space-y-4">
                    <div>
                        <span class="text-[11px] uppercase tracking-widest text-gold-bright font-semibold">Recommended</span>
                        <h3 class="text-lg font-bold font-serif mt-0.5">Start with the Official Template</h3>
                        <p class="text-xs text-white/80 mt-1 leading-relaxed">
                            Pre-formatted columns with sample rows and valid Study Center &amp; Course references built in.
                        </p>
                    </div>
                    <a
                        href="sample-template.php"
                        style="background-color: #f26a2e;"
                        class="w-full inline-flex items-center justify-center gap-2 rounded-xl bg-solar hover:bg-solar-deep text-white font-semibold px-4 py-3 text-sm shadow transition"
                    >
                        Download Sample Excel Template (.xlsx)
                    </a>
                    <div class="rounded-xl bg-white/10 border border-white/15 p-3 text-xs text-white/90 space-y-1">
                        <p class="font-semibold text-gold-bright">Expected Columns:</p>
                        <p>1. <span class="font-mono">Student Name</span> (Required)</p>
                        <p>2. <span class="font-mono">Course</span> (Required)</p>
                        <p>3. <span class="font-mono">Study Center</span> (Required — name or code)</p>
                        <p>4. <span class="font-mono">Certificate No</span> (Optional — leave blank for auto-numbering)</p>
                    </div>
                </div>

                <div class="bg-white rounded-2xl border border-slate-200 p-5 shadow-sm space-y-4">
                    <div>
                        <h3 class="text-sm font-bold text-slate-900 mb-2">Active Study Centers</h3>
                        <?php if ($studyCenters === []): ?>
                            <p class="text-xs text-slate-500">No active study centers configured.</p>
                        <?php else: ?>
                            <div class="flex flex-wrap gap-2">
                                <?php foreach ($studyCenters as $center): ?>
                                    <span class="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-slate-50 px-2.5 py-1 text-xs text-slate-800">
                                        <span class="font-mono font-bold text-navy"><?= e($center['code']) ?></span>
                                        <span><?= e($center['name']) ?></span>
                                    </span>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>

                    <div class="border-t border-slate-100 pt-4">
                        <h3 class="text-sm font-bold text-slate-900 mb-2">Active Courses</h3>
                        <?php if ($courses === []): ?>
                            <p class="text-xs text-slate-500">No active courses configured.</p>
                        <?php else: ?>
                            <ul class="space-y-1.5 text-xs text-slate-700 max-h-48 overflow-y-auto pr-1">
                                <?php foreach ($courses as $course): ?>
                                    <li class="flex items-center justify-between gap-2 rounded-lg bg-slate-50 px-2.5 py-1.5">
                                        <span class="font-medium text-slate-800"><?= e($course['name']) ?></span>
                                        <span class="text-[11px] text-slate-500 shrink-0"><?= e($course['default_duration']) ?></span>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>

    <?php elseif ($step === 'review'): ?>
        <!-- STEP 2: REVIEW & INLINE CORRECTION -->
        <?php
        $draftRows = $draftData['rows'] ?? [];
        $totalRows = count($draftRows);
        $validCount = 0;
        $flaggedCount = 0;
        foreach ($draftRows as $dr) {
            if (($dr['status'] ?? '') === 'valid' && ($dr['errors'] ?? []) === []) {
                $validCount++;
            } else {
                $flaggedCount++;
            }
        }
        $awardYear = preg_match('/^\d{4}/', $batchForm['award_date'], $ym) ? $ym[0] : date('Y');
        ?>

        <!-- Summary Strip -->
        <div class="bg-white rounded-2xl border border-slate-200 p-4 sm:p-5 shadow-sm flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
            <div class="flex flex-wrap items-center gap-3">
                <div class="px-3.5 py-2 rounded-xl bg-slate-100 text-slate-800 text-sm font-semibold">
                    Total Rows: <span id="summary-total"><?= $totalRows ?></span>
                </div>
                <div class="px-3.5 py-2 rounded-xl bg-emerald-100 text-emerald-800 text-sm font-semibold">
                    Ready: <span id="summary-ready"><?= $validCount ?></span>
                </div>
                <div id="summary-flagged-pill" class="px-3.5 py-2 rounded-xl text-sm font-semibold <?= $flaggedCount > 0 ? 'bg-red-100 text-red-800' : 'bg-slate-100 text-slate-600' ?>">
                    Flagged for Correction: <span id="summary-flagged"><?= $flaggedCount ?></span>
                </div>
                <span class="text-xs text-slate-500">
                    File: <strong class="text-slate-700"><?= e($draftData['orig_name'] ?? 'Spreadsheet') ?></strong>
                </span>
            </div>

            <div class="flex items-center gap-3">
                <a href="bulk-upload.php" class="text-xs font-semibold text-slate-600 hover:text-navy underline">
                    Upload Different File
                </a>
            </div>
        </div>

        <div id="flagged-callout" class="<?= $flaggedCount > 0 ? '' : 'hidden' ?> rounded-xl border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900 flex items-center justify-between gap-3">
            <div>
                <strong>Please fix highlighted rows before issuing:</strong>
                Some rows have unrecognized courses, study centers, empty student names, or duplicate custom certificate numbers.
            </div>
            <span class="text-xs font-semibold px-2.5 py-1 rounded-full bg-amber-200/80 text-amber-900 shrink-0">
                <span id="callout-flagged-count"><?= $flaggedCount ?></span> to fix
            </span>
        </div>

        <form method="POST" action="bulk-upload.php?step=review&token=<?= urlencode($draftToken) ?>" id="bulk-issue-form" class="space-y-6">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="issue">
            <input type="hidden" name="token" value="<?= e($draftToken) ?>">

            <!-- Batch Settings Card -->
            <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
                <div class="px-6 py-4 border-b border-slate-100 bg-slate-50/70">
                    <h2 class="text-base font-semibold text-slate-900">Batch Settings (Applied to All Certificates)</h2>
                    <p class="text-xs text-slate-500">Group this upload into a cohort and set the training duration &amp; award date.</p>
                </div>

                <div class="p-6 grid grid-cols-1 lg:grid-cols-3 gap-6">
                    <!-- Cohort Option -->
                    <div class="space-y-3">
                        <span class="block text-sm font-semibold text-slate-800">Cohort Assignment</span>
                        <div class="space-y-2">
                            <label class="flex items-center gap-2 text-xs font-medium text-slate-700 cursor-pointer">
                                <input type="radio" name="cohort_mode" value="new" <?= $batchForm['cohort_mode'] === 'new' ? 'checked' : '' ?> class="text-navy focus:ring-navy">
                                <span>Create New Cohort (Recommended)</span>
                            </label>
                            <label class="flex items-center gap-2 text-xs font-medium text-slate-700 cursor-pointer">
                                <input type="radio" name="cohort_mode" value="existing" <?= $batchForm['cohort_mode'] === 'existing' ? 'checked' : '' ?> class="text-navy focus:ring-navy">
                                <span>Add to Existing Cohort</span>
                            </label>
                            <label class="flex items-center gap-2 text-xs font-medium text-slate-700 cursor-pointer">
                                <input type="radio" name="cohort_mode" value="none" <?= $batchForm['cohort_mode'] === 'none' ? 'checked' : '' ?> class="text-navy focus:ring-navy">
                                <span>No Cohort</span>
                            </label>
                        </div>

                        <div id="bulk_cohort_new_wrap" class="<?= $batchForm['cohort_mode'] === 'new' ? '' : 'hidden' ?> space-y-2 pt-1">
                            <input
                                type="text"
                                name="new_cohort_name"
                                id="bulk_new_cohort_name"
                                value="<?= e($batchForm['new_cohort_name']) ?>"
                                placeholder="e.g. Batch - <?= e(date('M Y')) ?>"
                                class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm text-slate-900 focus:border-navy focus:ring-2 focus:ring-navy/20 outline-none"
                            >
                            <input
                                type="text"
                                name="new_cohort_description"
                                value="<?= e($batchForm['new_cohort_description']) ?>"
                                placeholder="Optional cohort description"
                                class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs text-slate-900 focus:border-navy focus:ring-2 focus:ring-navy/20 outline-none"
                            >
                        </div>

                        <div id="bulk_cohort_existing_wrap" class="<?= $batchForm['cohort_mode'] === 'existing' ? '' : 'hidden' ?> pt-1">
                            <select
                                name="cohort_id"
                                id="bulk_cohort_id"
                                class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm text-slate-900 bg-white focus:border-navy focus:ring-2 focus:ring-navy/20 outline-none"
                            >
                                <option value="">-- Select Cohort --</option>
                                <?php foreach ($cohorts as $cohort): ?>
                                    <option value="<?= (int) $cohort['id'] ?>" <?= (string) $batchForm['cohort_id'] === (string) $cohort['id'] ? 'selected' : '' ?>>
                                        <?= e($cohort['name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <!-- Training Duration Selector -->
                    <div class="space-y-2.5">
                        <label for="bulk_duration_preset" class="block text-sm font-semibold text-slate-800">
                            Training Duration <span class="text-red-500">*</span>
                        </label>
                        <select
                            id="bulk_duration_preset"
                            name="duration_preset"
                            class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm text-slate-900 bg-white focus:border-navy focus:ring-2 focus:ring-navy/20 outline-none"
                        >
                            <?php foreach (DURATION_PRESETS as $preset): ?>
                                <option value="<?= e($preset) ?>" <?= $batchForm['duration_preset'] === $preset ? 'selected' : '' ?>>
                                    <?= e($preset) ?>
                                </option>
                            <?php endforeach; ?>
                            <option value="__custom__" <?= $batchForm['duration_preset'] === '__custom__' ? 'selected' : '' ?>>
                                Custom duration...
                            </option>
                        </select>

                        <div id="bulk_duration_custom_wrap" class="<?= $batchForm['duration_preset'] === '__custom__' ? '' : 'hidden' ?>">
                            <input
                                type="text"
                                id="bulk_duration_custom"
                                name="duration_custom"
                                value="<?= e($batchForm['duration_custom']) ?>"
                                placeholder="e.g. five (5) months"
                                class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm text-slate-900 focus:border-navy focus:ring-2 focus:ring-navy/20 outline-none"
                            >
                        </div>

                        <p class="text-xs text-slate-600 bg-cream border border-gold/40 rounded-lg px-3 py-2">
                            Line: <span class="italic">has successfully completed <strong id="bulk-duration-preview" class="not-italic text-navy"></strong> of intensive training in</span>
                        </p>
                    </div>

                    <!-- Date Awarded -->
                    <div class="space-y-2.5">
                        <label for="bulk_award_date" class="block text-sm font-semibold text-slate-800">
                            Date Awarded <span class="text-red-500">*</span>
                        </label>
                        <input
                            type="date"
                            id="bulk_award_date"
                            name="award_date"
                            value="<?= e($batchForm['award_date']) ?>"
                            required
                            class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm text-slate-900 focus:border-navy focus:ring-2 focus:ring-navy/20 outline-none"
                        >
                        <p class="text-xs text-slate-600 bg-slate-50 border border-slate-200 rounded-lg px-3 py-2">
                            Preview: <strong id="bulk-award-date-preview" class="text-navy"><?= e(format_award_date($batchForm['award_date'])) ?></strong>
                        </p>
                    </div>
                </div>
            </div>

            <!-- Editable Preview & Correction Table -->
            <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
                <div class="px-6 py-4 border-b border-slate-100 bg-slate-50/70 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
                    <div>
                        <h2 class="text-base font-semibold text-slate-900">Student Roster Preview &amp; Inline Correction</h2>
                        <p class="text-xs text-slate-500">Edit any highlighted cells below. Certificate numbers auto-allocate in order unless a custom number is entered.</p>
                    </div>
                    <span class="text-xs font-medium text-slate-600">
                        <span id="live-counter-badge"><?= $validCount ?> Ready · <?= $flaggedCount ?> Flagged</span>
                    </span>
                </div>

                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-200 text-sm" id="bulk-review-table">
                        <thead class="bg-slate-50 text-xs uppercase tracking-wider text-slate-500">
                            <tr>
                                <th class="px-3 py-3 text-left font-semibold w-12">#</th>
                                <th class="px-3 py-3 text-left font-semibold min-w-[200px]">Student Name</th>
                                <th class="px-3 py-3 text-left font-semibold min-w-[230px]">Course</th>
                                <th class="px-3 py-3 text-left font-semibold min-w-[200px]">Study Center</th>
                                <th class="px-3 py-3 text-left font-semibold min-w-[180px]">Certificate No</th>
                                <th class="px-3 py-3 text-left font-semibold w-36">Status</th>
                                <th class="px-3 py-3 text-right font-semibold w-20">Action</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100" id="bulk-rows-tbody">
                            <?php foreach ($draftRows as $idx => $row): ?>
                                <?php
                                $rowNum = (int) ($row['row_num'] ?? ($idx + 2));
                                $studentName = (string) ($row['student_name'] ?? '');
                                $courseId = $row['course_id'] !== null ? (int) $row['course_id'] : null;
                                $centerId = $row['study_center_id'] !== null ? (int) $row['study_center_id'] : null;
                                $rawCourse = trim((string) ($row['raw_course'] ?? ''));
                                $rawCenter = trim((string) ($row['raw_center'] ?? ''));
                                $customCertNo = (string) ($row['custom_cert_no'] ?? '');
                                $rowErrors = is_array($row['errors'] ?? null) ? $row['errors'] : [];
                                $isFlagged = ($row['status'] ?? '') !== 'valid' || $rowErrors !== [];
                                $centerCode = ($centerId !== null && isset($centerMap[$centerId])) ? $centerMap[$centerId]['code'] : 'CODE';
                                ?>
                                <tr class="bulk-row <?= $isFlagged ? 'bg-red-50/60' : 'bg-white' ?>" data-row-index="<?= $idx ?>">
                                    <td class="px-3 py-3 text-xs font-mono text-slate-500 align-top pt-4">
                                        <?= $rowNum ?>
                                        <input type="hidden" name="rows[<?= $idx ?>][row_num]" value="<?= $rowNum ?>">
                                    </td>

                                    <!-- Student Name -->
                                    <td class="px-3 py-3 align-top">
                                        <input
                                            type="text"
                                            name="rows[<?= $idx ?>][student_name]"
                                            value="<?= e($studentName) ?>"
                                            placeholder="Full student name"
                                            class="row-student w-full rounded-lg border px-3 py-2 text-sm text-slate-900 focus:outline-none focus:ring-2 focus:ring-navy/20 <?= $studentName === '' ? 'border-red-400 bg-white' : 'border-slate-300' ?>"
                                        >
                                    </td>

                                    <!-- Course Select -->
                                    <td class="px-3 py-3 align-top space-y-1.5">
                                        <select
                                            name="rows[<?= $idx ?>][course_id]"
                                            class="row-course w-full rounded-lg border px-3 py-2 text-sm text-slate-900 bg-white focus:outline-none focus:ring-2 focus:ring-navy/20 <?= $courseId === null ? 'border-red-400 ring-1 ring-red-300' : 'border-slate-300' ?>"
                                        >
                                            <option value="">-- Select Course --</option>
                                            <?php foreach ($courses as $course): ?>
                                                <option value="<?= (int) $course['id'] ?>" <?= $courseId === (int) $course['id'] ? 'selected' : '' ?>>
                                                    <?= e($course['name']) ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                        <?php if ($courseId === null): ?>
                                            <span class="row-course-hint inline-block text-[11px] font-medium px-2 py-0.5 rounded bg-amber-100 text-amber-900 border border-amber-300">
                                                <?= $rawCourse !== '' ? "Uploaded: '" . e($rawCourse) . "' — select valid course" : 'Missing course — select valid course' ?>
                                            </span>
                                        <?php endif; ?>
                                    </td>

                                    <!-- Study Center Select -->
                                    <td class="px-3 py-3 align-top space-y-1.5">
                                        <select
                                            name="rows[<?= $idx ?>][study_center_id]"
                                            class="row-center w-full rounded-lg border px-3 py-2 text-sm text-slate-900 bg-white focus:outline-none focus:ring-2 focus:ring-navy/20 <?= $centerId === null ? 'border-red-400 ring-1 ring-red-300' : 'border-slate-300' ?>"
                                        >
                                            <option value="">-- Select Study Center --</option>
                                            <?php foreach ($studyCenters as $center): ?>
                                                <option
                                                    value="<?= (int) $center['id'] ?>"
                                                    data-code="<?= e($center['code']) ?>"
                                                    <?= $centerId === (int) $center['id'] ? 'selected' : '' ?>
                                                >
                                                    <?= e($center['name']) ?> (<?= e($center['code']) ?>)
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                        <?php if ($centerId === null): ?>
                                            <span class="row-center-hint inline-block text-[11px] font-medium px-2 py-0.5 rounded bg-amber-100 text-amber-900 border border-amber-300">
                                                <?= $rawCenter !== '' ? "Uploaded: '" . e($rawCenter) . "' — select valid center" : 'Missing center — select valid center' ?>
                                            </span>
                                        <?php endif; ?>
                                    </td>

                                    <!-- Certificate No -->
                                    <td class="px-3 py-3 align-top space-y-1">
                                        <input
                                            type="text"
                                            name="rows[<?= $idx ?>][custom_cert_no]"
                                            value="<?= e($customCertNo) ?>"
                                            placeholder="Auto (<?= e($centerCode) ?>/.../<?= e($awardYear) ?>)"
                                            class="row-cert-no w-full rounded-lg border border-slate-300 px-3 py-2 text-xs font-mono uppercase text-slate-900 focus:outline-none focus:ring-2 focus:ring-navy/20"
                                        >
                                        <span class="row-auto-hint block text-[11px] text-slate-500 font-mono">
                                            <?= $customCertNo === '' ? 'Auto (' . e($centerCode) . '/.../' . e($awardYear) . ')' : 'Custom number' ?>
                                        </span>
                                    </td>

                                    <!-- Status -->
                                    <td class="px-3 py-3 align-top pt-3.5">
                                        <span class="row-status-badge inline-flex items-center px-2.5 py-1 rounded-full text-xs font-semibold <?= $isFlagged ? 'bg-red-100 text-red-800' : 'bg-emerald-100 text-emerald-800' ?>">
                                            <?= $isFlagged ? 'Needs Fix' : 'Ready' ?>
                                        </span>
                                        <p class="row-error-detail text-[11px] text-red-700 mt-1 <?= $rowErrors === [] ? 'hidden' : '' ?>">
                                            <?= e(implode('; ', $rowErrors)) ?>
                                        </p>
                                    </td>

                                    <!-- Remove -->
                                    <td class="px-3 py-3 align-top text-right pt-3.5">
                                        <button
                                            type="button"
                                            class="remove-row-btn text-xs font-semibold text-red-600 hover:text-red-800 hover:underline cursor-pointer"
                                        >
                                            Remove
                                        </button>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <div class="px-6 py-4 bg-slate-50 border-t border-slate-200 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                    <p class="text-xs text-slate-600">
                        All rows must show <span class="font-semibold text-emerald-700">Ready</span> before issuing.
                    </p>
                    <button
                        type="submit"
                        id="issue-batch-btn"
                        <?= ($flaggedCount > 0 || $totalRows === 0) ? 'disabled' : '' ?>
                        style="background-color: #1f1f8a;"
                        class="inline-flex items-center justify-center gap-2 rounded-xl bg-navy hover:bg-navy-deep disabled:opacity-45 disabled:cursor-not-allowed text-white font-semibold px-6 py-3 text-sm shadow-sm transition cursor-pointer"
                    >
                        Issue <span id="issue-btn-count"><?= $totalRows ?></span> Certificates
                    </button>
                </div>
            </div>
        </form>

    <?php elseif ($step === 'done' && $doneResult): ?>
        <!-- STEP 3: COHORT ISSUED SUCCESS -->
        <?php
        $issuedCerts = $doneResult['certificates'] ?? [];
        $issuedCount = (int) ($doneResult['issued_count'] ?? count($issuedCerts));
        $cohortId = !empty($doneResult['cohort_id']) ? (int) $doneResult['cohort_id'] : null;
        $cohortName = $doneResult['cohort_name'] ?? null;
        $firstCertNo = $issuedCerts !== [] ? (string) ($issuedCerts[0]['certificate_number'] ?? '') : '';
        $lastCertNo = $issuedCerts !== [] ? (string) ($issuedCerts[count($issuedCerts) - 1]['certificate_number'] ?? '') : '';
        ?>

        <div class="bg-white rounded-2xl border-2 border-emerald-400 shadow-sm overflow-hidden">
            <div class="bg-emerald-50 border-b border-emerald-200 px-6 py-5 flex flex-col md:flex-row md:items-center md:justify-between gap-4">
                <div>
                    <span class="inline-flex items-center gap-1.5 text-xs font-bold uppercase tracking-wider text-emerald-700">
                        <span class="h-2 w-2 rounded-full bg-emerald-500"></span>
                        Batch Issued Successfully
                    </span>
                    <h2 class="text-xl font-bold text-slate-900 mt-1">
                        <?= $issuedCount ?> Certificate<?= $issuedCount === 1 ? '' : 's' ?> Generated
                    </h2>
                    <p class="text-sm text-slate-700 mt-1">
                        <?php if ($cohortName): ?>
                            Cohort: <strong class="text-navy"><?= e($cohortName) ?></strong> ·
                        <?php else: ?>
                            Cohort: <span class="text-slate-600">None</span> ·
                        <?php endif; ?>
                        Range:
                        <span class="font-mono font-semibold text-navy">
                            <?= e($firstCertNo) ?><?= ($lastCertNo !== '' && $lastCertNo !== $firstCertNo) ? ' → ' . e($lastCertNo) : '' ?>
                        </span>
                    </p>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <a href="bulk-upload.php"
                       class="inline-flex items-center px-4 py-2 rounded-xl border border-slate-300 bg-white text-slate-700 text-xs font-semibold hover:bg-slate-50 transition">
                        Upload Another Batch
                    </a>
                    <?php if ($cohortId !== null): ?>
                        <a href="certificates.php?cohort_id=<?= $cohortId ?>"
                           class="inline-flex items-center px-4 py-2 rounded-xl border border-navy/30 bg-navy/5 text-navy text-xs font-semibold hover:bg-navy/10 transition">
                            View in Certificates Manager
                        </a>
                    <?php else: ?>
                        <a href="certificates.php"
                           class="inline-flex items-center px-4 py-2 rounded-xl border border-navy/30 bg-navy/5 text-navy text-xs font-semibold hover:bg-navy/10 transition">
                            View in Certificates Manager
                        </a>
                    <?php endif; ?>
                </div>
            </div>

            <!-- 1-Click Cohort Download Buttons -->
            <div class="p-6 bg-cream/60 border-b border-slate-200">
                <p class="text-xs font-bold uppercase tracking-wider text-slate-500 mb-3">
                    1-Click Batch Download
                </p>

                <?php if ($cohortId !== null): ?>
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                        <a
                            href="download.php?type=cohort&cohort_id=<?= $cohortId ?>&format=pdf_zip"
                            style="background-color: #1f1f8a;"
                            class="inline-flex items-center justify-center gap-2 rounded-xl bg-navy hover:bg-navy-deep text-white font-semibold px-4 py-3 text-sm shadow-sm transition"
                        >
                            Download Cohort PDFs (ZIP)
                        </a>
                        <a
                            href="download.php?type=cohort&cohort_id=<?= $cohortId ?>&format=png_zip"
                            style="background-color: #f26a2e;"
                            class="inline-flex items-center justify-center gap-2 rounded-xl bg-solar hover:bg-solar-deep text-white font-semibold px-4 py-3 text-sm shadow-sm transition"
                        >
                            Download Cohort PNGs (ZIP)
                        </a>
                        <a
                            href="download.php?type=cohort&cohort_id=<?= $cohortId ?>&format=combined_pdf"
                            class="inline-flex items-center justify-center gap-2 rounded-xl bg-slate-900 hover:bg-slate-800 text-white font-semibold px-4 py-3 text-sm shadow-sm transition"
                        >
                            Download Combined Print PDF
                        </a>
                    </div>
                <?php else: ?>
                    <form method="POST" action="download.php" class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                        <input type="hidden" name="type" value="bulk">
                        <?php foreach ($issuedCerts as $ic): ?>
                            <input type="hidden" name="ids[]" value="<?= (int) $ic['id'] ?>">
                        <?php endforeach; ?>
                        <button
                            type="submit"
                            name="format"
                            value="pdf_zip"
                            style="background-color: #1f1f8a;"
                            class="inline-flex items-center justify-center gap-2 rounded-xl bg-navy hover:bg-navy-deep text-white font-semibold px-4 py-3 text-sm shadow-sm transition cursor-pointer"
                        >
                            Download Batch PDFs (ZIP)
                        </button>
                        <button
                            type="submit"
                            name="format"
                            value="png_zip"
                            style="background-color: #f26a2e;"
                            class="inline-flex items-center justify-center gap-2 rounded-xl bg-solar hover:bg-solar-deep text-white font-semibold px-4 py-3 text-sm shadow-sm transition cursor-pointer"
                        >
                            Download Batch PNGs (ZIP)
                        </button>
                        <button
                            type="submit"
                            name="format"
                            value="combined_pdf"
                            class="inline-flex items-center justify-center gap-2 rounded-xl bg-slate-900 hover:bg-slate-800 text-white font-semibold px-4 py-3 text-sm shadow-sm transition cursor-pointer"
                        >
                            Download Combined Print PDF
                        </button>
                    </form>
                <?php endif; ?>
            </div>

            <!-- Compact Confirmation Table -->
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead class="bg-slate-50 text-xs uppercase tracking-wider text-slate-500">
                        <tr>
                            <th class="px-4 py-3 text-left font-semibold">Certificate No</th>
                            <th class="px-4 py-3 text-left font-semibold">Student Name</th>
                            <th class="px-4 py-3 text-left font-semibold">Course</th>
                            <th class="px-4 py-3 text-left font-semibold">Study Center</th>
                            <th class="px-4 py-3 text-right font-semibold">Downloads</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <?php foreach ($issuedCerts as $cert): ?>
                            <?php $cid = (int) $cert['id']; ?>
                            <tr class="hover:bg-slate-50/70">
                                <td class="px-4 py-3 font-mono text-xs font-bold text-navy">
                                    <?= e($cert['certificate_number']) ?>
                                </td>
                                <td class="px-4 py-3 font-medium text-slate-900">
                                    <?= e(strtoupper((string) $cert['student_name'])) ?>
                                </td>
                                <td class="px-4 py-3 text-slate-700">
                                    <?= e($cert['course_name']) ?>
                                </td>
                                <td class="px-4 py-3 text-slate-700">
                                    <?= e($cert['study_center_name']) ?>
                                </td>
                                <td class="px-4 py-3 text-right whitespace-nowrap space-x-2">
                                    <a href="../cert-preview.php?id=<?= $cid ?>&thumb=1" target="_blank" rel="noopener"
                                       class="text-xs font-semibold text-slate-600 hover:text-navy underline">
                                        Preview
                                    </a>
                                    <a href="download.php?type=single&id=<?= $cid ?>&format=pdf"
                                       class="inline-flex items-center px-2.5 py-1 rounded-lg bg-navy/10 text-navy text-xs font-semibold hover:bg-navy/20">
                                        PDF
                                    </a>
                                    <a href="download.php?type=single&id=<?= $cid ?>&format=png"
                                       class="inline-flex items-center px-2.5 py-1 rounded-lg bg-solar/10 text-solar-deep text-xs font-semibold hover:bg-solar/20">
                                        PNG
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>
</div>

<script>
(function () {
    // Step 1: Dropzone interactivity
    const dropzone = document.getElementById('dropzone');
    const fileInput = document.getElementById('spreadsheet-input');
    const fileLabel = document.getElementById('selected-file-label');

    if (dropzone && fileInput) {
        const showFile = (file) => {
            if (!file || !fileLabel) return;
            const kb = Math.max(1, Math.round(file.size / 1024));
            fileLabel.textContent = file.name + ' (' + kb + ' KB)';
            fileLabel.classList.remove('hidden');
        };

        fileInput.addEventListener('change', () => {
            if (fileInput.files && fileInput.files[0]) {
                showFile(fileInput.files[0]);
            }
        });

        ['dragenter', 'dragover'].forEach(evt => {
            dropzone.addEventListener(evt, (e) => {
                e.preventDefault();
                dropzone.classList.add('border-navy', 'bg-navy/5');
            });
        });

        ['dragleave', 'drop'].forEach(evt => {
            dropzone.addEventListener(evt, (e) => {
                e.preventDefault();
                dropzone.classList.remove('border-navy', 'bg-navy/5');
            });
        });

        dropzone.addEventListener('drop', (e) => {
            const files = e.dataTransfer?.files;
            if (files && files.length > 0) {
                fileInput.files = files;
                showFile(files[0]);
            }
        });
    }

    // Step 2: Review, Batch Options & Inline Correction
    const tbody = document.getElementById('bulk-rows-tbody');
    if (!tbody) return;

    const cohortRadios = document.querySelectorAll('input[name="cohort_mode"]');
    const cohortNewWrap = document.getElementById('bulk_cohort_new_wrap');
    const cohortExistingWrap = document.getElementById('bulk_cohort_existing_wrap');
    const durationPreset = document.getElementById('bulk_duration_preset');
    const durationCustomWrap = document.getElementById('bulk_duration_custom_wrap');
    const durationCustomInput = document.getElementById('bulk_duration_custom');
    const durationPreview = document.getElementById('bulk-duration-preview');
    const awardDateInput = document.getElementById('bulk_award_date');
    const awardDatePreview = document.getElementById('bulk-award-date-preview');

    const summaryTotal = document.getElementById('summary-total');
    const summaryReady = document.getElementById('summary-ready');
    const summaryFlagged = document.getElementById('summary-flagged');
    const summaryFlaggedPill = document.getElementById('summary-flagged-pill');
    const liveCounterBadge = document.getElementById('live-counter-badge');
    const flaggedCallout = document.getElementById('flagged-callout');
    const calloutFlaggedCount = document.getElementById('callout-flagged-count');
    const issueBtn = document.getElementById('issue-batch-btn');
    const issueBtnCount = document.getElementById('issue-btn-count');

    function formatAwardDateJS(ymd) {
        if (!/^\d{4}-\d{2}-\d{2}$/.test(ymd)) return 'Awarded on ' + ymd;
        const p = ymd.split('-').map(Number);
        const dt = new Date(p[0], p[1] - 1, p[2]);
        if (Number.isNaN(dt.getTime())) return 'Awarded on ' + ymd;
        const months = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
        const day = dt.getDate();
        let suffix = 'th';
        if (![11, 12, 13].includes(day % 100)) {
            if (day % 10 === 1) suffix = 'st';
            else if (day % 10 === 2) suffix = 'nd';
            else if (day % 10 === 3) suffix = 'rd';
        }
        return 'Awarded this ' + day + suffix + ' day of ' + months[dt.getMonth()] + ', ' + dt.getFullYear();
    }

    function syncBatchCohortUI() {
        const mode = document.querySelector('input[name="cohort_mode"]:checked')?.value || 'new';
        if (cohortNewWrap) cohortNewWrap.classList.toggle('hidden', mode !== 'new');
        if (cohortExistingWrap) cohortExistingWrap.classList.toggle('hidden', mode !== 'existing');
    }

    function syncBatchDurationUI() {
        if (!durationPreset) return;
        const isCustom = durationPreset.value === '__custom__';
        if (durationCustomWrap) durationCustomWrap.classList.toggle('hidden', !isCustom);
        const txt = isCustom ? ((durationCustomInput?.value || '').trim() || 'custom duration') : durationPreset.value;
        if (durationPreview) durationPreview.textContent = txt;
    }

    function getAwardYear() {
        const val = awardDateInput?.value || '';
        return /^\d{4}/.test(val) ? val.slice(0, 4) : String(new Date().getFullYear());
    }

    function syncAwardDateUI() {
        if (awardDateInput && awardDatePreview) {
            awardDatePreview.textContent = formatAwardDateJS(awardDateInput.value);
        }
        recomputeAllRows();
    }

    function recomputeAllRows() {
        const rows = Array.from(tbody.querySelectorAll('tr.bulk-row'));
        const year = getAwardYear();

        // Count custom cert numbers to detect duplicates within table
        const certCounts = {};
        rows.forEach(tr => {
            const certInput = tr.querySelector('.row-cert-no');
            const val = (certInput?.value || '').trim().toUpperCase().replace(/\s+/g, '');
            if (val !== '') {
                certCounts[val] = (certCounts[val] || 0) + 1;
            }
        });

        let ready = 0;
        let flagged = 0;

        rows.forEach(tr => {
            const studentInput = tr.querySelector('.row-student');
            const courseSelect = tr.querySelector('.row-course');
            const centerSelect = tr.querySelector('.row-center');
            const certInput = tr.querySelector('.row-cert-no');
            const autoHint = tr.querySelector('.row-auto-hint');
            const courseHint = tr.querySelector('.row-course-hint');
            const centerHint = tr.querySelector('.row-center-hint');
            const badge = tr.querySelector('.row-status-badge');
            const errDetail = tr.querySelector('.row-error-detail');

            const studentVal = (studentInput?.value || '').trim();
            const courseVal = courseSelect?.value || '';
            const centerVal = centerSelect?.value || '';
            const customVal = (certInput?.value || '').trim().toUpperCase().replace(/\s+/g, '');

            const selectedCenterOpt = centerSelect?.selectedOptions?.[0];
            const centerCode = selectedCenterOpt?.dataset?.code || 'CODE';

            if (certInput) {
                certInput.placeholder = 'Auto (' + centerCode + '/.../' + year + ')';
            }
            if (autoHint) {
                autoHint.textContent = customVal === ''
                    ? ('Auto (' + centerCode + '/.../' + year + ')')
                    : 'Custom number';
            }

            if (courseHint) {
                courseHint.classList.toggle('hidden', courseVal !== '');
            }
            if (centerHint) {
                centerHint.classList.toggle('hidden', centerVal !== '');
            }

            const rowMsgs = [];
            if (studentVal === '') rowMsgs.push('Student name required');
            if (courseVal === '') rowMsgs.push('Select course');
            if (centerVal === '') rowMsgs.push('Select study center');
            if (customVal !== '' && certCounts[customVal] > 1) rowMsgs.push('Duplicate number in batch');

            // Update border styling
            if (studentInput) {
                studentInput.classList.toggle('border-red-400', studentVal === '');
                studentInput.classList.toggle('border-slate-300', studentVal !== '');
            }
            if (courseSelect) {
                courseSelect.classList.toggle('border-red-400', courseVal === '');
                courseSelect.classList.toggle('ring-1', courseVal === '');
                courseSelect.classList.toggle('ring-red-300', courseVal === '');
                courseSelect.classList.toggle('border-slate-300', courseVal !== '');
            }
            if (centerSelect) {
                centerSelect.classList.toggle('border-red-400', centerVal === '');
                centerSelect.classList.toggle('ring-1', centerVal === '');
                centerSelect.classList.toggle('ring-red-300', centerVal === '');
                centerSelect.classList.toggle('border-slate-300', centerVal !== '');
            }

            const isRowValid = rowMsgs.length === 0;
            tr.classList.toggle('bg-red-50/60', !isRowValid);
            tr.classList.toggle('bg-white', isRowValid);

            if (badge) {
                badge.textContent = isRowValid ? 'Ready' : 'Needs Fix';
                badge.classList.toggle('bg-emerald-100', isRowValid);
                badge.classList.toggle('text-emerald-800', isRowValid);
                badge.classList.toggle('bg-red-100', !isRowValid);
                badge.classList.toggle('text-red-800', !isRowValid);
            }

            if (errDetail) {
                if (!isRowValid) {
                    errDetail.textContent = rowMsgs.join('; ');
                    errDetail.classList.remove('hidden');
                } else {
                    errDetail.textContent = '';
                    errDetail.classList.add('hidden');
                }
            }

            if (isRowValid) ready++;
            else flagged++;
        });

        const total = rows.length;
        if (summaryTotal) summaryTotal.textContent = String(total);
        if (summaryReady) summaryReady.textContent = String(ready);
        if (summaryFlagged) summaryFlagged.textContent = String(flagged);
        if (calloutFlaggedCount) calloutFlaggedCount.textContent = String(flagged);
        if (liveCounterBadge) liveCounterBadge.textContent = ready + ' Ready · ' + flagged + ' Flagged';

        if (summaryFlaggedPill) {
            summaryFlaggedPill.classList.toggle('bg-red-100', flagged > 0);
            summaryFlaggedPill.classList.toggle('text-red-800', flagged > 0);
            summaryFlaggedPill.classList.toggle('bg-slate-100', flagged === 0);
            summaryFlaggedPill.classList.toggle('text-slate-600', flagged === 0);
        }

        if (flaggedCallout) {
            flaggedCallout.classList.toggle('hidden', flagged === 0);
        }

        if (issueBtn) {
            issueBtn.disabled = (flagged > 0 || total === 0);
        }
        if (issueBtnCount) {
            issueBtnCount.textContent = String(total);
        }
    }

    tbody.addEventListener('input', function (e) {
        if (e.target.matches('.row-student, .row-cert-no')) {
            recomputeAllRows();
        }
    });

    tbody.addEventListener('change', function (e) {
        if (e.target.matches('.row-course, .row-center')) {
            recomputeAllRows();
        }
    });

    tbody.addEventListener('click', function (e) {
        const btn = e.target.closest('.remove-row-btn');
        if (!btn) return;
        const tr = btn.closest('tr.bulk-row');
        if (tr) {
            tr.remove();
            recomputeAllRows();
        }
    });

    cohortRadios.forEach(r => r.addEventListener('change', syncBatchCohortUI));
    if (durationPreset) durationPreset.addEventListener('change', syncBatchDurationUI);
    if (durationCustomInput) durationCustomInput.addEventListener('input', syncBatchDurationUI);
    if (awardDateInput) {
        awardDateInput.addEventListener('change', syncAwardDateUI);
        awardDateInput.addEventListener('input', syncAwardDateUI);
    }

    syncBatchCohortUI();
    syncBatchDurationUI();
    if (awardDateInput && awardDatePreview) {
        awardDatePreview.textContent = formatAwardDateJS(awardDateInput.value);
    }
    // Note: keep any initial server-side error messages visible until first edit if flagged on server
    const hasServerErrorText = Array.from(tbody.querySelectorAll('.row-error-detail'))
        .some(el => !el.classList.contains('hidden') && el.textContent.trim() !== '');
    if (!hasServerErrorText) {
        recomputeAllRows();
    }
})();
</script>

<?php require __DIR__ . '/_layout_bottom.php'; ?>
