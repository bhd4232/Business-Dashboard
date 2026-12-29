@php
    use App\Models\ResellerPayoutRequest;
    use App\Support\MoneyFormatter;
    use App\Support\PayoutAccountMask;

    /** @var ResellerPayoutRequest $record */
    $record = $getRecord();
    $color = match ($record->status) {
        ResellerPayoutRequest::STATUS_PAID => 'success',
        ResellerPayoutRequest::STATUS_REJECTED => 'danger',
        ResellerPayoutRequest::STATUS_APPROVED => 'info',
        default => 'warning',
    };
    // The transaction reference once paid, or the store's note when rejected; never the internal note otherwise.
    $reference = $record->payment_reference ?: null;
    $reason = $record->status === ResellerPayoutRequest::STATUS_REJECTED ? $record->admin_note : null;
@endphp

<div class="rp-card-cell w-full flex items-start gap-3 p-3.5" data-payout-card>
    @include('filament.reseller.partials.method-mark', ['method' => $record->method])
    <div class="min-w-0 flex-1">
        <div class="flex items-center gap-2">
            <span class="font-semibold tabular-nums">{{ MoneyFormatter::screenCurrency($record->amount, $currency) }}</span>
            <x-filament::badge :color="$color" size="sm">{{ __(ResellerPayoutRequest::STATUSES[$record->status] ?? $record->status) }}</x-filament::badge>
        </div>
        <div class="truncate text-sm text-gray-500 dark:text-gray-400">{{ __(ResellerPayoutRequest::METHODS[$record->method] ?? $record->method) }} · {{ PayoutAccountMask::mask($record->method, $record->account_details) }}</div>
        <div class="text-sm text-gray-500 dark:text-gray-400">
            {{ ($record->created_at ? \App\Support\BanglaDigits::formatDate($record->created_at, 'j F, Y') : null) }}@if (filled($reference)) · {{ __('Reference') }} {{ $reference }}@endif @if (filled($reason)) · {{ $reason }}@endif
        </div>
    </div>
</div>
