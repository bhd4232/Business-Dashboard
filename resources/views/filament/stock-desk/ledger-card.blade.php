@php
    use App\Filament\Pages\StockDesk;
    use App\Support\BanglaDigits;
    use App\Support\LocalTime;
    use App\Support\MoneyFormatter;

    $quantity = (int) $record->signed_quantity;
    $lead = $record->lead ? ($record->lead->reference ?: $record->lead->name) : null;
    $buyer = trim(implode(' · ', array_filter([$record->customer_name, $record->customer_phone, $lead])));
@endphp

<x-record-card :title="$record->product?->name ?? '—'" :sub="LocalTime::dateTime($record->created_at)">
    <x-slot:aside>
        <x-filament::badge :color="StockDesk::typeColor($record->type)">{{ StockDesk::typeLabel($record->type) }}</x-filament::badge>
    </x-slot:aside>
    <div class="zz-rcard-meta">
        <span @class(['font-semibold', 'text-danger-600 dark:text-danger-400' => $quantity < 0, 'text-success-600 dark:text-success-400' => $quantity > 0])>{{ __('Quantity') }}: {{ BanglaDigits::localize(sprintf('%+d', $quantity)) }}</span>
        @if ($record->unit_price !== null)
            <span>{{ MoneyFormatter::screenCurrency(abs((int) $record->quantity) * (float) $record->unit_price) }}</span>
        @endif
    </div>
    @if ($buyer !== '')
        <div class="zz-rcard-body">{{ $buyer }}</div>
    @endif
    @if ($record->note || $record->creator)
        <div class="zz-rcard-note">{{ implode(' · ', array_filter([$record->note ? \Illuminate\Support\Str::limit($record->note, 90) : null, $record->creator?->name])) }}</div>
    @endif
</x-record-card>
