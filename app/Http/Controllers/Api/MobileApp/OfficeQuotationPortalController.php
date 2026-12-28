<?php

namespace App\Http\Controllers\Api\MobileApp;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Quotation;
use App\Models\QuotationItem;
use App\Models\User;
use App\Services\CompanyContext;
use App\Services\Crm\QuotationPdfService;
use App\Services\Crm\QuotationService;
use App\Services\QuotationPortalCompanies;
use App\Support\NumberToWords;
use App\Support\UnitSerials;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

/**
 * Quotations on the mobile app's Staff portal (Noor Solar quotations, owner 2026-12-26,
 * docs/mobile-app/NOOR-SOLAR-PORTAL-PLAN.md §4).
 *
 * The one quotation list and page of the Staff side (owner 2026-12-27: one list, rule-based access).
 * Seeing needs "quotations.access" or "crm.view", writing also "quotations.manage" or "crm.manage";
 * companies are the person's own (QuotationPortalCompanies): another company answers 404.
 * "Make it a sale" is OfficeQuotationsController::convert. All writing goes through QuotationService, the same
 * service the web quotation form uses; the PDF is QuotationPdfService's.
 */
class OfficeQuotationPortalController extends Controller
{
    public const LIST_LIMIT = 80;

    public const PRODUCT_LIMIT = 60;

    public function __construct(
        protected QuotationPortalCompanies $companies,
        protected CompanyContext $context,
        protected QuotationService $quotations,
        protected QuotationPdfService $pdf,
    ) {}

    public function index(Request $request): Response
    {
        return $this->inCompany($request, $this->companyId($request), 'view', function (Company $company, User $user) use ($request): JsonResponse {
            $status = trim((string) $request->query('status', ''));
            $priceType = trim((string) $request->query('price_type', ''));
            $search = trim((string) $request->query('q', ''));

            $counts = ['all' => Quotation::query()->count()];

            foreach (array_keys(Quotation::STATUSES) as $key) {
                $counts[$key] = Quotation::query()->where('status', $key)->count();
            }

            $rows = Quotation::query()
                ->with('customer:id,name,phone')
                ->withCount('items')
                ->when(array_key_exists($status, Quotation::STATUSES), fn (Builder $q) => $q->where('status', $status))
                ->when(array_key_exists($priceType, Quotation::PRICE_TYPES), fn (Builder $q) => $q->where('price_type', $priceType))
                ->when($search !== '', fn (Builder $q) => $q->where(fn (Builder $w) => $w
                    ->where('quotation_number', 'like', '%'.$search.'%')
                    ->orWhere('customer_name', 'like', '%'.$search.'%')
                    ->orWhere('customer_phone', 'like', '%'.$search.'%')
                    ->orWhere('referred_by', 'like', '%'.$search.'%')
                    ->orWhereHas('customer', fn (Builder $c) => $c->where('name', 'like', '%'.$search.'%')->orWhere('phone', 'like', '%'.$search.'%'))))
                ->latest('id')
                ->limit(self::LIST_LIMIT)
                ->get();

            return response()->json([
                'ok' => true,
                'company' => $this->companyKeys($company),
                'companies' => $this->companyList($user),
                'can_manage' => QuotationPortalCompanies::canManage($user),
                'counts' => $counts,
                'items' => $rows->map(fn (Quotation $quotation): array => $this->row($quotation))->values()->all(),
            ]);
        });
    }

    public function options(Request $request): Response
    {
        return $this->inCompany($request, $this->companyId($request), 'view', function (Company $company, User $user) use ($request): JsonResponse {
            $search = trim((string) $request->query('q', ''));

            $products = Product::query()
                ->with(['activeVariants', 'category'])
                ->where('is_active', true)
                ->when($search !== '', fn (Builder $q) => $q->where(fn (Builder $w) => $w
                    ->where('name', 'like', '%'.$search.'%')
                    ->orWhere('model_number', 'like', '%'.$search.'%')
                    ->orWhere('sku', 'like', '%'.$search.'%')))
                ->orderBy('name')
                ->limit(self::PRODUCT_LIMIT)
                ->get();

            return response()->json([
                'ok' => true,
                'company' => $this->companyKeys($company),
                'statuses' => $this->choices(Quotation::STATUSES),
                'form_statuses' => $this->choices(array_intersect_key(Quotation::STATUSES, array_flip(QuotationService::FORM_STATUSES))),
                'price_types' => $this->choices(Quotation::PRICE_TYPES),
                'customer_sources' => $this->choices(Customer::SOURCES),
                'units' => QuotationService::UNITS,
                'payment_terms' => $this->phrases(QuotationService::PAYMENT_TERMS),
                'delivery_terms' => $this->phrases(QuotationService::DELIVERY_TERMS),
                'required_by' => $this->phrases(QuotationService::REQUIRED_BY),
                'valid_days' => QuotationService::VALID_DAYS,
                'products' => $products->map(fn (Product $product): array => [
                    'id' => (int) $product->getKey(),
                    'name' => (string) $product->name,
                    'model' => $product->model_number,
                    'unit' => $product->unit ?: 'pcs',
                    // A lithium battery: the form offers a QR scan per unit (UnitSerials).
                    'needs_serial' => UnitSerials::needsScan($product),
                    'retail_price' => $this->decimal($product->baseSellingPrice()),
                    'wholesale_tiers' => collect($this->quotations->wholesaleTiers($product))
                        ->map(fn (array $tier): array => ['min_qty' => $tier['min_qty'], 'price' => $this->decimal($tier['price'])])
                        ->all(),
                    'variants' => $product->has_variants
                        ? $product->activeVariants->map(fn (ProductVariant $variant): array => [
                            'id' => (int) $variant->getKey(),
                            'label' => $variant->label(),
                            'retail_price' => $this->decimal($variant->baseSalePrice()),
                        ])->values()->all()
                        : [],
                ])->values()->all(),
            ]);
        });
    }

    public function customers(Request $request): Response
    {
        return $this->inCompany($request, $this->companyId($request), 'view', function (Company $company) use ($request): JsonResponse {
            $search = trim((string) $request->query('q', ''));

            $rows = Customer::query()
                ->when($search !== '', fn (Builder $q) => $q->where(fn (Builder $w) => $w
                    ->where('name', 'like', '%'.$search.'%')
                    ->orWhere('phone', 'like', '%'.$search.'%')))
                ->orderBy('name')
                ->limit(40)
                ->get(['id', 'name', 'phone', 'email', 'address', 'customer_type', 'customer_source']);

            return response()->json([
                'ok' => true,
                'items' => $rows->map(fn (Customer $customer): array => [
                    'id' => (int) $customer->getKey(),
                    'name' => (string) $customer->name,
                    'phone' => $customer->phone,
                    'email' => $customer->email,
                    'address' => $customer->address,
                    'customer_type' => $customer->customer_type,
                    'customer_source' => $customer->customer_source,
                ])->values()->all(),
            ]);
        });
    }

    public function price(Request $request): Response
    {
        return $this->inCompany($request, $this->companyId($request), 'view', function () use ($request): JsonResponse {
            $data = $request->validate([
                'product' => ['required', 'integer'],
                'variant' => ['nullable', 'integer'],
                'quantity' => ['nullable', 'integer', 'min:1'],
                'price_type' => ['required', Rule::in(array_keys(Quotation::PRICE_TYPES))],
            ]);

            $product = Product::query()->find((int) $data['product']);
            $variant = $product && ! empty($data['variant'])
                ? ProductVariant::query()->where('product_id', $product->getKey())->find((int) $data['variant'])
                : null;

            if (! $product || (! empty($data['variant']) && ! $variant)) {
                return $this->notFound();
            }

            return response()->json([
                'ok' => true,
                'unit_price' => $this->decimal($this->quotations->suggestedUnitPrice($product, $variant, (int) ($data['quantity'] ?? 1), $data['price_type'])),
            ]);
        });
    }

    public function store(Request $request, int $company): Response
    {
        return $this->inCompany($request, $company, 'manage', function (Company $open, User $user) use ($request): JsonResponse {
            $quotation = $this->quotations->save($open, $user, $this->validated($request));

            return response()->json(['ok' => true, 'quotation' => $this->detail($open, $quotation)], 201);
        });
    }

    public function show(Request $request, int $company, int $quotation): Response
    {
        return $this->inCompany($request, $company, 'view', function (Company $open) use ($quotation): JsonResponse {
            $record = Quotation::query()->find($quotation);

            return $record ? response()->json(['ok' => true, 'quotation' => $this->detail($open, $record)]) : $this->notFound();
        });
    }

    public function update(Request $request, int $company, int $quotation): Response
    {
        return $this->inCompany($request, $company, 'manage', function (Company $open, User $user) use ($request, $quotation): JsonResponse {
            $record = Quotation::query()->find($quotation);

            if (! $record) {
                return $this->notFound();
            }

            $record = $this->quotations->save($open, $user, $this->validated($request), $record);

            return response()->json(['ok' => true, 'quotation' => $this->detail($open, $record)]);
        });
    }

    public function status(Request $request, int $company, int $quotation): Response
    {
        return $this->inCompany($request, $company, 'manage', function (Company $open) use ($request, $quotation): JsonResponse {
            $data = $request->validate(['status' => ['required', Rule::in(QuotationService::SETTABLE_STATUSES)]]);
            $record = Quotation::query()->find($quotation);

            if (! $record) {
                return $this->notFound();
            }

            return response()->json(['ok' => true, 'quotation' => $this->detail($open, $this->quotations->changeStatus($record, $data['status']))]);
        });
    }

    public function pdf(Request $request, int $company, int $quotation): Response
    {
        return $this->inCompany($request, $company, 'view', function (Company $open) use ($quotation): Response {
            $record = Quotation::query()->find($quotation);

            if (! $record) {
                return $this->notFound();
            }

            return response($this->pdf->render($record), 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'inline; filename="'.$this->pdf->filename($record).'"',
            ]);
        });
    }

    /** @return array<string, mixed> */
    protected function validated(Request $request): array
    {
        return $request->validate([
            'customer_id' => ['nullable', 'integer', 'required_without:customer'],
            'customer' => ['nullable', 'array', 'required_without:customer_id'],
            'customer.name' => ['required_with:customer', 'nullable', 'string', 'max:255'],
            'customer.phone' => ['required_with:customer', 'nullable', 'string', 'max:40'],
            'customer.email' => ['nullable', 'email', 'max:255'],
            'customer.company' => ['nullable', 'string', 'max:255'],
            'customer.address' => ['nullable', 'string', 'max:1000'],
            'customer_source' => ['nullable', Rule::in(array_keys(Customer::SOURCES))],
            'price_type' => ['required', Rule::in(array_keys(Quotation::PRICE_TYPES))],
            'referred_by' => ['nullable', 'string', 'max:190'],
            'valid_until' => ['nullable', 'date_format:Y-m-d'],
            'required_by' => ['nullable', 'string', 'max:120'],
            'payment_terms' => ['nullable', 'string', 'max:255'],
            'delivery_terms' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:4000'],
            'discount_amount' => ['nullable', 'numeric', 'min:0'],
            'status' => ['nullable', Rule::in(QuotationService::FORM_STATUSES)],
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.product_id' => ['nullable', 'integer'],
            'items.*.product_variant_id' => ['nullable', 'integer'],
            'items.*.name' => ['nullable', 'string', 'max:255'],
            'items.*.model' => ['nullable', 'string', 'max:120'],
            'items.*.unit' => ['nullable', Rule::in(QuotationService::UNITS)],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:1000000'],
            'items.*.unit_price' => ['nullable', 'numeric', 'min:0'],
            'items.*.serial_numbers' => ['nullable', 'array', 'max:1000'],
            'items.*.serial_numbers.*' => ['nullable', 'string'],
        ]);
    }

    /** @return array<string, mixed> */
    protected function row(Quotation $quotation): array
    {
        return [
            'id' => (int) $quotation->getKey(),
            'quotation_number' => (string) $quotation->quotation_number,
            'status' => (string) $quotation->status,
            'status_label' => __(Quotation::STATUSES[$quotation->status] ?? ucfirst((string) $quotation->status)),
            'price_type' => (string) $quotation->price_type,
            'price_type_label' => __(Quotation::PRICE_TYPES[$quotation->price_type] ?? 'Retail'),
            'customer_name' => (string) ($quotation->recipientName() ?? ''),
            'customer_phone' => $quotation->recipientPhone(),
            'referred_by' => $quotation->referred_by,
            'total_amount' => $this->decimal($quotation->total_amount ?? 0),
            'valid_until' => $quotation->valid_until?->toDateString(),
            'created_at' => $quotation->created_at?->toDateString(),
            'items_count' => (int) ($quotation->items_count ?? $quotation->items()->count()),
        ];
    }

    /** @return array<string, mixed> */
    protected function detail(Company $company, Quotation $quotation): array
    {
        $quotation->loadMissing(['items.product', 'customer', 'creator:id,name']);
        $subtotal = (float) $quotation->items->sum('subtotal');

        return [
            ...$this->row($quotation),
            ...$this->companyKeys($company),
            'customer_id' => $quotation->customer_id ? (int) $quotation->customer_id : null,
            'customer_email' => $quotation->customer_email,
            'customer_company' => $quotation->customer_company,
            'customer_address' => $quotation->customer_address,
            'customer_source' => $quotation->customer_source,
            'customer_source_label' => $quotation->customer_source ? __(Customer::SOURCES[$quotation->customer_source] ?? $quotation->customer_source) : null,
            'required_by' => $quotation->required_by,
            'payment_terms' => $quotation->payment_terms,
            'delivery_terms' => $quotation->delivery_terms,
            'notes' => $quotation->notes,
            'sent_at' => $quotation->sent_at?->toIso8601String(),
            'prepared_by' => $quotation->creator?->name,
            'is_editable' => in_array($quotation->status, QuotationService::FORM_STATUSES, true),
            'is_converted' => $quotation->converted_order_id !== null,
            'order_id' => $quotation->converted_order_id ? (int) $quotation->converted_order_id : null,
            'can_convert' => $this->canConvert($quotation),
            'items' => $quotation->items->map(fn (QuotationItem $item): array => [
                'id' => (int) $item->getKey(),
                'product_id' => $item->product_id ? (int) $item->product_id : null,
                'product_variant_id' => $item->product_variant_id ? (int) $item->product_variant_id : null,
                'name' => $item->displayName(),
                'model' => $item->model,
                'unit' => $item->unit ?: 'pcs',
                'quantity' => (int) $item->quantity,
                'unit_price' => $this->decimal($item->unit_price),
                'amount' => $this->decimal($item->subtotal),
                'serial_numbers' => array_values(array_filter((array) $item->serial_numbers)),
            ])->values()->all(),
            'subtotal' => $this->decimal($subtotal),
            'discount_amount' => $this->decimal($quotation->discount_amount ?? 0),
            'total_in_words' => NumberToWords::takaInWords((float) $quotation->total_amount),
            'letterhead' => [
                'name' => (string) $company->name,
                'address' => $company->address,
                'phone' => $company->phone,
                'email' => $company->email,
                'website' => $company->domain,
            ],
            'pdf_path' => '/api/v1/app/office/quotation-portal/'.$company->getKey().'/'.$quotation->getKey().'/pdf',
        ];
    }

    /** "Make it a sale" shows for a draft, sent or accepted quotation not yet a sale, to whoever may write quotations and sell. */
    protected function canConvert(Quotation $quotation): bool
    {
        /** @var User|null $user */
        $user = request()->attributes->get('mobile_app_user');

        return $user !== null && $quotation->converted_order_id === null
            && in_array($quotation->status, ['draft', 'sent', 'accepted'], true)
            && QuotationPortalCompanies::canManage($user) && $user->hasPermission('sales.create');
    }

    /**
     * Runs $read inside the company; 403 without the permission ("view": quotations.access or crm.view;
     * "manage": also quotations.manage or crm.manage), 404 when the company is not one of the person's own.
     *
     * @param  callable(Company, User): Response  $read
     */
    protected function inCompany(Request $request, int $companyId, string $permission, callable $read): Response
    {
        /** @var User $user */
        $user = $request->attributes->get('mobile_app_user');

        $allowed = QuotationPortalCompanies::canView($user) && ($permission !== 'manage' || QuotationPortalCompanies::canManage($user));

        if (! $allowed) {
            return response()->json(['ok' => false, 'error' => 'no_permission', 'message' => __('You do not have permission to open this.')], 403);
        }

        $company = $this->companies->find($user, $companyId);

        if (! $company) {
            return $this->notFound();
        }

        return $this->context->within($company, fn (): Response => $read($company, $user));
    }

    /** The company the app asked for (?company=), else the person's default quotation company, else the first. */
    protected function companyId(Request $request): int
    {
        $asked = (int) $request->query('company', 0);

        if ($asked !== 0) {
            return $asked;
        }

        /** @var User $user */
        $user = $request->attributes->get('mobile_app_user');
        $open = $this->companies->for($user);
        $default = (int) ($user->defaultCompany()?->getKey() ?? 0);

        return (int) (($open->first(fn (Company $company): bool => (int) $company->getKey() === $default) ?? $open->first())?->getKey() ?? 0);
    }

    /** @return list<array{id: int, name: string}> */
    protected function companyList(User $user): array
    {
        return $this->companies->for($user)
            ->map(fn (Company $company): array => ['id' => (int) $company->getKey(), 'name' => (string) $company->name])
            ->values()->all();
    }

    /** @return array<string, mixed> */
    protected function companyKeys(Company $company): array
    {
        return [
            'company_id' => (int) $company->getKey(),
            'company_name' => (string) $company->name,
            'currency' => strtoupper((string) ($company->currency ?: 'BDT')),
        ];
    }

    /**
     * @param  array<string, string>  $map
     * @return list<array{value: string, label: string}>
     */
    protected function choices(array $map): array
    {
        return collect($map)->map(fn (string $label, string $value): array => ['value' => $value, 'label' => __($label)])->values()->all();
    }

    /**
     * Phrases stored in English (printed on the English PDF), shown in the app's language.
     *
     * @param  list<string>  $phrases
     * @return list<array{value: string, label: string}>
     */
    protected function phrases(array $phrases): array
    {
        return array_map(fn (string $phrase): array => ['value' => $phrase, 'label' => __($phrase)], $phrases);
    }

    protected function notFound(): JsonResponse
    {
        return response()->json(['ok' => false, 'error' => 'not_found', 'message' => __('Not found.')], 404);
    }

    protected function decimal(float|int|string|null $value): string
    {
        return number_format((float) $value, 2, '.', '');
    }
}
