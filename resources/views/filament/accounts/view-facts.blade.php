@php
    use App\Models\Account;
    use App\Support\MoneyFormatter;
    $account = $getLivewire()->getRecord();
@endphp

<div class="zz-pv zz-pd-facts">
    <div class="zz-pd-fact">
        <span>{{ __('Current balance') }}</span>
        <b>{{ MoneyFormatter::screenCurrency($account->balance(), 'BDT') }}</b>
        <small>{{ __('Live ledger balance') }}</small>
    </div>
    <div class="zz-pd-fact">
        <span>{{ __('Opening balance') }}</span>
        <b>{{ MoneyFormatter::screenCurrency((float) $account->opening_balance, 'BDT') }}</b>
        <small>{{ __('Starting point') }}</small>
    </div>
    <div class="zz-pd-fact">
        <span>{{ __('Type') }}</span>
        <b>{{ __(Account::TYPES[$account->type] ?? $account->type) }}</b>
        <small>{{ $account->isSystem() ? __('System account') : __('Manual account') }}</small>
    </div>
    <div class="zz-pd-fact">
        <span>{{ __('Status') }}</span>
        <b>{{ $account->is_active ? __('Active') : __('Inactive') }}</b>
        <small>{{ __('Account') }}</small>
    </div>
</div>
