@php
    use App\Models\ResellerPayoutRequest;

    /** @var \App\Models\ResellerPayoutAccount $record */
    $record = $getRecord();
@endphp

<div class="rp-account-method flex min-w-0 items-center gap-2.5">
    @include('filament.reseller.partials.method-mark', ['method' => $record->method])
    <div class="min-w-0">
        <div class="truncate font-semibold text-gray-950 dark:text-white">{{ __(ResellerPayoutRequest::METHODS[$record->method] ?? $record->method) }}</div>
        <div class="text-xs text-gray-500 dark:text-gray-400">{{ __('Saved payout account') }}</div>
    </div>
</div>
