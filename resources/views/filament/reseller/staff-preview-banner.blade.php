@php
    $preview = \App\Support\ResellerStaffPreview::current();
    $panel = \Filament\Facades\Filament::getPanel('reseller');
@endphp
<div role="status" data-reseller-staff-banner class="mb-4 flex flex-wrap items-center justify-between gap-3 rounded-xl bg-warning-50 p-3 text-sm font-medium text-warning-800 ring-1 ring-warning-600/20 dark:bg-warning-400/10 dark:text-warning-300 dark:ring-warning-400/20">
    <span>{{ __('You are signed in as :name (opened by :staff). What you change is real and is recorded under your name.', ['name' => \Filament\Facades\Filament::auth()->user()?->name, 'staff' => $preview['staff_name'] ?? '']) }}</span>
    <form method="POST" action="{{ $panel->getLogoutUrl() }}">
        @csrf
        <button type="submit" class="font-semibold underline">{{ __('Leave this account') }}</button>
    </form>
</div>
