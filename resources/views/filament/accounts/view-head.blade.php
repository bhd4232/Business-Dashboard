@php
    use App\Models\Account;
    $account = $getLivewire()->getRecord();
@endphp

<div class="zz-pv zz-pd-head">
    <div class="zz-pd-media zz-account-media">
        <x-filament::icon icon="heroicon-o-wallet" class="h-8 w-8" />
    </div>
    <div class="zz-pd-id">
        <p class="zz-pd-kicker">{{ __(Account::TYPES[$account->type] ?? $account->type) }}</p>
        <h2>{{ $account->name }}</h2>
        <p class="zz-pd-sub">{{ $account->isSystem() ? __('System account') : __('Manual account') }}</p>
        {{-- The balance sits in the fact boxes right below; only an account that is switched off is marked here. --}}
        @if (! $account->is_active)
            <div class="zz-pd-chips"><span class="zz-pd-chip zz-pd-chip-bad">{{ __('Inactive') }}</span></div>
        @endif
    </div>
</div>
