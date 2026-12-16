{{-- Keyboard QA (2026-12-16): Filament closes an open dropdown on Escape but does
     not return focus to its trigger when focus had moved into a menu item.
     This restores focus to the trigger referenced by aria-controls. --}}
@once
    <script>
        (() => {
            if (window.__zzDropdownFocus) {
                return;
            }

            window.__zzDropdownFocus = true;

            document.addEventListener('keydown', (event) => {
                if (event.key !== 'Escape') {
                    return;
                }

                const active = document.activeElement;
                const panel = active && active.closest
                    ? active.closest('.fi-dropdown-panel, [id^="fi-dropdown-panel"]')
                    : null;

                if (! panel || ! panel.id) {
                    return;
                }

                const trigger = document.querySelector('[aria-controls="' + CSS.escape(panel.id) + '"]');

                if (! trigger) {
                    return;
                }

                window.setTimeout(() => {
                    if (trigger.isConnected && trigger.getBoundingClientRect().width > 0) {
                        trigger.focus({ preventScroll: true });
                    }
                }, 0);
            }, true);
        })();
    </script>
@endonce
