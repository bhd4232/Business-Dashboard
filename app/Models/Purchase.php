<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\GeneratesSequentialNumber;
use App\Services\CompanySettingsService;
use App\Services\PurchaseWorkflowService;
use App\Support\LocalTime;
use App\Support\MoneyFormatter;
use App\Support\NumberToWords;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class Purchase extends Model
{
    // Delete = Trash (owner request 2026-11-01, plan T5a). Moving a purchase to Trash does what
    // deleting it always did: its stock movements go (the goods leave stock) and the supplier's
    // balance is worked out again without it (the deleted hook in booted()). Restore puts both back:
    // restoring saves the model, and the saved hook works the stock and the balance out again.
    // Its lines and LC file are hidden while it is in Trash (global scopes on PurchaseItem / LcFile).
    use BelongsToCompany, GeneratesSequentialNumber, SoftDeletes;

    public const CHINA_TO_BD_COST_FIELDS = [
        'machine_purchase' => 'Machine Purchase',
        'inspection' => 'Inspection',
        'freight_to_ctg' => 'Freight to Ctg',
        'duty' => 'Duty',
        'c_and_f' => 'C&F',
        'misc' => 'Misc',
        'truck' => 'Truck',
        'load_unload' => 'Load & Unload',
        'spare_parts' => 'Spare Parts',
        'cam' => 'CAM',
        'positive_feeder' => 'Positive Feeder',
        'cylinder' => 'Cylinder',
    ];

    /** Suggested names for the costs paid after the goods reached the house (free text is allowed too). */
    public const PRODUCT_COST_SUGGESTIONS = [
        'Packaging cost',
        'Ad cost',
        'Other cost',
    ];

    public const STATUS_DRAFT = 'draft';

    public const STATUS_CHINA_PURCHASED = 'china_purchased';

    public const STATUS_FACTORY_PICKUP = 'factory_pickup';

    public const STATUS_CHINA_PORT_SHIPPED = 'china_port_shipped';

    public const STATUS_CHITTAGONG_ARRIVED = 'chittagong_arrived';

    public const STATUS_CHITTAGONG_UNLOADED = 'chittagong_unloaded';

    public const STATUS_IN_TRANSIT_TO_WAREHOUSE = 'in_transit_to_warehouse';

    public const STATUS_WAREHOUSE_UNLOADED = 'warehouse_unloaded';

    public const STATUS_RECEIVED = 'received';

    /** Air path (owner decision 2026-12-10): the goods fly to Dhaka and clear customs there. */
    public const STATUS_CHINA_AIRPORT_SHIPPED = 'china_airport_shipped';

    public const STATUS_DHAKA_AIRPORT_ARRIVED = 'dhaka_airport_arrived';

    public const STATUS_CUSTOMS_CLEARED = 'customs_cleared';

    public const MODE_SEA = 'sea';

    public const MODE_AIR = 'air';

    public const TRANSPORT_MODES = [
        self::MODE_SEA => 'By sea',
        self::MODE_AIR => 'By air',
    ];

    public const STATUS_CANCELLED = 'cancelled';

    public const STATUSES = [
        self::STATUS_DRAFT => 'Draft',
        self::STATUS_CHINA_PURCHASED => 'China purchased',
        self::STATUS_FACTORY_PICKUP => 'Factory pickup',
        self::STATUS_CHINA_PORT_SHIPPED => 'China port shipped',
        self::STATUS_CHITTAGONG_ARRIVED => 'Chittagong arrived',
        self::STATUS_CHITTAGONG_UNLOADED => 'Chittagong unload / truck loading',
        self::STATUS_IN_TRANSIT_TO_WAREHOUSE => 'On the way to warehouse',
        self::STATUS_WAREHOUSE_UNLOADED => 'Warehouse unloaded',
        self::STATUS_RECEIVED => 'Received',
        self::STATUS_CANCELLED => 'Cancelled',
        self::STATUS_CHINA_AIRPORT_SHIPPED => 'China airport shipped',
        self::STATUS_DHAKA_AIRPORT_ARRIVED => 'Dhaka airport arrived',
        self::STATUS_CUSTOMS_CLEARED => 'Customs cleared',
    ];

    /**
     * The eight-step import flow after a purchase leaves Draft. Only the
     * last step books stock; the earlier ones are physical milestones.
     */
    public const FLOW = [
        self::STATUS_CHINA_PURCHASED,
        self::STATUS_FACTORY_PICKUP,
        self::STATUS_CHINA_PORT_SHIPPED,
        self::STATUS_CHITTAGONG_ARRIVED,
        self::STATUS_CHITTAGONG_UNLOADED,
        self::STATUS_IN_TRANSIT_TO_WAREHOUSE,
        self::STATUS_WAREHOUSE_UNLOADED,
        self::STATUS_RECEIVED,
    ];

    /** The air path: the same first two and last three steps, with the airport and customs in the middle. */
    public const AIR_FLOW = [
        self::STATUS_CHINA_PURCHASED,
        self::STATUS_FACTORY_PICKUP,
        self::STATUS_CHINA_AIRPORT_SHIPPED,
        self::STATUS_DHAKA_AIRPORT_ARRIVED,
        self::STATUS_CUSTOMS_CLEARED,
        self::STATUS_IN_TRANSIT_TO_WAREHOUSE,
        self::STATUS_WAREHOUSE_UNLOADED,
        self::STATUS_RECEIVED,
    ];

    /** Every step of both paths that comes after buying and before Received (in transit). */
    public const ALL_OPEN_FLOW_STATUSES = [
        self::STATUS_CHINA_PURCHASED,
        self::STATUS_FACTORY_PICKUP,
        self::STATUS_CHINA_PORT_SHIPPED,
        self::STATUS_CHITTAGONG_ARRIVED,
        self::STATUS_CHITTAGONG_UNLOADED,
        self::STATUS_CHINA_AIRPORT_SHIPPED,
        self::STATUS_DHAKA_AIRPORT_ARRIVED,
        self::STATUS_CUSTOMS_CLEARED,
        self::STATUS_IN_TRANSIT_TO_WAREHOUSE,
        self::STATUS_WAREHOUSE_UNLOADED,
    ];

    /** The steps a purchase may change its transport mode in (it has not left China yet). */
    public const MODE_CHANGEABLE_STATUSES = [
        self::STATUS_DRAFT,
        self::STATUS_CHINA_PURCHASED,
        self::STATUS_FACTORY_PICKUP,
    ];

    /** Sea transitions (the original eight-step flow). */
    public const TRANSITIONS = [
        self::STATUS_DRAFT => [self::STATUS_CHINA_PURCHASED, self::STATUS_CANCELLED],
        self::STATUS_CHINA_PURCHASED => [self::STATUS_FACTORY_PICKUP, self::STATUS_CANCELLED],
        self::STATUS_FACTORY_PICKUP => [self::STATUS_CHINA_PORT_SHIPPED, self::STATUS_CANCELLED],
        self::STATUS_CHINA_PORT_SHIPPED => [self::STATUS_CHITTAGONG_ARRIVED, self::STATUS_CANCELLED],
        self::STATUS_CHITTAGONG_ARRIVED => [self::STATUS_CHITTAGONG_UNLOADED, self::STATUS_CANCELLED],
        self::STATUS_CHITTAGONG_UNLOADED => [self::STATUS_IN_TRANSIT_TO_WAREHOUSE, self::STATUS_CANCELLED],
        self::STATUS_IN_TRANSIT_TO_WAREHOUSE => [self::STATUS_WAREHOUSE_UNLOADED, self::STATUS_CANCELLED],
        self::STATUS_WAREHOUSE_UNLOADED => [self::STATUS_RECEIVED, self::STATUS_CANCELLED],
        self::STATUS_RECEIVED => [],
        self::STATUS_CANCELLED => [],
    ];

    /** Air transitions: only the middle differs from the sea ones. */
    public const AIR_TRANSITIONS = [
        self::STATUS_DRAFT => [self::STATUS_CHINA_PURCHASED, self::STATUS_CANCELLED],
        self::STATUS_CHINA_PURCHASED => [self::STATUS_FACTORY_PICKUP, self::STATUS_CANCELLED],
        self::STATUS_FACTORY_PICKUP => [self::STATUS_CHINA_AIRPORT_SHIPPED, self::STATUS_CANCELLED],
        self::STATUS_CHINA_AIRPORT_SHIPPED => [self::STATUS_DHAKA_AIRPORT_ARRIVED, self::STATUS_CANCELLED],
        self::STATUS_DHAKA_AIRPORT_ARRIVED => [self::STATUS_CUSTOMS_CLEARED, self::STATUS_CANCELLED],
        self::STATUS_CUSTOMS_CLEARED => [self::STATUS_IN_TRANSIT_TO_WAREHOUSE, self::STATUS_CANCELLED],
        self::STATUS_IN_TRANSIT_TO_WAREHOUSE => [self::STATUS_WAREHOUSE_UNLOADED, self::STATUS_CANCELLED],
        self::STATUS_WAREHOUSE_UNLOADED => [self::STATUS_RECEIVED, self::STATUS_CANCELLED],
        self::STATUS_RECEIVED => [],
        self::STATUS_CANCELLED => [],
    ];

    protected $fillable = [
        'company_id',
        'warehouse_id',
        'purchase_number',
        'supplier_id',
        'purchase_date',
        'lc_number',
        'lc_date',
        'pi_number',
        'pi_date',
        'ci_number',
        'ci_date',
        'pl_number',
        'pl_date',
        'transport_mode',
        'delivery_terms',
        'country_of_origin',
        'port_of_loading',
        'port_of_discharge',
        'payment_method_summary',
        'bank_letter',
        'terms_conditions',
        'pl_certification_note',
        'freight_usd',
        'exchange_rate',
        'subtotal',
        'discount',
        'vat',
        'machine_purchase',
        'inspection',
        'freight_to_ctg',
        'duty',
        'c_and_f',
        'misc',
        'truck',
        'load_unload',
        'spare_parts',
        'cam',
        'positive_feeder',
        'cylinder',
        'custom_costs',
        'product_costs',
        'funding_sources',
        'total_amount',
        'paid_amount',
        'due_amount',
        'status',
        'update_cost_price',
        'note',
    ];

    protected $casts = [
        'purchase_date' => 'date',
        'lc_date' => 'date',
        'pi_date' => 'date',
        'bank_letter' => 'array',
        'ci_date' => 'date',
        'pl_date' => 'date',
        'freight_usd' => 'decimal:2',
        'exchange_rate' => 'decimal:4',
        'subtotal' => 'decimal:2',
        'discount' => 'decimal:2',
        'vat' => 'decimal:2',
        'machine_purchase' => 'decimal:2',
        'inspection' => 'decimal:2',
        'freight_to_ctg' => 'decimal:2',
        'duty' => 'decimal:2',
        'c_and_f' => 'decimal:2',
        'misc' => 'decimal:2',
        'truck' => 'decimal:2',
        'load_unload' => 'decimal:2',
        'spare_parts' => 'decimal:2',
        'cam' => 'decimal:2',
        'positive_feeder' => 'decimal:2',
        'cylinder' => 'decimal:2',
        'custom_costs' => 'array',
        'product_costs' => 'array',
        'funding_sources' => 'array',
        'total_amount' => 'decimal:2',
        'paid_amount' => 'decimal:2',
        'due_amount' => 'decimal:2',
        'update_cost_price' => 'boolean',
    ];

    /** Set by the action/service making a status change, so the history row carries why. */
    public ?string $statusTransitionNote = null;

    public string $statusTransitionSource = 'workflow';

    /** The day (Y-m-d) the step really happened, when the person picked one; else today. */
    public ?string $statusTransitionDate = null;

    public function isAir(): bool
    {
        return $this->transport_mode === self::MODE_AIR;
    }

    /** This purchase's step list: the sea flow, or the air flow for an air import. */
    public function flow(): array
    {
        return self::flowFor($this->transport_mode);
    }

    public static function flowFor(?string $mode): array
    {
        return $mode === self::MODE_AIR ? self::AIR_FLOW : self::FLOW;
    }

    /** @return array<string, list<string>> */
    public function transitions(): array
    {
        return $this->isAir() ? self::AIR_TRANSITIONS : self::TRANSITIONS;
    }

    public function nextStatus(): ?string
    {
        return $this->transitions()[$this->status][0] ?? null;
    }

    public function canTransitionTo(string $status): bool
    {
        return in_array($status, $this->transitions()[$this->status] ?? [], true);
    }

    /** The mode can change only before the goods leave China. */
    public function canChangeTransportMode(): bool
    {
        return in_array($this->status ?: self::STATUS_DRAFT, self::MODE_CHANGEABLE_STATUSES, true);
    }

    protected static function booted(): void
    {
        static::creating(function (Purchase $purchase): void {
            $purchase->transport_mode = $purchase->transport_mode ?: self::MODE_SEA;
            $purchase->purchase_number ??= static::nextPurchaseNumber($purchase->company);
            $purchase->purchase_date ??= now()->toDateString();
            $purchase->warehouse_id ??= Warehouse::defaultIdForCompany((int) $purchase->company_id);
        });

        static::updated(function (Purchase $purchase): void {
            if (! $purchase->wasChanged('status') || ! Schema::hasTable('purchase_status_transitions')) {
                return;
            }

            $purchase->statusTransitions()->create([
                'company_id' => $purchase->company_id,
                'changed_by' => Auth::id(),
                'from_status' => $purchase->getRawOriginal('status'),
                'to_status' => $purchase->status,
                'happened_on' => $purchase->statusTransitionDate ?? LocalTime::today(),
                'source' => $purchase->statusTransitionSource,
                'note' => $purchase->statusTransitionNote,
            ]);

            $purchase->statusTransitionNote = null;
            $purchase->statusTransitionDate = null;
        });

        static::saved(function (Purchase $purchase): void {
            $purchase->syncTotalsAndStock();
            app(PurchaseWorkflowService::class)->syncPreviousSupplierBalance($purchase);
        });

        static::deleted(function (Purchase $purchase): void {
            app(PurchaseWorkflowService::class)->deleteStockMovements($purchase);
            app(PurchaseWorkflowService::class)->syncSupplierBalance($purchase);
        });
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class)->withTrashed();
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    /** True for the current step of the journey and every step before it; never for a draft or a cancelled purchase. */
    public function hasReachedStep(string $step): bool
    {
        $flow = $this->flow();
        $current = array_search($this->status, $flow, true);
        $wanted = array_search($step, $flow, true);

        return $current !== false && $wanted !== false && $wanted <= $current;
    }

    /**
     * The last history row of each step, keyed by the step.
     *
     * @return array<string, PurchaseStatusTransition>
     */
    public function latestStepTransitions(): array
    {
        return $this->statusTransitions->sortBy('id')->keyBy('to_status')->all();
    }

    /**
     * The day a finished step happened (Y-m-d), null when none is recorded. A purchase entered straight as
     * "China purchased" has no history row for that step: its purchase date stands for it.
     */
    public function stepDate(string $step): ?string
    {
        if (! $this->hasReachedStep($step)) {
            return null;
        }

        $transition = $this->latestStepTransitions()[$step] ?? null;

        if ($transition !== null) {
            return $transition->happenedAt()?->toDateString();
        }

        return $step === $this->flow()[0] ? $this->purchase_date?->toDateString() : null;
    }

    public function statusTransitions(): HasMany
    {
        return $this->hasMany(PurchaseStatusTransition::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(PurchaseItem::class);
    }

    public function shipments(): HasMany
    {
        return $this->hasMany(Shipment::class);
    }

    /** Papers of the import journey: LC / TT copy, factory documents, other (PurchaseAttachment). */
    public function attachments(): HasMany
    {
        return $this->hasMany(PurchaseAttachment::class);
    }

    /** The Trade Portal's LC file of this purchase (bank, insurance, shipment details for the import papers). */
    public function lcFile(): HasOne
    {
        return $this->hasOne(LcFile::class);
    }

    protected function sequentialNumberColumn(): string
    {
        return 'purchase_number';
    }

    public static function nextPurchaseNumber(?Company $company = null): string
    {
        $company ??= app()->bound('company.context') ? app('company.context')->company() : null;
        $company ??= Company::defaultCompany();
        $prefix = $company?->invoice_prefix ?: 'PUR';

        do {
            $number = $prefix.'-PUR-'.now()->format('Ymd').'-'.Str::upper(Str::random(5));
            // A purchase in Trash still holds its number (the unique index is unchanged).
        } while (self::query()->withTrashed()
            ->when($company, fn ($query) => $query->where('company_id', $company->getKey()))
            ->where('purchase_number', $number)
            ->exists());

        return $number;
    }

    public function syncTotalsAndStock(): void
    {
        app(PurchaseWorkflowService::class)->sync($this);
    }

    public function chinaToBdCostTotal(): float
    {
        $fixedCosts = collect(self::CHINA_TO_BD_COST_FIELDS)
            ->keys()
            ->sum(fn (string $field): float => (float) ($this->{$field} ?? 0));

        return $fixedCosts + $this->customCostTotal();
    }

    public function customCostTotal(): float
    {
        return collect($this->custom_costs ?? [])
            ->sum(fn (array $cost): float => (float) ($cost['amount'] ?? 0));
    }

    public function customCostAmountFor(string $label): float
    {
        return collect($this->custom_costs ?? [])
            ->filter(fn (array $cost): bool => ($cost['label'] ?? null) === $label)
            ->sum(fn (array $cost): float => (float) ($cost['amount'] ?? 0));
    }

    public function customCostsSummary(): string
    {
        return collect($this->custom_costs ?? [])
            ->filter(fn (array $cost): bool => filled($cost['label'] ?? null))
            ->map(fn (array $cost): string => ($cost['label'] ?? '').': '.MoneyFormatter::currency((float) ($cost['amount'] ?? 0)))
            ->implode('; ') ?: '-';
    }

    public function landedCostTotal(): float
    {
        return (float) $this->subtotal + $this->chinaToBdCostTotal();
    }

    public function landedCostPerUnitSummary(): string
    {
        return $this->items()
            ->with('product')
            ->get()
            ->map(fn (PurchaseItem $item): string => ($item->product?->name ?? 'Product').': '.MoneyFormatter::currency((float) $item->landed_unit_cost))
            ->implode('; ') ?: '-';
    }

    /**
     * FOB value of the goods themselves in USD (quantity × per-unit FOB
     * price), as printed on the PI/CI item tables. Purely informational for
     * these trade documents — does not feed the BDT landed-cost engine.
     */
    public function fobTotalUsd(): float
    {
        return (float) $this->items->sum(
            fn (PurchaseItem $item): float => (int) $item->quantity * (float) ($item->fob_unit_price_usd ?? 0)
        );
    }

    /**
     * FOB value plus the international freight (USD), i.e. the CFR/CNF
     * total shown on the Commercial Invoice cost breakdown.
     */
    public function cfrTotalUsd(): float
    {
        return $this->fobTotalUsd() + (float) ($this->freight_usd ?? 0);
    }

    public function totalQuantity(): int
    {
        return (int) $this->items->sum('quantity');
    }

    public function netWeightTotalKg(): float
    {
        return (float) $this->items->sum('net_weight_kg');
    }

    public function grossWeightTotalKg(): float
    {
        return (float) $this->items->sum('gross_weight_kg');
    }

    public function cfrAmountInWords(): string
    {
        return NumberToWords::amountInWords($this->cfrTotalUsd());
    }

    public function fobAmountInWords(): string
    {
        return NumberToWords::amountInWords($this->fobTotalUsd());
    }

    /**
     * Whether the purchase has the shipping/trade details (ports, delivery
     * terms) needed to generate the Commercial Invoice and Packing List —
     * the "shipping details added" gate for those two Generate actions.
     * The Proforma Invoice does not require this, since it is generated at
     * order time, before shipping is arranged.
     */
    public function hasShippingDetailsForDocuments(): bool
    {
        return filled($this->delivery_terms) && filled($this->port_of_loading) && filled($this->port_of_discharge);
    }

    /**
     * PI's "Payment Terms" / CI's "Terms & Conditions" text. Uses this
     * purchase's own override when set, otherwise falls back to the
     * company-wide default from Company Settings (Purchase Documents).
     */
    public function termsConditionsText(): string
    {
        if (filled($this->terms_conditions)) {
            return $this->terms_conditions;
        }

        return app(CompanySettingsService::class)->purchaseDocuments($this->company)['ci_terms_conditions'] ?? '';
    }

    public function paymentTermsText(): string
    {
        if (filled($this->terms_conditions)) {
            return $this->terms_conditions;
        }

        return app(CompanySettingsService::class)->purchaseDocuments($this->company)['pi_payment_terms'] ?? '';
    }

    /**
     * PL's certification paragraph. Uses this purchase's own override when
     * set, otherwise the company default template with {country_of_origin},
     * {pi_number}, and {pi_date} tokens substituted from this purchase's
     * own data.
     */
    public function plCertificationNoteText(): string
    {
        if (filled($this->pl_certification_note)) {
            return $this->pl_certification_note;
        }

        $template = app(CompanySettingsService::class)->purchaseDocuments($this->company)['pl_certification_note'] ?? '';

        return strtr($template, [
            '{country_of_origin}' => $this->country_of_origin ?: '-',
            '{pi_number}' => $this->pi_number ?: '-',
            '{pi_date}' => $this->pi_date?->format('d M Y') ?: '-',
        ]);
    }

    public function syncSupplierBalance(): void
    {
        app(PurchaseWorkflowService::class)->syncSupplierBalance($this);
    }
}
