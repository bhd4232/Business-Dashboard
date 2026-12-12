<?php

namespace App\Http\Controllers\Api\MobileApp;

use App\Http\Controllers\Api\MobileApp\Concerns\OpensTradeCompany;
use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Customer;
use App\Models\DeliveryChallan;
use App\Models\DeliveryChallanItem;
use App\Models\OrderPayment;
use App\Models\Product;
use App\Models\User;
use App\Services\DeliveryChallanService;
use App\Services\MachineSerialService;
use App\Services\TradeStockService;
use App\Support\ImsNumbers;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Manager portal phase M2 (docs/mobile-app/MANAGER-PORTAL-PLAN.md §3): Sales
 * (Delivery Challans), Dues and Stock of the web Trade Portal, in the app.
 * Each endpoint checks the same "trade.*" permission as its web page
 * (OpensTradeCompany) and does the work through the same services
 * (DeliveryChallanService, MachineSerialService, TradeStockService), so the
 * web and the app give the same results and refuse with the same reasons.
 */
class OfficeTradeSalesController extends Controller
{
    use OpensTradeCompany;

    private const PER_PAGE = 30;

    public function __construct(
        private readonly DeliveryChallanService $challans,
        private readonly MachineSerialService $serials,
        private readonly TradeStockService $stock,
    ) {}

    // ------------------------------------------------------------------ Sales (challans)

    /**
     * GET office/trade/challans?company=&status=all|given|cancelled&with_due=1&q=&page=:
     * the web challan list (DeliveryChallanResource::table()), newest first.
     */
    public function challans(Request $request): JsonResponse
    {
        return $this->inTradeCompany($request, $this->tradeCompanyId($request), 'trade.sales', function (Company $company) use ($request): JsonResponse {
            $q = trim((string) $request->query('q', ''));
            $status = (string) $request->query('status', 'all');

            $page = DeliveryChallan::query()
                ->with('order')
                ->when($q !== '', fn (Builder $query) => $query->where(fn (Builder $inner) => $inner
                    ->where('buyer_name', 'like', '%'.$q.'%')
                    ->orWhere('challan_number', 'like', '%'.$q.'%')))
                ->when($status === 'given', fn (Builder $query) => $query->where('status', DeliveryChallan::STATUS_CONFIRMED))
                ->when($status === 'cancelled', fn (Builder $query) => $query->where('status', DeliveryChallan::STATUS_CANCELLED))
                // The web's "Only with due" filter.
                ->when($request->boolean('with_due'), fn (Builder $query) => $query
                    ->where('status', DeliveryChallan::STATUS_CONFIRMED)
                    ->whereHas('order', fn (Builder $order) => $order->where('due_amount', '>', 0)))
                ->orderByDesc('id')
                ->paginate(self::PER_PAGE, ['*'], 'page', max((int) $request->query('page', 1), 1));

            return response()->json([
                'ok' => true,
                ...$this->companyHead($company),
                'rows' => $page->getCollection()->map(fn (DeliveryChallan $challan): array => [
                    'id' => (int) $challan->getKey(),
                    'challan_number' => (string) $challan->challan_number,
                    'buyer_name' => (string) $challan->buyer_name,
                    'date' => $challan->challan_date?->toDateString(),
                    'date_text' => ImsNumbers::date($challan->challan_date),
                    'total' => $this->decimal($challan->total),
                    'due' => $this->decimal($challan->dueNow()),
                    'status' => $this->statusOf($challan),
                ])->values(),
                'page' => $page->currentPage(),
                'has_more' => $page->hasMorePages(),
            ]);
        });
    }

    /**
     * GET office/trade/challans/new?company=: what the new-challan form starts
     * with (DeliveryChallanResource::form() defaults and its lists).
     */
    public function challanForm(Request $request): JsonResponse
    {
        return $this->inTradeCompany($request, $this->tradeCompanyId($request), 'trade.sales', function (Company $company, User $user): JsonResponse {
            return response()->json([
                'ok' => true,
                ...$this->companyHead($company),
                'challan_number' => $this->challans->nextNumber(),
                'challan_date' => now()->toDateString(),
                'authorised_name' => $company->signatory_name ?: $user->name,
                'authorised_designation' => $company->signatory_title,
                'authorised_phone' => $company->phone,
                'customers' => Customer::query()->orderBy('name')->get(['id', 'name', 'phone', 'address'])
                    ->map(fn (Customer $customer): array => [
                        'id' => (int) $customer->getKey(),
                        'name' => (string) $customer->name,
                        'phone' => $customer->phone,
                        'address' => $customer->address,
                    ])->values(),
                'products' => $this->challans->stockProducts()->map(fn (Product $product): array => [
                    'id' => (int) $product->getKey(),
                    'name' => (string) $product->name,
                    'unit' => $product->unit,
                    'stock' => (int) $product->stock,
                    'label' => __(':name (:stock :unit left)', ['name' => $product->name, 'stock' => (int) $product->stock, 'unit' => $product->unit ?: 'pcs']),
                ])->values(),
                'accounts' => $this->accounts(),
            ]);
        });
    }

    /**
     * POST office/trade/challans/preview?company=: the form's "Total price" and
     * "Due" lines while it is filled in (DeliveryChallanService::totalOf()/dueOf()),
     * so the app adds nothing up itself. Nothing is saved.
     */
    public function challanPreview(Request $request): JsonResponse
    {
        return $this->inTradeCompany($request, $this->tradeCompanyId($request), 'trade.sales', function () use ($request): JsonResponse {
            $items = array_values(array_filter((array) $request->input('items', []), 'is_array'));

            return response()->json([
                'ok' => true,
                'total' => $this->decimal($this->challans->totalOf($items)),
                'due' => $this->decimal($this->challans->dueOf($items, $this->number($request->input('advance_amount')), $this->number($request->input('cash_amount')))),
            ]);
        });
    }

    /** POST office/trade/challans/{company}: "Save challan" — the sale (CreateDeliveryChallan). */
    public function challanStore(Request $request, int $company): JsonResponse
    {
        return $this->inTradeCompany($request, $company, 'trade.sales', function (Company $company, User $user) use ($request): JsonResponse {
            return $this->attempt(function () use ($request, $company, $user): JsonResponse {
                $data = $this->checked($request, $this->challans->formRules());
                $challan = $this->challans->create($data, $user);

                return response()->json([
                    'ok' => true,
                    'message' => __('Challan saved. The goods are out of stock and the due is on the buyer.'),
                    'challan' => $this->challanPayload($company, $challan),
                ], 201);
            });
        });
    }

    /** GET office/trade/challans/{company}/{challan}: one challan (ViewDeliveryChallan). */
    public function challan(Request $request, int $company, int $challan): JsonResponse
    {
        return $this->inTradeCompany($request, $company, 'trade.sales', function (Company $company) use ($challan): JsonResponse {
            return response()->json(['ok' => true, 'challan' => $this->challanPayload($company, DeliveryChallan::query()->findOrFail($challan))]);
        });
    }

    /** POST office/trade/challans/{company}/{challan}/receive: "Receive money" on the challan. */
    public function challanReceive(Request $request, int $company, int $challan): JsonResponse
    {
        return $this->inTradeCompany($request, $company, 'trade.sales', function (Company $company) use ($request, $challan): JsonResponse {
            $record = DeliveryChallan::query()->findOrFail($challan);

            return $this->attempt(function () use ($request, $company, $record): JsonResponse {
                $data = $this->checked($request, $this->receiveRules());
                $this->challans->receivePayment($record, (float) $data['amount'], $data['date'], (int) $data['account_id'], $data['note'] ?? null);

                return response()->json(['ok' => true, 'message' => __('Money received'), 'challan' => $this->challanPayload($company, $record->fresh())]);
            });
        });
    }

    /** POST office/trade/challans/{company}/{challan}/serials {serials: [id…]}: the machines that left with the challan. */
    public function challanSerials(Request $request, int $company, int $challan): JsonResponse
    {
        return $this->inTradeCompany($request, $company, 'trade.sales', function (Company $company) use ($request, $challan): JsonResponse {
            $record = DeliveryChallan::query()->findOrFail($challan);

            return $this->attempt(function () use ($request, $company, $record): JsonResponse {
                $data = $this->checked($request, ['serials' => ['present', 'array'], 'serials.*' => ['integer']]);
                $this->serials->setForChallan($record, $data['serials']);

                return response()->json(['ok' => true, 'message' => __('Serial numbers saved'), 'challan' => $this->challanPayload($company, $record->fresh())]);
            });
        });
    }

    /** POST office/trade/challans/{company}/{challan}/cancel {reason}: "Cancel challan". */
    public function challanCancel(Request $request, int $company, int $challan): JsonResponse
    {
        return $this->inTradeCompany($request, $company, 'trade.sales', function (Company $company, User $user) use ($request, $challan): JsonResponse {
            $record = DeliveryChallan::query()->findOrFail($challan);

            return $this->attempt(function () use ($request, $company, $user, $record): JsonResponse {
                $data = $this->checked($request, ['reason' => ['required', 'string', 'min:5']]);
                $this->challans->cancel($record, (string) $data['reason'], $user);

                return response()->json(['ok' => true, 'message' => __('Challan cancelled'), 'challan' => $this->challanPayload($company, $record->fresh())]);
            });
        });
    }

    /**
     * GET office/trade/challans/{company}/{challan}/pdf: the printed challan
     * (the page TradeChallanPrintController shows) as a PDF, to open or share.
     */
    public function challanPdf(Request $request, int $company, int $challan): Response
    {
        return $this->inTradeCompany($request, $company, 'trade.sales', function () use ($challan): Response {
            $record = DeliveryChallan::query()->findOrFail($challan);
            $filename = 'delivery-challan-'.(Str::slug((string) $record->challan_number) ?: $record->getKey()).'.pdf';

            return response($this->challans->pdf($record), 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'attachment; filename="'.$filename.'"',
            ]);
        });
    }

    // ------------------------------------------------------------------ Dues

    /** GET office/trade/dues?company=&q=&page=: every buyer who owes money, most first (DueResource). */
    public function dues(Request $request): JsonResponse
    {
        return $this->inTradeCompany($request, $this->tradeCompanyId($request), 'trade.dues', function (Company $company) use ($request): JsonResponse {
            $q = trim((string) $request->query('q', ''));
            $page = Customer::query()
                ->where('current_balance', '>', 0)
                ->when($q !== '', fn (Builder $query) => $query->where(fn (Builder $inner) => $inner
                    ->where('name', 'like', '%'.$q.'%')
                    ->orWhere('phone', 'like', '%'.$q.'%')))
                ->orderByDesc('current_balance')
                ->orderBy('id')
                ->paginate(self::PER_PAGE, ['id', 'name', 'phone', 'current_balance'], 'page', max((int) $request->query('page', 1), 1));

            return response()->json([
                'ok' => true,
                ...$this->companyHead($company),
                // ListDues::getSubheading(): "Total to collect".
                'total' => $this->decimal(Customer::query()->where('current_balance', '>', 0)->sum('current_balance')),
                'rows' => $page->getCollection()->map(fn (Customer $customer): array => [
                    'id' => (int) $customer->getKey(),
                    'name' => (string) $customer->name,
                    'phone' => $customer->phone,
                    'due' => $this->decimal($customer->current_balance),
                ])->values(),
                'page' => $page->currentPage(),
                'has_more' => $page->hasMorePages(),
                'accounts' => $this->accounts(),
            ]);
        });
    }

    /** GET office/trade/dues/{company}/{customer}: what money from this buyer can be put against. */
    public function dueOptions(Request $request, int $company, int $customer): JsonResponse
    {
        return $this->inTradeCompany($request, $company, 'trade.dues', function () use ($customer): JsonResponse {
            $record = Customer::query()->findOrFail($customer);

            return response()->json([
                'ok' => true,
                'id' => (int) $record->getKey(),
                'name' => (string) $record->name,
                'due' => $this->decimal($record->current_balance),
                'against' => collect($this->challans->againstOptions($record))
                    ->map(fn (string $label, string|int $key): array => ['key' => (string) $key, 'label' => $label])
                    ->values(),
                'accounts' => $this->accounts(),
            ]);
        });
    }

    /** POST office/trade/dues/{company}/{customer}/receive {against, amount, date, account_id, note}. */
    public function dueReceive(Request $request, int $company, int $customer): JsonResponse
    {
        return $this->inTradeCompany($request, $company, 'trade.dues', function () use ($request, $customer): JsonResponse {
            $record = Customer::query()->findOrFail($customer);

            return $this->attempt(function () use ($request, $record): JsonResponse {
                $data = $this->checked($request, ['against' => ['required', 'string'], ...$this->receiveRules()]);

                if (! array_key_exists($data['against'], $this->challans->againstOptions($record))) {
                    throw ValidationException::withMessages(['against' => __('Choose what the money is for.')]);
                }

                $this->challans->receiveFromBuyer($record, (string) $data['against'], (float) $data['amount'], $data['date'], (int) $data['account_id'], $data['note'] ?? null);

                return response()->json(['ok' => true, 'message' => __('Money received'), 'due' => $this->decimal($record->fresh()->current_balance)]);
            });
        });
    }

    // ------------------------------------------------------------------ Stock

    /** GET office/trade/stock?company=&low=1&q=&page=: every item with how many are left (StockItemResource). */
    public function stock(Request $request): JsonResponse
    {
        return $this->inTradeCompany($request, $this->tradeCompanyId($request), 'trade.stock', function (Company $company) use ($request): JsonResponse {
            $q = trim((string) $request->query('q', ''));
            // The ERP's "coming soon" purchase-cost placeholders (C&F, Duty…) are not goods.
            $base = fn (): Builder => Product::query()->where('status', '!=', Product::STATUS_COMING_SOON);

            $page = $base()
                ->when($q !== '', fn (Builder $query) => $query->where('name', 'like', '%'.$q.'%'))
                // The web's "Only low stock" filter.
                ->when($request->boolean('low'), fn (Builder $query) => $query->whereColumn('stock', '<=', 'reorder_level'))
                ->orderBy('name')
                ->orderBy('id')
                ->paginate(self::PER_PAGE, ['*'], 'page', max((int) $request->query('page', 1), 1));

            return response()->json([
                'ok' => true,
                ...$this->companyHead($company),
                'low_count' => $base()->whereColumn('stock', '<=', 'reorder_level')->count(),
                'rows' => $page->getCollection()->map(fn (Product $product): array => $this->stockRow($product))->values(),
                'page' => $page->currentPage(),
                'has_more' => $page->hasMorePages(),
            ]);
        });
    }

    /** POST office/trade/stock/{company}: "New item" with how many are in the shop now (CreateStockItem). */
    public function stockStore(Request $request, int $company): JsonResponse
    {
        return $this->inTradeCompany($request, $company, 'trade.stock', function () use ($request): JsonResponse {
            return $this->attempt(function () use ($request): JsonResponse {
                $data = $this->checked($request, $this->stock->itemRules(creating: true));
                $item = collect($data)->only(TradeStockService::ITEM_FIELDS)->all();
                $item['unit'] = $item['unit'] ?? 'pcs';
                $item['cost_price'] = $item['cost_price'] ?? 0;
                $item['reorder_level'] = $item['reorder_level'] ?? 0;
                $product = $this->stock->createItem($item, (int) ($data['opening_stock'] ?? 0));

                return response()->json(['ok' => true, 'message' => __('Created'), 'item' => $this->stockRow($product)], 201);
            });
        });
    }

    /** POST office/trade/stock/{company}/{product}/update: the item's details (EditStockItem). */
    public function stockUpdate(Request $request, int $company, int $product): JsonResponse
    {
        return $this->inTradeCompany($request, $company, 'trade.stock', function () use ($request, $product): JsonResponse {
            $record = Product::query()->where('status', '!=', Product::STATUS_COMING_SOON)->findOrFail($product);

            return $this->attempt(function () use ($request, $record): JsonResponse {
                $data = $this->checked($request, $this->stock->itemRules(creating: false));
                $data['cost_price'] = $data['cost_price'] ?? 0;
                $data['reorder_level'] = $data['reorder_level'] ?? 0;

                return response()->json(['ok' => true, 'message' => __('Saved'), 'item' => $this->stockRow($this->stock->updateItem($record, $data))]);
            });
        });
    }

    /** POST office/trade/stock/{company}/{product}/correct {stock, reason}: "Correct count". */
    public function stockCorrect(Request $request, int $company, int $product): JsonResponse
    {
        return $this->inTradeCompany($request, $company, 'trade.stock', function () use ($request, $product): JsonResponse {
            $record = Product::query()->where('status', '!=', Product::STATUS_COMING_SOON)->findOrFail($product);

            return $this->attempt(function () use ($request, $record): JsonResponse {
                $data = $this->checked($request, $this->stock->correctRules());
                $fresh = $this->stock->correctCount($record, (int) $data['stock'], (string) $data['reason']);

                return response()->json(['ok' => true, 'message' => __('Stock corrected'), 'item' => $this->stockRow($fresh)]);
            });
        });
    }

    // ------------------------------------------------------------------ Shared

    /** @return array<string, mixed> */
    protected function challanPayload(Company $company, DeliveryChallan $challan): array
    {
        $challan->loadMissing(['items', 'order.payments.account', 'serials']);
        $cancelled = $challan->isCancelled();
        $serialsByProduct = $challan->serials->groupBy('product_id');
        $shown = [];
        $options = $cancelled ? [] : $this->serials->optionsFor($challan);
        $chosen = $challan->serials->pluck('id')->map(fn ($id): int => (int) $id)->all();

        return [
            'id' => (int) $challan->getKey(),
            'company_id' => (int) $company->getKey(),
            'currency' => strtoupper((string) ($company->currency ?: 'BDT')),
            'challan_number' => (string) $challan->challan_number,
            'date' => $challan->challan_date?->toDateString(),
            'date_text' => ImsNumbers::date($challan->challan_date),
            'status' => $this->statusOf($challan),
            'cancelled_text' => $cancelled
                ? __('Cancelled on :date: :reason', ['date' => ImsNumbers::date($challan->cancelled_at), 'reason' => $challan->cancel_reason])
                : null,
            'buyer_name' => (string) $challan->buyer_name,
            'buyer_phone' => $challan->buyer_phone,
            'buyer_address' => $challan->buyer_address,
            'items' => $challan->items->map(function (DeliveryChallanItem $item) use ($serialsByProduct, &$shown): array {
                // Serial numbers show once, under the first line of their item (as the web page).
                $serials = null;
                if ($item->product_id && isset($serialsByProduct[$item->product_id]) && ! isset($shown[$item->product_id])) {
                    $shown[$item->product_id] = true;
                    $serials = $serialsByProduct[$item->product_id]->pluck('serial_number')->implode(', ');
                }

                return [
                    'description' => (string) $item->description,
                    'remarks' => $item->remarks,
                    'quantity' => (int) $item->quantity,
                    'unit' => $item->unit,
                    'unit_price' => $item->unit_price === null ? null : $this->decimal($item->unit_price),
                    'line_total' => $item->unit_price === null ? null : $this->decimal($item->lineTotal()),
                    'serials' => $serials,
                ];
            })->values(),
            'total' => $this->decimal($challan->total),
            'payments' => ($challan->order?->payments ?? collect())->sortBy('paid_at')->map(fn (OrderPayment $payment): array => [
                'kind' => $payment->type === OrderPayment::TYPE_ADVANCE ? 'advance' : 'received',
                'date' => $payment->paid_at ? Carbon::parse($payment->paid_at)->toDateString() : null,
                'date_text' => ImsNumbers::date($payment->paid_at),
                'note' => collect([$payment->account?->name, $payment->note])->filter()->implode(' · ') ?: null,
                'amount' => $this->decimal($payment->amount),
            ])->values(),
            'paid_so_far' => $this->decimal($challan->paidSoFar()),
            'due_now' => $this->decimal($challan->dueNow()),
            'cheque_number' => $challan->cheque_number,
            'cheque_bank' => $challan->cheque_bank,
            'due_terms' => $challan->due_terms,
            'authorised_name' => $challan->authorised_name,
            'authorised_designation' => $challan->authorised_designation,
            'authorised_phone' => $challan->authorised_phone,
            'note' => $challan->note,
            // The web page's buttons, shown on the same conditions (ViewDeliveryChallan::getHeaderActions()).
            'can' => [
                'receive' => $challan->dueNow() > 0,
                'serials' => ! $cancelled && $options !== [],
                'cancel' => ! $cancelled,
            ],
            'cancel_warning' => $cancelled ? null : __('The goods go back to stock and the due is removed. Money already received (:paid) stays recorded; give it back by hand if needed.', ['paid' => ImsNumbers::money($challan->paidSoFar())]),
            'serial_options' => collect($options)->map(fn (string $label, int $id): array => [
                'id' => $id,
                'label' => $label,
                'chosen' => in_array($id, $chosen, true),
            ])->values(),
            'accounts' => $this->accounts(),
        ];
    }

    /** @return array<string, mixed> */
    protected function stockRow(Product $product): array
    {
        return [
            'id' => (int) $product->getKey(),
            'name' => (string) $product->name,
            'stock' => (int) $product->stock,
            'unit' => $product->unit ?: 'pcs',
            'sale_price' => $this->decimal($product->sale_price ?? 0),
            'cost_price' => $this->decimal($product->cost_price ?? 0),
            'reorder_level' => (int) $product->reorder_level,
            'description' => $product->description,
            'is_low' => $product->isLowStock(),
            // StockItemResource::correctStockAction() is hidden for items with variations.
            'can_correct' => ! $product->has_variants,
        ];
    }

    /** @return array<string, mixed> */
    protected function companyHead(Company $company): array
    {
        /** @var User $user */
        $user = request()->attributes->get('mobile_app_user');

        return [
            'company_id' => (int) $company->getKey(),
            'company_name' => (string) $company->name,
            'currency' => strtoupper((string) ($company->currency ?: 'BDT')),
            'companies' => $this->tradeCompanyList($user),
        ];
    }

    /** "Where the money went": the cash and bank accounts (OrderPayment::accountOptions()). @return list<array{id: int, name: string}> */
    protected function accounts(): array
    {
        return collect(OrderPayment::accountOptions())
            ->map(fn (string $name, int $id): array => ['id' => $id, 'name' => $name])
            ->values()
            ->all();
    }

    /** The "Receive money" window's fields (ViewDeliveryChallan::receiveMoneyAction(), DueResource). @return array<string, mixed> */
    protected function receiveRules(): array
    {
        return [
            'amount' => ['required', 'numeric', 'min:1'],
            'date' => ['required', 'date', 'before_or_equal:today'],
            'account_id' => ['required', 'integer'],
            'note' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @param  array<string, mixed>  $rules
     * @return array<string, mixed>
     */
    protected function checked(Request $request, array $rules): array
    {
        return Validator::make($request->all(), $rules)->validate();
    }

    /**
     * Runs $work; a refusal (the form's checks or the service's own rules) comes
     * back as 422 "refused" with every reason, as the web's TradeErrors notice.
     *
     * @param  callable(): JsonResponse  $work
     */
    protected function attempt(callable $work): JsonResponse
    {
        try {
            return $work();
        } catch (ValidationException $exception) {
            return response()->json([
                'ok' => false,
                'error' => 'refused',
                'message' => collect($exception->errors())->flatten()->unique()->implode("\n"),
                'errors' => $exception->errors(),
            ], 422);
        }
    }

    protected function statusOf(DeliveryChallan $challan): string
    {
        return $challan->isCancelled() ? 'cancelled' : 'given';
    }

    protected function number(mixed $value): float
    {
        return is_numeric($value) ? (float) $value : 0.0;
    }

    protected function decimal(float|int|string|null $value): string
    {
        return number_format((float) $value, 2, '.', '');
    }
}
