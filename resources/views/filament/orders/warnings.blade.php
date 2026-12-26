{{--
    Warnings at the top of an order's page (owner request 2026-12-25): it looks like another order, or the transaction ID
    of a payment is on another payment too. Drawn by the phone and the wide layout: $order, $livewire, $box (class of one
    warning) and $icon (class of its icon).
--}}
@php
    use App\Filament\Resources\Orders\OrderResource;

    $twins = $livewire->duplicateOrders();
@endphp
@if ($twins->isNotEmpty())
    <div class="{{ $box }}" data-order-duplicates>
        <x-filament::icon icon="heroicon-o-document-duplicate" class="{{ $icon }}" />
        <p>
            <strong>{{ __('This may be a duplicate order') }}</strong><br>
            {{ __('The same buyer also ordered the same product on this day:') }}
            @foreach ($twins as $twin)
                <a href="{{ OrderResource::getUrl('view', ['record' => $twin->getKey()]) }}" class="underline">{{ $twin->order_number }}</a>{{ $loop->last ? '.' : ',' }}
            @endforeach
            {{ __('Call the buyer before you send it. Cancel the extra one, or press "Not a duplicate".') }}
            @if ($livewire->canMarkNotDuplicate())
                <br><button type="button" wire:click="mountAction('notDuplicate')" class="underline">{{ __('Not a duplicate') }}</button>
            @endif
        </p>
    </div>
@endif
@foreach (app(\App\Services\PaymentTransactionCheckService::class)->orderWarnings($order) as $warning)
    <div class="{{ $box }}" data-order-repeated-transaction>
        <x-filament::icon icon="heroicon-o-exclamation-triangle" class="{{ $icon }}" />
        <p><strong>{{ __('Transaction ID used more than once') }}</strong><br>{{ $warning }}</p>
    </div>
@endforeach
