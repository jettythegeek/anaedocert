        </main>

        <footer class="px-4 sm:px-6 lg:px-8 py-4 border-t border-slate-200/70 text-xs text-slate-500 flex flex-col sm:flex-row items-center justify-between gap-2">
            <span>&copy; <?= date('Y') ?> <?= e(\App\Settings::get('academy_name', 'GLAD SOLAR & CCTV ACADEMY')) ?></span>
            <span>Certificate Management &amp; Verification Portal</span>
        </footer>
    </div>
</div>

<script>
(function () {
    const sidebar = document.getElementById('admin-sidebar');
    const backdrop = document.getElementById('sidebar-backdrop');
    const openBtn = document.getElementById('sidebar-open-btn');
    const closeBtn = document.getElementById('sidebar-close-btn');

    function openSidebar() {
        if (!sidebar || !backdrop) return;
        sidebar.classList.remove('-translate-x-full');
        backdrop.classList.remove('hidden');
        document.body.classList.add('overflow-hidden', 'lg:overflow-auto');
    }

    function closeSidebar() {
        if (!sidebar || !backdrop) return;
        sidebar.classList.add('-translate-x-full');
        backdrop.classList.add('hidden');
        document.body.classList.remove('overflow-hidden', 'lg:overflow-auto');
    }

    if (openBtn) openBtn.addEventListener('click', openSidebar);
    if (closeBtn) closeBtn.addEventListener('click', closeSidebar);
    if (backdrop) backdrop.addEventListener('click', closeSidebar);

    // Flash banner dismissal
    document.querySelectorAll('.flash-dismiss').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const banner = btn.closest('.flash-banner');
            if (banner) banner.remove();
        });
    });

    // Shared modal controls
    window.openAdminModal = function (modalId) {
        const modal = document.getElementById(modalId);
        if (!modal) return;
        modal.classList.remove('hidden');
        modal.classList.add('flex');
        document.body.classList.add('overflow-hidden');
    };

    window.closeAdminModal = function (modal) {
        if (typeof modal === 'string') {
            modal = document.getElementById(modal);
        }
        if (!modal) return;
        modal.classList.add('hidden');
        modal.classList.remove('flex');
        document.body.classList.remove('overflow-hidden');
    };

    document.addEventListener('click', function (e) {
        const openTrigger = e.target.closest('[data-modal-open]');
        if (openTrigger) {
            e.preventDefault();
            window.openAdminModal(openTrigger.getAttribute('data-modal-open'));
            return;
        }
        const closeTrigger = e.target.closest('[data-modal-close]');
        if (closeTrigger) {
            e.preventDefault();
            window.closeAdminModal(closeTrigger.closest('.admin-modal'));
            return;
        }
        if (e.target.classList && e.target.classList.contains('admin-modal')) {
            window.closeAdminModal(e.target);
        }
    });

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') {
            closeSidebar();
            document.querySelectorAll('.admin-modal:not(.hidden)').forEach(function (modal) {
                window.closeAdminModal(modal);
            });
        }
    });
})();
</script>
</body>
</html>
