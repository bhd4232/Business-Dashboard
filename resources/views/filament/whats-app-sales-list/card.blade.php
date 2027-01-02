@php
    use App\Services\Crm\ChatSalesListService;
    use App\Support\BanglaDigits;
    use App\Support\LocalTime;

    $page = $getLivewire();
    $number = app(ChatSalesListService::class)->dialable((string) $record->contact_phone);
    $name = $record->customer?->name ?: $record->inboxDisplayName();
    $orders = (int) $record->orders_count;
    $contacted = $record->contacted_at !== null && $record->wrote_since_contact === null;
@endphp

<div class="zz-sales-list-card">
    <div class="zz-sales-list-card-head">
        <div class="zz-sales-list-card-identity">
            {{-- With no name the number is already the name, so it is written once. --}}
            @if ($name !== '+'.$number)
                <b>{{ $name }}</b>
            @endif
            <a href="tel:+{{ $number }}">+{{ $number }}</a>
        </div>
        <span class="zz-sales-list-card-time">{{ LocalTime::todayOrDateTime($record->last_at) }}</span>
    </div>
    <div class="zz-sales-list-card-meta">
        @if ($page->openView() !== 'waiting' && $record->last_direction !== null)
            <x-filament::badge :color="$record->last_direction === 'incoming' ? 'warning' : 'gray'">
                {{ $record->last_direction === 'incoming' ? __('Waiting for our reply') : __('We wrote last') }}
            </x-filament::badge>
        @endif
        <span>
            @if ($orders === 0)
                {{ __('No orders yet') }}
            @else
                {{ __(':count orders', ['count' => BanglaDigits::number($orders)]) }}
                @if ($record->last_order_at)
                    · {{ __('Last order :date', ['date' => LocalTime::date($record->last_order_at)]) }}
                @endif
            @endif
        </span>
    </div>
    <x-chat-label-chips :chips="$page->chipsFor($record)" />
    @if ($contacted)
        <span class="zz-sales-list-card-contacted">{{ __('Contacted :when', ['when' => LocalTime::todayOrDateTime($record->contacted_at)]) }}</span>
    @endif
</div>
