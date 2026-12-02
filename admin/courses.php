<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/Bootstrap.php';
\App\Auth::requireAdmin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'create') {
        $name = trim((string) ($_POST['name'] ?? ''));
        $code = strtoupper(trim((string) ($_POST['code'] ?? '')));
        $durationPreset = trim((string) ($_POST['duration_preset'] ?? ''));
        $durationCustom = trim((string) ($_POST['default_duration'] ?? ''));
        $defaultDuration = ($durationPreset !== '' && $durationPreset !== '__custom__') ? $durationPreset : $durationCustom;
        if ($defaultDuration === '') {
            $defaultDuration = \App\Settings::get('default_duration', 'four (4) months');
        }

        if ($name === '') {
            flash('error', 'Course name is required.');
        } else {
            $dup = \App\Database::fetchOne('SELECT id FROM courses WHERE LOWER(name) = LOWER(?) LIMIT 1', [$name]);
            if ($dup) {
                flash('error', 'A course with that name already exists.');
            } else {
                \App\Database::execute(
                    'INSERT INTO courses (name, code, default_duration, is_active) VALUES (?, ?, ?, 1)',
                    [$name, $code !== '' ? $code : null, $defaultDuration]
                );
                flash('success', "Course \"{$name}\" has been created.");
            }
        }
        redirect('courses.php');
    }

    if ($action === 'update') {
        $id = (int) ($_POST['id'] ?? 0);
        $name = trim((string) ($_POST['name'] ?? ''));
        $code = strtoupper(trim((string) ($_POST['code'] ?? '')));
        $durationPreset = trim((string) ($_POST['duration_preset'] ?? ''));
        $durationCustom = trim((string) ($_POST['default_duration'] ?? ''));
        $defaultDuration = ($durationPreset !== '' && $durationPreset !== '__custom__') ? $durationPreset : $durationCustom;
        if ($defaultDuration === '') {
            $defaultDuration = \App\Settings::get('default_duration', 'four (4) months');
        }
        $isActive = !empty($_POST['is_active']) ? 1 : 0;

        if ($id <= 0 || $name === '') {
            flash('error', 'Valid course ID and name are required.');
        } else {
            $dup = \App\Database::fetchOne('SELECT id FROM courses WHERE LOWER(name) = LOWER(?) AND id != ? LIMIT 1', [$name, $id]);
            if ($dup) {
                flash('error', 'Another course already uses that name.');
            } else {
                \App\Database::execute(
                    'UPDATE courses SET name = ?, code = ?, default_duration = ?, is_active = ? WHERE id = ?',
                    [$name, $code !== '' ? $code : null, $defaultDuration, $isActive, $id]
                );
                flash('success', "Course \"{$name}\" updated.");
            }
        }
        redirect('courses.php');
    }

    if ($action === 'toggle') {
        $id = (int) ($_POST['id'] ?? 0);
        if ($id > 0) {
            \App\Database::execute('UPDATE courses SET is_active = IF(is_active = 1, 0, 1) WHERE id = ?', [$id]);
            flash('info', 'Course status updated.');
        }
        redirect('courses.php');
    }

    if ($action === 'delete') {
        $id = (int) ($_POST['id'] ?? 0);
        if ($id > 0) {
            $ref = \App\Database::fetchOne('SELECT COUNT(*) AS c FROM certificates WHERE course_id = ?', [$id]);
            $count = (int) ($ref['c'] ?? 0);
            if ($count > 0) {
                flash('warning', "Cannot delete this course because {$count} issued certificate(s) reference it. Please deactivate it instead.");
            } else {
                \App\Database::execute('DELETE FROM courses WHERE id = ?', [$id]);
                flash('success', 'Course deleted successfully.');
            }
        }
        redirect('courses.php');
    }
}

$courses = \App\Database::fetchAll(<<<'SQL'
    SELECT cr.*, COUNT(c.id) AS issued_count
    FROM courses cr
    LEFT JOIN certificates c ON c.course_id = cr.id
    GROUP BY cr.id
    ORDER BY cr.is_active DESC, cr.name ASC
SQL);

$defaultSystemDuration = \App\Settings::get('default_duration', 'four (4) months');

$pageTitle = 'Courses';
$activeNav = 'courses';
require_once __DIR__ . '/_layout_top.php';
?>

<div class="flex flex-wrap items-center justify-between gap-4 mb-6">
    <div>
        <p class="text-sm text-slate-600">Manage approved academy programs and their default training durations.</p>
    </div>
    <button type="button" data-modal-open="add-course-modal" class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-solar hover:bg-solar-deep text-white text-sm font-semibold shadow-sm transition-colors">
        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M12 4v16m8-8H4"/></svg>
        Add Course
    </button>
</div>

<div class="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden">
    <?php if ($courses === []): ?>
        <div class="p-10 text-center text-sm text-slate-500">No courses found. Click "Add Course" to create one.</div>
    <?php else: ?>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-sm">
                <thead class="bg-slate-50/80 text-xs font-bold uppercase tracking-wider text-slate-600">
                    <tr>
                        <th class="px-5 py-3.5 text-left">Course Name</th>
                        <th class="px-5 py-3.5 text-left">Code</th>
                        <th class="px-5 py-3.5 text-left">Default Duration</th>
                        <th class="px-5 py-3.5 text-center">Issued Certs</th>
                        <th class="px-5 py-3.5 text-center">Status</th>
                        <th class="px-5 py-3.5 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <?php foreach ($courses as $course):
                        $cid = (int) $course['id'];
                        $isActive = (int) $course['is_active'] === 1;
                        $issuedCount = (int) ($course['issued_count'] ?? 0);
                    ?>
                        <tr class="hover:bg-cream/60">
                            <td class="px-5 py-4 font-semibold text-navy-deep"><?= e($course['name']) ?></td>
                            <td class="px-5 py-4">
                                <?php if (!empty($course['code'])): ?>
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-md font-mono text-xs font-bold bg-navy/10 text-navy"><?= e($course['code']) ?></span>
                                <?php else: ?>
                                    <span class="text-slate-400">—</span>
                                <?php endif; ?>
                            </td>
                            <td class="px-5 py-4 text-slate-700"><?= e($course['default_duration']) ?></td>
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
                                        class="edit-course-btn px-2.5 py-1.5 rounded-lg border border-slate-300 text-slate-700 hover:bg-slate-50 text-xs font-semibold"
                                        data-id="<?= $cid ?>"
                                        data-name="<?= e($course['name']) ?>"
                                        data-code="<?= e($course['code'] ?? '') ?>"
                                        data-duration="<?= e($course['default_duration']) ?>"
                                        data-active="<?= $isActive ? '1' : '0' ?>"
                                    >Edit</button>

                                    <form method="post" action="courses.php" class="inline">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="toggle">
                                        <input type="hidden" name="id" value="<?= $cid ?>">
                                        <button type="submit" class="px-2.5 py-1.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-semibold">
                                            <?= $isActive ? 'Deactivate' : 'Activate' ?>
                                        </button>
                                    </form>

                                    <form method="post" action="courses.php" class="inline" onsubmit="return confirm('Delete this course permanently?');">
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

<!-- Add Course Modal -->
<div id="add-course-modal" class="admin-modal fixed inset-0 z-50 hidden items-center justify-center bg-slate-900/60 p-4">
    <div class="bg-white rounded-2xl max-w-lg w-full shadow-2xl overflow-hidden border border-slate-200">
        <div class="px-5 py-4 bg-navy text-white flex items-center justify-between">
            <h3 class="font-serif text-lg font-bold">Add New Course</h3>
            <button type="button" data-modal-close class="p-1 rounded-lg text-white/80 hover:text-white hover:bg-white/10">&times;</button>
        </div>
        <form method="post" action="courses.php" class="p-6 space-y-4">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="create">

            <div>
                <label class="block text-xs font-bold uppercase tracking-wider text-slate-700 mb-1.5">Course Name *</label>
                <input type="text" name="name" required placeholder="e.g. Solar Power & Inverter Installation" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-sm focus:ring-2 focus:ring-navy focus:border-navy">
            </div>

            <div>
                <label class="block text-xs font-bold uppercase tracking-wider text-slate-700 mb-1.5">Short Code (Optional)</label>
                <input type="text" name="code" placeholder="e.g. SOLAR" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-sm font-mono uppercase focus:ring-2 focus:ring-navy focus:border-navy">
            </div>

            <div>
                <label class="block text-xs font-bold uppercase tracking-wider text-slate-700 mb-1.5">Default Training Duration</label>
                <select name="duration_preset" id="add-duration-preset" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-sm bg-white focus:ring-2 focus:ring-navy focus:border-navy mb-2">
                    <?php foreach (DURATION_PRESETS as $preset): ?>
                        <option value="<?= e($preset) ?>" <?= $preset === $defaultSystemDuration ? 'selected' : '' ?>><?= e($preset) ?></option>
                    <?php endforeach; ?>
                    <option value="__custom__">Custom duration...</option>
                </select>
                <input type="text" name="default_duration" id="add-duration-custom" value="<?= e($defaultSystemDuration) ?>" placeholder="Enter custom duration (e.g. eight (8) weeks)" class="hidden w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-sm focus:ring-2 focus:ring-navy focus:border-navy">
            </div>

            <div class="pt-3 flex items-center justify-end gap-2 border-t border-slate-100">
                <button type="button" data-modal-close class="px-4 py-2 rounded-xl border border-slate-300 text-slate-700 text-sm font-semibold hover:bg-slate-50">Cancel</button>
                <button type="submit" class="px-5 py-2 rounded-xl bg-solar hover:bg-solar-deep text-white text-sm font-semibold shadow-sm">Create Course</button>
            </div>
        </form>
    </div>
</div>

<!-- Edit Course Modal -->
<div id="edit-course-modal" class="admin-modal fixed inset-0 z-50 hidden items-center justify-center bg-slate-900/60 p-4">
    <div class="bg-white rounded-2xl max-w-lg w-full shadow-2xl overflow-hidden border border-slate-200">
        <div class="px-5 py-4 bg-navy text-white flex items-center justify-between">
            <h3 class="font-serif text-lg font-bold">Edit Course</h3>
            <button type="button" data-modal-close class="p-1 rounded-lg text-white/80 hover:text-white hover:bg-white/10">&times;</button>
        </div>
        <form method="post" action="courses.php" class="p-6 space-y-4">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="update">
            <input type="hidden" name="id" id="edit-course-id">

            <div>
                <label class="block text-xs font-bold uppercase tracking-wider text-slate-700 mb-1.5">Course Name *</label>
                <input type="text" name="name" id="edit-course-name" required class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-sm focus:ring-2 focus:ring-navy focus:border-navy">
            </div>

            <div>
                <label class="block text-xs font-bold uppercase tracking-wider text-slate-700 mb-1.5">Short Code (Optional)</label>
                <input type="text" name="code" id="edit-course-code" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-sm font-mono uppercase focus:ring-2 focus:ring-navy focus:border-navy">
            </div>

            <div>
                <label class="block text-xs font-bold uppercase tracking-wider text-slate-700 mb-1.5">Default Training Duration</label>
                <select name="duration_preset" id="edit-duration-preset" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-sm bg-white focus:ring-2 focus:ring-navy focus:border-navy mb-2">
                    <?php foreach (DURATION_PRESETS as $preset): ?>
                        <option value="<?= e($preset) ?>"><?= e($preset) ?></option>
                    <?php endforeach; ?>
                    <option value="__custom__">Custom duration...</option>
                </select>
                <input type="text" name="default_duration" id="edit-duration-custom" placeholder="Enter custom duration" class="hidden w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-sm focus:ring-2 focus:ring-navy focus:border-navy">
            </div>

            <div class="flex items-center gap-2 pt-1">
                <input type="checkbox" name="is_active" id="edit-course-active" value="1" class="w-4 h-4 rounded border-slate-300 text-navy focus:ring-navy">
                <label for="edit-course-active" class="text-sm font-medium text-slate-700">Course is active for new certificates</label>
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
    function syncDurationControls(selectEl, customEl) {
        if (!selectEl || !customEl) return;
        const toggle = function () {
            const isCustom = selectEl.value === '__custom__';
            customEl.classList.toggle('hidden', !isCustom);
            if (!isCustom) {
                customEl.value = selectEl.value;
            }
        };
        selectEl.addEventListener('change', toggle);
        toggle();
    }

    const addSelect = document.getElementById('add-duration-preset');
    const addCustom = document.getElementById('add-duration-custom');
    syncDurationControls(addSelect, addCustom);

    const editSelect = document.getElementById('edit-duration-preset');
    const editCustom = document.getElementById('edit-duration-custom');
    syncDurationControls(editSelect, editCustom);

    const presetOptions = Array.from(editSelect.options).map(o => o.value).filter(v => v !== '__custom__');

    document.querySelectorAll('.edit-course-btn').forEach(function (btn) {
        btn.addEventListener('click', function () {
            document.getElementById('edit-course-id').value = btn.getAttribute('data-id');
            document.getElementById('edit-course-name').value = btn.getAttribute('data-name');
            document.getElementById('edit-course-code').value = btn.getAttribute('data-code');
            document.getElementById('edit-course-active').checked = btn.getAttribute('data-active') === '1';

            const dur = btn.getAttribute('data-duration') || '';
            if (presetOptions.includes(dur)) {
                editSelect.value = dur;
                editCustom.value = dur;
                editCustom.classList.add('hidden');
            } else {
                editSelect.value = '__custom__';
                editCustom.value = dur;
                editCustom.classList.remove('hidden');
            }

            window.openAdminModal('edit-course-modal');
        });
    });
});
</script>

<?php require_once __DIR__ . '/_layout_bottom.php'; ?>
