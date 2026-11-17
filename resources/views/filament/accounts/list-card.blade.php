@php
    use App\Models\Account;
    use App\Support\MoneyFormatter;
@endphp

<div class="zz-account-card">
    <div class="zz-account-card-top">
        <div class="zz-account-card-identity">
            <b>{{ $record->name }}</b>
            <span>{{ __(Account::TYPES[$record->type] ?? $record->type) }}</span>
        </div>
        <span class="zz-account-card-status {{ $record->is_active ? 'zz-account-card-status-ok' : '' }}">{{ $record->is_active ? __('Active') : __('Inactive') }}</span>
    </div>
    <div class="zz-account-card-meta">
        <span class="zz-account-card-chip">{{ $record->isSystem() ? __('System account') : __('Manual account') }}</span>
    </div>
    <div class="zz-account-card-money">
        <b>{{ MoneyFormatter::currency($record->balance(), 'BDT') }}</b>
        <span>{{ __('Current balance') }}</span>
    </div>
    @if ($record->trashed())
        <div class="zz-account-card-trash">{{ __('Moved to trash at') }} {{ $record->deleted_at?->format('d M Y H:i') }}</div>
    @endif
</div>
