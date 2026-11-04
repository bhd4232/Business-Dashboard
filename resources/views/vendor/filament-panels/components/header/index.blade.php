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
     * large screens and are hidden by CSS below 1024px. A page with its own
     * mobile header menu passes :collapse-on-mobile="false".
     */
    $menuActions = [];

    if ($collapseOnMobile) {
        foreach ($actions as $menuAction) {
            if ($menuAction->isVisible()) {
                $menuActions[] = clone $menuAction;
            }
        }
    }

    $hasMobileMenu = count($menuActions) >= 2;
@endphp

<header
    {{
        $attributes->class([
            'fi-header',
            'fi-header-has-breadcrumbs' => $breadcrumbs,
            'fi-header-has-subheading' => filled($subheading),
            'zz-header-has-menu' => $hasMobileMenu,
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
                {{ $heading }}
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

        @if ($actions)
            <x-filament::actions
                :actions="$actions"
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
