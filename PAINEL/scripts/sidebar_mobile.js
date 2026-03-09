(function() {
    function initSidebarMobile() {
        const sidebar = document.querySelector('.sidebar');
        if (!sidebar) return;

        sidebar.id = sidebar.id || 'mainSidebar';

        // Criar botão hamburger
        let btn = document.getElementById('mobileMenuBtn');
        if (!btn) {
            btn = document.createElement('button');
            btn.id = 'mobileMenuBtn';
            btn.className = 'mobile-menu-btn';
            btn.type = 'button';
            btn.setAttribute('aria-label', 'Abrir menu');
            btn.innerHTML = '<i class=\'bx bx-menu\'></i>';
            const header = document.querySelector('.header');
            const pageHeader = document.querySelector('.page-header');
            const mainContent = document.querySelector('.main-content');
            if (header) {
                header.insertBefore(btn, header.firstChild);
            } else if (pageHeader) {
                pageHeader.insertBefore(btn, pageHeader.firstChild);
            } else if (mainContent) {
                const bar = document.createElement('div');
                bar.className = 'mobile-nav-bar';
                bar.appendChild(btn);
                mainContent.insertBefore(bar, mainContent.firstChild);
            } else {
                document.body.insertBefore(btn, document.body.firstChild);
            }
        }

        // Criar overlay
        let overlay = document.getElementById('sidebarOverlay');
        if (!overlay) {
            overlay = document.createElement('div');
            overlay.id = 'sidebarOverlay';
            overlay.className = 'sidebar-overlay';
            overlay.setAttribute('aria-hidden', 'true');
            document.body.appendChild(overlay);
        }

        function openSidebar() {
            document.body.classList.add('sidebar-open');
            overlay.setAttribute('aria-hidden', 'false');
            btn.setAttribute('aria-label', 'Fechar menu');
            btn.querySelector('i')?.classList.replace('bx-menu', 'bx-x');
        }

        function closeSidebar() {
            document.body.classList.remove('sidebar-open');
            overlay.setAttribute('aria-hidden', 'true');
            btn.setAttribute('aria-label', 'Abrir menu');
            btn.querySelector('i')?.classList.replace('bx-x', 'bx-menu');
        }

        function toggleSidebar() {
            document.body.classList.toggle('sidebar-open');
            const isOpen = document.body.classList.contains('sidebar-open');
            overlay.setAttribute('aria-hidden', !isOpen);
            btn.setAttribute('aria-label', isOpen ? 'Fechar menu' : 'Abrir menu');
            const icon = btn.querySelector('i');
            if (icon) icon.className = isOpen ? 'bx bx-x' : 'bx bx-menu';
        }

        btn.addEventListener('click', function(e) {
            e.stopPropagation();
            toggleSidebar();
        });

        overlay.addEventListener('click', closeSidebar);

        // Fechar ao clicar em link do menu (navegação)
        sidebar.querySelectorAll('.menu a').forEach(function(link) {
            link.addEventListener('click', closeSidebar);
        });

        // Fechar ao redimensionar para desktop
        window.addEventListener('resize', function() {
            if (window.innerWidth > 992) {
                closeSidebar();
            }
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initSidebarMobile);
    } else {
        initSidebarMobile();
    }
})();
