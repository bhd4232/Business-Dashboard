{{--
    Floating save bar for phones (owner request 2026-11-13).
    Below 1024px the header's form-submit button steps aside and this bar
    slides up from the bottom only while the page's form differs from its
    first values. The button submits the real form by id, so the same save
    action runs; no second Livewire action is invented. If the script never
    runs, the header save button stays visible (it is hidden only when this
    bar has found a form).
--}}
<div class="zz-floating-save" data-floating-save aria-hidden="true">
    <div class="zz-floating-save-inner">
        <button
            type="submit"
            class="fi-btn fi-color-primary zz-floating-save-btn"
            data-floating-save-button
            disabled
        >
            <x-filament::icon icon="heroicon-o-check" class="h-5 w-5" />
            <span data-floating-save-label></span>
        </button>

        <button
            type="button"
            class="fi-btn zz-floating-save-secondary"
            data-floating-save-another
            hidden
        >
            {{ __('Save and create another') }}
        </button>
    </div>
</div>

<script>
    (() => {
        const bar = document.querySelector('[data-floating-save]');
        const button = bar?.querySelector('[data-floating-save-button]');
        const another = bar?.querySelector('[data-floating-save-another]');
        const label = bar?.querySelector('[data-floating-save-label]');

        if (! bar || ! button || ! another || ! label) {
            return;
        }

        const isPhone = () => window.matchMedia('(max-width: 1023px)').matches;

        let source = null;
        let form = null;
        let initial = '';
        let submitting = false;
        let formObserver = null;
        let savePendingUntil = 0;

        /*
         * Filament fields are Livewire-bound and often have no `name`
         * attribute, so FormData can be empty. Read the actual form controls
         * and use their `name`, `wire:model…` or id as the stable key.
         */
        /*
         * Filament's Select, Toggle, date picker, rich editor, tags and the like keep their
         * value in Livewire state (Alpine writes it to `$wire`) and fire no `input` /
         * `change` event, so the page's own `data` is part of the snapshot too
         * (owner report 2026-11-28: choosing an e-mail mailbox on the user edit page
         * never brought the Save bar up).
         */
        const livewireState = (formElement) => {
            try {
                const id = formElement.closest('[wire\\:id]')?.getAttribute('wire:id');
                const data = id && window.Livewire ? window.Livewire.find(id)?.$get('data') : undefined;

                // An emptied box holds '' where it started as null: the same value.
                return data === undefined ? '' : JSON.stringify(data, (key, value) => value ?? '');
            } catch (error) {
                return '';
            }
        };

        /*
         * Only inputs that carry a saved value are compared: the Livewire-bound ones and chosen
         * files. A widget's own controls (the file upload box, the month and year of a date
         * picker) appear a moment after the page, and counting them showed the bar on a page
         * nobody had touched.
         */
        const serialize = (formElement) => {
            const parts = [];

            formElement.querySelectorAll('input, select, textarea').forEach((element) => {
                if (element.type === 'file') {
                    const files = Array.from(element.files ?? [])
                        .map((file) => `${file.name}:${file.size}`)
                        .join(',');

                    if (files) {
                        parts.push(`file=${files}`);
                    }

                    return;
                }

                const modelAttribute = element.getAttributeNames()
                    .find((name) => name.startsWith('wire:model'));

                if (! modelAttribute) {
                    return;
                }

                if ((element.type === 'checkbox' || element.type === 'radio') && ! element.checked) {
                    return;
                }

                parts.push(`${element.getAttribute(modelAttribute)}=${element.value}`);
            });

            return parts.join('&') + '|' + livewireState(formElement);
        };

        const hide = () => {
            bar.classList.remove('is-visible');
            bar.setAttribute('aria-hidden', 'true');
        };

        const update = () => {
            if (! source || ! form || ! isPhone() || submitting) {
                hide();

                return;
            }

            const dirty = serialize(form) !== initial;

            bar.classList.toggle('is-visible', dirty);
            bar.setAttribute('aria-hidden', dirty ? 'false' : 'true');
            button.disabled = source.disabled || ! dirty;
            another.hidden = source.dataset.createAnother !== 'true';
        };

        const bind = (next) => {
            if (source && source !== next) {
                source.removeAttribute('data-floating-save-source');
            }

            source = next;

            if (! source) {
                form = null;
                hide();

                return;
            }

            const formId = source.getAttribute('form');
            form = formId ? document.getElementById(formId) : null;

            if (! form) {
                hide();

                return;
            }

            formObserver?.disconnect();
            formObserver = new MutationObserver(scheduleUpdate);
            formObserver.observe(form, { childList: true, subtree: true, attributes: true, attributeFilter: ['aria-checked', 'aria-selected', 'value', 'checked'] });

            label.textContent = source.textContent.trim();
            button.setAttribute('form', formId);
            initial = serialize(form);

            if (isPhone()) {
                source.setAttribute('data-floating-save-source', '');
            } else {
                source.removeAttribute('data-floating-save-source');
            }

            update();
        };

        const refresh = () => {
            bind(document.querySelector('.fi-header-actions-ctn button[type="submit"][form]'));
        };

        /* Any field edit shows the bar; reverting the value hides it again. These listeners run
           before Livewire takes the new value, so each edit is looked at once more a moment later
           (a pasted or dictated value fires no key press to do it). */
        const edited = (event) => {
            if (form?.contains(event.target)) {
                update();
                scheduleUpdate();
            }
        };
        document.addEventListener('input', edited, true);
        document.addEventListener('change', edited, true);

        /* Selects, toggles and pickers change Livewire state without an input event: look again
           a moment after a click or key press inside the form, and after any change of the form's markup
           (a chosen option appears as a badge, a switch flips). */
        let recheck = null;
        const scheduleUpdate = () => {
            clearTimeout(recheck);
            recheck = setTimeout(update, 120);
        };

        document.addEventListener('click', (event) => {
            if (form?.contains(event.target) || event.target.closest?.('[role="listbox"], [role="option"]')) {
                scheduleUpdate();
            }
        }, true);

        document.addEventListener('keyup', (event) => {
            if (form?.contains(event.target)) {
                scheduleUpdate();
            }
        }, true);


        /* The floating button submits natively. Hide while the request runs;
           a validation error brings it back, a success notification makes the
           current values the new baseline. */
        const finishSave = () => {
            submitting = false;

            if (document.querySelector('.fi-no-notification.fi-status-success')) {
                initial = form ? serialize(form) : '';
                hide();
            } else {
                update();
            }
        };

        document.addEventListener('submit', (event) => {
            if (! form || event.target !== form) {
                return;
            }

            submitting = true;
            savePendingUntil = Date.now() + 5000;
            hide();

            setTimeout(finishSave, 1200);
        }, true);

        /* "Save and create another" runs the page's own createAnother action,
           so Filament resets the form with its normal preserve-another rules. */
        another.addEventListener('click', () => {
            if (! form) {
                return;
            }

            const root = form.closest('[wire\\:id]');
            const componentId = root?.getAttribute('wire:id');

            if (! componentId || ! window.Livewire) {
                return;
            }

            submitting = true;
            savePendingUntil = Date.now() + 5000;
            hide();

            window.Livewire.find(componentId)?.call('createAnother');
            setTimeout(finishSave, 1200);
        });

        /* A successful save may answer after the 1.2s check, especially on a
           resource edit page; watch for Filament's success notification and
           make the current values the new baseline. */
        new MutationObserver(() => {
            if (Date.now() < savePendingUntil && document.querySelector('.fi-no-notification.fi-status-success')) {
                savePendingUntil = 0;
                finishSave();
            }
        }).observe(document.body, { childList: true, subtree: true });

        document.addEventListener('livewire:navigated', () => setTimeout(refresh, 80));
        window.addEventListener('resize', update);

        /* Livewire replaces the header after a save or a navigation. */
        new MutationObserver(() => {
            if (! document.contains(source) || ! document.contains(form)) {
                refresh();
            }
        }).observe(document.body, { childList: true, subtree: true });

        setTimeout(refresh, 400);
    })();
</script>
