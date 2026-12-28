<?php

namespace App\Services\Crm;

use App\Models\Company;
use App\Models\Customer;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Quotation;
use App\Models\User;
use App\Support\LocalTime;
use App\Support\StorefrontApi\Phone;
use App\Support\UnitSerials;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The one place that writes a quotation (Noor Solar quotations, owner 2026-12-26,
 * docs/mobile-app/NOOR-SOLAR-PORTAL-PLAN.md §2): the app's quotation endpoints and
 * the web quotation form both use it, so the customer registration, the retail /
 * wholesale price suggestion and the totals follow one set of rules.
 *
 * Call it inside CompanyContext::within($company): products, variations and
 * customers are looked up through the company scope.
 */
class QuotationService
{
    /** How many days a new quotation is valid when none is given (the old Noor Solar app's 15 days). */
    public const VALID_DAYS = 15;

    /** Statuses a quotation may be saved with from the app's form. */
    public const FORM_STATUSES = ['draft', 'sent'];

    /** Statuses staff may set by hand (expired is set by the nightly job). */
    public const SETTABLE_STATUSES = ['draft', 'sent', 'accepted', 'rejected'];

    /** Units a line may use (the old Noor Solar app's list). */
    public const UNITS = ['pcs', 'set', 'kWp', 'meter', 'box', 'container'];

    /** Choices the form offers (the old Noor Solar app's lists); staff may also type their own. */
    public const PAYMENT_TERMS = [
        '100% advance with order',
        '50% advance, balance on delivery',
        'Full payment on delivery',
        'As agreed',
    ];

    public const DELIVERY_TERMS = [
        'Collection from our warehouse',
        'Delivered to customer site',
        'By courier',
        'As agreed',
    ];

    public const REQUIRED_BY = [
        'Immediately',
        'Within 1 week',
        'Within 1 month',
        'To be confirmed',
    ];

    /**
     * The unit price to suggest. Retail: the variation's own price, else the product's
     * selling price. Wholesale: the variation's wholesale rate; for a product, its
     * wholesale tier for this quantity, else its wholesale rate, else the selling price.
     */
    public function suggestedUnitPrice(Product $product, ?ProductVariant $variant, int $quantity, string $priceType): float
    {
        if ($variant) {
            return $priceType === 'wholesale'
                ? (float) ($variant->resellerRate() ?? $variant->baseSalePrice())
                : $variant->baseSalePrice();
        }

        $selling = $product->baseSellingPrice();

        if ($priceType !== 'wholesale') {
            return $selling;
        }

        $tierPrice = null;

        foreach ($this->wholesaleTiers($product) as $tier) {
            if ($quantity >= $tier['min_qty']) {
                $tierPrice = $tier['price'];
            }
        }

        if ($tierPrice !== null) {
            return (float) $tierPrice;
        }

        $rate = (float) ($product->reseller_wholesale_rate ?? 0);

        return $rate > 0 ? round($rate, 2) : $selling;
    }

    /** @return list<array{min_qty: int, price: float}> */
    public function wholesaleTiers(Product $product): array
    {
        return collect($product->tier_prices ?? [])
            ->map(fn ($tier): ?array => is_array($tier) && (int) ($tier['min_qty'] ?? 0) > 0 && is_numeric($tier['price'] ?? null)
                ? ['min_qty' => (int) $tier['min_qty'], 'price' => (float) $tier['price']]
                : null)
            ->filter()
            ->sortBy('min_qty')
            ->values()
            ->all();
    }

    /**
     * Creates ($quotation null) or replaces a quotation from the form's data (already validated):
     * customer_id or customer {name, phone, email, company, address}; price_type; referred_by; customer_source;
     * valid_until; required_by; payment_terms; delivery_terms; notes; discount_amount; status;
     * items [{product_id, product_variant_id, name, model, unit, quantity, unit_price}].
     *
     * @param  array<string, mixed>  $data
     */
    public function save(Company $company, User $user, array $data, ?Quotation $quotation = null): Quotation
    {
        if ($quotation && ! in_array($quotation->status, self::FORM_STATUSES, true)) {
            throw ValidationException::withMessages(['status' => __('Only a draft or sent quotation can be changed.')]);
        }

        $priceType = ($data['price_type'] ?? 'retail') === 'wholesale' ? 'wholesale' : 'retail';
        $lines = $this->lines($data['items'] ?? [], $priceType);

        return DB::transaction(function () use ($company, $user, $data, $quotation, $priceType, $lines): Quotation {
            $customer = $this->customer($company, $data, $priceType);
            $status = in_array($data['status'] ?? null, self::FORM_STATUSES, true) ? $data['status'] : ($quotation?->status ?? 'draft');

            $quotation ??= new Quotation(['company_id' => $company->getKey(), 'created_by' => $user->getKey()]);
            $quotation->fill([
                'customer_id' => $customer->getKey(),
                'customer_name' => $customer->name,
                'customer_phone' => $customer->phone,
                'customer_email' => $this->text($data['customer']['email'] ?? null) ?? $customer->email,
                'customer_company' => $this->text($data['customer']['company'] ?? null) ?? $quotation->customer_company,
                'customer_address' => $this->text($data['customer']['address'] ?? null) ?? $customer->address,
                'price_type' => $priceType,
                'referred_by' => $this->text($data['referred_by'] ?? null),
                'customer_source' => $this->source($data['customer_source'] ?? null) ?? $customer->customer_source,
                'valid_until' => $data['valid_until'] ?? ($quotation->valid_until ?? LocalTime::now()->addDays(self::VALID_DAYS)->toDateString()),
                'required_by' => $this->text($data['required_by'] ?? null),
                'payment_terms' => $this->text($data['payment_terms'] ?? null),
                'delivery_terms' => $this->text($data['delivery_terms'] ?? null),
                'notes' => $this->text($data['notes'] ?? null),
                'discount_amount' => max(0, round((float) ($data['discount_amount'] ?? 0), 2)),
                'status' => $status,
            ]);

            $quotation->save();
            $quotation->items()->delete();

            foreach ($lines as $line) {
                $quotation->items()->create($line + ['company_id' => $company->getKey()]);
            }

            $quotation->recalculateTotal();

            return $quotation->refresh()->load(['items.product', 'customer']);
        });
    }

    /** Sets a status by hand; "sent" stamps when it was first sent. */
    public function changeStatus(Quotation $quotation, string $status): Quotation
    {
        if (! in_array($status, self::SETTABLE_STATUSES, true)) {
            throw ValidationException::withMessages(['status' => __('This status cannot be set.')]);
        }

        if ($quotation->converted_order_id !== null) {
            throw ValidationException::withMessages(['status' => __('This quotation is already an order.')]);
        }

        $quotation->status = $status;
        $quotation->save();

        return $quotation;
    }

    /**
     * Registers the customer by phone (an existing one, also from Trash, is reused), or takes customer_id.
     *
     * @param  array<string, mixed>  $data
     */
    public function customer(Company $company, array $data, string $priceType): Customer
    {
        if (! empty($data['customer_id'])) {
            $customer = Customer::query()->find((int) $data['customer_id']);

            if (! $customer) {
                throw ValidationException::withMessages(['customer_id' => __('This customer was not found.')]);
            }

            return $customer;
        }

        $name = trim((string) ($data['customer']['name'] ?? ''));
        $phone = Phone::normalize((string) ($data['customer']['phone'] ?? ''));

        if ($name === '' || $phone === '') {
            throw ValidationException::withMessages(['customer.phone' => __('Write the customer\'s name and mobile number.')]);
        }

        $customer = Customer::matchOrRestore(fn (Builder $query) => $query->where('phone', $phone));
        $email = $this->text($data['customer']['email'] ?? null);
        $address = $this->text($data['customer']['address'] ?? null);

        if (! $customer) {
            return Customer::query()->create([
                'company_id' => $company->getKey(),
                'name' => $name,
                'phone' => $phone,
                'email' => $email,
                'address' => $address,
                'customer_type' => $priceType,
                'customer_source' => $this->source($data['customer_source'] ?? null),
                'is_active' => true,
            ]);
        }

        // Fill what the customer row is missing; never overwrite what is already there.
        $customer->fill(array_filter([
            'email' => blank($customer->email) ? $email : null,
            'address' => blank($customer->address) ? $address : null,
            'customer_type' => blank($customer->customer_type) ? $priceType : null,
            'customer_source' => blank($customer->customer_source) ? $this->source($data['customer_source'] ?? null) : null,
        ]));

        if ($customer->isDirty()) {
            $customer->save();
        }

        return $customer;
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     * @return list<array<string, mixed>>
     */
    protected function lines(array $items, string $priceType): array
    {
        if ($items === []) {
            throw ValidationException::withMessages(['items' => __('Add at least one item.')]);
        }

        $lines = [];

        foreach (array_values($items) as $index => $item) {
            $quantity = max(1, (int) ($item['quantity'] ?? 1));
            $product = ! empty($item['product_id']) ? Product::query()->find((int) $item['product_id']) : null;
            $variant = null;

            if (! empty($item['product_id']) && ! $product) {
                throw ValidationException::withMessages(["items.$index.product_id" => __('This product was not found.')]);
            }

            if ($product && ! empty($item['product_variant_id'])) {
                $variant = ProductVariant::query()->where('product_id', $product->getKey())->find((int) $item['product_variant_id']);

                if (! $variant) {
                    throw ValidationException::withMessages(["items.$index.product_variant_id" => __('This variation was not found.')]);
                }
            }

            $name = $this->text($item['name'] ?? null);

            if (! $product && $name === null) {
                throw ValidationException::withMessages(["items.$index.name" => __('Pick a product or write the item\'s name.')]);
            }

            $price = isset($item['unit_price']) && $item['unit_price'] !== '' && $item['unit_price'] !== null
                ? max(0, round((float) $item['unit_price'], 2))
                : ($product ? $this->suggestedUnitPrice($product, $variant, $quantity, $priceType) : 0.0);

            $lines[] = [
                'product_id' => $product?->getKey(),
                'product_variant_id' => $variant?->getKey(),
                'variant_label' => $variant?->label(),
                'item_name' => $product ? null : $name,
                'model' => $this->text($item['model'] ?? null) ?? $product?->model_number,
                'unit' => in_array($item['unit'] ?? null, self::UNITS, true) ? $item['unit'] : ($product?->unit ?: 'pcs'),
                'quantity' => $quantity,
                'unit_price' => $price,
                // Each lithium battery's scanned QR code (owner 2026-12-27; one form since 2026-12-28): only on a
                // catalogue line, at most one per unit, never twice in the quotation (UnitSerials).
                'serial_numbers' => $product
                    ? (UnitSerials::clean($item['serial_numbers'] ?? null, $quantity, "items.$index.serial_numbers", (string) $product->name) ?: null)
                    : null,
            ];
        }

        UnitSerials::assertUniqueAcross(array_map(fn (array $line): array => $line['serial_numbers'] ?? [], $lines));

        return $lines;
    }

    /** A key of Customer::SOURCES (walk-in, Facebook, website, referral …), else null. */
    protected function source(mixed $value): ?string
    {
        return is_string($value) && array_key_exists($value, Customer::SOURCES) ? $value : null;
    }

    protected function text(mixed $value): ?string
    {
        $value = is_string($value) ? trim($value) : null;

        return $value === '' ? null : $value;
    }
}
