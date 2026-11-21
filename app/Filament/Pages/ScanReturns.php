<?php

namespace App\Filament\Pages;

use App\Filament\Clusters\Courier;
use App\Filament\Resources\Orders\OrderResource;
use App\Models\CourierBooking;
use App\Models\CourierReturn;
use App\Models\Order;
use App\Models\StockMovement;
use App\Services\OrderStatusWorkflowService;
use App\Services\ReturnedGoodsService;
use App\Support\InfoTip;
use App\Support\Lang;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Scan returns (owner request 2026-11-21): the last step of a return. Staff scan the barcode / QR on the invoice (or
 * the courier's tracking code on the parcel), or type the invoice number; the page shows the order's receipt and
 * what is still to check, staff count the good and the damaged pieces and save. Stock never moves by the scan
 * alone: only the counted pieces go back (`ReturnedGoodsService`, the same rule as the order page's "Put returned
 * goods back in stock"). Works for any order: one the courier did not report yet (a customer bringing goods back)
 * is first marked Returned here, with a reason.
 */
class ScanReturns extends Page
{
    protected static ?string $cluster = Courier::class;

    protected static ?int $navigationSort = 4;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowUturnLeft;

    protected string $view = 'filament.pages.scan-returns';

    public string $code = '';

    public ?int $orderId = null;

    /** @var array<string, string|int|null> good_<item id> / damaged_<item id> */
    public array $counts = [];

    public string $reason = '';

    public static function getNavigationLabel(): string
    {
        return __('Scan returns');
    }

    public function getTitle(): string|Htmlable
    {
        return __('Scan returns');
    }

    public function getHeading(): string|Htmlable
    {
        return InfoTip::heading(
            __('Scan returns'),
            __('Scan the barcode or QR on the invoice, or the courier tracking code on the parcel, or type the invoice number. Count the pieces that came back; only the pieces you enter go back in stock.'),
        );
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->hasPermission('sales.update') ?? false;
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);
    }

    /** The scanned order: found by invoice number, else by the courier's tracking code or consignment id. */
    public function scan(): void
    {
        abort_unless(static::canAccess(), 403);

        $code = trim($this->code);
        $this->code = '';

        if ($code === '') {
            return;
        }

        $order = Order::query()->whereRaw('LOWER(order_number) = ?', [mb_strtolower($code)])->first();

        if (! $order) {
            $booking = CourierBooking::query()
                ->where(fn ($query) => $query->where('tracking_id', $code)->orWhere('provider_reference', $code))
                ->latest('id')
                ->first();
            $order = $booking ? Order::query()->find($booking->order_id) : null;
        }

        if (! $order) {
            $this->forget();
            Notification::make()->title(__('No order has the number :number.', ['number' => $code]))->danger()->send();

            return;
        }

        $this->open($order);
    }

    public function forget(): void
    {
        $this->orderId = null;
        $this->counts = [];
        $this->reason = '';
    }

    public function order(): ?Order
    {
        return $this->orderId
            ? Order::query()->with(['customer', 'items.product', 'latestCourierBooking.provider'])->find($this->orderId)
            : null;
    }

    /** @return list<array{item: \App\Models\OrderItem, label: string, sold: int, back: int, remaining: int}> */
    public function lines(): array
    {
        $order = $this->order();

        return $order ? app(ReturnedGoodsService::class)->lines($order) : [];
    }

    /** Every item of the receipt, with how many pieces were sold and how many are already checked back. */
    public function receiptLines(): Collection
    {
        $order = $this->order();

        if (! $order) {
            return collect();
        }

        $checked = $order->returnedQuantities();

        return $order->items->map(fn ($item): array => [
            'label' => trim(($item->product?->name ?? '#'.$item->product_id).($item->variant_label ? ' ('.$item->variant_label.')' : '')),
            'quantity' => (int) $item->quantity,
            'unit_price' => $item->unit_price,
            'subtotal' => $item->subtotal,
            'checked' => (int) ($checked[$item->product_id.':'.($item->product_variant_id ?? 0)] ?? 0),
        ]);
    }

    /** Open returns of this order that are still waiting for the parcel. */
    public function expectedParcels(): int
    {
        $order = $this->order();

        return $order
            ? CourierReturn::query()->whereIn('courier_booking_id', $order->courierBookings()->pluck('id'))->whereIn('status', CourierReturn::OPEN_STATUSES)->count()
            : 0;
    }

    /** What this order is waiting for: goods to check, a return to mark first, or nothing. */
    public function state(): string
    {
        $order = $this->order();

        if (! $order) {
            return 'none';
        }

        if ($order->keepsStockOutUntilGoodsAreChecked()) {
            return $this->lines() === [] ? 'checked' : 'check';
        }

        if ($order->status === Order::STATUS_CANCELLED) {
            return 'cancelled';
        }

        return in_array(Order::STAGE_RETURNED, $order->allowedWorkflowStages(), true) ? 'mark' : 'closed';
    }

    public function viewUrl(): ?string
    {
        $order = $this->order();

        return $order ? OrderResource::getUrl('view', ['record' => $order]) : null;
    }

    public function stageLabel(Order $order): string
    {
        return __(Lang::map(Order::WORKFLOW_STAGES)[$order->workflowStage()] ?? $order->workflowStage());
    }

    /** A customer brought goods back and the courier did not report it: mark the order Returned, then count. */
    public function markReturned(): void
    {
        abort_unless(static::canAccess(), 403);

        $order = $this->order();

        if (! $order || $this->state() !== 'mark') {
            return;
        }

        try {
            app(OrderStatusWorkflowService::class)->transition($order, Order::STAGE_RETURNED, trim($this->reason), 'scan');
        } catch (ValidationException $exception) {
            Notification::make()->title(collect($exception->errors())->flatten()->implode(' '))->danger()->send();

            return;
        }

        $this->reason = '';
        $this->open($order->refresh());
        Notification::make()->title(__(':number is now marked Returned. Count the pieces that came back.', ['number' => $order->order_number]))->success()->send();
    }

    public function save(): void
    {
        abort_unless(static::canAccess(), 403);

        if (! (auth()->user()?->can('create', StockMovement::class) ?? false)) {
            Notification::make()->title(__('You are not allowed to change stock.'))->danger()->send();

            return;
        }

        $order = $this->order();
        $service = app(ReturnedGoodsService::class);

        if (! $order || $this->state() !== 'check') {
            return;
        }

        $data = [];

        foreach ($service->lines($order) as $line) {
            $key = $line['item']->getKey();
            $good = $this->count('good_'.$key);
            $damaged = $this->count('damaged_'.$key);

            if ($good === null || $damaged === null) {
                Notification::make()->title(__('Enter whole numbers, 0 or more.'))->danger()->send();

                return;
            }

            if ($good + $damaged > $line['remaining']) {
                Notification::make()->title(__('Good and damaged pieces together cannot be more than :left.', ['left' => $line['remaining']]).' '.$line['label'])->danger()->send();

                return;
            }

            $data['good_'.$key] = $good;
            $data['damaged_'.$key] = $damaged;
        }

        $result = $service->checkIn($order, $data);
        $order->refresh();

        if ($service->lines($order) === []) {
            $service->markParcelReceived($order);
        }

        $parts = [];

        if ($result['good'] > 0) {
            $parts[] = __(':count pieces were added back to stock.', ['count' => $result['good']]);
        }

        if ($result['damaged'] > 0) {
            $parts[] = __(':count pieces were counted as customer-return damage.', ['count' => $result['damaged']]);
        }

        Notification::make()
            ->title($parts !== [] ? implode(' ', $parts) : __('Nothing was added to stock.'))
            ->color($parts !== [] ? 'success' : 'warning')
            ->send();

        $this->open($order);
    }

    /** A cancelled order has no stock to check (its stock was released): this only closes the parcel's return record. */
    public function confirmParcel(): void
    {
        abort_unless(static::canAccess(), 403);

        $order = $this->order();

        if (! $order || ! in_array($this->state(), ['cancelled', 'checked'], true)) {
            return;
        }

        $closed = app(ReturnedGoodsService::class)->markParcelReceived($order, 'Parcel scanned in at the warehouse.');

        Notification::make()
            ->title($closed > 0 ? __('The parcel is marked as received.') : __('No parcel of this order was waiting.'))
            ->color($closed > 0 ? 'success' : 'warning')
            ->send();
    }

    protected function open(Order $order): void
    {
        $this->orderId = $order->getKey();
        $this->reason = '';
        $this->counts = [];

        foreach (app(ReturnedGoodsService::class)->lines($order) as $line) {
            // The whole of what is left is the likely answer; staff change it to what they actually count.
            $this->counts['good_'.$line['item']->getKey()] = $line['remaining'];
            $this->counts['damaged_'.$line['item']->getKey()] = 0;
        }
    }

    private function count(string $key): ?int
    {
        $value = $this->counts[$key] ?? 0;

        if ($value === '' || $value === null) {
            return 0;
        }

        return is_numeric($value) && (int) $value == $value && (int) $value >= 0 ? (int) $value : null;
    }
}
