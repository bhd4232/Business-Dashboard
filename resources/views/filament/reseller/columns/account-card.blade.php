@php
    use App\Models\ResellerPayoutRequest;
    use App\Support\PayoutAccountMask;

    /** @var \App\Models\ResellerPayoutAccount $record */
    $record = $getRecord();
@endphp

<div @class(['rp-card-cell w-full flex flex-col gap-3 p-3.5', 'rp-account-default' => $record->is_default]) data-account-card>
    <div class="flex items-center gap-3">
        @include('filament.reseller.partials.method-mark', ['method' => $record->method])
        <div class="min-w-0">
            <div class="flex flex-wrap items-center gap-2 font-semibold">
                {{ __(ResellerPayoutRequest::METHODS[$record->method] ?? $record->method) }}
                @if ($record->is_default)
                    <x-filament::badge color="info" size="sm">{{ __('Default') }}</x-filament::badge>
                @endif
            </div>
            <div class="truncate text-sm text-gray-500 dark:text-gray-400">{{ PayoutAccountMask::format($record->account_details) }}</div>
        </div>
    </div>
    @if (filled($record->label))
        <div class="text-xs text-gray-500 dark:text-gray-400">{{ __('Name') }}: {{ $record->label }}</div>
    @endif
</div>
