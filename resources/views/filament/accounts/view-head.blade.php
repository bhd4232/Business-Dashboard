@php
    use App\Models\Account;
    use App\Support\MoneyFormatter;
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
        <div class="zz-pd-chips">
            <span class="zz-pd-chip zz-pd-chip-{{ $account->is_active ? 'ok' : 'bad' }}">{{ $account->is_active ? __('Active') : __('Inactive') }}</span>
            <span class="zz-pd-chip">{{ __('Balance') }} {{ MoneyFormatter::currency($account->balance(), 'BDT') }}</span>
        </div>
    </div>
</div>
