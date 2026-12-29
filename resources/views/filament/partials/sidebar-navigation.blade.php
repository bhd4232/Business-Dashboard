<script>
    (() => {
        const navigation = window.ZamZamSidebarNavigation ?? {};

        const setupHoverExpansion = () => {
            const sidebar = document.querySelector('.fi-main-sidebar');

            if (! sidebar || sidebar.dataset.zzHoverExpansionReady === 'true') {
                return;
            }

            sidebar.dataset.zzHoverExpansionReady = 'true';

            const desktopPointer = window.matchMedia('(min-width: 1025px) and (hover: hover) and (pointer: fine)');
            const sidebarStore = () => window.Alpine?.store('sidebar');
            const open = () => desktopPointer.matches && sidebarStore()?.open();
            const close = () => desktopPointer.matches && sidebarStore()?.close();

            sidebar.addEventListener('mouseenter', open);
            sidebar.addEventListener('mouseleave', close);
            sidebar.addEventListener('focusin', open);
            sidebar.addEventListener('focusout', (event) => {
                if (! sidebar.contains(event.relatedTarget)) {
                    close();
                }
            });

            if (! navigation.hoverExpansionInitialized) {
                navigation.hoverExpansionInitialized = true;

                const collapseWhenReady = () => window.requestAnimationFrame(close);

                if (sidebarStore()) {
                    collapseWhenReady();
                } else {
                    window.addEventListener('alpine:initialized', collapseWhenReady, { once: true });
                }
            }
        };

        const revealSidebar = () => {
            const sidebar = document.querySelector('.fi-main-sidebar');

            if (! sidebar) {
                return;
            }

            // Filament removes x-cloak when Alpine initializes. Keep the
            // navigation usable if another client-side error delays that
            // initialization and would otherwise leave the sidebar blank.
            sidebar.removeAttribute('x-cloak');

            if (window.getComputedStyle(sidebar).display === 'none') {
                sidebar.style.setProperty('display', 'flex', 'important');
            }
        };

        const prepare = () => {
            revealSidebar();
            setupHoverExpansion();
        };

        navigation.prepare = prepare;
        window.ZamZamSidebarNavigation = navigation;

        if (! navigation.listenersAttached) {
            navigation.listenersAttached = true;

            document.addEventListener('livewire:navigated', () => {
                window.requestAnimationFrame(() => {
                    window.ZamZamSidebarNavigation.prepare();
                });
            });
        }

        const schedulePrepare = () => {
            if (document.readyState === 'loading') {
                document.addEventListener('DOMContentLoaded', () => {
                    window.requestAnimationFrame(() => {
                        window.ZamZamSidebarNavigation.prepare();
                    });
                }, { once: true });

                return;
            }

            window.requestAnimationFrame(() => {
                prepare();
            });
        };

        schedulePrepare();
    })();
</script>
