@php
    use App\Filament\Resources\CustomerRiskEvents\CustomerRiskEventResource;

    $details = CustomerRiskEventResource::details($record);
    $change = (int) $record->score_change;
@endphp

<x-record-card :title="$record->customer?->name ?? $record->order?->order_number ?? '—'" :sub="$record->customer ? $record->order?->order_number : null">
    <x-slot:aside>
        <x-filament::badge :color="CustomerRiskEventResource::eventColor($record->event_type)">{{ CustomerRiskEventResource::eventLabel($record->event_type) }}</x-filament::badge>
    </x-slot:aside>
    <div class="zz-rcard-meta">
        <span>{{ $record->created_at?->localFormat('d M Y, h:i A') }}</span>
        @if ($change !== 0)
            <span @class(['font-semibold', 'text-danger-600 dark:text-danger-400' => $change < 0, 'text-success-600 dark:text-success-400' => $change > 0])>{{ __('Score') }} {{ CustomerRiskEventResource::signed($change) }}</span>
        @endif
    </div>
    @if ($details)
        <div class="zz-rcard-note">{{ $details }}</div>
    @endif
</x-record-card>
