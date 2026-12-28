<?php

namespace App\Http\Controllers\Api\MobileApp;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderPayment;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Quotation;
use App\Models\QuotationItem;
use App\Models\User;
use App\Services\CompanyContext;
use App\Services\CompanySettingsService;
use App\Services\Crm\LeadConversionService;
use App\Services\Crm\QuotationPdfService;
use App\Services\MobileAppStaffAccess;
use App\Services\QuotationPortalCompanies;
use App\Support\LocalTime;
use App\Support\UnitSerials;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Quick sale & quotation on the app's Staff portal (owner 2026-12-27; first for Noor Solar Energy).
 *
 * The "+" on the Staff home opens one easy form: customer, products picked from lists, and a scan button beside every
 * unit of a lithium battery (UnitSerials). Saved as a quotation it becomes the ERP's own Quotation (the web's CRM →
 * Quotations, same number series, same public link) with a branded PDF (QuotationPdfService); saved as a sale it is
 * the app's existing new-order form (OfficeOrdersController::store), which takes the scanned codes too.
 *
 * Permissions follow the web: viewing quotations `crm.view`, making them `crm.manage` (the Quotation gate), turning
 * one into a sale also `sales.create`. Companies: the person's own (MobileAppStaffAccess).
 */
class OfficeQuotationsController extends Controller
{
    public const LIST_LIMIT = 80;

    public const VALID_DAYS = 7;

    /** "Make it a sale" from the one quotation page: quotations.manage or crm.manage (QuotationPortalCompanies). */
    protected const MANAGE_QUOTES = 'quotes:manage';

    public function __construct(
        protected MobileAppStaffAccess $staffAccess,
        protected CompanyContext $context,
        protected QuotationPdfService $pdf,
        protected LeadConversionService $conversion,
    ) {}

    /** What the form needs: companies (Noor Solar first), the chosen company's letterhead, products, recent customers. */
    public function createOptions(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->attributes->get('mobile_app_user');
        $canQuote = $user->hasPermission('crm.manage');
        $canSell = $user->hasPermission('sales.create');

        if (! $canQuote && ! $canSell) {
            return $this->forbidden();
        }

        $companies = $this->ordered($this->staffAccess->companiesFor($user));

        if ($companies->isEmpty()) {
            return response()->json(['ok' => false, 'error' => 'not_found', 'message' => __('Not found.')], 404);
        }

        $requestedId = (int) $request->query('company_id', 0);
        $company = $companies->first(fn (Company $c): bool => (int) $c->getKey() === $requestedId) ?? $companies->first();
        $search = trim((string) $request->query('q', ''));

        $payload = $this->context->within($company, function () use ($company, $search): array {
            $products = Product::query()
                ->where('is_active', true)
                ->with(['category:id,name', 'variants' => fn ($q) => $q->where('is_active', true)->orderBy('id')])
                ->when($search !== '', fn (Builder $q) => $q->where(fn (Builder $inner) => $inner
                    ->where('name', 'like', '%'.$search.'%')
                    ->orWhere('sku', 'like', '%'.$search.'%')))
                ->orderBy('name')
                ->limit(60)
                ->get()
                ->map(fn (Product $product): array => $this->productOption($product))
                ->values()->all();

            $customers = Customer::query()
                ->where('is_active', true)
                ->latest('updated_at')
                ->limit(50)
                ->get(['id', 'name', 'phone', 'address'])
                ->map(fn (Customer $c): array => [
                    'id' => (int) $c->getKey(),
                    'name' => (string) $c->name,
                    'phone' => $c->phone,
                    'address' => $c->address,
                ])->values()->all();

            return [
                ...$this->companyKeys($company),
                'brand' => $this->brandPayload($company),
                'products' => $products,
                'customers' => $customers,
            ];
        });

        return response()->json([
            'ok' => true,
            ...$payload,
            'can_quote' => $canQuote,
            'can_sell' => $canSell,
            'default_valid_until' => LocalTime::now()->addDays(self::VALID_DAYS)->toDateString(),
            'companies' => $companies->map(fn (Company $c): array => [
                'id' => (int) $c->getKey(),
                'name' => (string) $c->name,
                'currency' => strtoupper((string) ($c->currency ?: 'BDT')),
            ])->values()->all(),
            'delivery_methods' => array_values(array_map(fn (string $label, string $key): array => [
                'key' => $key,
                'label' => __($label),
            ], Order::DELIVERY_METHODS, array_keys(Order::DELIVERY_METHODS))),
            'payment_methods' => array_values(array_map(fn (string $label, string $key): array => [
                'key' => $key,
                'label' => __($label),
            ], OrderPayment::METHODS, array_keys(OrderPayment::METHODS))),
        ]);
    }

    /** The newest quotations of every company the person may open, with a search on number, name or phone. */
    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->attributes->get('mobile_app_user');

        if (! $user->hasPermission('crm.view')) {
            return $this->forbidden();
        }

        $search = trim((string) $request->query('q', ''));
        $items = [];

        foreach ($this->ordered($this->staffAccess->companiesFor($user)) as $company) {
            $this->context->within($company, function () use ($company, $search, &$items): void {
                Quotation::query()
                    ->with(['customer:id,name,phone', 'lead:id,name,phone'])
                    ->withCount('items')
                    ->when($search !== '', fn (Builder $q) => $q->where(fn (Builder $inner) => $inner
                        ->where('quotation_number', 'like', '%'.$search.'%')
                        ->orWhereHas('customer', fn (Builder $c) => $c->where('name', 'like', '%'.$search.'%')->orWhere('phone', 'like', '%'.$search.'%'))))
                    ->latest('id')
                    ->limit(self::LIST_LIMIT)
                    ->get()
                    ->each(function (Quotation $quotation) use ($company, &$items): void {
                        $items[] = $this->rowPayload($company, $quotation);
                    });
            });
        }

        usort($items, fn (array $a, array $b): int => strcmp($b['created_at'], $a['created_at']) ?: $b['id'] <=> $a['id']);

        return response()->json(['ok' => true, 'items' => array_slice($items, 0, self::LIST_LIMIT)]);
    }

    public function store(Request $request, int $company): JsonResponse
    {
        return $this->inCompany($request, $company, 'crm.manage', function (Company $company, User $user) use ($request): JsonResponse {
            $data = $request->validate([
                'customer_id' => ['nullable', 'integer'],
                'customer_name' => ['required_without:customer_id', 'nullable', 'string', 'max:150'],
                'customer_phone' => ['nullable', 'string', 'max:40'],
                'customer_address' => ['nullable', 'string', 'max:400'],
                'discount' => ['nullable', 'numeric', 'min:0'],
                'valid_until' => ['nullable', 'date_format:Y-m-d'],
                'note' => ['nullable', 'string', 'max:2000'],
                'items' => ['required', 'array', 'min:1', 'max:40'],
                'items.*.product_id' => ['required', 'integer'],
                'items.*.product_variant_id' => ['nullable', 'integer'],
                'items.*.quantity' => ['required', 'integer', 'min:1', 'max:100000'],
                'items.*.unit_price' => ['nullable', 'numeric', 'min:0'],
                'items.*.serial_numbers' => ['nullable', 'array', 'max:1000'],
                'items.*.serial_numbers.*' => ['nullable', 'string'],
            ]);

            if (filled($data['valid_until'] ?? null) && $data['valid_until'] < LocalTime::today()) {
                return $this->refused(__('The validity date cannot be in the past.'));
            }

            try {
                $lines = $this->lines($data['items']);
                $customer = $this->customer($company, $data);
            } catch (ValidationException $exception) {
                return $this->refused((string) (collect($exception->errors())->flatten()->first() ?? __('Not found.')));
            }

            $subtotal = collect($lines)->sum(fn (array $line): float => $line['quantity'] * $line['unit_price']);
            $discount = round((float) ($data['discount'] ?? 0), 2);
            if ($discount > $subtotal) {
                return $this->refused(__('The discount is more than the total.'));
            }

            $quotation = DB::transaction(function () use ($company, $user, $customer, $data, $lines, $discount): Quotation {
                $quotation = Quotation::query()->create([
                    'company_id' => $company->getKey(),
                    'customer_id' => $customer->getKey(),
                    // Made to be shared at once (PDF, public link), so it is "sent" like the web's Send action.
                    'status' => 'sent',
                    'valid_until' => $data['valid_until'] ?? LocalTime::now()->addDays(self::VALID_DAYS)->toDateString(),
                    'discount_amount' => $discount,
                    'note' => filled($data['note'] ?? null) ? trim((string) $data['note']) : null,
                    'created_by' => $user->getKey(),
                ]);

                foreach ($lines as $line) {
                    QuotationItem::query()->create([
                        'company_id' => $company->getKey(),
                        'quotation_id' => $quotation->getKey(),
                        'product_id' => $line['product_id'],
                        'product_variant_id' => $line['product_variant_id'],
                        'variant_label' => $line['variant_label'],
                        'quantity' => $line['quantity'],
                        'unit_price' => $line['unit_price'],
                        'serial_numbers' => $line['serial_numbers'] ?: null,
                    ]);
                }

                return $quotation->refresh();
            });

            return response()->json(['ok' => true, ...$this->detailPayload($company, $user, $quotation)], 201);
        });
    }

    public function show(Request $request, int $company, int $quotation): JsonResponse
    {
        return $this->inCompany($request, $company, 'crm.view', function (Company $company, User $user) use ($quotation): JsonResponse {
            $record = Quotation::query()->find($quotation);

            if (! $record) {
                return response()->json(['ok' => false, 'error' => 'not_found', 'message' => __('Not found.')], 404);
            }

            return response()->json(['ok' => true, ...$this->detailPayload($company, $user, $record)]);
        });
    }

    public function pdf(Request $request, int $company, int $quotation): Response
    {
        return $this->inCompany($request, $company, 'crm.view', function () use ($quotation): Response {
            $record = Quotation::query()->find($quotation);

            if (! $record) {
                return response()->json(['ok' => false, 'error' => 'not_found', 'message' => __('Not found.')], 404);
            }

            return response($this->pdf->render($record), 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'attachment; filename="'.$this->pdf->filename($record).'"',
                'Cache-Control' => 'private, no-store',
            ]);
        });
    }

    /** The customer said yes: the quotation is accepted and becomes a sale (the web's Convert to Order). */
    public function convert(Request $request, int $company, int $quotation): JsonResponse
    {
        return $this->inCompany($request, $company, self::MANAGE_QUOTES, function (Company $company, User $user) use ($quotation): JsonResponse {
            if (! $user->hasPermission('sales.create')) {
                return $this->forbidden();
            }

            $record = Quotation::query()->find($quotation);

            if (! $record) {
                return response()->json(['ok' => false, 'error' => 'not_found', 'message' => __('Not found.')], 404);
            }

            if (! $record->converted_order_id && ! in_array($record->status, ['draft', 'sent', 'accepted'], true)) {
                return $this->refused(__('This quotation is :status and cannot become a sale.', ['status' => __(Quotation::STATUSES[$record->status] ?? $record->status)]));
            }

            try {
                $codes = $record->items->flatMap(fn (QuotationItem $item): array => (array) $item->serial_numbers)->filter()->values()->all();
                UnitSerials::assertNotSold($codes);

                $order = DB::transaction(function () use ($record): Order {
                    if ($record->status !== 'accepted' && ! $record->converted_order_id) {
                        $record->update(['status' => 'accepted']);
                    }

                    return $this->conversion->convertQuotationToOrder($record->refresh());
                });
            } catch (ValidationException $exception) {
                return $this->refused((string) (collect($exception->errors())->flatten()->first() ?? __('Could not save order.')));
            } catch (RuntimeException $exception) {
                return $this->refused(__($exception->getMessage()));
            }

            return response()->json(['ok' => true, ...$this->detailPayload($company, $user, $record->refresh()), 'order_id' => (int) $order->getKey()]);
        });
    }

    /**
     * The lines checked against the products of this company, with each line's scanned codes cleaned.
     *
     * @param  array<int, array<string, mixed>>  $rows
     * @return list<array{product_id: int, product_variant_id: ?int, variant_label: ?string, quantity: int, unit_price: float, serial_numbers: list<string>}>
     */
    protected function lines(array $rows): array
    {
        $lines = [];

        foreach (array_values($rows) as $i => $row) {
            $product = Product::query()->find((int) $row['product_id']);
            if (! $product) {
                throw ValidationException::withMessages(['items' => __('Not found.')]);
            }

            $variant = null;
            if (! empty($row['product_variant_id'])) {
                $variant = ProductVariant::query()->where('product_id', $product->getKey())->find((int) $row['product_variant_id']);
                if (! $variant) {
                    throw ValidationException::withMessages(['items' => __('Not found.')]);
                }
            }

            $default = (float) ($variant?->sale_price ?: $variant?->price ?: $product->sale_price ?: $product->price ?: 0);
            $quantity = (int) $row['quantity'];

            $lines[] = [
                'product_id' => (int) $product->getKey(),
                'product_variant_id' => $variant ? (int) $variant->getKey() : null,
                'variant_label' => $variant?->name ?: null,
                'quantity' => $quantity,
                'unit_price' => round(isset($row['unit_price']) ? (float) $row['unit_price'] : $default, 2),
                'serial_numbers' => UnitSerials::clean($row['serial_numbers'] ?? null, $quantity, "items.$i.serial_numbers", (string) $product->name),
            ];
        }

        UnitSerials::assertUniqueAcross(array_column($lines, 'serial_numbers'));

        return $lines;
    }

    /** The chosen customer, or the one with this phone (brought back from Trash), or a new one — as the new-order form. */
    protected function customer(Company $company, array $data): Customer
    {
        if (! empty($data['customer_id'])) {
            $customer = Customer::query()->find((int) $data['customer_id']);
            if (! $customer) {
                throw ValidationException::withMessages(['customer_id' => __('Not found.')]);
            }

            return $customer;
        }

        $phone = trim((string) ($data['customer_phone'] ?? ''));
        $name = trim((string) ($data['customer_name'] ?? ''));
        $address = trim((string) ($data['customer_address'] ?? ''));
        $customer = $phone !== '' ? Customer::matchOrRestore(fn (Builder $q) => $q->where('phone', $phone)) : null;

        if (! $customer) {
            return Customer::query()->create([
                'company_id' => $company->getKey(),
                'name' => $name,
                'phone' => $phone !== '' ? $phone : null,
                'address' => $address !== '' ? $address : null,
                'is_active' => true,
            ]);
        }

        if ($address !== '' && blank($customer->address)) {
            $customer->forceFill(['address' => $address])->save();
        }

        return $customer;
    }

    /** @return array<string, mixed> */
    protected function productOption(Product $product): array
    {
        $unitPrice = (float) ($product->sale_price ?: $product->price ?: 0);

        return [
            'id' => (int) $product->getKey(),
            'name' => (string) $product->name,
            'sku' => $product->sku,
            'category' => $product->category?->name,
            'price' => $this->decimal($unitPrice),
            'stock' => (int) ($product->stock ?? 0),
            'needs_serial' => UnitSerials::needsScan($product),
            'variants' => $product->variants->map(fn (ProductVariant $v): array => [
                'id' => (int) $v->getKey(),
                'label' => (string) ($v->name ?: $v->sku ?: '#'.$v->getKey()),
                'price' => $this->decimal($v->sale_price ?: $v->price ?: $unitPrice),
                'stock' => (int) ($v->stock ?? 0),
            ])->values()->all(),
        ];
    }

    /** @return array<string, mixed> */
    protected function rowPayload(Company $company, Quotation $quotation): array
    {
        $person = $quotation->customer ?? $quotation->lead;

        return [
            ...$this->companyKeys($company),
            'id' => (int) $quotation->getKey(),
            'number' => (string) $quotation->quotation_number,
            'status' => (string) $quotation->status,
            'status_label' => __(Quotation::STATUSES[$quotation->status] ?? $quotation->status),
            'customer_name' => (string) ($person?->name ?? ''),
            'customer_phone' => $person?->phone,
            'total' => $this->decimal($quotation->total_amount),
            'items_count' => (int) ($quotation->items_count ?? $quotation->items()->count()),
            'created_at' => (string) $quotation->created_at?->toIso8601String(),
            'created_on' => LocalTime::date($quotation->created_at),
            'valid_until' => LocalTime::date($quotation->valid_until),
            'converted_order_id' => $quotation->converted_order_id ? (int) $quotation->converted_order_id : null,
        ];
    }

    /** @return array<string, mixed> */
    protected function detailPayload(Company $company, User $user, Quotation $quotation): array
    {
        $quotation->load(['items.product:id,name,sku', 'customer:id,name,phone,address,email', 'lead:id,name,phone', 'creator:id,name', 'convertedOrder:id,order_number']);
        $subtotal = (float) $quotation->items->sum('subtotal');
        $shareable = in_array($quotation->status, ['sent', 'accepted'], true);

        return [
            ...$this->rowPayload($company, $quotation),
            'customer_address' => $quotation->customer?->address,
            'subtotal' => $this->decimal($subtotal),
            'discount' => $this->decimal($quotation->discount_amount),
            'note' => $quotation->note,
            'created_by' => $quotation->creator?->name,
            'converted_order_number' => $quotation->convertedOrder?->order_number,
            'share_url' => $shareable ? URL::signedRoute('quotation.public', ['quotationNumber' => $quotation->quotation_number]) : null,
            'pdf_name' => $this->pdf->filename($quotation),
            'brand' => $this->brandPayload($company),
            'can_convert' => ! $quotation->converted_order_id
                && in_array($quotation->status, ['draft', 'sent', 'accepted'], true)
                && $user->hasPermission('crm.manage') && $user->hasPermission('sales.create'),
            'items' => $quotation->items->map(fn (QuotationItem $item): array => [
                'id' => (int) $item->getKey(),
                'product_id' => (int) $item->product_id,
                'name' => (string) ($item->product?->name ?? ''),
                'variant' => $item->variant_label,
                'quantity' => (int) $item->quantity,
                'unit_price' => $this->decimal($item->unit_price),
                'subtotal' => $this->decimal($item->subtotal),
                'serial_numbers' => array_values(array_filter((array) $item->serial_numbers)),
            ])->values()->all(),
        ];
    }

    /** The letterhead shown on the form, so the person sees whose quotation it will be. @return array<string, ?string> */
    protected function brandPayload(Company $company): array
    {
        $brand = $this->pdf->brand($company);
        $logo = null;

        try {
            $logo = app(CompanySettingsService::class)->logoUrl($company);
        } catch (Throwable) {
        }

        return [
            'name' => $brand['name'],
            'logo_url' => $logo,
            'phone' => $brand['phone'] ?: ($brand['hotline'] ?: null),
            'email' => $brand['email'] ?: null,
            'website' => $brand['website'] ?: null,
            'address' => $brand['address'] ?: null,
            'color' => $brand['color'],
        ];
    }

    /**
     * Noor Solar Energy first (owner 2026-12-27: the quotation is made first for Noor Solar), the rest by name.
     *
     * @param  Collection<int, Company>  $companies
     * @return Collection<int, Company>
     */
    protected function ordered(Collection $companies): Collection
    {
        return $companies
            ->sortBy(fn (Company $c): string => (stripos((string) $c->name, 'noor solar') !== false ? '0' : '1').mb_strtolower((string) $c->name))
            ->values();
    }

    /** @param  callable(Company, User): Response  $read */
    protected function inCompany(Request $request, int $companyId, string $permission, callable $read): Response
    {
        /** @var User $user */
        $user = $request->attributes->get('mobile_app_user');

        $allowed = $permission === self::MANAGE_QUOTES ? QuotationPortalCompanies::canManage($user) : $user->hasPermission($permission);

        if (! $allowed) {
            return $this->forbidden();
        }

        $company = $this->staffAccess->companiesFor($user)
            ->first(fn (Company $open): bool => (int) $open->getKey() === $companyId);

        if (! $company) {
            return response()->json(['ok' => false, 'error' => 'not_found', 'message' => __('Not found.')], 404);
        }

        return $this->context->within($company, fn (): Response => $read($company, $user));
    }

    /** @return array{company_id: int, company_name: string, currency: string} */
    protected function companyKeys(Company $company): array
    {
        return [
            'company_id' => (int) $company->getKey(),
            'company_name' => (string) $company->name,
            'currency' => strtoupper((string) ($company->currency ?: 'BDT')),
        ];
    }

    protected function refused(string $message): JsonResponse
    {
        return response()->json(['ok' => false, 'error' => 'refused', 'message' => $message], 422);
    }

    protected function forbidden(): JsonResponse
    {
        return response()->json(['ok' => false, 'error' => 'no_permission', 'message' => __('You do not have permission to open this.')], 403);
    }

    protected function decimal(float|int|string|null $value): string
    {
        return number_format((float) $value, 2, '.', '');
    }
}
