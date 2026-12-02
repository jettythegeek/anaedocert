<?php

declare(strict_types=1);

$pageTitle = 'Dashboard';
$activeNav = 'dashboard';
require_once __DIR__ . '/_layout_top.php';

$stats = \App\CertificateRepository::dashboardStats();
$recentCohorts = $stats['recent_cohorts'] ?? [];
$recentCertificates = $stats['recent_certificates'] ?? [];
?>

<!-- KPI Grid -->
<section class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-6 gap-4 mb-6">
    <div class="bg-white rounded-2xl border border-slate-200/80 p-4 shadow-xs">
        <div class="text-xs font-semibold uppercase tracking-wider text-slate-500">Total Issued</div>
        <div class="mt-2 text-2xl font-extrabold text-navy-deep"><?= number_format((int) $stats['total_certificates']) ?></div>
        <div class="mt-1 text-xs text-slate-500">All certificates</div>
    </div>

    <div class="bg-white rounded-2xl border border-slate-200/80 p-4 shadow-xs">
        <div class="text-xs font-semibold uppercase tracking-wider text-slate-500">Active</div>
        <div class="mt-2 text-2xl font-extrabold text-emerald-600"><?= number_format((int) $stats['active_certificates']) ?></div>
        <div class="mt-1 text-xs text-slate-500"><?= number_format((int) $stats['revoked_certificates']) ?> revoked</div>
    </div>

    <div class="bg-white rounded-2xl border border-slate-200/80 p-4 shadow-xs">
        <div class="text-xs font-semibold uppercase tracking-wider text-slate-500">Cohorts</div>
        <div class="mt-2 text-2xl font-extrabold text-navy"><?= number_format((int) $stats['cohorts_count']) ?></div>
        <div class="mt-1 text-xs text-slate-500">Graduating batches</div>
    </div>

    <div class="bg-white rounded-2xl border border-slate-200/80 p-4 shadow-xs">
        <div class="text-xs font-semibold uppercase tracking-wider text-slate-500">Study Centers</div>
        <div class="mt-2 text-2xl font-extrabold text-solar"><?= number_format((int) $stats['centers_count']) ?></div>
        <div class="mt-1 text-xs text-slate-500">Active campuses</div>
    </div>

    <div class="bg-white rounded-2xl border border-slate-200/80 p-4 shadow-xs">
        <div class="text-xs font-semibold uppercase tracking-wider text-slate-500">Active Courses</div>
        <div class="mt-2 text-2xl font-extrabold text-navy-deep"><?= number_format((int) $stats['courses_count']) ?></div>
        <div class="mt-1 text-xs text-slate-500">Approved programs</div>
    </div>

    <div class="bg-white rounded-2xl border border-slate-200/80 p-4 shadow-xs">
        <div class="text-xs font-semibold uppercase tracking-wider text-slate-500">Verifications</div>
        <div class="mt-2 text-2xl font-extrabold text-amber-600"><?= number_format((int) $stats['total_verifications']) ?></div>
        <div class="mt-1 text-xs text-slate-500">Public lookups</div>
    </div>
</section>

<!-- Quick Action Hero Strip -->
<section class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-8">
    <a href="issue.php" class="group relative overflow-hidden rounded-2xl bg-navy text-white p-5 shadow-md hover:shadow-lg transition-all">
        <div class="absolute right-0 top-0 h-full w-1.5 bg-solar"></div>
        <div class="flex items-start justify-between gap-3">
            <div>
                <span class="inline-block text-[11px] font-bold uppercase tracking-widest text-gold-bright mb-1">Single Student</span>
                <h2 class="font-serif text-lg font-bold">Issue Single Certificate</h2>
                <p class="mt-1 text-xs text-indigo-100/90">Auto-generate the next center serial number and download instantly.</p>
            </div>
            <span class="w-10 h-10 rounded-xl bg-white/10 group-hover:bg-solar flex items-center justify-center shrink-0 transition-colors">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
            </span>
        </div>
    </a>

    <a href="bulk-upload.php" class="group relative overflow-hidden rounded-2xl bg-solar text-white p-5 shadow-md hover:shadow-lg transition-all">
        <div class="absolute right-0 top-0 h-full w-1.5 bg-gold-bright"></div>
        <div class="flex items-start justify-between gap-3">
            <div>
                <span class="inline-block text-[11px] font-bold uppercase tracking-widest text-amber-100 mb-1">Batch Issuance</span>
                <h2 class="font-serif text-lg font-bold">Bulk Upload Excel</h2>
                <p class="mt-1 text-xs text-orange-50">Import a cohort spreadsheet and batch-render PDFs or PNGs.</p>
            </div>
            <span class="w-10 h-10 rounded-xl bg-white/15 group-hover:bg-navy flex items-center justify-center shrink-0 transition-colors">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12"/></svg>
            </span>
        </div>
    </a>

    <a href="certificates.php" class="group relative overflow-hidden rounded-2xl bg-white border border-navy/20 text-navy-deep p-5 shadow-sm hover:shadow-md transition-all">
        <div class="absolute right-0 top-0 h-full w-1.5 bg-navy"></div>
        <div class="flex items-start justify-between gap-3">
            <div>
                <span class="inline-block text-[11px] font-bold uppercase tracking-widest text-solar mb-1">Registry</span>
                <h2 class="font-serif text-lg font-bold">Manage &amp; Download</h2>
                <p class="mt-1 text-xs text-slate-600">Search records, preview certificates, revoke, or export archives.</p>
            </div>
            <span class="w-10 h-10 rounded-xl bg-navy/10 group-hover:bg-navy group-hover:text-white flex items-center justify-center shrink-0 transition-colors">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
            </span>
        </div>
    </a>
</section>

<!-- Recent Cohorts -->
<section class="bg-white rounded-2xl border border-slate-200/80 shadow-xs mb-8 overflow-hidden">
    <div class="px-5 py-4 border-b border-slate-200/80 flex flex-wrap items-center justify-between gap-3">
        <div>
            <h2 class="font-serif text-lg font-bold text-navy-deep">Recent Cohorts</h2>
            <p class="text-xs text-slate-500">One-click ZIP and combined print PDF downloads for recent batches</p>
        </div>
        <a href="cohorts.php" class="text-xs font-semibold text-navy hover:text-solar transition-colors">View All Cohorts &rarr;</a>
    </div>

    <?php if ($recentCohorts === []): ?>
        <div class="p-8 text-center text-sm text-slate-500">
            No cohorts created yet. Cohorts are automatically created when issuing bulk or grouped certificates.
        </div>
    <?php else: ?>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-sm">
                <thead class="bg-slate-50/80 text-xs font-bold uppercase tracking-wider text-slate-600">
                    <tr>
                        <th class="px-5 py-3 text-left">Cohort</th>
                        <th class="px-5 py-3 text-left">Study Center</th>
                        <th class="px-5 py-3 text-left">Award Date</th>
                        <th class="px-5 py-3 text-center">Students</th>
                        <th class="px-5 py-3 text-right">Quick Downloads</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <?php foreach ($recentCohorts as $cohort):
                        $cid = (int) $cohort['id'];
                        $cnt = (int) ($cohort['cert_count'] ?? 0);
                    ?>
                        <tr class="hover:bg-cream/60">
                            <td class="px-5 py-3.5 font-semibold text-navy-deep"><?= e($cohort['name']) ?></td>
                            <td class="px-5 py-3.5 text-slate-600"><?= e($cohort['study_center_name'] ?: 'Mixed / All Centers') ?></td>
                            <td class="px-5 py-3.5 text-slate-600"><?= $cohort['award_date'] ? e(format_human_date((string) $cohort['award_date'])) : '—' ?></td>
                            <td class="px-5 py-3.5 text-center">
                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-bold bg-navy/10 text-navy">
                                    <?= $cnt ?>
                                </span>
                            </td>
                            <td class="px-5 py-3.5 text-right">
                                <div class="inline-flex flex-wrap items-center justify-end gap-1.5">
                                    <?php if ($cnt > 0): ?>
                                        <a href="download.php?type=cohort&cohort_id=<?= $cid ?>&format=pdf_zip" class="px-2.5 py-1.5 rounded-lg bg-navy text-white hover:bg-navy-deep text-xs font-semibold transition-colors">PDF ZIP</a>
                                        <a href="download.php?type=cohort&cohort_id=<?= $cid ?>&format=png_zip" class="px-2.5 py-1.5 rounded-lg bg-slate-100 text-slate-700 hover:bg-slate-200 text-xs font-semibold transition-colors">PNG ZIP</a>
                                        <a href="download.php?type=cohort&cohort_id=<?= $cid ?>&format=combined_pdf" class="px-2.5 py-1.5 rounded-lg bg-solar text-white hover:bg-solar-deep text-xs font-semibold transition-colors">Combined PDF</a>
                                    <?php endif; ?>
                                    <a href="certificates.php?cohort_id=<?= $cid ?>" class="px-2.5 py-1.5 rounded-lg border border-slate-300 text-slate-700 hover:bg-slate-50 text-xs font-semibold transition-colors">Manage</a>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<!-- Recent Certificates -->
<section class="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden">
    <div class="px-5 py-4 border-b border-slate-200/80 flex flex-wrap items-center justify-between gap-3">
        <div>
            <h2 class="font-serif text-lg font-bold text-navy-deep">Recent Certificates Issued</h2>
            <p class="text-xs text-slate-500">Latest records added to the verification registry</p>
        </div>
        <a href="certificates.php" class="text-xs font-semibold text-navy hover:text-solar transition-colors">All Certificates &rarr;</a>
    </div>

    <?php if ($recentCertificates === []): ?>
        <div class="p-8 text-center text-sm text-slate-500">
            No certificates have been issued yet. <a href="issue.php" class="text-solar font-semibold underline">Issue the first certificate</a>.
        </div>
    <?php else: ?>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-sm">
                <thead class="bg-slate-50/80 text-xs font-bold uppercase tracking-wider text-slate-600">
                    <tr>
                        <th class="px-5 py-3 text-left">Certificate No.</th>
                        <th class="px-5 py-3 text-left">Student Name</th>
                        <th class="px-5 py-3 text-left">Course</th>
                        <th class="px-5 py-3 text-left">Center</th>
                        <th class="px-5 py-3 text-left">Award Date</th>
                        <th class="px-5 py-3 text-center">Status</th>
                        <th class="px-5 py-3 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <?php foreach ($recentCertificates as $cert):
                        $certId = (int) $cert['id'];
                        $isActive = ($cert['status'] ?? 'active') === 'active';
                    ?>
                        <tr class="hover:bg-cream/60">
                            <td class="px-5 py-3.5 font-mono text-xs font-bold text-navy"><?= e($cert['certificate_number']) ?></td>
                            <td class="px-5 py-3.5 font-semibold text-slate-900"><?= e($cert['student_name']) ?></td>
                            <td class="px-5 py-3.5 text-slate-600"><?= e($cert['course_name']) ?></td>
                            <td class="px-5 py-3.5 text-slate-600"><?= e($cert['study_center_name']) ?></td>
                            <td class="px-5 py-3.5 text-slate-600 whitespace-nowrap"><?= e(format_human_date((string) $cert['award_date'])) ?></td>
                            <td class="px-5 py-3.5 text-center">
                                <?php if ($isActive): ?>
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-emerald-100 text-emerald-800">Active</span>
                                <?php else: ?>
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-red-100 text-red-800">Revoked</span>
                                <?php endif; ?>
                            </td>
                            <td class="px-5 py-3.5 text-right whitespace-nowrap">
                                <div class="inline-flex items-center gap-1.5">
                                    <button
                                        type="button"
                                        class="preview-cert-btn px-2.5 py-1.5 rounded-lg border border-slate-300 text-slate-700 hover:bg-slate-50 text-xs font-semibold transition-colors"
                                        data-cert-id="<?= $certId ?>"
                                        data-cert-no="<?= e($cert['certificate_number']) ?>"
                                        data-student="<?= e($cert['student_name']) ?>"
                                    >Preview</button>
                                    <a href="download.php?type=single&id=<?= $certId ?>&format=pdf" class="px-2.5 py-1.5 rounded-lg bg-navy text-white hover:bg-navy-deep text-xs font-semibold transition-colors">PDF</a>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<!-- Certificate Preview Modal -->
<div id="dash-preview-modal" class="admin-modal fixed inset-0 z-50 hidden items-center justify-center bg-slate-900/70 p-4">
    <div class="bg-white rounded-2xl max-w-4xl w-full shadow-2xl overflow-hidden border border-slate-200">
        <div class="px-5 py-3.5 bg-navy text-white flex items-center justify-between gap-3">
            <div>
                <h3 class="font-serif font-bold text-base" id="preview-modal-title">Certificate Preview</h3>
                <p class="text-xs text-gold-bright font-mono" id="preview-modal-subtitle"></p>
            </div>
            <div class="flex items-center gap-2">
                <a id="preview-modal-pdf" href="#" class="px-3 py-1.5 rounded-lg bg-solar hover:bg-solar-deep text-white text-xs font-semibold">Download PDF</a>
                <button type="button" data-modal-close class="p-1.5 rounded-lg text-white/80 hover:text-white hover:bg-white/10" aria-label="Close preview">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>
        </div>
        <div class="p-4 bg-slate-100 flex items-center justify-center min-h-[300px]">
            <img id="preview-modal-img" src="" alt="Certificate Preview" class="max-h-[72vh] w-auto rounded-lg shadow-md border border-slate-200">
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const img = document.getElementById('preview-modal-img');
    const title = document.getElementById('preview-modal-title');
    const sub = document.getElementById('preview-modal-subtitle');
    const pdfLink = document.getElementById('preview-modal-pdf');

    document.querySelectorAll('.preview-cert-btn').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const id = btn.getAttribute('data-cert-id');
            const certNo = btn.getAttribute('data-cert-no');
            const student = btn.getAttribute('data-student');
            title.textContent = student || 'Certificate Preview';
            sub.textContent = certNo || '';
            img.src = '../cert-preview.php?id=' + encodeURIComponent(id) + '&thumb=1';
            pdfLink.href = 'download.php?type=single&id=' + encodeURIComponent(id) + '&format=pdf';
            window.openAdminModal('dash-preview-modal');
        });
    });
});
</script>

<?php require_once __DIR__ . '/_layout_bottom.php'; ?>
