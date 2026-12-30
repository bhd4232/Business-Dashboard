@props([
    'actions' => [],
    'actionsAlignment' => null,
    'breadcrumbs' => [],
    'collapseOnMobile' => true,
    'heading' => null,
    'subheading' => null,
])

@php
    use Filament\Support\Facades\FilamentView;
    use Filament\View\PanelsRenderHook;

    use function Filament\Support\is_slot_empty;

    /*
     * Below the large breakpoint a page with two or more header buttons shows
     * no buttons in its header: they all go into one three-line menu at the
     * right end of the title row (owner request 2026-11-04). The menu holds
     * copies of the visible top-level actions (a group stays one entry with its
     * own sub-menu, so a page whose only button is a dropdown, such as the Inbox
     * channel selector, is left alone); the real buttons stay in the page for
     * large screens and are hidden by CSS below 1024px (pinned ones stay, see
     * resources/css/filament/header-menu.css). A page with its own
     * mobile header menu passes :collapse-on-mobile="false".
     */
    $menuActions = [];
    $visibleCount = 0;
    $pinnedCount = 0;

    if ($collapseOnMobile) {
        foreach (\App\Support\ListHeaderActions::flattened($actions) as $menuAction) {
            if (! $menuAction->isVisible()) {
                continue;
            }

            $visibleCount++;

            /*
             * An action with `data-header-pinned` (Action::extraAttributes) stays a button on a phone and is not
             * repeated in the menu (owner request 2026-11-05).
             *
             * A form-submit action (Save changes and every page's save button) must also stay out of the
             * dropdown: Filament's grouped dropdown item does not carry the action's `form` attribute, so the
             * button submits the wrong form and nothing is saved. Pinning it keeps the real header button, with
             * its form id, on the phone (owner report 2026-11-13).
             */
            if (method_exists($menuAction, 'canSubmitForm') && $menuAction->canSubmitForm()) {
                $menuAction->extraAttributes(['data-header-pinned' => true], merge: true);
            }

            if (! empty($menuAction->getExtraAttributes()['data-header-pinned'])) {
                $pinnedCount++;

                continue;
            }

            $menuActions[] = clone $menuAction;
        }
    }

    $hasMobileMenu = $visibleCount >= 2 && count($menuActions) >= 1;
    $hasPinned = $hasMobileMenu && $pinnedCount > 0;

    // A list page shows one main button, the rest under "⋯" (menu redesign, 2026-12-26).
    $rowActions = $actions && \App\Support\ListHeaderActions::appliesTo($this)
        ? \App\Support\ListHeaderActions::arrange($actions)
        : $actions;

    // The page's Save / Create button is always the right-most one, so it is in the same place on every page.
    $isSaveButton = fn ($action): bool => method_exists($action, 'canSubmitForm') && $action->canSubmitForm();
    $rowActions = [
        ...array_filter($rowActions, fn ($action): bool => ! $isSaveButton($action)),
        ...array_filter($rowActions, $isSaveButton),
    ];
@endphp

<header
    {{
        $attributes->class([
            'fi-header',
            'fi-header-has-breadcrumbs' => $breadcrumbs,
            'fi-header-has-subheading' => filled($subheading),
            'zz-header-has-menu' => $hasMobileMenu,
            'zz-header-has-pinned' => $hasPinned,
        ])
    }}
>
    @capture($headingContent)
        @if ($breadcrumbs)
            <x-filament::breadcrumbs :breadcrumbs="$breadcrumbs" />
        @endif

        {{ FilamentView::renderHook(PanelsRenderHook::PAGE_HEADER_HEADING_BEFORE, scopes: $this->getRenderHookScopes()) }}

        @if (filled($heading))
            <h1 class="fi-header-heading">
                {{ is_string($heading) ? __($heading) : $heading }}
            </h1>
        @endif

        {{ FilamentView::renderHook(PanelsRenderHook::PAGE_HEADER_HEADING_AFTER, scopes: $this->getRenderHookScopes()) }}

        @if (filled($subheading))
            <p class="fi-header-subheading">
                {{ $subheading }}
            </p>
        @endif
    @endcapture

    @php
        $headingContent = $headingContent();
    @endphp

    @if (! is_slot_empty($headingContent))
        <div>{{ $headingContent }}</div>
    @else
        {{ $headingContent }}
    @endif

    @php
        $beforeActions = FilamentView::renderHook(PanelsRenderHook::PAGE_HEADER_ACTIONS_BEFORE, scopes: $this->getRenderHookScopes());
        $afterActions = FilamentView::renderHook(PanelsRenderHook::PAGE_HEADER_ACTIONS_AFTER, scopes: $this->getRenderHookScopes());
    @endphp

    @capture($actionsContent)
        {{ $beforeActions }}

        @if ($rowActions)
            <x-filament::actions
                :actions="$rowActions"
                :alignment="$actionsAlignment"
            />
        @endif

        {{ $afterActions }}
    @endcapture

    @php
        $actionsContent = $actionsContent();
    @endphp

    @if (! is_slot_empty($actionsContent))
        <div class="fi-header-actions-ctn">
            {{ $actionsContent }}
        </div>
    @else
        {{ $actionsContent }}
    @endif

    @if ($hasMobileMenu)
        <div class="zz-header-menu" data-zz-header-menu>
            <x-filament-actions::group
                :actions="$menuActions"
                icon="heroicon-o-bars-3"
                icon-size="lg"
                icon-button
                size="xl"
                color="gray"
                dropdown-placement="bottom-end"
                dropdown-width="xs"
                :label="__('Page menu')"
            />
        </div>
    @endif
</header>
