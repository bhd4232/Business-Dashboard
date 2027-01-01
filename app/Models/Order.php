<?php

namespace App\Models;

use App\Jobs\PushWooCommerceOrderStatusJob;
use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\GeneratesSequentialNumber;
use App\Services\CompanyContext;
use App\Services\CustomerCreditService;
use App\Services\CustomerRiskService;
use App\Services\OrderDeliveryService;
use App\Services\OrderStatusEmailService;
use App\Services\OrderStatusSmsService;
use App\Services\OrderWhatsAppCardService;
use App\Services\OrderWorkflowService;
use App\Services\ResellerCommissionService;
use App\Services\ResellerCouponService;
use App\Services\ResellerNotificationService;
use App\Services\ResellerOwnCourierService;
use App\Services\ShippingFeeService;
use App\Services\StoreBuyerSmsService;
use App\Services\WebsiteWebhookDispatcher;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Throwable;

class Order extends Model
{
    use BelongsToCompany, GeneratesSequentialNumber, SoftDeletes;

    public const STATUS_DRAFT = 'draft';

    public const STATUS_CONFIRMED = 'confirmed';

    public const STATUS_PROCESSING = 'processing';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_CANCELLED = 'cancelled';

    public const STATUS_RETURNED = 'returned';

    public const STATUS_REFUNDED = 'refunded';

    public const STATUSES = [
        self::STATUS_DRAFT => 'Draft',
        self::STATUS_CONFIRMED => 'Confirmed',
        self::STATUS_PROCESSING => 'Processing',
        self::STATUS_COMPLETED => 'Completed',
        self::STATUS_CANCELLED => 'Cancelled',
        self::STATUS_RETURNED => 'Returned',
        self::STATUS_REFUNDED => 'Refunded',
    ];

    /** Statuses that reserve stock and count towards sales/customer dues. */
    public const ACCOUNTED_STATUSES = [
        self::STATUS_CONFIRMED,
        self::STATUS_PROCESSING,
        self::STATUS_COMPLETED,
    ];

    public const STAGE_CONFIRMED = 'confirmed';

    public const STAGE_PROCESSING = 'processing';

    public const STAGE_SHIPPING = 'shipping';

    public const STAGE_DELIVERED = 'delivered';

    public const STAGE_COMPLETED = 'completed';

    public const STAGE_CANCELLED = 'cancelled';

    public const STAGE_RETURNED = 'returned';

    public const STAGE_REFUNDED = 'refunded';

    public const WORKFLOW_STAGES = [
        self::STAGE_CONFIRMED => 'Confirmed',
        self::STAGE_PROCESSING => 'Processing',
        self::STAGE_SHIPPING => 'Shipping',
        self::STAGE_DELIVERED => 'Delivered',
        self::STAGE_COMPLETED => 'Completed',
        self::STAGE_CANCELLED => 'Cancelled',
        self::STAGE_RETURNED => 'Returned',
        self::STAGE_REFUNDED => 'Refunded',
    ];

    /** Courier states that put an open order in the Shipping stage (see workflowStage()). */
    public const SHIPPING_DELIVERY_STATUSES = [
        CourierBooking::STATUS_PICKED_UP,
        CourierBooking::STATUS_IN_TRANSIT,
        CourierBooking::STATUS_PARTIAL_DELIVERED,
    ];

    public const REASON_REQUIRED_STAGES = [
        self::STAGE_CANCELLED,
        self::STAGE_RETURNED,
        self::STAGE_REFUNDED,
    ];

    /**
     * The open stages in the order an order passes through them. An order in one of these may also be moved back
     * to an earlier one (owner request 2026-11-01); nothing after Shipping goes back.
     */
    public const OPEN_STAGE_ORDER = [
        self::STAGE_CONFIRMED => 1,
        self::STAGE_PROCESSING => 2,
        self::STAGE_SHIPPING => 3,
    ];

    public const WORKFLOW_TRANSITIONS = [
        self::STATUS_DRAFT => [self::STAGE_CONFIRMED, self::STAGE_CANCELLED],
        self::STATUS_CONFIRMED => [self::STAGE_PROCESSING, self::STAGE_SHIPPING, self::STAGE_DELIVERED, self::STAGE_COMPLETED, self::STAGE_CANCELLED, self::STAGE_RETURNED],
        self::STATUS_PROCESSING => [self::STAGE_CONFIRMED, self::STAGE_SHIPPING, self::STAGE_DELIVERED, self::STAGE_COMPLETED, self::STAGE_CANCELLED, self::STAGE_RETURNED],
        self::STAGE_SHIPPING => [self::STAGE_CONFIRMED, self::STAGE_PROCESSING, self::STAGE_DELIVERED, self::STAGE_RETURNED, self::STAGE_CANCELLED],
        self::STATUS_COMPLETED => [self::STAGE_RETURNED, self::STAGE_REFUNDED],
        self::STATUS_RETURNED => [self::STAGE_REFUNDED],
        self::STATUS_CANCELLED => [],
        self::STATUS_REFUNDED => [],
    ];

    public ?string $statusTransitionStage = null;

    public ?string $statusTransitionReason = null;

    public string $statusTransitionSource = 'direct';

    public ?int $statusTransitionActorId = null;

    /**
     * Set by WooCommerceOrderSyncService before saving an order it just
     * updated FROM an incoming WooCommerce webhook, so the updated() hook
     * below doesn't push that same status straight back to WooCommerce —
     * without this, every WooCommerce → ERP sync would immediately trigger
     * an ERP → WooCommerce push of the identical status, a wasteful (though
     * not infinite, since the status wouldn't keep changing) round trip.
     */
    public bool $suppressWooCommercePush = false;

    /**
     * The account (Cash, bKash, bank…) the "Paid Amount" typed on the
     * create form was received into — set by CreateOrder and used by the
     * `created` hook for the first Payments History row. Not a column.
     */
    public ?int $initialPaymentAccountId = null;

    /**
     * Set by OrderPopupDraftService when it saves the half-filled "Create New Order" popup as a draft (owner request
     * 2026-11-28). Such a draft is a work in progress, so the customer is not told an order was placed: the real
     * order made when the popup is finished does that.
     */
    public bool $suppressPlacedNotifications = false;

    public const DELIVERY_STATUSES = [
        CourierBooking::STATUS_NOT_BOOKED => 'Not Booked',
        CourierBooking::STATUS_BOOKING_PENDING => 'Booking Pending',
        CourierBooking::STATUS_BOOKED => 'Booked',
        CourierBooking::STATUS_PICKED_UP => 'Picked Up',
        CourierBooking::STATUS_IN_TRANSIT => 'In Transit',
        CourierBooking::STATUS_DELIVERED => 'Delivered',
        CourierBooking::STATUS_PARTIAL_DELIVERED => 'Partial Delivered',
        CourierBooking::STATUS_RETURNED => 'Returned',
        CourierBooking::STATUS_CANCELLED => 'Cancelled',
        CourierBooking::STATUS_FAILED => 'Failed',
    ];

    /**
     * How the order reaches the customer (owner request 2026-11-06). Courier is the original flow (booking, COD,
     * tracking); an instant rider and an office pickup need no courier provider, no courier booking and no COD.
     */
    public const DELIVERY_COURIER = 'courier';

    public const DELIVERY_INSTANT = 'instant';

    public const DELIVERY_PICKUP = 'pickup';

    public const DELIVERY_METHODS = [
        self::DELIVERY_COURIER => 'Courier',
        self::DELIVERY_INSTANT => 'Instant delivery',
        self::DELIVERY_PICKUP => 'Office pickup',
    ];

    /** The instant services the owner named; "Other" is for any rider service not on the list. */
    public const INSTANT_SERVICES = [
        'pathao_parcel' => 'Pathao Parcel',
        'lalamove' => 'Lalamove',
        'uber_parcel' => 'Uber Parcel',
        'other' => 'Other',
    ];

    public const SOURCE_ADMIN = 'admin';

    public const SOURCE_STOREFRONT = 'storefront';

    public const SOURCE_CRM = 'crm';

    public const SOURCE_CHAT = 'chat';

    public const SOURCE_OFFER = 'offer';

    public const SOURCE_WOOCOMMERCE = 'woocommerce';

    public const SOURCE_API = 'website_api';

    public const SOURCE_RESELLER_PORTAL = 'reseller_portal';

    /**
     * Orders copied in from Nuport's CSV export (NuportOrderImportService).
     * They are history: the stock they moved was already counted in the
     * physical stock the owner entered, so they never create stock movements,
     * notifications or fraud checks (see isHistoricalImport()).
     */
    public const SOURCE_NUPORT_IMPORT = 'nuport_import';

    /**
     * An order that was still open in Nuport (approved or processing, not yet
     * given to a courier) when the owner moved to the ERP. Unlike the history
     * above it is a live order: it takes stock, is shipped and tracked from
     * the ERP, and texts the customer on later status changes. Only the
     * "New order received" alert is skipped, because it is not new.
     */
    public const SOURCE_NUPORT_OPEN = 'nuport_open';

    /**
     * A sale written as a Delivery Challan in the Trade Portal
     * (DeliveryChallanService): the goods were handed over in the shop, so the
     * order is made completed and delivered at once; payments come later.
     */
    public const SOURCE_TRADE_CHALLAN = 'trade_challan';

    public const SOURCES = [
        self::SOURCE_ADMIN => 'Admin',
        self::SOURCE_STOREFRONT => 'Storefront',
        self::SOURCE_CRM => 'CRM',
        self::SOURCE_CHAT => 'Chat',
        self::SOURCE_OFFER => 'Offer',
        self::SOURCE_WOOCOMMERCE => 'WooCommerce',
        self::SOURCE_API => 'Website (API)',
        self::SOURCE_RESELLER_PORTAL => 'Reseller portal',
        self::SOURCE_NUPORT_IMPORT => 'Nuport (imported)',
        self::SOURCE_NUPORT_OPEN => 'Nuport (open order)',
        self::SOURCE_TRADE_CHALLAN => 'Delivery Challan (Trade Portal)',
    ];

    /**
     * The channel a customer ordered through, as Nuport recorded it ("Order
     * Source"). Only imported orders carry one for now; a value Nuport adds
     * later is kept as it comes (snake case) and shown as a headline.
     */
    public const SALES_CHANNELS = [
        'whatsapp' => 'WhatsApp',
        'website' => 'Website',
        'messenger' => 'Messenger',
        'live_chat' => 'Live chat',
        'offline' => 'Offline',
        'other' => 'Other',
    ];

    protected $fillable = [
        'company_id',
        'warehouse_id',
        'storefront_setting_id',
        'order_number',
        'customer_id',
        'reseller_customer_id',
        'reseller_coupon_id',
        'coupon_code',
        'reseller_own_courier',
        'reseller_zero_condition',
        'reseller_courier_name',
        'reseller_parcel_id',
        'reseller_parcel_packed_at',
        'customer_name',
        'delivery_address',
        'order_date',
        'subtotal',
        'discount',
        'vat',
        'shipping_zone',
        'shipping_fee',
        'packaging_fee',
        'total_amount',
        'paid_amount',
        'due_amount',
        'status',
        'delivery_status',
        'delivery_method',
        'instant_service',
        'delivery_reference',
        'handed_over_at',
        'courier_provider_id',
        'source',
        'sales_channel',
        'external_reference',
        'note',
    ];

    protected $casts = [
        'order_date' => 'date',
        'duplicate_checked_at' => 'datetime',
        'reseller_own_courier' => 'boolean',
        'reseller_zero_condition' => 'boolean',
        'reseller_parcel_packed_at' => 'datetime',
        'handed_over_at' => 'datetime',
        'entered_at' => 'datetime',
        'subtotal' => 'decimal:2',
        'discount' => 'decimal:2',
        'vat' => 'decimal:2',
        'shipping_fee' => 'decimal:2',
        'packaging_fee' => 'decimal:2',
        'total_amount' => 'decimal:2',
        'paid_amount' => 'decimal:2',
        'due_amount' => 'decimal:2',
    ];

    protected static function booted(): void
    {
        static::creating(static::asOrderCompany(function (Order $order): void {
            $order->order_number ??= static::nextOrderNumber($order->company);
            $order->order_date ??= now()->toDateString();
            $order->status ??= self::STATUS_DRAFT;
            $order->delivery_status ??= CourierBooking::STATUS_NOT_BOOKED;
            $order->delivery_method ??= self::DELIVERY_COURIER;
            $order->warehouse_id ??= Warehouse::defaultIdForCompany((int) $order->company_id);
            // Backend-only log of when the record was really made (never the Sale Date, which can be any day).
            $order->entered_at = now();
            $order->source ??= self::SOURCE_ADMIN;
            $order->customer_name = static::ownCustomerName($order) ?? $order->customer_name;

            // Pre-assigns the company's default courier (Courier Providers →
            // "Set as default") to every new order regardless of where it
            // was created — storefront checkout and admin-created orders
            // both go through Order::create(), so this one hook covers
            // both. Purely a preference for whoever books the courier
            // later; it doesn't book anything by itself, and can still be
            // changed on the order's Delivery Status section before booking.
            // A reseller's own-courier order is never booked with the
            // company's courier, so it gets no default provider.
            if ($order->courier_provider_id === null && ! $order->reseller_own_courier && $order->usesCourier()) {
                $order->courier_provider_id = CourierProvider::defaultForCompany($order->company_id)?->getKey();
            }

            // Only auto-fill when nobody has already put a real shipping fee
            // on the order. The admin order form always submits a
            // `shipping_zone` of null when it couldn't auto-detect a zone
            // from the customer's address (see ShippingFeeService), even if
            // staff then typed the fee in manually — without the extra
            // shipping_fee check here, that manual entry was silently
            // discarded and replaced with the same failed 0 fee.
            if ($order->usesCourier() && $order->shipping_zone === null && (float) ($order->shipping_fee ?? 0) <= 0 && $order->company) {
                $fee = app(ShippingFeeService::class)->feeFor($order->deliveryAddress(), $order->company);
                $order->shipping_zone = $fee['zone'];
                $order->shipping_fee = $fee['fee'];
            }
        }));

        static::saving(static::asOrderCompany(function (Order $order): void {
            // Another buyer was chosen: the address typed for the earlier one does not go with them.
            if ($order->exists && $order->isDirty('customer_id') && ! $order->isDirty('delivery_address')) {
                $order->delivery_address = null;
            }

            $order->customer_name = static::ownCustomerName($order) ?? $order->customer_name;
            $order->keepResellerBuyer();
            $order->applyDeliveryMethodRules();
        }));

        static::created(static::asOrderCompany(function (Order $order): void {
            // Seeds one OrderPayment row from whatever was typed into the
            // one-field "Paid Amount" input at creation time, so the new
            // Payments History ledger has a starting entry instead of
            // showing an empty history next to a non-zero paid_amount.
            // OrderPayment::saved() calls recalculatePaidAmount() right
            // back, which is a harmless no-op here since the sum already
            // matches what was just submitted.
            if ((float) $order->paid_amount > 0 && Schema::hasTable('order_payments')) {
                $order->payments()->create([
                    'company_id' => $order->company_id,
                    'type' => OrderPayment::TYPE_ADVANCE,
                    'method' => 'cash',
                    'account_id' => $order->initialPaymentAccountId,
                    'amount' => $order->paid_amount,
                    'note' => 'Recorded at order creation.',
                    'paid_at' => $order->order_date ?? now()->toDateString(),
                ]);
            }

            // The customer hears about the new order right away (SMS with the owner's wording, and the
            // summary card on WhatsApp). Both wait a little in the queue so the items are saved first, and
            // a failure here must never undo the order. An autosaved popup draft stays silent.
            if ($order->suppressPlacedNotifications) {
                return;
            }

            try {
                if (Schema::hasTable('sms_templates')) {
                    app(OrderStatusSmsService::class)->dispatchForOrderPlaced($order);
                    app(StoreBuyerSmsService::class)->dispatchForOrderPlaced($order);
                }

                // The email with the owner's wording (Email Templates), when she has written one.
                if (Schema::hasTable('email_templates')) {
                    app(OrderStatusEmailService::class)->dispatchForOrderPlaced($order);
                }

                app(OrderWhatsAppCardService::class)->dispatchForOrderPlaced($order);
            } catch (Throwable $exception) {
                report($exception);
            }
        }));

        static::updated(static::asOrderCompany(function (Order $order): void {
            if (
                $order->wasChanged('status')
                && $order->source === self::SOURCE_WOOCOMMERCE
                && filled($order->external_reference)
                && ! $order->suppressWooCommercePush
            ) {
                PushWooCommerceOrderStatusJob::dispatch($order->getKey());
            }

            // One-way ERP -> website status tracking (the owner's answer:
            // the website only ever displays status, it never pushes one
            // back), so no suppress flag is needed here unlike the
            // WooCommerce push above.
            if ($order->wasChanged(['status', 'delivery_status'])) {
                app(WebsiteWebhookDispatcher::class)->dispatchOrderStatusUpdated($order);
            }

            if (
                ! $order->wasChanged(['status', 'delivery_status'])
                || ! Schema::hasTable('order_status_transitions')
            ) {
                return;
            }

            $order->statusTransitions()->create([
                'company_id' => $order->company_id,
                // Staff only: on the reseller portal the signed-in person is a customer, whose id is not a user's.
                'changed_by' => $order->statusTransitionActorId ?? (Auth::user() instanceof User ? Auth::id() : null),
                'stage' => $order->statusTransitionStage,
                'from_status' => $order->getRawOriginal('status'),
                'to_status' => $order->status,
                'from_delivery_status' => $order->getRawOriginal('delivery_status'),
                'to_delivery_status' => $order->delivery_status,
                'source' => $order->statusTransitionSource,
                'reason' => $order->statusTransitionReason,
            ]);
        }));

        static::saved(static::asOrderCompany(function (Order $order): void {
            $order->syncTotalsStockAndCustomerBalance();
            app(ResellerCommissionService::class)->sync($order);
            // A cancelled/returned/refunded order earns no commission and
            // gives its reseller coupon use back (Phase 2 coupons).
            if ($order->wasChanged('status')
                && in_array($order->status, [self::STATUS_CANCELLED, self::STATUS_RETURNED, self::STATUS_REFUNDED], true)) {
                app(ResellerCouponService::class)->releaseForOrder($order);
            }
            // A cancelled own-courier order gives back what it took from the reseller's deposit.
            if ($order->isResellerPrepaid() && $order->wasChanged('status') && $order->status === self::STATUS_CANCELLED) {
                app(ResellerOwnCourierService::class)->refundDeposit($order);
                app(ResellerOwnCourierService::class)->refundEarnings($order);
                // The reseller is told when what staff took from their balance for this order came back.
                app(ResellerOwnCourierService::class)->notifyCancelRefund($order);
            }
            // A returned zero-condition order gives the products' money back as credit (not the delivery charge).
            if ($order->reseller_zero_condition && $order->wasChanged('status') && $order->status === self::STATUS_RETURNED) {
                app(ResellerOwnCourierService::class)->creditReturn($order);
            }
            // The store cost taken from the reseller's balance for a cash-on-delivery order comes back
            // when it is delivered (the margin is paid as commission), cancelled or returned.
            if ($order->reseller_customer_id && ($order->wasChanged('status') || $order->wasChanged('delivery_status'))
                && in_array(app(ResellerCommissionService::class)->statusFor($order), [ResellerCommission::STATUS_PAYABLE, ResellerCommission::STATUS_CANCELLED], true)) {
                app(ResellerOwnCourierService::class)->returnCostToBalance($order);
            }
            // A returned reseller order takes the return charge from the reseller's deposit (once).
            if ($order->reseller_customer_id && $order->wasChanged('status') && $order->status === self::STATUS_RETURNED) {
                app(ResellerOwnCourierService::class)->chargeReturn($order);
            }
            // After the money moved: the reseller's bell says their order came back or was cancelled.
            if ($order->reseller_customer_id && $order->wasChanged('status')
                && in_array($order->status, [self::STATUS_RETURNED, self::STATUS_CANCELLED], true)) {
                app(ResellerNotificationService::class)->orderEnded($order);
            }
            app(OrderWorkflowService::class)->syncPreviousCustomerBalance($order);
            // An open order brought in from Nuport is checked when it moves on, not when it is imported.
            $importedOpenOrder = $order->wasRecentlyCreated && $order->source === self::SOURCE_NUPORT_OPEN;

            if ($order->wasChanged('status') && $order->isAccounted() && ! $order->isHistoricalImport() && ! $importedOpenOrder && Schema::hasTable('fraud_checks')) {
                app(CustomerRiskService::class)->evaluateOrder($order);
            }
        }));

        static::deleted(static::asOrderCompany(function (Order $order): void {
            app(OrderWorkflowService::class)->deleteStockMovements($order);
            app(OrderWorkflowService::class)->syncCustomerBalance($order);

            // In Trash the order is not a sale: the reseller's profit (and their leader's share) goes with it.
            if (! $order->isForceDeleting()) {
                app(ResellerCommissionService::class)->sync($order);
            }
        }));

        static::deleting(static::asOrderCompany(function (Order $order): void {
            // Owner decision 2026-10-15: a returned (or refunded) order is never
            // trashed, or its returned-goods and damage record would be lost.
            if (! $order->isForceDeleting() && ! $order->canBeMovedToTrash()) {
                throw ValidationException::withMessages([
                    'status' => __('A returned or refunded order cannot be moved to trash, because its returned goods and damage are counted from it.'),
                ]);
            }

            if (! $order->isForceDeleting() && $order->holdsResellerBalance()) {
                throw ValidationException::withMessages(['status' => self::resellerBalanceTrashMessage()]);
            }
        }));

        static::restored(static::asOrderCompany(function (Order $order): void {
            // Moving an accounted order to trash releases its stock and due
            // contribution in the deleted hook above. Restoring must rebuild
            // those business effects, not only clear the deleted_at column
            // (owner decision 2026-10-15: that includes the sale of an order
            // that was returned).
            app(OrderWorkflowService::class)->restoreFromTrash($order);
            app(ResellerCommissionService::class)->sync($order);
        }));

        static::forceDeleting(function (Order $order): void {
            // Courier bookings intentionally use a restrictive foreign key so
            // they cannot be orphaned accidentally. A confirmed permanent
            // deletion owns that cleanup and lets the booking's child logs and
            // returns follow their existing cascade rules.
            $order->courierBookings()
                ->withoutGlobalScopes()
                ->eachById(fn (CourierBooking $booking): bool => $booking->delete());

            // Order payments go with the order through the database cascade,
            // which skips their model events — take their account-ledger
            // postings out here so the account balances stay correct.
            TransactionLedger::query()
                ->withoutGlobalScopes()
                ->where('reference_type', OrderPayment::class)
                ->whereIn('reference_id', $order->payments()->withoutGlobalScopes()->select('id'))
                ->get()
                ->each
                ->delete();
        });
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(OrderPayment::class);
    }

    public function costs(): HasMany
    {
        return $this->hasMany(OrderCost::class);
    }

    /** Samples the customer took with this order (see OrderSample): a record only, no stock or money. */
    public function samples(): HasMany
    {
        return $this->hasMany(OrderSample::class)->orderByDesc('given_on')->orderByDesc('id');
    }

    /** Things sent to the customer after the order: a missing item, a bag, a gift (see OrderExtraShipment). */
    public function extraShipments(): HasMany
    {
        return $this->hasMany(OrderExtraShipment::class)->orderByDesc('sent_on')->orderByDesc('id');
    }

    public function storefrontPayments(): HasMany
    {
        return $this->hasMany(StorefrontPayment::class);
    }

    /** The Next.js site's settings row this order was placed on; null for the Blade storefront. */
    public function storefrontSetting(): BelongsTo
    {
        return $this->belongsTo(StorefrontSetting::class)->withoutGlobalScopes();
    }

    /**
     * The storefront settings of the site this order came from: its own
     * Next.js row, otherwise the company's Blade storefront. Payment, pixel
     * and notification credentials are read from here, never from "the
     * company's" row, so an order is always handled with its own site's keys.
     */
    public function siteSetting(): ?StorefrontSetting
    {
        return $this->storefrontSetting ?? StorefrontSetting::bladeFor((int) $this->company_id);
    }

    public function courierBookings(): HasMany
    {
        return $this->hasMany(CourierBooking::class);
    }

    public function latestCourierBooking()
    {
        return $this->hasOne(CourierBooking::class)->latestOfMany();
    }

    /**
     * What the barcode on a lot sticker holds: the courier's parcel (consignment) ID, so the courier can scan it
     * (owner request 2026-12-25; the invoice and its cut slip keep the invoice number). Until there is a live
     * booking with such an ID it is the invoice number. `ScannedOrder` reads both.
     */
    public function parcelBarcodeValue(): string
    {
        $booking = $this->latestCourierBooking;

        if ($booking === null || in_array($booking->status, [CourierBooking::STATUS_CANCELLED, CourierBooking::STATUS_FAILED], true)) {
            return (string) $this->order_number;
        }

        $parcelId = trim((string) $booking->provider_reference);

        // Code 128 holds plain Latin characters only.
        return preg_match('/^[\x20-\x7E]+$/', $parcelId) === 1 ? $parcelId : (string) $this->order_number;
    }

    /**
     * Wraps a model hook so it runs inside this order's own company when no
     * company has been chosen yet (webhook, job, command): the stock, balance,
     * commission and risk services it calls read company-scoped data (audit SEC-18).
     */
    protected static function asOrderCompany(\Closure $hook): \Closure
    {
        return function (Order $order) use ($hook): void {
            app(CompanyContext::class)->runAsCompanyOf($order, fn () => $hook($order));
        };
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withTrashed();
    }

    /**
     * Where the parcel goes: the address typed on this order when the buyer's record could not take it (the
     * phone belongs to an account that signs in, see OrderBuyerService), else the customer's own address.
     */
    public function deliveryAddress(): ?string
    {
        return filled($this->delivery_address) ? $this->delivery_address : $this->customer?->address;
    }

    /** The name on the parcel: the one typed on the order when it holds its own address, else the customer's. */
    public function deliveryName(): ?string
    {
        return filled($this->delivery_address) && filled($this->customer_name)
            ? $this->customer_name
            : ($this->customer?->name ?? $this->customer_name);
    }

    /** The buyer's e-mail, for a page shown to whoever ordered: never that of an account the order only shares a phone with. */
    public function buyerEmail(): ?string
    {
        return filled($this->delivery_address) ? null : $this->customer?->email;
    }

    /**
     * A reseller's order keeps its own copy of the buyer's name and address (owner 2027-01-01: one reseller never sees
     * another's buyers). One phone number is one shared customer record, so without the copy the next order typed with
     * that number, by anybody, would show on this one.
     */
    protected function keepResellerBuyer(): void
    {
        if ($this->reseller_customer_id === null || blank($this->customer_id) || filled($this->delivery_address)) {
            return;
        }

        if ($this->exists && ! $this->isDirty(['customer_id', 'reseller_customer_id', 'delivery_address'])) {
            return;
        }

        $address = Customer::withoutGlobalScopes()->whereKey($this->customer_id)->value('address');

        if (filled($address)) {
            $this->delivery_address = $address;
        }
    }

    /**
     * The name of this order's own customer, whichever company is chosen right
     * now: an order is saved from webhooks, jobs and commands that may have no
     * company set, and the customer relation would find nothing there (audit SEC-18).
     */
    protected static function ownCustomerName(Order $order): ?string
    {
        // The order holds its own name and address (see deliveryAddress()): the name typed with it stays. A reseller's
        // order always does, unless staff moved it to another buyer.
        $movedToAnotherBuyer = $order->exists && $order->isDirty('customer_id');

        if (filled($order->customer_name) && (filled($order->delivery_address) || ($order->reseller_customer_id !== null && ! $movedToAnotherBuyer))) {
            return $order->customer_name;
        }

        if ($order->relationLoaded('customer')) {
            return $order->customer?->name;
        }

        if (blank($order->customer_id)) {
            return null;
        }

        return Customer::withoutGlobalScopes()->whereKey($order->customer_id)->value('name');
    }

    /**
     * The reseller whose storefront this order was placed through (null
     * for the normal, non-reseller storefront). Distinct from customer()
     * above, which is the buyer.
     */
    public function reseller(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'reseller_customer_id')->withTrashed();
    }

    /**
     * The courier this order is assigned to book through — pre-filled from
     * the company's default courier on creation, editable until the order
     * is actually booked. Distinct from `latestCourierBooking()->provider`,
     * which only exists once a booking has actually been made.
     */
    public function courierProvider(): BelongsTo
    {
        return $this->belongsTo(CourierProvider::class);
    }

    public function vouchers(): BelongsToMany
    {
        return $this->belongsToMany(Voucher::class)->withTimestamps();
    }

    public function fraudChecks(): HasMany
    {
        return $this->hasMany(FraudCheck::class);
    }

    public function riskReviews(): HasMany
    {
        return $this->hasMany(CustomerRiskReview::class);
    }

    public function resellerCommission(): HasOne
    {
        return $this->hasOne(ResellerCommission::class);
    }

    /** Orders that reached the buyer and were not returned: what earns a reseller (and their team leader) money. */
    public function scopeDelivered(Builder $query): Builder
    {
        return $query
            ->whereNotIn('status', [self::STATUS_CANCELLED, self::STATUS_RETURNED, self::STATUS_REFUNDED])
            ->where(fn (Builder $order): Builder => $order
                ->where('delivery_status', CourierBooking::STATUS_DELIVERED)
                ->orWhere('status', self::STATUS_COMPLETED));
    }

    /** The team leader's share of this order, when its reseller is in a leader's team. */
    public function teamCommission(): HasOne
    {
        return $this->hasOne(ResellerTeamCommission::class);
    }

    /** The reseller coupon used on this order, if any (Phase 2). */
    public function resellerCoupon(): BelongsTo
    {
        return $this->belongsTo(ResellerCoupon::class, 'reseller_coupon_id');
    }

    /**
     * Owner rule: a reseller's customer never sees the store's price. On an
     * own-courier order the amounts on the order are what the reseller pays
     * the store, so anything shown to the buyer (invoice, courier slip,
     * order tracking, the buyer's account, the summary card) uses these.
     */
    public function showsResellerPricesToBuyer(): bool
    {
        return $this->isResellerPrepaid();
    }

    /** A reseller order paid for in advance: sent with their own courier, or zero condition (the store delivers, nothing to collect). */
    public function isResellerPrepaid(): bool
    {
        return (bool) ($this->reseller_own_courier || $this->reseller_zero_condition);
    }

    /**
     * Owner rules (2026-10-07): every reseller order is invoiced in the
     * reseller's own store name and logo, never the company's -- orders the
     * reseller placed from the portal (store-delivered or own courier) and
     * orders their customers placed on the reseller's store. Prices follow
     * showsResellerPricesToBuyer() separately: apart from own-courier
     * orders, the amounts on the order already are the reseller's prices.
     */
    public function showsResellerBranding(): bool
    {
        return $this->reseller_customer_id !== null;
    }

    /**
     * Owner rule (2026-11-15): on every reseller order -- zero condition, own
     * courier or cash on delivery -- the invoice, the print, the PDF, the
     * summary card and the tracking page price each line at the reseller's
     * own sale rate (what the reseller's customer pays), never at the rate the
     * store charged the reseller. The totals follow showsResellerPricesToBuyer().
     */
    public function lineUnitPrice(OrderItem $item): float
    {
        return $this->showsResellerSaleRates() ? $item->buyerUnitPrice() : (float) $item->unit_price;
    }

    /** A reseller's order: placed through the reseller (branding) or prepaid (zero condition / own courier). */
    public function showsResellerSaleRates(): bool
    {
        return $this->showsResellerBranding() || $this->isResellerPrepaid();
    }

    public function lineSubtotal(OrderItem $item): float
    {
        return $this->showsResellerSaleRates()
            ? $item->buyerSubtotal()
            : ((float) $item->subtotal ?: round((int) $item->quantity * (float) $item->unit_price, 2));
    }

    /**
     * What one unit costs the reseller (the store's rate): the line's own
     * price on a prepaid (zero condition / own courier) order, the stored
     * base price on a cash-on-delivery one. NULL when an old line never kept it.
     */
    public function resellerCostRate(OrderItem $item): ?float
    {
        if ($this->isResellerPrepaid()) {
            return (float) $item->unit_price;
        }

        return $item->reseller_base_price !== null ? (float) $item->reseller_base_price : null;
    }

    /** The order total in the buyer's prices (the reseller's retail prices on an own-courier order). */
    public function buyerTotal(): float
    {
        if (! $this->showsResellerPricesToBuyer()) {
            return (float) $this->total_amount;
        }

        return round($this->items->sum(fn (OrderItem $item): float => $item->buyerSubtotal()), 2);
    }

    /** The reseller's latest advance payment for an own-courier order (a rejected one can be sent again). */
    public function resellerAdvancePayment(): HasOne
    {
        return $this->hasOne(StorefrontPayment::class)
            ->where('purpose', StorefrontPayment::PURPOSE_RESELLER_ADVANCE)
            ->latestOfMany();
    }

    /**
     * Every advance payment of an own-courier order: the first one for the
     * whole order, then one for the extra each time the reseller's edit
     * raised the total (ResellerOwnCourierService).
     */
    public function resellerAdvancePayments(): HasMany
    {
        return $this->hasMany(StorefrontPayment::class)
            ->where('purpose', StorefrontPayment::PURPOSE_RESELLER_ADVANCE)
            ->orderBy('id');
    }

    public function statusTransitions(): HasMany
    {
        return $this->hasMany(OrderStatusTransition::class);
    }

    public function latestRiskReview()
    {
        return $this->hasOne(CustomerRiskReview::class)->latestOfMany();
    }

    public function latestFraudCheck()
    {
        return $this->hasOne(FraudCheck::class)->latestOfMany();
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    protected function sequentialNumberColumn(): string
    {
        return 'order_number';
    }

    /**
     * `PREFIX-YYYYMMDD-NN`, where the trailing number is a single running
     * counter per company that does NOT reset each day -- it is the company's
     * total order count so far, plus one. So two orders placed today read
     * `...-01`, `...-02`, and tomorrow's next order is `...-03` rather than
     * restarting at `...-01`. The date segment is the placement date, kept for
     * readability only; the running number is what makes an invoice findable.
     * Padded to a minimum of two digits and grows naturally past 99.
     *
     * Counting rows (rather than parsing the largest existing suffix) keeps
     * this database-agnostic and means every order advances the counter --
     * including admin orders that submit the pre-filled number from the form.
     * A concurrent insert that grabs the same number collides on the
     * `order_number` UNIQUE index and GeneratesSequentialNumber retries, at
     * which point the now-committed row makes the recount land one higher.
     */
    public static function nextOrderNumber(?Company $company = null): string
    {
        $company ??= app()->bound('company.context') ? app('company.context')->company() : null;
        $company ??= Company::defaultCompany();
        $prefix = $company?->invoice_prefix ?: 'INV';

        // withoutGlobalScopes(): count for *this* company regardless of the
        // active company context, and include trashed orders -- a trashed
        // order still consumed a number and must not have it re-minted.
        $sequence = self::query()
            ->withoutGlobalScopes()
            ->when($company, fn ($query) => $query->where('company_id', $company->getKey()))
            ->count() + 1;

        return $prefix.'-'.now()->format('Ymd').'-'.str_pad((string) $sequence, 2, '0', STR_PAD_LEFT);
    }

    public function syncTotalsStockAndCustomerBalance(): void
    {
        app(OrderWorkflowService::class)->sync($this);
    }

    public function syncCustomerBalance(): void
    {
        app(OrderWorkflowService::class)->syncCustomerBalance($this);
    }

    /**
     * Keeps paid_amount/due_amount in sync with the sum of this order's
     * OrderPayment ledger rows — the same forceFill+saveQuietly pattern
     * OrderWorkflowService::sync() and Customer::syncCurrentBalance()
     * already use, so this never re-triggers the `saved` observer above.
     * Called from OrderPayment's own booted() hooks whenever a payment row
     * is added, edited, or deleted.
     */
    public function recalculatePaidAmount(): void
    {
        $paid = (float) $this->payments()->sum('amount');
        $due = max((float) $this->total_amount - $paid, 0);

        // Money paid above the total stays with the customer as credit (owner request 2026-12-17).
        app(CustomerCreditService::class)->syncOverpayment($this);

        if ((float) $this->paid_amount != $paid || (float) $this->due_amount != $due) {
            $this->forceFill([
                'paid_amount' => $paid,
                'due_amount' => $due,
            ])->saveQuietly();
        }

        // The customer's due is the sum of their orders' dues less their credit: it moves with every payment, not only
        // on the next order save (also when only the credit moved, e.g. a credit payment replaced by a cash one).
        $this->syncCustomerBalance();

        // An instant or pickup order is Completed once it is handed over and paid in full (owner decision 2026-11-06).
        // A payment must never fail because the status could not move, so a problem is reported and the order stays.
        if (! $this->usesCourier()) {
            try {
                app(OrderDeliveryService::class)->completeWhenSettled($this);
            } catch (Throwable $exception) {
                report($exception);
            }
        }
    }

    /**
     * Order-level cost total from the manual Associated Costs ledger
     * (OrderCost — courier delivery cost, COD charge, purchase cost,
     * other). Does not include OrderItem::unit_cost (per-line COGS),
     * which profit() sums separately.
     */
    public function totalCost(): float
    {
        return (float) $this->costs()->sum('amount');
    }

    /**
     * total_amount minus both cost layers: per-line COGS
     * (OrderItem::unit_cost x quantity, the product's own cost basis) and
     * the manual Associated Costs ledger. Mirrors Nuport's order-level
     * profitability view, which this app didn't otherwise surface.
     */
    public function profit(): float
    {
        $cogs = $this->items()->get()
            ->sum(fn (OrderItem $item): float => (int) $item->quantity * (float) $item->unit_cost);

        return (float) $this->total_amount - $cogs - $this->totalCost();
    }

    /** A courier parcel (the original flow); only these orders are booked, tracked and collected on delivery by a courier. */
    public function usesCourier(): bool
    {
        return ($this->delivery_method ?? self::DELIVERY_COURIER) === self::DELIVERY_COURIER;
    }

    public function isInstantDelivery(): bool
    {
        return $this->delivery_method === self::DELIVERY_INSTANT;
    }

    public function isPickup(): bool
    {
        return $this->delivery_method === self::DELIVERY_PICKUP;
    }

    /** "Courier", "Instant delivery · Pathao Parcel" or "Office pickup". */
    /**
     * The labels of one of the constant maps above (STATUSES, DELIVERY_STATUSES, WORKFLOW_STAGES, SOURCES, ...),
     * translated for the language of the screen, for a Select / filter / tab that lists them.
     *
     * @param  array<string, string>  $labels
     * @return array<string, string>
     */
    public static function translated(array $labels): array
    {
        return array_map(fn (string $label): string => __($label), $labels);
    }

    public function deliveryMethodLabel(): string
    {
        $method = $this->delivery_method ?? self::DELIVERY_COURIER;
        $label = __(self::DELIVERY_METHODS[$method] ?? str($method)->headline()->toString());

        if ($method === self::DELIVERY_INSTANT && filled($this->instant_service)) {
            return $label.' · '.$this->instantServiceLabel();
        }

        return $label;
    }

    public function instantServiceLabel(): string
    {
        return __(self::INSTANT_SERVICES[$this->instant_service] ?? (string) $this->instant_service);
    }

    /**
     * The delivery state in words. A courier order uses the courier states; an instant or pickup order only has two
     * live states (waiting, then handed over) and keeps the courier words for cancelled and returned.
     */
    public function deliveryStatusLabel(): string
    {
        $status = $this->delivery_status ?: CourierBooking::STATUS_NOT_BOOKED;

        if (! $this->usesCourier()) {
            if ($status === CourierBooking::STATUS_NOT_BOOKED) {
                return __('Waiting to hand over');
            }

            if ($status === CourierBooking::STATUS_DELIVERED) {
                return $this->isPickup() ? __('Handed over') : __('Delivered');
            }
        }

        return __(self::DELIVERY_STATUSES[$status] ?? str($status)->headline()->toString());
    }

    /**
     * The delivery method can be switched while nothing has gone out: the order is still open, no courier booking
     * is live and it is not handed over yet.
     */
    public function canChangeDeliveryMethod(): bool
    {
        if ($this->reseller_own_courier || ! in_array($this->status, [self::STATUS_DRAFT, self::STATUS_CONFIRMED, self::STATUS_PROCESSING], true)) {
            return false;
        }

        if (($this->delivery_status ?: CourierBooking::STATUS_NOT_BOOKED) !== CourierBooking::STATUS_NOT_BOOKED) {
            return false;
        }

        return ! $this->hasLiveCourierBooking();
    }

    /** A courier booking that is not cancelled or failed. */
    public function hasLiveCourierBooking(): bool
    {
        if (! $this->exists) {
            return false;
        }

        return $this->courierBookings()
            ->whereNotIn('status', [CourierBooking::STATUS_CANCELLED, CourierBooking::STATUS_FAILED])
            ->exists();
    }

    /**
     * An instant or pickup order has no courier: no provider, no shipping fee (the customer pays the rider directly,
     * and nobody ships a pickup) and no instant service unless it is an instant order.
     */
    public function applyDeliveryMethodRules(): void
    {
        $method = $this->delivery_method ?? self::DELIVERY_COURIER;

        if (! array_key_exists($method, self::DELIVERY_METHODS)) {
            throw ValidationException::withMessages([
                'delivery_method' => __('Choose how this order is delivered.'),
            ]);
        }

        if ($method !== self::DELIVERY_INSTANT) {
            $this->instant_service = null;
        }

        if ($method === self::DELIVERY_COURIER) {
            return;
        }

        if ($this->exists && $this->isDirty('delivery_method') && $this->hasLiveCourierBooking()) {
            throw ValidationException::withMessages([
                'delivery_method' => __('This order already has a courier booking. Cancel the booking before changing how it is delivered.'),
            ]);
        }

        $this->courier_provider_id = null;
        $this->shipping_zone = null;
        $this->shipping_fee = 0;
    }

    /** What the shop paid a rider service for this order (the "Instant Delivery Cost" lines of its costs). */
    public function shopPaidDeliveryFee(): float
    {
        return round((float) $this->costs()->where('cost_head', OrderCost::HEAD_INSTANT_DELIVERY)->sum('amount'), 2);
    }

    /** The order value after the delivery fee the shop paid (owner decision 2026-11-06: it is adjusted from the order value). */
    public function netAfterShopPaidFee(): float
    {
        return round((float) $this->total_amount - $this->shopPaidDeliveryFee(), 2);
    }

    public function isAccounted(): bool
    {
        return in_array($this->status, self::ACCOUNTED_STATUSES, true);
    }

    /** An order copied in from Nuport's export: history that must not touch stock, alerts or risk checks. */
    public function isHistoricalImport(): bool
    {
        return $this->source === self::SOURCE_NUPORT_IMPORT;
    }

    /** Copied in from Nuport, as history or as a live open order. */
    public function isFromNuport(): bool
    {
        return in_array($this->source, [self::SOURCE_NUPORT_IMPORT, self::SOURCE_NUPORT_OPEN], true);
    }

    public static function salesChannelLabel(?string $channel): string
    {
        return __(self::SALES_CHANNELS[$channel] ?? str((string) $channel)->headline()->toString());
    }

    /**
     * Owner decision 2026-10-15: a returned (or refunded) order's goods do not
     * go back on the shelf by themselves. The sale stays in the stock ledger
     * until staff have looked at what came back and record it (the order's
     * "Put returned goods back in stock" action adds a Return movement for
     * the pieces that are fine; damaged ones simply are not added). A
     * cancelled order, which never left, still releases its stock at once.
     */
    public function keepsStockOutUntilGoodsAreChecked(): bool
    {
        return in_array($this->status, [self::STATUS_RETURNED, self::STATUS_REFUNDED], true);
    }

    /**
     * Owner decision 2026-10-15: a returned (or refunded) order never goes to
     * trash — the returned goods and the damage counted from it would be lost.
     */
    public function canBeMovedToTrash(): bool
    {
        return ! $this->keepsStockOutUntilGoodsAreChecked();
    }

    /**
     * A running order that was paid from the reseller's balance (or whose store cost is held from it): the money
     * comes back when the order is cancelled, never when it only disappears into Trash, so it is cancelled first.
     */
    public function holdsResellerBalance(): bool
    {
        if (! $this->reseller_customer_id || $this->status === self::STATUS_CANCELLED || $this->status === self::STATUS_COMPLETED
            || $this->delivery_status === CourierBooking::STATUS_DELIVERED) {
            return false;
        }

        return array_sum(app(ResellerOwnCourierService::class)->openBalance($this)) > 0;
    }

    public static function resellerBalanceTrashMessage(): string
    {
        return __('This order was paid from the reseller\'s balance. Cancel it first, so the money goes back to the reseller, then move it to trash.');
    }

    /**
     * Pieces staff already put back in stock for this order, keyed
     * "productId:variantId" (variant 0 = none).
     *
     * @return array<string, int>
     */
    public function returnedQuantities(): array
    {
        return StockMovement::query()
            ->where('type', 'return')
            ->where('reference_type', self::class)
            ->where('reference_id', $this->getKey())
            ->get(['product_id', 'product_variant_id', 'quantity'])
            ->groupBy(fn (StockMovement $movement): string => $movement->product_id.':'.($movement->product_variant_id ?? 0))
            ->map(fn ($group): int => (int) $group->sum(fn (StockMovement $movement): int => abs((int) $movement->quantity)))
            ->all();
    }

    /**
     * The grand total the customer owes for this order, delivery included
     * (products − discount + VAT + shipping). If the order carries no shipping
     * fee of its own, the zone delivery charge for the customer's address is
     * added on top so the parcel always pays for delivery (owner rule).
     */
    public function courierInvoiceTotal(): float
    {
        $this->loadMissing('customer');

        $total = (float) $this->total_amount;

        if ((float) $this->shipping_fee <= 0 && $this->company) {
            $total += (float) app(ShippingFeeService::class)
                ->feeFor($this->deliveryAddress(), $this->company)['fee'];
        }

        return round(max($total, 0), 2);
    }

    /**
     * The order's weight in kg (quantity x each line's variation or product weight), or null when no line has a
     * weight. Shown on the order and the invoice, and sent to couriers that take a weight.
     */
    public function totalWeightKg(): ?float
    {
        $this->loadMissing(['items.product', 'items.productVariant']);

        if (! $this->items->contains(fn (OrderItem $item): bool => $item->unitWeightKg() !== null)) {
            return null;
        }

        return round($this->items->sum(fn (OrderItem $item): float => (int) $item->quantity * ($item->unitWeightKg() ?? 0.0)), 3);
    }

    /** The weight sent to a courier: the order's own weight, or 0.5 kg (the old fixed value) when no product has one. */
    public function courierWeightKg(): float
    {
        $weight = $this->totalWeightKg();

        return $weight !== null && $weight > 0 ? max(round($weight, 2), 0.1) : 0.5;
    }

    /**
     * What a courier should collect on delivery: the grand total minus the
     * advance / payments already received, so a customer who paid ৳200 up
     * front on a ৳560 order is asked for ৳360, and a fully paid order for
     * nothing (owner decision 2026-10-23; it had been the full grand total
     * since 2026-10, which made the courier collect the advance twice).
     */
    public function courierCodAmount(): float
    {
        // An instant rider or an office pickup never collects on delivery: the customer pays the rider or the counter.
        if (! $this->usesCourier()) {
            return 0.0;
        }

        // Zero condition: the buyer paid the reseller, so no delivery charge is added for them to pay.
        $invoice = $this->reseller_zero_condition ? (float) $this->total_amount : $this->courierInvoiceTotal();

        return round(max($invoice - (float) $this->paid_amount, 0), 2);
    }

    /**
     * Why this order cannot be booked with a courier, or null when it can.
     *
     * "Already booked" means a courier booking that is still live — not the
     * Delivery status field, which can say Booked / In transit without any
     * booking (set on the Create order form, or by moving the order to
     * Shipping through Change status). Such an order used to be reported as
     * already booked and could never be booked. When the latest booking was
     * cancelled or failed, a new one can be made.
     */
    public function courierBookingBlocker(): ?string
    {
        if (! $this->usesCourier()) {
            return __('This order is delivered by :method, so no courier is needed.', ['method' => mb_strtolower($this->deliveryMethodLabel())]);
        }

        if ($this->reseller_own_courier) {
            return __('The reseller ships this order with their own courier.');
        }

        if (in_array($this->status, [self::STATUS_CANCELLED, self::STATUS_RETURNED, self::STATUS_REFUNDED], true)) {
            return __('The order is :status.', ['status' => __(self::STATUSES[$this->status] ?? $this->status)]);
        }

        // Zero condition: nothing is collected on delivery, so the advance must be verified first.
        if ($this->reseller_zero_condition && app(ResellerOwnCourierService::class)->paymentState($this->loadMissing('resellerAdvancePayments')) !== 'verified') {
            return __('The reseller\'s advance payment must be verified before this order is booked.');
        }

        if (in_array($this->delivery_status, [
            CourierBooking::STATUS_DELIVERED,
            CourierBooking::STATUS_PARTIAL_DELIVERED,
            CourierBooking::STATUS_RETURNED,
        ], true)) {
            return __('The order is :status.', ['status' => __(self::DELIVERY_STATUSES[$this->delivery_status])]);
        }

        // The orders list eager-loads latestCourierBooking.
        $liveBooking = $this->latestCourierBooking;

        if ($liveBooking && ! in_array($liveBooking->status, [CourierBooking::STATUS_CANCELLED, CourierBooking::STATUS_FAILED], true)) {
            return __('Already booked (tracking ID :tracking).', ['tracking' => $liveBooking->tracking_id ?: '—']);
        }

        return null;
    }

    public function workflowStage(): string
    {
        if (in_array($this->status, [self::STATUS_CANCELLED, self::STATUS_RETURNED, self::STATUS_REFUNDED], true)) {
            return $this->status;
        }

        if (in_array($this->delivery_status, self::SHIPPING_DELIVERY_STATUSES, true)) {
            return self::STAGE_SHIPPING;
        }

        return $this->status;
    }

    /**
     * Orders whose workflowStage() is $stage, as SQL. Mirrors workflowStage():
     * a closed order keeps its status, an open one with a live courier parcel
     * is Shipping, anything else is its status.
     *
     * @param  Builder<Order>  $query
     * @return Builder<Order>
     */
    public function scopeInWorkflowStage(Builder $query, string $stage): Builder
    {
        $closed = [self::STATUS_CANCELLED, self::STATUS_RETURNED, self::STATUS_REFUNDED];

        if (in_array($stage, $closed, true)) {
            return $query->where('status', $stage);
        }

        if ($stage === self::STAGE_SHIPPING) {
            return $query->whereNotIn('status', $closed)
                ->whereIn('delivery_status', self::SHIPPING_DELIVERY_STATUSES);
        }

        return $query->where('status', $stage)
            ->where(fn (Builder $q): Builder => $q->whereNull('delivery_status')
                ->orWhereNotIn('delivery_status', self::SHIPPING_DELIVERY_STATUSES));
    }

    /** @return list<string> */
    public function allowedWorkflowStages(): array
    {
        return self::WORKFLOW_TRANSITIONS[$this->workflowStage()] ?? [];
    }

    public function allowedWorkflowStageOptions(): array
    {
        return collect($this->allowedWorkflowStages())
            ->mapWithKeys(fn (string $stage): array => [$stage => self::WORKFLOW_STAGES[$stage]])
            ->all();
    }

    /**
     * Where an open order stands in the flow: 1 Confirmed, 2 Processing, 3 Shipping (a live courier parcel),
     * or null for a draft and for anything finished. Mirrors workflowStage() for the open stages.
     */
    public static function openStageRank(?string $status, ?string $deliveryStatus): ?int
    {
        if (! in_array($status, [self::STATUS_CONFIRMED, self::STATUS_PROCESSING], true)) {
            return null;
        }

        if (in_array($deliveryStatus, self::SHIPPING_DELIVERY_STATUSES, true)) {
            return self::OPEN_STAGE_ORDER[self::STAGE_SHIPPING];
        }

        return self::OPEN_STAGE_ORDER[$status];
    }

    /**
     * The earlier open stages this order may go back to (a Processing order back to Confirmed, a Shipping
     * one back to Processing or Confirmed). Empty for an order that is not in an open stage.
     *
     * @return list<string>
     */
    public function stepBackWorkflowStages(): array
    {
        $rank = self::openStageRank($this->status, $this->delivery_status);

        if ($rank === null) {
            return [];
        }

        return array_values(array_filter(
            $this->allowedWorkflowStages(),
            fn (string $stage): bool => (self::OPEN_STAGE_ORDER[$stage] ?? PHP_INT_MAX) < $rank,
        ));
    }

    /**
     * The stages the order may move on to: allowedWorkflowStages() without the ones that go back.
     * The parcel scan station uses this, so a scan never undoes a stage by accident.
     *
     * @return list<string>
     */
    public function allowedForwardWorkflowStages(): array
    {
        return array_values(array_diff($this->allowedWorkflowStages(), $this->stepBackWorkflowStages()));
    }

    /**
     * The Change status choices. An order that can go back gets two groups, "Go back to" and "Move forward to",
     * so a click on the wrong line cannot undo a stage unnoticed; any other order gets the plain list.
     *
     * @return array<string, string|array<string, string>>
     */
    public function groupedWorkflowStageOptions(): array
    {
        $back = $this->stepBackWorkflowStages();

        if ($back === []) {
            return collect($this->allowedWorkflowStageOptions())->map(fn (string $label): string => __($label))->all();
        }

        $labelled = fn (array $stages): array => collect($stages)
            ->mapWithKeys(fn (string $stage): array => [$stage => __(self::WORKFLOW_STAGES[$stage])])
            ->all();

        return [
            __('Go back to') => $labelled($back),
            __('Move forward to') => $labelled($this->allowedForwardWorkflowStages()),
        ];
    }

    public function clearStatusTransitionContext(): void
    {
        $this->statusTransitionStage = null;
        $this->statusTransitionReason = null;
        $this->statusTransitionSource = 'direct';
        $this->statusTransitionActorId = null;
    }
}
