<?php

namespace App\Http\Controllers\Api\MobileApp;

use App\Models\Company;
use App\Models\Order;
use App\Models\User;
use App\Support\Lang;
use App\Support\ScannedOrder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Orders → scan parcels (ERP audit A5): the website's Scan parcels page (Filament\Pages\ScanParcels) in the app.
 * Scan or type invoice numbers or courier parcel IDs (App\Support\ScannedOrder, the same lookup), then move the
 * whole batch to one stage. Every order goes through OrderStatusWorkflowService with the source `scan`; a scan only
 * moves an order forward, and an order that cannot make the move is skipped with the reason. `sales.update`, as on
 * the website.
 */
class OfficeScanParcelsController extends OfficeOrdersController
{
    public const MAX_BATCH = 200;

    /** GET office/orders/{company}/scan?code=: the stages a batch may go to, and the order behind a scanned code. */
    public function find(Request $request, int $company): Response
    {
        return $this->inCompany($request, $company, 'sales.update', function () use ($request): JsonResponse {
            $code = trim((string) $request->query('code', ''));
            $order = $code !== '' ? ScannedOrder::find(mb_substr($code, 0, 120)) : null;

            if ($code !== '' && ! $order) {
                return response()->json(['ok' => false, 'error' => 'not_found', 'message' => __('No order has the number :number.', ['number' => $code])], 404);
            }

            return response()->json([
                'ok' => true,
                'stages' => collect(self::stages())->map(fn (string $label, string $key): array => ['key' => $key, 'label' => $label])->values()->all(),
                'order' => $order ? $this->scanRow($order) : null,
            ]);
        });
    }

    /** POST office/orders/{company}/scan/move {order_ids, stage}: the whole batch to one stage, as the website does. */
    public function move(Request $request, int $company): Response
    {
        return $this->inCompany($request, $company, 'sales.update', function (Company $company, User $user) use ($request): JsonResponse {
            $data = $request->validate([
                'order_ids' => ['required', 'array', 'min:1', 'max:'.self::MAX_BATCH],
                'order_ids.*' => ['integer'],
                'stage' => ['required', 'string', Rule::in(array_keys(self::stages()))],
            ]);
            $stage = (string) $data['stage'];
            $orders = Order::query()->whereIn('id', array_unique(array_map('intval', $data['order_ids'])))->get();

            $moved = [];
            $skipped = [];
            foreach ($orders as $order) {
                // A scan only moves a parcel on; going back to an earlier stage is done from the order itself.
                if (in_array($stage, $order->stepBackWorkflowStages(), true)) {
                    $skipped[] = $order->order_number.': '.__('A scan only moves an order forward. Use Change status on the order to go back.');

                    continue;
                }

                try {
                    $this->workflow->transition($order, $stage, null, 'scan', (int) $user->getKey());
                    $moved[] = (int) $order->getKey();
                } catch (ValidationException $exception) {
                    $skipped[] = $order->order_number.': '.collect($exception->errors())->flatten()->implode(' ');
                }
            }

            return response()->json([
                'ok' => true,
                'message' => __(':count order(s) moved to :stage', ['count' => count($moved), 'stage' => self::stages()[$stage]]),
                'moved' => $moved,
                'skipped' => $skipped,
            ]);
        });
    }

    /** @return array<string, string> the stages a batch may be moved to; the ones that need a reason are left to the order itself */
    public static function stages(): array
    {
        return collect(Lang::map(Order::WORKFLOW_STAGES))->except(Order::REASON_REQUIRED_STAGES)->all();
    }

    /** @return array<string, mixed> */
    protected function scanRow(Order $order): array
    {
        $stage = $order->workflowStage();

        return [
            'id' => (int) $order->getKey(),
            'order_number' => (string) $order->order_number,
            'customer_name' => (string) ($order->deliveryName() ?? ''),
            'stage' => $stage,
            'stage_label' => __(Order::WORKFLOW_STAGES[$stage] ?? ucfirst($stage)),
            'total_amount' => $this->decimal($order->total_amount ?? 0),
        ];
    }
}
