@php
    use App\Models\Order;
    use App\Services\ResellerOwnCourierService;

    /** @var Order $record */
    $record = $getRecord();
    $stage = $record->workflowStage();
    $color = match ($stage) {
        Order::STAGE_DELIVERED, Order::STAGE_COMPLETED => 'success',
        Order::STAGE_SHIPPING, Order::STAGE_PROCESSING => 'warning',
        Order::STAGE_CANCELLED, Order::STAGE_RETURNED, Order::STAGE_REFUNDED => 'danger',
        default => 'gray',
    };
    $closed = in_array($stage, [Order::STAGE_CANCELLED, Order::STAGE_RETURNED, Order::STAGE_REFUNDED], true);
    $note = null;

    if ($record->reseller_own_courier && ! $record->reseller_parcel_packed_at && ! $closed) {
        $note = ResellerOwnCourierService::paymentStateLabels()[app(ResellerOwnCourierService::class)->paymentState($record)] ?? null;
    }
@endphp
<div class="flex flex-wrap items-center gap-x-2 gap-y-1 px-4 py-3.5">
    <x-filament::badge :color="$color">{{ __(Order::WORKFLOW_STAGES[$stage] ?? Order::STATUSES[$stage] ?? $stage) }}</x-filament::badge>
    @if ($note)
        <span class="text-xs text-gray-500 dark:text-gray-400">{{ $note }}</span>
    @endif
</div>
