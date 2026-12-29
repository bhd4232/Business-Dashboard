@php
    use App\Models\InvestorBankAccount;
@endphp

<div class="zz-pr-card">
    <div class="zz-pr-card-top">
        <div class="zz-pr-card-identity">
            <b>{{ $record->displayName() }}</b>
            <span>{{ $record->account_name ?: '—' }}</span>
        </div>
        <span class="zz-pr-card-chip">{{ InvestorBankAccount::statusLabel($record->status) }}</span>
    </div>
    <div class="zz-pr-card-meta">
        @if ($record->routing_number)
            <span>{{ __('Routing') }} {{ $record->routing_number }}</span>
        @endif
        @if ($record->is_default)
            <span>{{ __('Payments go here') }}</span>
        @endif
        <span>{{ $record->source === 'portal' ? __('Portal') : __('Office') }}</span>
        <span>{{ $record->created_at?->localFormat('d M Y') ?: '—' }}</span>
    </div>
</div>
