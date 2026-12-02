<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/Bootstrap.php';
\App\Auth::requireAdmin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'update') {
        $id = (int) ($_POST['id'] ?? 0);
        $name = trim((string) ($_POST['name'] ?? ''));
        $description = trim((string) ($_POST['description'] ?? ''));

        if ($id <= 0 || $name === '') {
            flash('error', 'Cohort ID and name are required.');
        } else {
            \App\Database::execute(
                'UPDATE cohorts SET name = ?, description = ? WHERE id = ?',
                [$name, $description !== '' ? $description : null, $id]
            );
            flash('success', "Cohort \"{$name}\" updated.");
        }
        redirect('cohorts.php');
    }

    if ($action === 'delete') {
        $id = (int) ($_POST['id'] ?? 0);
        if ($id > 0) {
            \App\Database::transaction(function () use ($id): void {
                \App\Database::execute('UPDATE certificates SET cohort_id = NULL WHERE cohort_id = ?', [$id]);
                \App\Database::execute('DELETE FROM cohorts WHERE id = ?', [$id]);
            });
            flash('info', 'Cohort removed. All issued certificates remain active and intact.');
        }
        redirect('cohorts.php');
    }
}

$search = trim((string) ($_GET['q'] ?? ''));
$whereSql = '';
$params = [];
if ($search !== '') {
    $like = '%' . $search . '%';
    $whereSql = 'WHERE (co.name LIKE ? OR co.description LIKE ? OR sc.name LIKE ?)';
    $params = [$like, $like, $like];
}

$cohorts = \App\Database::fetchAll(<<<SQL
    SELECT
        co.*,
        sc.name AS study_center_name,
        COUNT(c.id) AS student_count
    FROM cohorts co
    LEFT JOIN study_centers sc ON sc.id = co.study_center_id
    LEFT JOIN certificates c ON c.cohort_id = co.id
    {$whereSql}
    GROUP BY co.id
    ORDER BY co.created_at DESC, co.id DESC
SQL, $params);

$pageTitle = 'Cohorts';
$activeNav = 'cohorts';
require_once __DIR__ . '/_layout_top.php';
?>

<div class="flex flex-wrap items-center justify-between gap-4 mb-6">
    <div>
        <p class="text-sm text-slate-600">Manage graduating batches and download complete cohort certificate packs in one click.</p>
    </div>

    <form method="get" action="cohorts.php" class="flex items-center gap-2 w-full sm:w-auto">
        <input
            type="search"
            name="q"
            value="<?= e($search) ?>"
            placeholder="Search cohorts..."
            class="w-full sm:w-64 px-3.5 py-2 rounded-xl border border-slate-300 bg-white text-sm focus:ring-2 focus:ring-navy focus:border-navy"
        >
        <button type="submit" class="px-4 py-2 rounded-xl bg-navy hover:bg-navy-deep text-white text-sm font-semibold transition-colors">Search</button>
        <?php if ($search !== ''): ?>
            <a href="cohorts.php" class="px-3 py-2 rounded-xl border border-slate-300 text-slate-600 hover:bg-slate-50 text-sm font-medium">Clear</a>
        <?php endif; ?>
    </form>
</div>

<div class="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden">
    <?php if ($cohorts === []): ?>
        <div class="p-10 text-center text-sm text-slate-500">
            <?= $search !== '' ? 'No cohorts matched your search.' : 'No cohorts created yet. Create one while issuing a single certificate or uploading an Excel sheet.' ?>
        </div>
    <?php else: ?>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-sm">
                <thead class="bg-slate-50/80 text-xs font-bold uppercase tracking-wider text-slate-600">
                    <tr>
                        <th class="px-5 py-3.5 text-left">Cohort &amp; Description</th>
                        <th class="px-5 py-3.5 text-left">Study Center</th>
                        <th class="px-5 py-3.5 text-left">Award Date / Duration</th>
                        <th class="px-5 py-3.5 text-center">Students</th>
                        <th class="px-5 py-3.5 text-left">1-Click Cohort Downloads</th>
                        <th class="px-5 py-3.5 text-right">Manage</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <?php foreach ($cohorts as $cohort):
                        $cid = (int) $cohort['id'];
                        $count = (int) ($cohort['student_count'] ?? 0);
                        $createdLabel = !empty($cohort['created_at']) ? date('j M Y', strtotime((string) $cohort['created_at'])) : '—';
                    ?>
                        <tr class="hover:bg-cream/60 align-top">
                            <td class="px-5 py-4 max-w-xs">
                                <div class="font-semibold text-navy-deep"><?= e($cohort['name']) ?></div>
                                <?php if (!empty($cohort['description'])): ?>
                                    <p class="text-xs text-slate-500 mt-1 line-clamp-2"><?= e($cohort['description']) ?></p>
                                <?php endif; ?>
                                <div class="text-[11px] text-slate-400 mt-1">Created <?= e($createdLabel) ?></div>
                            </td>
                            <td class="px-5 py-4 text-slate-700"><?= e($cohort['study_center_name'] ?: 'Mixed / All Centers') ?></td>
                            <td class="px-5 py-4 text-slate-700">
                                <div class="font-medium"><?= $cohort['award_date'] ? e(format_human_date((string) $cohort['award_date'])) : '—' ?></div>
                                <div class="text-xs text-slate-500 mt-0.5"><?= e($cohort['training_duration'] ?? '') ?></div>
                            </td>
                            <td class="px-5 py-4 text-center">
                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-bold bg-navy/10 text-navy"><?= $count ?></span>
                            </td>
                            <td class="px-5 py-4">
                                <?php if ($count > 0): ?>
                                    <div class="flex flex-wrap gap-1.5">
                                        <a href="download.php?type=cohort&cohort_id=<?= $cid ?>&format=pdf_zip" class="px-2.5 py-1.5 rounded-lg bg-navy hover:bg-navy-deep text-white text-xs font-semibold transition-colors">Download PDFs (ZIP)</a>
                                        <a href="download.php?type=cohort&cohort_id=<?= $cid ?>&format=png_zip" class="px-2.5 py-1.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-800 text-xs font-semibold transition-colors">Download PNGs (ZIP)</a>
                                        <a href="download.php?type=cohort&cohort_id=<?= $cid ?>&format=combined_pdf" class="px-2.5 py-1.5 rounded-lg bg-solar hover:bg-solar-deep text-white text-xs font-semibold transition-colors">Combined Print PDF</a>
                                    </div>
                                <?php else: ?>
                                    <span class="text-xs text-slate-400 italic">No certificates yet</span>
                                <?php endif; ?>
                            </td>
                            <td class="px-5 py-4 text-right whitespace-nowrap">
                                <div class="inline-flex items-center gap-1.5">
                                    <a href="certificates.php?cohort_id=<?= $cid ?>" class="px-2.5 py-1.5 rounded-lg border border-navy/30 text-navy hover:bg-navy/5 text-xs font-semibold">View Certificates</a>
                                    <button
                                        type="button"
                                        class="edit-cohort-btn px-2.5 py-1.5 rounded-lg border border-slate-300 text-slate-700 hover:bg-slate-50 text-xs font-semibold"
                                        data-id="<?= $cid ?>"
                                        data-name="<?= e($cohort['name']) ?>"
                                        data-description="<?= e($cohort['description'] ?? '') ?>"
                                    >Edit</button>
                                    <form method="post" action="cohorts.php" class="inline" onsubmit="return confirm('Delete this cohort group? All issued certificates in this cohort will be preserved (unlinked from the cohort, not deleted).');">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="id" value="<?= $cid ?>">
                                        <button type="submit" class="px-2.5 py-1.5 rounded-lg bg-red-50 hover:bg-red-100 text-red-700 text-xs font-semibold">Delete</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<!-- Edit Cohort Modal -->
<div id="edit-cohort-modal" class="admin-modal fixed inset-0 z-50 hidden items-center justify-center bg-slate-900/60 p-4">
    <div class="bg-white rounded-2xl max-w-lg w-full shadow-2xl overflow-hidden border border-slate-200">
        <div class="px-5 py-4 bg-navy text-white flex items-center justify-between">
            <h3 class="font-serif text-lg font-bold">Edit Cohort</h3>
            <button type="button" data-modal-close class="p-1 rounded-lg text-white/80 hover:text-white hover:bg-white/10">&times;</button>
        </div>
        <form method="post" action="cohorts.php" class="p-6 space-y-4">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="update">
            <input type="hidden" name="id" id="edit-cohort-id">

            <div>
                <label class="block text-xs font-bold uppercase tracking-wider text-slate-700 mb-1.5">Cohort Name *</label>
                <input type="text" name="name" id="edit-cohort-name" required class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-sm focus:ring-2 focus:ring-navy focus:border-navy">
            </div>

            <div>
                <label class="block text-xs font-bold uppercase tracking-wider text-slate-700 mb-1.5">Description</label>
                <textarea name="description" id="edit-cohort-description" rows="3" placeholder="Optional notes about this graduating batch..." class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-sm focus:ring-2 focus:ring-navy focus:border-navy"></textarea>
            </div>

            <div class="pt-3 flex items-center justify-end gap-2 border-t border-slate-100">
                <button type="button" data-modal-close class="px-4 py-2 rounded-xl border border-slate-300 text-slate-700 text-sm font-semibold hover:bg-slate-50">Cancel</button>
                <button type="submit" class="px-5 py-2 rounded-xl bg-navy hover:bg-navy-deep text-white text-sm font-semibold shadow-sm">Save Changes</button>
            </div>
        </form>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('.edit-cohort-btn').forEach(function (btn) {
        btn.addEventListener('click', function () {
            document.getElementById('edit-cohort-id').value = btn.getAttribute('data-id');
            document.getElementById('edit-cohort-name').value = btn.getAttribute('data-name');
            document.getElementById('edit-cohort-description').value = btn.getAttribute('data-description');
            window.openAdminModal('edit-cohort-modal');
        });
    });
});
</script>

<?php require_once __DIR__ . '/_layout_bottom.php'; ?>
