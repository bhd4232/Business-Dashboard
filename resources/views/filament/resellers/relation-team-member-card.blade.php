@php
    use App\Filament\Resources\Resellers\RelationManagers\TeamMembersRelationManager;
    use App\Models\Customer;
    use App\Support\BanglaDigits;
    use App\Support\Lang;
    use App\Support\LocalTime;
    use App\Support\MoneyFormatter;
@endphp

<div class="zz-reseller-rel-card">
    <div class="zz-reseller-rel-card-top">
        <div>
            <b>{{ $record->name }}</b>
            <small>{{ __('Joined') }} {{ LocalTime::date($record->referred_at) }} · {{ TeamMembersRelationManager::source($record->referral_source) }}</small>
        </div>
        <span class="zz-reseller-rel-status">{{ Lang::map(Customer::RESELLER_STATUSES)[$record->reseller_status] ?? $record->reseller_status }}</span>
    </div>
    <div class="zz-reseller-rel-card-meta">
        <span>{{ __('Delivered orders') }}: {{ BanglaDigits::number($record->delivered_orders_count) }}</span>
        <span>{{ __('Purchases') }}: {{ MoneyFormatter::screenCurrency((float) $record->company_part + (float) $record->leader_part) }}</span>
        <span>{{ __('Leader\'s share') }}: {{ MoneyFormatter::screenCurrency((float) $record->leader_part) }}</span>
    </div>
</div>
