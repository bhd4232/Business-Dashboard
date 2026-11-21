@php
    use App\Filament\Resources\Orders\OrderResource;
    use App\Models\Order;
    use App\Support\MoneyFormatter;
    use Illuminate\Support\Str;

    $order = $record;

    $stage = $order->workflowStage();
    $stageLabel = __(Order::WORKFLOW_STAGES[$stage] ?? Str::headline($stage));
    $stageTone = match ($stage) {
        Order::STAGE_CONFIRMED, Order::STAGE_COMPLETED, Order::STAGE_DELIVERED => 'ok',
        Order::STAGE_PROCESSING, Order::STAGE_SHIPPING => 'warn',
        Order::STAGE_CANCELLED, Order::STAGE_RETURNED => 'bad',
        default => 'plain',
    };
    $items = $order->items
        ->map(fn ($item): string => trim(($item->product?->name ?? __('Deleted product')).($item->variant_label ? ' ('.$item->variant_label.')' : '')).' × '.$item->quantity)
        ->implode(', ');
@endphp

<a
    href="{{ OrderResource::getUrl('view', ['record' => $order]) }}"
    wire:navigate
    class="zz-customer-order-row"
    aria-label="{{ __('Open order :number', ['number' => $order->order_number]) }}"
>
    <span class="zz-customer-order-top">
        <span class="zz-customer-order-id">
            <b>{{ $order->order_number }}</b>
            <span>{{ $order->order_date?->localFormat('d M Y') }}</span>
        </span>
    </span>
    <span class="zz-customer-order-status zz-customer-order-status-{{ $stageTone }}">{{ $stageLabel }}</span>

    <span class="zz-customer-order-items">{{ $items ?: '-' }}</span>

    <span class="zz-customer-order-money">
        <span><small>{{ __('Total') }}</small><b>{{ MoneyFormatter::screenCurrency($order->total_amount, 'BDT') }}</b></span>
        <span><small>{{ __('Paid') }}</small><b>{{ MoneyFormatter::screenCurrency($order->paid_amount, 'BDT') }}</b></span>
        <span><small>{{ __('Due') }}</small><b class="{{ (float) $order->due_amount > 0 ? 'is-due' : 'is-clear' }}">{{ MoneyFormatter::screenCurrency($order->due_amount, 'BDT') }}</b></span>
    </span>

    <x-filament::icon icon="heroicon-o-chevron-right" class="zz-customer-order-chevron" />
</a>
