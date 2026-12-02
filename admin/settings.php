<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/Bootstrap.php';
\App\Auth::requireAdmin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'save_settings') {
        $portalUrl = rtrim(trim((string) ($_POST['portal_url'] ?? '')), '/');
        if ($portalUrl !== '' && !filter_var($portalUrl, FILTER_VALIDATE_URL)) {
            flash('error', 'Portal Base URL must be a valid URL (e.g. https://verify.anaedogroup.net) or left blank for auto-detection.');
            redirect('settings.php');
        }

        $durationPreset = trim((string) ($_POST['duration_preset'] ?? ''));
        $durationCustom = trim((string) ($_POST['default_duration'] ?? ''));
        $defaultDuration = ($durationPreset !== '' && $durationPreset !== '__custom__') ? $durationPreset : $durationCustom;
        if ($defaultDuration === '') {
            $defaultDuration = 'four (4) months';
        }

        \App\Settings::setMany([
            'portal_url' => $portalUrl,
            'default_duration' => $defaultDuration,
            'academy_name' => trim((string) ($_POST['academy_name'] ?? 'GLAD SOLAR & CCTV ACADEMY')),
            'academy_subtitle' => trim((string) ($_POST['academy_subtitle'] ?? '')),
            'academy_address' => trim((string) ($_POST['academy_address'] ?? '')),
            'academy_phone' => trim((string) ($_POST['academy_phone'] ?? '')),
            'academy_website' => trim((string) ($_POST['academy_website'] ?? '')),
        ]);

        flash('success', 'Portal and academy settings saved.');
        redirect('settings.php');
    }

    if ($action === 'change_password') {
        $adminId = (int) (\App\Auth::id() ?? 0);
        $currentPassword = (string) ($_POST['current_password'] ?? '');
        $newPassword = (string) ($_POST['new_password'] ?? '');
        $confirmPassword = (string) ($_POST['confirm_password'] ?? '');

        if ($adminId <= 0 || !\App\Auth::verifyCurrentPassword($adminId, $currentPassword)) {
            flash('error', 'Your current password is incorrect.');
        } elseif (strlen($newPassword) < 8) {
            flash('error', 'New password must be at least 8 characters long.');
        } elseif (!hash_equals($newPassword, $confirmPassword)) {
            flash('error', 'New password and confirmation do not match.');
        } else {
            \App\Auth::updatePassword($adminId, $newPassword);
            flash('success', 'Admin password updated successfully.');
        }
        redirect('settings.php');
    }
}

$settings = \App\Settings::all();
$detectedUrl = base_url();
$currentDefaultDuration = $settings['default_duration'] ?? 'four (4) months';
$isPresetDuration = in_array($currentDefaultDuration, DURATION_PRESETS, true);

$pageTitle = 'Settings';
$activeNav = 'settings';
require_once __DIR__ . '/_layout_top.php';
?>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
    <!-- Academy & QR Settings -->
    <section class="lg:col-span-2 bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden">
        <div class="px-6 py-4 bg-navy text-white">
            <h2 class="font-serif text-lg font-bold">Portal &amp; Academy Configuration</h2>
            <p class="text-xs text-indigo-100/85 mt-0.5">Controls verification QR code URLs, default training duration, and academy metadata.</p>
        </div>

        <form method="post" action="settings.php" class="p-6 space-y-5">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="save_settings">

            <div>
                <label for="portal_url" class="block text-xs font-bold uppercase tracking-wider text-slate-700 mb-1.5">Public Verification Base URL (QR Codes)</label>
                <input
                    type="url"
                    id="portal_url"
                    name="portal_url"
                    value="<?= e($settings['portal_url'] ?? '') ?>"
                    placeholder="<?= e($detectedUrl) ?>"
                    class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-sm focus:ring-2 focus:ring-navy focus:border-navy"
                >
                <p class="mt-1.5 text-xs text-slate-500">
                    Used inside generated certificate QR codes (e.g. <span class="font-mono text-slate-700">https://verify.anaedogroup.net</span>).
                    Leave blank to auto-detect: <span class="font-mono font-semibold text-navy"><?= e($detectedUrl) ?></span>
                </p>
            </div>

            <div>
                <label class="block text-xs font-bold uppercase tracking-wider text-slate-700 mb-1.5">Default Training Duration</label>
                <select name="duration_preset" id="settings-duration-preset" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-sm bg-white focus:ring-2 focus:ring-navy focus:border-navy mb-2">
                    <?php foreach (DURATION_PRESETS as $preset): ?>
                        <option value="<?= e($preset) ?>" <?= $preset === $currentDefaultDuration ? 'selected' : '' ?>><?= e($preset) ?></option>
                    <?php endforeach; ?>
                    <option value="__custom__" <?= !$isPresetDuration ? 'selected' : '' ?>>Custom duration...</option>
                </select>
                <input
                    type="text"
                    name="default_duration"
                    id="settings-duration-custom"
                    value="<?= e($currentDefaultDuration) ?>"
                    placeholder="Enter custom duration"
                    class="<?= $isPresetDuration ? 'hidden' : '' ?> w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-sm focus:ring-2 focus:ring-navy focus:border-navy"
                >
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 pt-2 border-t border-slate-100">
                <div>
                    <label for="academy_name" class="block text-xs font-bold uppercase tracking-wider text-slate-700 mb-1.5">Academy Name</label>
                    <input type="text" id="academy_name" name="academy_name" value="<?= e($settings['academy_name'] ?? 'GLAD SOLAR & CCTV ACADEMY') ?>" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-sm focus:ring-2 focus:ring-navy focus:border-navy">
                </div>
                <div>
                    <label for="academy_subtitle" class="block text-xs font-bold uppercase tracking-wider text-slate-700 mb-1.5">Academy Subtitle</label>
                    <input type="text" id="academy_subtitle" name="academy_subtitle" value="<?= e($settings['academy_subtitle'] ?? '') ?>" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-sm focus:ring-2 focus:ring-navy focus:border-navy">
                </div>
            </div>

            <div>
                <label for="academy_address" class="block text-xs font-bold uppercase tracking-wider text-slate-700 mb-1.5">Academy Address</label>
                <input type="text" id="academy_address" name="academy_address" value="<?= e($settings['academy_address'] ?? '') ?>" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-sm focus:ring-2 focus:ring-navy focus:border-navy">
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label for="academy_phone" class="block text-xs font-bold uppercase tracking-wider text-slate-700 mb-1.5">Contact Phone(s)</label>
                    <input type="text" id="academy_phone" name="academy_phone" value="<?= e($settings['academy_phone'] ?? '') ?>" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-sm focus:ring-2 focus:ring-navy focus:border-navy">
                </div>
                <div>
                    <label for="academy_website" class="block text-xs font-bold uppercase tracking-wider text-slate-700 mb-1.5">Website</label>
                    <input type="text" id="academy_website" name="academy_website" value="<?= e($settings['academy_website'] ?? '') ?>" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-sm focus:ring-2 focus:ring-navy focus:border-navy">
                </div>
            </div>

            <div class="pt-4 border-t border-slate-100 flex justify-end">
                <button type="submit" class="px-5 py-2.5 rounded-xl bg-solar hover:bg-solar-deep text-white text-sm font-semibold shadow-sm transition-colors">
                    Save Portal Settings
                </button>
            </div>
        </form>
    </section>

    <!-- Change Admin Password -->
    <section class="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden h-fit">
        <div class="px-6 py-4 bg-navy-dark text-white">
            <h2 class="font-serif text-lg font-bold">Change Password</h2>
            <p class="text-xs text-indigo-100/80 mt-0.5">Update credentials for <?= e($adminUser['email'] ?? 'admin') ?></p>
        </div>

        <form method="post" action="settings.php" class="p-6 space-y-4">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="change_password">

            <div>
                <label for="current_password" class="block text-xs font-bold uppercase tracking-wider text-slate-700 mb-1.5">Current Password</label>
                <input type="password" id="current_password" name="current_password" required autocomplete="current-password" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-sm focus:ring-2 focus:ring-navy focus:border-navy">
            </div>

            <div>
                <label for="new_password" class="block text-xs font-bold uppercase tracking-wider text-slate-700 mb-1.5">New Password (min 8 chars)</label>
                <input type="password" id="new_password" name="new_password" required minlength="8" autocomplete="new-password" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-sm focus:ring-2 focus:ring-navy focus:border-navy">
            </div>

            <div>
                <label for="confirm_password" class="block text-xs font-bold uppercase tracking-wider text-slate-700 mb-1.5">Confirm New Password</label>
                <input type="password" id="confirm_password" name="confirm_password" required minlength="8" autocomplete="new-password" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-sm focus:ring-2 focus:ring-navy focus:border-navy">
            </div>

            <div class="pt-3 border-t border-slate-100">
                <button type="submit" class="w-full px-4 py-2.5 rounded-xl bg-navy hover:bg-navy-deep text-white text-sm font-semibold shadow-sm transition-colors">
                    Update Password
                </button>
            </div>
        </form>
    </section>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const selectEl = document.getElementById('settings-duration-preset');
    const customEl = document.getElementById('settings-duration-custom');
    if (!selectEl || !customEl) return;

    selectEl.addEventListener('change', function () {
        const isCustom = selectEl.value === '__custom__';
        customEl.classList.toggle('hidden', !isCustom);
        if (!isCustom) {
            customEl.value = selectEl.value;
        } else {
            customEl.focus();
        }
    });
});
</script>

<?php require_once __DIR__ . '/_layout_bottom.php'; ?>
