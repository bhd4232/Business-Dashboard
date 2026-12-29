{{-- The Guide button in a portal page's header (ResellerPanelProvider::guideButton()): opens that page's video guide. --}}
<button type="button" @class(['rg-open', 'rg-compact' => in_array($page, ['dashboard', 'payout'], true)]) data-rg-open="{{ $page }}" title="{{ __('Watch a short video guide for this page') }}" aria-label="{{ __('Guide') }}">
    <svg viewBox="0 0 20 20" width="16" height="16" fill="currentColor" aria-hidden="true"><path d="M6.3 3.8a1 1 0 0 1 1.5-.86l8 5.2a1 1 0 0 1 0 1.72l-8 5.2A1 1 0 0 1 6.3 14.2V3.8Z"/></svg>
    <span>{{ __('Guide') }}</span>
</button>
