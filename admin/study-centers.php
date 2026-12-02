<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/Bootstrap.php';
\App\Auth::requireAdmin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'create') {
        $name = trim((string) ($_POST['name'] ?? ''));
        $code = strtoupper(preg_replace('/[^A-Za-z0-9_-]+/', '', (string) ($_POST['code'] ?? '')));
        $location = trim((string) ($_POST['location'] ?? ''));
        $nextSeq = max(1, (int) ($_POST['next_sequence'] ?? 1));

        if ($name === '' || $code === '' || !preg_match('/^[A-Z0-9_-]{2,20}$/', $code)) {
            flash('error', 'Center name and an alphanumeric prefix code (2-20 characters, e.g. GSUM) are required.');
        } else {
            $dupName = \App\Database::fetchOne('SELECT id FROM study_centers WHERE LOWER(name) = LOWER(?) LIMIT 1', [$name]);
            $dupCode = \App\Database::fetchOne('SELECT id FROM study_centers WHERE UPPER(code) = UPPER(?) LIMIT 1', [$code]);
            if ($dupName) {
                flash('error', 'A study center with that name already exists.');
            } elseif ($dupCode) {
                flash('error', "The prefix code \"{$code}\" is already in use by another center.");
            } else {
                \App\Database::execute(
                    'INSERT INTO study_centers (name, code, location, next_sequence, is_active) VALUES (?, ?, ?, ?, 1)',
                    [$name, $code, $location !== '' ? $location : null, $nextSeq]
                );
                flash('success', "Study center \"{$name}\" ({$code}) created.");
            }
        }
        redirect('study-centers.php');
    }

    if ($action === 'update') {
        $id = (int) ($_POST['id'] ?? 0);
        $name = trim((string) ($_POST['name'] ?? ''));
        $code = strtoupper(preg_replace('/[^A-Za-z0-9_-]+/', '', (string) ($_POST['code'] ?? '')));
        $location = trim((string) ($_POST['location'] ?? ''));
        $nextSeq = max(1, (int) ($_POST['next_sequence'] ?? 1));
        $isActive = !empty($_POST['is_active']) ? 1 : 0;

        if ($id <= 0 || $name === '' || $code === '' || !preg_match('/^[A-Z0-9_-]{2,20}$/', $code)) {
            flash('error', 'Valid center ID, name, and prefix code (2-20 characters) are required.');
        } else {
            $dupName = \App\Database::fetchOne('SELECT id FROM study_centers WHERE LOWER(name) = LOWER(?) AND id != ? LIMIT 1', [$name, $id]);
            $dupCode = \App\Database::fetchOne('SELECT id FROM study_centers WHERE UPPER(code) = UPPER(?) AND id != ? LIMIT 1', [$code, $id]);
            if ($dupName) {
                flash('error', 'Another study center already uses that name.');
            } elseif ($dupCode) {
                flash('error', "The prefix code \"{$code}\" is already assigned to another center.");
            } else {
                \App\Database::execute(
                    'UPDATE study_centers SET name = ?, code = ?, location = ?, next_sequence = ?, is_active = ? WHERE id = ?',
                    [$name, $code, $location !== '' ? $location : null, $nextSeq, $isActive, $id]
                );
                flash('success', "Study center \"{$name}\" updated.");
            }
        }
        redirect('study-centers.php');
    }

    if ($action === 'toggle') {
        $id = (int) ($_POST['id'] ?? 0);
        if ($id > 0) {
            \App\Database::execute('UPDATE study_centers SET is_active = IF(is_active = 1, 0, 1) WHERE id = ?', [$id]);
            flash('info', 'Study center status updated.');
        }
        redirect('study-centers.php');
    }

    if ($action === 'delete') {
        $id = (int) ($_POST['id'] ?? 0);
        if ($id > 0) {
            $ref = \App\Database::fetchOne('SELECT COUNT(*) AS c FROM certificates WHERE study_center_id = ?', [$id]);
            $count = (int) ($ref['c'] ?? 0);
            if ($count > 0) {
                flash('warning', "Cannot delete this study center because {$count} issued certificate(s) are linked to it. Deactivate it instead.");
            } else {
                \App\Database::execute('DELETE FROM study_centers WHERE id = ?', [$id]);
                flash('success', 'Study center deleted successfully.');
            }
        }
        redirect('study-centers.php');
    }
}

$centers = \App\Database::fetchAll(<<<'SQL'
    SELECT sc.*, COUNT(c.id) AS issued_count
    FROM study_centers sc
    LEFT JOIN certificates c ON c.study_center_id = sc.id
    GROUP BY sc.id
    ORDER BY sc.is_active DESC, sc.name ASC
SQL);

$currentYear = (int) date('Y');

$pageTitle = 'Study Centers';
$activeNav = 'centers';
require_once __DIR__ . '/_layout_top.php';
?>

<div class="flex flex-wrap items-center justify-between gap-4 mb-5">
    <p class="text-sm text-slate-600">Configure campuses, numbering prefixes, and sequence counters.</p>
    <button type="button" data-modal-open="add-center-modal" class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-solar hover:bg-solar-deep text-white text-sm font-semibold shadow-sm transition-colors">
        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M12 4v16m8-8H4"/></svg>
        Add Study Center
    </button>
</div>

<!-- Numbering Explanation Banner -->
<div class="mb-6 px-4 py-3.5 rounded-2xl bg-indigo-50/80 border border-indigo-200 text-navy-deep flex items-start gap-3">
    <svg class="w-5 h-5 text-navy shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
    <div class="text-xs sm:text-sm">
        <span class="font-bold">How Certificate Numbers Work:</span>
        Each center's prefix code forms the certificate serial in the format
        <code class="px-1.5 py-0.5 rounded bg-white border border-indigo-200 font-mono font-bold text-navy">{CODE}/00001/<?= $currentYear ?></code>.
        The system automatically advances the sequence counter and skips any manually assigned numbers.
    </div>
</div>

<div class="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden">
    <?php if ($centers === []): ?>
        <div class="p-10 text-center text-sm text-slate-500">No study centers found. Click "Add Study Center" to create one.</div>
    <?php else: ?>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-sm">
                <thead class="bg-slate-50/80 text-xs font-bold uppercase tracking-wider text-slate-600">
                    <tr>
                        <th class="px-5 py-3.5 text-left">Center Name</th>
                        <th class="px-5 py-3.5 text-left">Prefix Code</th>
                        <th class="px-5 py-3.5 text-center">Next Sequence</th>
                        <th class="px-5 py-3.5 text-left">Live Next Number Preview</th>
                        <th class="px-5 py-3.5 text-center">Issued</th>
                        <th class="px-5 py-3.5 text-center">Status</th>
                        <th class="px-5 py-3.5 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <?php foreach ($centers as $center):
                        $cid = (int) $center['id'];
                        $isActive = (int) $center['is_active'] === 1;
                        $issuedCount = (int) ($center['issued_count'] ?? 0);
                        $preview = \App\CertificateNumberService::previewNext($cid, $currentYear);
                    ?>
                        <tr class="hover:bg-cream/60">
                            <td class="px-5 py-4">
                                <div class="font-semibold text-navy-deep"><?= e($center['name']) ?></div>
                                <?php if (!empty($center['location'])): ?>
                                    <div class="text-xs text-slate-500 mt-0.5"><?= e($center['location']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td class="px-5 py-4">
                                <span class="inline-flex items-center px-2.5 py-1 rounded-md font-mono text-xs font-bold bg-navy text-white tracking-wider"><?= e($center['code']) ?></span>
                            </td>
                            <td class="px-5 py-4 text-center font-mono font-semibold text-slate-700"><?= (int) $center['next_sequence'] ?></td>
                            <td class="px-5 py-4">
                                <span class="inline-flex items-center px-2.5 py-1 rounded-lg font-mono text-xs font-bold bg-amber-50 text-amber-900 border border-amber-200">
                                    <?= e($preview['certificate_number']) ?>
                                </span>
                            </td>
                            <td class="px-5 py-4 text-center">
                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-bold bg-slate-100 text-slate-700"><?= $issuedCount ?></span>
                            </td>
                            <td class="px-5 py-4 text-center">
                                <?php if ($isActive): ?>
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-emerald-100 text-emerald-800">Active</span>
                                <?php else: ?>
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-slate-200 text-slate-700">Inactive</span>
                                <?php endif; ?>
                            </td>
                            <td class="px-5 py-4 text-right whitespace-nowrap">
                                <div class="inline-flex items-center gap-1.5">
                                    <button
                                        type="button"
                                        class="edit-center-btn px-2.5 py-1.5 rounded-lg border border-slate-300 text-slate-700 hover:bg-slate-50 text-xs font-semibold"
                                        data-id="<?= $cid ?>"
                                        data-name="<?= e($center['name']) ?>"
                                        data-code="<?= e($center['code']) ?>"
                                        data-location="<?= e($center['location'] ?? '') ?>"
                                        data-seq="<?= (int) $center['next_sequence'] ?>"
                                        data-active="<?= $isActive ? '1' : '0' ?>"
                                    >Edit</button>

                                    <form method="post" action="study-centers.php" class="inline">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="toggle">
                                        <input type="hidden" name="id" value="<?= $cid ?>">
                                        <button type="submit" class="px-2.5 py-1.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-semibold">
                                            <?= $isActive ? 'Deactivate' : 'Activate' ?>
                                        </button>
                                    </form>

                                    <form method="post" action="study-centers.php" class="inline" onsubmit="return confirm('Delete this study center permanently?');">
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

<!-- Add Study Center Modal -->
<div id="add-center-modal" class="admin-modal fixed inset-0 z-50 hidden items-center justify-center bg-slate-900/60 p-4">
    <div class="bg-white rounded-2xl max-w-lg w-full shadow-2xl overflow-hidden border border-slate-200">
        <div class="px-5 py-4 bg-navy text-white flex items-center justify-between">
            <h3 class="font-serif text-lg font-bold">Add Study Center</h3>
            <button type="button" data-modal-close class="p-1 rounded-lg text-white/80 hover:text-white hover:bg-white/10">&times;</button>
        </div>
        <form method="post" action="study-centers.php" class="p-6 space-y-4">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="create">

            <div>
                <label class="block text-xs font-bold uppercase tracking-wider text-slate-700 mb-1.5">Center Name *</label>
                <input type="text" name="name" required placeholder="e.g. Umuahia" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-sm focus:ring-2 focus:ring-navy focus:border-navy">
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-bold uppercase tracking-wider text-slate-700 mb-1.5">Prefix Code *</label>
                    <input type="text" name="code" required maxlength="20" placeholder="e.g. GSUM" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-sm font-mono uppercase focus:ring-2 focus:ring-navy focus:border-navy">
                </div>
                <div>
                    <label class="block text-xs font-bold uppercase tracking-wider text-slate-700 mb-1.5">Starting Sequence</label>
                    <input type="number" name="next_sequence" min="1" value="1" required class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-sm font-mono focus:ring-2 focus:ring-navy focus:border-navy">
                </div>
            </div>

            <div>
                <label class="block text-xs font-bold uppercase tracking-wider text-slate-700 mb-1.5">Address / Location</label>
                <input type="text" name="location" placeholder="Campus street address or city" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-sm focus:ring-2 focus:ring-navy focus:border-navy">
            </div>

            <div class="pt-3 flex items-center justify-end gap-2 border-t border-slate-100">
                <button type="button" data-modal-close class="px-4 py-2 rounded-xl border border-slate-300 text-slate-700 text-sm font-semibold hover:bg-slate-50">Cancel</button>
                <button type="submit" class="px-5 py-2 rounded-xl bg-solar hover:bg-solar-deep text-white text-sm font-semibold shadow-sm">Create Study Center</button>
            </div>
        </form>
    </div>
</div>

<!-- Edit Study Center Modal -->
<div id="edit-center-modal" class="admin-modal fixed inset-0 z-50 hidden items-center justify-center bg-slate-900/60 p-4">
    <div class="bg-white rounded-2xl max-w-lg w-full shadow-2xl overflow-hidden border border-slate-200">
        <div class="px-5 py-4 bg-navy text-white flex items-center justify-between">
            <h3 class="font-serif text-lg font-bold">Edit Study Center</h3>
            <button type="button" data-modal-close class="p-1 rounded-lg text-white/80 hover:text-white hover:bg-white/10">&times;</button>
        </div>
        <form method="post" action="study-centers.php" class="p-6 space-y-4">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="update">
            <input type="hidden" name="id" id="edit-center-id">

            <div>
                <label class="block text-xs font-bold uppercase tracking-wider text-slate-700 mb-1.5">Center Name *</label>
                <input type="text" name="name" id="edit-center-name" required class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-sm focus:ring-2 focus:ring-navy focus:border-navy">
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-bold uppercase tracking-wider text-slate-700 mb-1.5">Prefix Code *</label>
                    <input type="text" name="code" id="edit-center-code" required maxlength="20" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-sm font-mono uppercase focus:ring-2 focus:ring-navy focus:border-navy">
                </div>
                <div>
                    <label class="block text-xs font-bold uppercase tracking-wider text-slate-700 mb-1.5">Next Sequence</label>
                    <input type="number" name="next_sequence" id="edit-center-seq" min="1" required class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-sm font-mono focus:ring-2 focus:ring-navy focus:border-navy">
                </div>
            </div>

            <div>
                <label class="block text-xs font-bold uppercase tracking-wider text-slate-700 mb-1.5">Address / Location</label>
                <input type="text" name="location" id="edit-center-location" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-sm focus:ring-2 focus:ring-navy focus:border-navy">
            </div>

            <div class="flex items-center gap-2 pt-1">
                <input type="checkbox" name="is_active" id="edit-center-active" value="1" class="w-4 h-4 rounded border-slate-300 text-navy focus:ring-navy">
                <label for="edit-center-active" class="text-sm font-medium text-slate-700">Center is active for new certificates</label>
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
    document.querySelectorAll('.edit-center-btn').forEach(function (btn) {
        btn.addEventListener('click', function () {
            document.getElementById('edit-center-id').value = btn.getAttribute('data-id');
            document.getElementById('edit-center-name').value = btn.getAttribute('data-name');
            document.getElementById('edit-center-code').value = btn.getAttribute('data-code');
            document.getElementById('edit-center-location').value = btn.getAttribute('data-location');
            document.getElementById('edit-center-seq').value = btn.getAttribute('data-seq');
            document.getElementById('edit-center-active').checked = btn.getAttribute('data-active') === '1';
            window.openAdminModal('edit-center-modal');
        });
    });
});
</script>

<?php require_once __DIR__ . '/_layout_bottom.php'; ?>
