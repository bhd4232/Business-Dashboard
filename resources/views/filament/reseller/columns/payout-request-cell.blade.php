@php
    use App\Models\ResellerPayoutRequest;

    /** @var ResellerPayoutRequest $record */
    $record = $getRecord();
@endphp

<div class="rp-request-cell flex min-w-0 items-center gap-2.5">
    @include('filament.reseller.partials.method-mark', ['method' => $record->method])
    <div class="min-w-0">
        <div class="truncate font-semibold text-gray-950 dark:text-white">{{ __(ResellerPayoutRequest::METHODS[$record->method] ?? $record->method) }}</div>
        <div class="text-xs text-gray-500 dark:text-gray-400">{{ $record->created_at?->translatedFormat('j M Y') }}</div>
    </div>
</div>
