<?php

namespace App\Http\Controllers\Api\MobileApp;

use App\Models\Company;
use App\Models\CourierReturn;
use App\Models\Order;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\ReturnedGoodsService;
use App\Support\BanglaDigits;
use App\Support\ScannedOrder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Orders → scan → Returned (ERP audit A5, part 2): the website's Scan returns page (Filament\Pages\ScanReturns) in the
 * app. Scan the invoice or the parcel, then, as the website does: count the good and the damaged pieces of an order
 * whose goods are still out (ReturnedGoodsService::checkIn(), only the counted pieces go back to stock); mark an order
 * the courier did not report as Returned first, with a reason; or confirm the parcel of a cancelled or fully checked
 * order. `sales.update`, and changing stock needs the right to add stock movements, as on the website.
 */
class OfficeScanReturnsController extends OfficeOrdersController
{
    /** GET office/orders/{company}/returns-scan?code=: the order behind the code and what it is waiting for. */
    public function find(Request $request, int $company): Response
    {
        return $this->inCompany($request, $company, 'sales.update', function (Company $company, User $user) use ($request): JsonResponse {
            $code = trim((string) $request->query('code', ''));
            $order = $code !== '' ? ScannedOrder::find(mb_substr($code, 0, 120)) : null;

            if (! $order) {
                return response()->json(['ok' => false, 'error' => 'not_found', 'message' => __('No order has the number :number.', ['number' => $code])], 404);
            }

            return response()->json($this->payload($order, $user));
        });
    }

    /** POST office/orders/{company}/returns-scan/{order}/mark {reason}: a customer brought goods back; mark it Returned. */
    public function mark(Request $request, int $company, int $order): Response
    {
        return $this->inCompany($request, $company, 'sales.update', function (Company $company, User $user) use ($request, $order): JsonResponse {
            $record = Order::query()->findOrFail($order);
            $data = $request->validate(['reason' => ['required', 'string', 'max:500']], ['reason.required' => __('The reason must be written.')]);

            if ($this->state($record) !== 'mark') {
                return $this->refused(__('This order cannot be marked Returned now.'));
            }

            try {
                $this->workflow->transition($record, Order::STAGE_RETURNED, trim((string) $data['reason']), 'scan', (int) $user->getKey());
            } catch (ValidationException $exception) {
                return $this->refused(collect($exception->errors())->flatten()->implode(' '));
            }

            return response()->json([
                ...$this->payload($record->refresh(), $user),
                'message' => __(':number is now marked Returned. Count the pieces that came back.', ['number' => $record->order_number]),
            ]);
        });
    }

    /** POST office/orders/{company}/returns-scan/{order}/count {lines: [{item_id, good, damaged}]}: what came back. */
    public function count(Request $request, int $company, int $order): Response
    {
        return $this->inCompany($request, $company, 'sales.update', function (Company $company, User $user) use ($request, $order): JsonResponse {
            if (! $user->can('create', StockMovement::class)) {
                return $this->refused(__('You are not allowed to change stock.'), 403);
            }

            $record = Order::query()->findOrFail($order);
            $data = $request->validate([
                'lines' => ['required', 'array'],
                'lines.*.item_id' => ['required', 'integer'],
                'lines.*.good' => ['required', 'integer', 'min:0'],
                'lines.*.damaged' => ['required', 'integer', 'min:0'],
            ], ['lines.*.good.min' => __('Enter whole numbers, 0 or more.'), 'lines.*.damaged.min' => __('Enter whole numbers, 0 or more.')]);

            if ($this->state($record) !== 'check') {
                return $this->refused(__('Nothing is waiting to be counted on this order.'));
            }

            $service = app(ReturnedGoodsService::class);
            $sent = collect($data['lines'])->keyBy(fn (array $line): int => (int) $line['item_id']);
            $counts = [];

            foreach ($service->lines($record) as $line) {
                $key = (int) $line['item']->getKey();
                $good = (int) ($sent[$key]['good'] ?? 0);
                $damaged = (int) ($sent[$key]['damaged'] ?? 0);

                if ($good + $damaged > $line['remaining']) {
                    return $this->refused(__('Good and damaged pieces together cannot be more than :left.', ['left' => BanglaDigits::number($line['remaining'])]).' '.$line['label']);
                }

                $counts['good_'.$key] = $good;
                $counts['damaged_'.$key] = $damaged;
            }

            $result = $service->checkIn($record, $counts);
            $record->refresh();

            if ($service->lines($record) === []) {
                $service->markParcelReceived($record);
            }

            $parts = [];
            if ($result['good'] > 0) {
                $parts[] = __(':count pieces were added back to stock.', ['count' => BanglaDigits::number($result['good'])]);
            }
            if ($result['damaged'] > 0) {
                $parts[] = __(':count pieces were counted as customer-return damage.', ['count' => BanglaDigits::number($result['damaged'])]);
            }

            return response()->json([
                ...$this->payload($record, $user),
                'message' => $parts !== [] ? implode(' ', $parts) : __('Nothing was added to stock.'),
            ]);
        });
    }

    /** POST office/orders/{company}/returns-scan/{order}/parcel: the parcel of a cancelled or fully checked order came in. */
    public function parcel(Request $request, int $company, int $order): Response
    {
        return $this->inCompany($request, $company, 'sales.update', function (Company $company, User $user) use ($order): JsonResponse {
            $record = Order::query()->findOrFail($order);

            if (! in_array($this->state($record), ['cancelled', 'checked'], true)) {
                return $this->refused(__('Count the pieces that came back first.'));
            }

            $closed = app(ReturnedGoodsService::class)->markParcelReceived($record, 'Parcel scanned in at the warehouse.');

            return response()->json([
                ...$this->payload($record, $user),
                'message' => $closed > 0 ? __('The parcel is marked as received.') : __('No parcel of this order was waiting.'),
            ]);
        });
    }

    /** What the order is waiting for, as the website's Scan returns: check / mark / checked / cancelled / closed. */
    protected function state(Order $order): string
    {
        if ($order->keepsStockOutUntilGoodsAreChecked()) {
            return app(ReturnedGoodsService::class)->lines($order) === [] ? 'checked' : 'check';
        }

        if ($order->status === Order::STATUS_CANCELLED) {
            return 'cancelled';
        }

        return in_array(Order::STAGE_RETURNED, $order->allowedWorkflowStages(), true) ? 'mark' : 'closed';
    }

    /** @return array<string, mixed> */
    protected function payload(Order $order, User $user): array
    {
        $stage = $order->workflowStage();

        return [
            'ok' => true,
            'order' => [
                'id' => (int) $order->getKey(),
                'order_number' => (string) $order->order_number,
                'customer_name' => (string) ($order->deliveryName() ?? ''),
                'stage' => $stage,
                'stage_label' => __(Order::WORKFLOW_STAGES[$stage] ?? ucfirst($stage)),
                'total_amount' => $this->decimal($order->total_amount ?? 0),
            ],
            'state' => $this->state($order),
            'lines' => collect(app(ReturnedGoodsService::class)->lines($order))->map(fn (array $line): array => [
                'item_id' => (int) $line['item']->getKey(),
                'label' => (string) $line['label'],
                'sold' => (int) $line['sold'],
                'back' => (int) $line['back'],
                'remaining' => (int) $line['remaining'],
            ])->values()->all(),
            'expected_parcels' => CourierReturn::query()
                ->whereIn('courier_booking_id', $order->courierBookings()->pluck('id'))
                ->whereIn('status', CourierReturn::OPEN_STATUSES)
                ->count(),
            'can_stock' => $user->can('create', StockMovement::class),
        ];
    }

    protected function refused(string $message, int $status = 422): JsonResponse
    {
        return response()->json(['ok' => false, 'error' => 'refused', 'message' => $message], $status);
    }
}
