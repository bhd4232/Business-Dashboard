@php
    use App\Models\ResellerTeamCommission;
    use App\Support\LocalTime;
    use App\Support\MoneyFormatter;

    /** @var ResellerTeamCommission $record */
    $record = $getRecord();
@endphp

<div class="rp-card-cell w-full flex flex-col gap-3 p-3.5" data-team-share-card>
    <div class="flex items-start gap-2">
        <div class="min-w-0">
            <div class="font-semibold">#{{ $record->order?->order_number ?? '—' }}</div>
            <div class="truncate text-xs text-gray-500 dark:text-gray-400">{{ $record->member?->name ?? '—' }} · {{ LocalTime::date($record->created_at) }}</div>
        </div>
        <span class="flex-1"></span>
        <x-filament::badge :color="ResellerTeamCommission::stateColor($record->state())" size="sm">{{ $record->stateLabel() }}</x-filament::badge>
    </div>

    <div class="grid grid-cols-2 gap-2 text-sm">
        <div>
            <div class="text-xs text-gray-500 dark:text-gray-400">{{ __('Team purchase') }}</div>
            <div class="font-semibold tabular-nums">{{ MoneyFormatter::screenCurrency((float) $record->company_amount + (float) $record->amount, $currency) }}</div>
        </div>
        <div>
            <div class="text-xs text-gray-500 dark:text-gray-400">{{ __('My share') }}</div>
            <div class="font-semibold tabular-nums text-success-700 dark:text-success-400">{{ MoneyFormatter::screenCurrency($record->amount, $currency) }}</div>
        </div>
    </div>
</div>
