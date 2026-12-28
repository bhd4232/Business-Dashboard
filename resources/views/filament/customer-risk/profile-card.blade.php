@php
    use App\Filament\Resources\CustomerRiskProfiles\CustomerRiskProfileResource;
    use App\Models\CustomerRiskProfile;
    use App\Support\Lang;
    use App\Support\MoneyFormatter;
@endphp

{{-- The number is plain text: a call link inside the row's own link breaks the card. --}}
<x-record-card :title="$record->customer?->name ?? '—'" :sub="$record->phone">
    <x-slot:aside>
        <x-filament::badge :color="CustomerRiskProfileResource::levelColor($record->risk_level)">
            {{ Lang::map(CustomerRiskProfile::LEVELS)[$record->risk_level] ?? $record->risk_level }}
        </x-filament::badge>
    </x-slot:aside>
    <div class="zz-rcard-meta">
        <span>{{ __('Courier Orders') }}: <b>{{ MoneyFormatter::screenNumber($record->total_courier_orders) }}</b></span>
        <span>{{ __('Success rate') }}: <b>{{ MoneyFormatter::screenNumber($record->success_ratio, 1) }}%</b></span>
    </div>
</x-record-card>
