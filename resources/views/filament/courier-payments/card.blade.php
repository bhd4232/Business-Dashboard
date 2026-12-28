@php
    use App\Filament\Pages\CourierPaymentHistory;
    use App\Support\LocalTime;
    use App\Support\MoneyFormatter;
    use Illuminate\Support\Carbon;

    // A settlement as Steadfast returns it: an array, not a model.
    $payment = (array) $record;
    $created = filled($payment['created_at'] ?? null) ? rescue(fn () => Carbon::parse($payment['created_at']), null, false) : null;
    $money = fn (string $key): ?string => isset($payment[$key]) ? MoneyFormatter::screenCurrency((float) $payment[$key]) : null;
@endphp

<x-record-card :title="(string) ($payment['payment_id'] ?? $payment['id'] ?? '—')" :sub="LocalTime::dateTime($created)">
    <x-slot:aside>
        @if (filled($payment['status_label'] ?? null))
            <x-filament::badge :color="CourierPaymentHistory::paymentStatusColor($payment['status_label'])">{{ CourierPaymentHistory::paymentStatusLabel($payment['status_label']) }}</x-filament::badge>
        @endif
    </x-slot:aside>
    <div class="zz-rcard-meta">
        @foreach (['total', 'amount', 'charges'] as $key)
            @if ($money($key) !== null)
                <span>{{ CourierPaymentHistory::fieldLabel($key) }}: <b>{{ $money($key) }}</b></span>
            @endif
        @endforeach
    </div>
</x-record-card>
