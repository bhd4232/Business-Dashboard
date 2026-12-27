<?php

namespace App\Services;

use App\Models\Company;
use App\Models\CourierBooking;
use App\Models\CourierProvider;
use App\Models\CourierReturn;
use App\Models\CourierStatusLog;
use App\Models\Order;
use App\Support\MoneyFormatter;
use Closure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class CourierService
{
    public function manualProvider(?Company $company = null): CourierProvider
    {
        $company ??= app(CompanyContext::class)->company();
        $company ??= Company::defaultCompany();

        if (! $company) {
            throw ValidationException::withMessages([
                'company' => __('A company is required before creating a courier booking.'),
            ]);
        }

        return CourierProvider::query()->firstOrCreate(
            [
                'company_id' => $company->getKey(),
                'slug' => 'manual',
            ],
            [
                'name' => 'Manual Courier',
                'driver' => CourierProvider::DRIVER_MANUAL,
                'credentials' => [],
                'settings' => [],
                'is_active' => true,
            ],
        );
    }

    /**
     * The line under the COD field of every booking popup: grand total minus
     * the advance already received, so staff see why the courier is asked to
     * collect less than the invoice total.
     */
    public function codHelperText(Order $order): string
    {
        $currency = $order->company?->currency ?: 'BDT';

        return __('Grand total :total − advance paid :paid = :due. This is what the courier collects from the customer.', [
            'total' => MoneyFormatter::currency($order->courierInvoiceTotal(), $currency),
            'paid' => MoneyFormatter::currency((float) $order->paid_amount, $currency),
            'due' => MoneyFormatter::currency($order->courierCodAmount(), $currency),
        ]);
    }

    /**
     * Whether the amount the courier was asked to collect no longer matches what the order needs (owner request
     * 2026-11-01): pieces were added to the order after the booking, a payment came in, a discount was given. The
     * courier collects the amount it was booked with, so the parcel would reach the customer with the old figure.
     *
     * Null while the booking still agrees with the order, when there is no booking the courier still has to act on
     * (cancelled, failed, delivered, returned), and for a reseller's own courier, which is not ours to book.
     *
     * @return array{booking: CourierBooking, booked: float, needed: float, difference: float, automatic: bool}|null
     */
    public function codMismatch(Order $order): ?array
    {
        if ($order->reseller_own_courier || ! in_array($order->status, Order::ACCOUNTED_STATUSES, true)) {
            return null;
        }

        $booking = $order->latestCourierBooking;

        if (! $booking || ! in_array($booking->status, CourierBooking::ACTIVE_STATUSES, true)) {
            return null;
        }

        $booked = round((float) $booking->cod_amount, 2);
        $needed = $order->courierCodAmount();

        if (abs($booked - $needed) < 0.01) {
            return null;
        }

        return [
            'booking' => $booking,
            'booked' => $booked,
            'needed' => $needed,
            'difference' => round($needed - $booked, 2),
            'automatic' => $this->changesCodByItself($booking),
        ];
    }

    /**
     * True when the app itself can change the amount a booking collects: our own manual delivery. The courier
     * companies (Steadfast, Pathao, RedX, eCourier) take the amount when the parcel is booked and their APIs we use
     * offer no call to change it afterwards, so for them staff change it with the courier and then confirm here.
     */
    public function changesCodByItself(CourierBooking $booking): bool
    {
        return $booking->provider?->driver === CourierProvider::DRIVER_MANUAL;
    }

    /**
     * Staff say how many cartons a booked parcel went in (bulk booking books one; a parcel may be split later). The
     * stickers and the invoice slip follow. The courier is not told: its API has no call for it.
     */
    public function changeLotCount(CourierBooking $booking, int $lots): CourierBooking
    {
        $lots = max(1, min($lots, 100));
        $from = $booking->lotCount();

        if ($from !== $lots) {
            $booking->forceFill(['lot_count' => $lots])->save();
            $this->logStatus($booking, $booking->status, $booking->status, "Number of lots changed from {$from} to {$lots}.");
        }

        return $booking;
    }

    /**
     * Writes down the amount the courier collects now: the booking's COD, its margin figures and one line in the
     * booking's history and the order's activity. It does not call the courier: either the booking is our own manual
     * delivery, or staff have just told the courier the new amount.
     */
    public function recordCodChange(CourierBooking $booking, float $amount, ?string $note = null): CourierBooking
    {
        $amount = round(max($amount, 0), 2);
        $from = round((float) $booking->cod_amount, 2);

        if ($from === $amount) {
            return $booking;
        }

        $booking->loadMissing(['order.company', 'provider']);
        $booking->forceFill(['cod_amount' => $amount])->save();

        if ($booking->order && $booking->provider) {
            $this->applyMargin($booking, $booking->order, $booking->provider);
        }

        $currency = $booking->order?->company?->currency ?: 'BDT';
        // Written in English like every other booking history line, whoever's language the screen is in.
        $this->logStatus($booking, $booking->status, $booking->status, $note ?: sprintf(
            'Amount to collect changed from %s to %s.',
            MoneyFormatter::currency($from, $currency),
            MoneyFormatter::currency($amount, $currency),
        ));

        if ($booking->order) {
            app(AuditLogService::class)->record(
                'courier_cod_changed',
                $booking->order,
                ['cod_amount' => $from],
                ['cod_amount' => $amount, 'tracking_id' => $booking->tracking_id],
            );
        }

        return $booking->refresh();
    }

    /**
     * Default state for the "Book courier" / "Book Steadfast" popups
     * (ViewOrder + OrdersTable). Applied via `->fillForm()` rather than
     * per-field `->default()` because Filament skips a component's default
     * whenever a `->fillForm()` payload is present but omits that field, and
     * so the recipient + COD prefill lives in exactly one place.
     *
     * Every field a form relies on a default for must be listed here for its
     * shape — `manual` = ViewOrder's "Book courier", `steadfast` = ViewOrder's
     * "Book Steadfast", `unified` = OrdersTable's row "Book courier".
     *
     * @return array<string, mixed>
     */
    public function bookingFormDefaults(Order $order, string $shape = 'unified'): array
    {
        $order->loadMissing('customer');

        $common = [
            'recipient_name' => $order->customer_name ?: $order->customer?->name,
            'recipient_phone' => $order->customer?->phone,
            'recipient_address' => $order->deliveryAddress(),
            'cod_amount' => $order->courierCodAmount(),
            'note' => $this->courierNote($order),
        ];

        return match ($shape) {
            'manual' => [...$common, 'total_lot' => 1],
            'steadfast' => [
                ...$common,
                'recipient_email' => $order->customer?->email,
                'total_lot' => 1,
                'delivery_type' => 0,
            ],
            default => [
                ...$common,
                'courier_provider_id' => $order->courier_provider_id
                    ?? CourierProvider::defaultForCompany($order->company_id)?->getKey(),
                'sf_recipient_email' => $order->customer?->email,
                'total_lot' => 1,
                'sf_delivery_type' => 0,
                'ph_delivery_type' => 48,
                'ph_item_weight' => $order->courierWeightKg(),
                'rx_parcel_weight' => (int) round($order->courierWeightKg() * 1000),
            ],
        };
    }

    /**
     * An instant-delivery or pickup order is never booked with a courier (owner request 2026-11-06). A draft order
     * is confirmed by its booking (owner request 2026-11-13), so one that could not be confirmed (not enough stock)
     * is refused here, before anything is sent to the courier.
     */
    protected function assertUsesCourier(Order $order): void
    {
        if (! $order->usesCourier()) {
            throw ValidationException::withMessages(['order' => $order->courierBookingBlocker()]);
        }

        app(OrderStatusWorkflowService::class)->assertCanConfirm($order);
    }

    public function createManualBooking(Order $order, array $data = []): CourierBooking
    {
        $order->loadMissing('customer', 'company');
        $this->assertUsesCourier($order);
        app(CustomerRiskService::class)->assertNotBlacklisted($order);

        if (! $order->company_id) {
            throw ValidationException::withMessages([
                'order' => __('The order must belong to a company before booking courier.'),
            ]);
        }

        $provider = filled($data['courier_provider_id'] ?? null)
            ? CourierProvider::query()->whereKey($data['courier_provider_id'])->firstOrFail()
            : $this->manualProvider($order->company);

        if ($provider->driver !== CourierProvider::DRIVER_MANUAL) {
            throw ValidationException::withMessages([
                'provider' => __('Please select a custom/manual courier provider.'),
            ]);
        }

        if ((int) $provider->company_id !== (int) $order->company_id) {
            throw ValidationException::withMessages([
                'provider' => __('The courier provider must belong to the same company as the order.'),
            ]);
        }

        $status = filled($data['tracking_id'] ?? null) || filled($data['parcel_id'] ?? null)
            ? CourierBooking::STATUS_BOOKED
            : CourierBooking::STATUS_BOOKING_PENDING;

        $booking = CourierBooking::query()->create([
            'lot_count' => max(1, (int) ($data['total_lot'] ?? 1)),
            'company_id' => $order->company_id,
            'courier_provider_id' => $provider->getKey(),
            'order_id' => $order->getKey(),
            'tracking_id' => filled($data['tracking_id'] ?? null) ? $data['tracking_id'] : $this->manualTrackingId($order),
            'provider_reference' => filled($data['parcel_id'] ?? null) ? $data['parcel_id'] : null,
            'tracking_link' => filled($data['tracking_link'] ?? null) ? $data['tracking_link'] : null,
            'recipient_name' => $data['recipient_name'] ?? $order->customer_name ?? $order->customer?->name ?? 'Customer',
            'recipient_phone' => $data['recipient_phone'] ?? $order->customer?->phone,
            'recipient_address' => $data['recipient_address'] ?? $order->deliveryAddress(),
            'cod_amount' => $data['cod_amount'] ?? $order->courierCodAmount(),
            'status' => $status,
            'booked_at' => now(),
            'note' => $this->courierNote($order, $data['note'] ?? null),
        ]);

        $this->logStatus($booking, null, $status, $data['note'] ?? 'Manual courier booking created.');
        $this->syncOrderDeliveryStatus($order, $status, $data['note'] ?? 'Manual courier booking created.');
        $this->applyMargin($booking, $order, $provider);

        return $booking;
    }

    /**
     * Staff entered the parcel at the courier's own site/app and now record it here (owner request 2026-11-10):
     * the courier's Parcel ID, Tracking ID and tracking link are saved on the order's manual booking. With no
     * booking yet one is created; a booking made through a courier API (Steadfast...) is never overwritten.
     * Blank fields leave the saved value alone only when nothing at all was typed (then nothing is created).
     *
     * @param  array{courier_provider_id?: mixed, parcel_id?: ?string, tracking_id?: ?string, tracking_link?: ?string}  $data
     */
    public function recordManualParcel(Order $order, array $data): ?CourierBooking
    {
        $order->loadMissing('latestCourierBooking.provider');
        $booking = $order->latestCourierBooking;

        if ($booking && $booking->provider?->driver !== CourierProvider::DRIVER_MANUAL) {
            return null;
        }

        $parcel = trim((string) ($data['parcel_id'] ?? ''));
        $tracking = trim((string) ($data['tracking_id'] ?? ''));
        $link = trim((string) ($data['tracking_link'] ?? ''));

        if (! $booking) {
            if ($parcel === '' && $tracking === '' && $link === '') {
                return null;
            }

            return $this->createManualBooking($order, [
                'courier_provider_id' => $data['courier_provider_id'] ?? null,
                'parcel_id' => $parcel,
                'tracking_id' => $tracking,
                'tracking_link' => $link,
                'note' => 'Parcel entered by hand at the courier and recorded on the order.',
            ]);
        }

        $changes = [
            'provider_reference' => $parcel !== '' ? $parcel : null,
            'tracking_link' => $link !== '' ? $link : null,
        ];

        if ($tracking !== '') {
            $changes['tracking_id'] = $tracking;
        }

        if (filled($data['courier_provider_id'] ?? null)) {
            $chosen = CourierProvider::query()
                ->whereKey($data['courier_provider_id'])
                ->where('company_id', $order->company_id)
                ->where('driver', CourierProvider::DRIVER_MANUAL)
                ->first();

            if ($chosen) {
                $changes['courier_provider_id'] = $chosen->getKey();
            }
        }

        $booking->fill($changes);

        if (! $booking->isDirty()) {
            return $booking;
        }

        $from = $booking->status;

        if ($booking->status === CourierBooking::STATUS_BOOKING_PENDING && ($parcel !== '' || $tracking !== '')) {
            $booking->status = CourierBooking::STATUS_BOOKED;
        }

        $booking->save();

        if ($from !== $booking->status) {
            $this->logStatus($booking, $from, $booking->status, 'Parcel details recorded by hand.');
            $this->syncOrderDeliveryStatus($order, $booking->status, 'Parcel details recorded by hand.');
        }

        return $booking->refresh();
    }

    public function createSteadfastBooking(Order $order, CourierProvider $provider, array $data = []): CourierBooking
    {
        $order->loadMissing(['customer', 'items.product', 'company']);
        $this->assertUsesCourier($order);
        app(CustomerRiskService::class)->assertNotBlacklisted($order);

        if ($provider->driver !== CourierProvider::DRIVER_STEADFAST) {
            throw ValidationException::withMessages([
                'provider' => __('Please select a Steadfast courier provider.'),
            ]);
        }

        if ((int) $provider->company_id !== (int) $order->company_id) {
            throw ValidationException::withMessages([
                'provider' => __('The courier provider must belong to the same company as the order.'),
            ]);
        }

        $payload = $this->steadfastPayload($order, $data);
        $response = $this->callCourier('Steadfast', fn (): array => app(SteadfastCourierClient::class)->createOrder($provider, $payload));
        $consignment = $response['consignment'] ?? [];

        if (($response['status'] ?? null) !== 200 || blank($consignment['tracking_code'] ?? null)) {
            throw ValidationException::withMessages([
                'steadfast' => $this->refusalReason($response) ?? __('Steadfast order creation failed.'),
            ]);
        }

        $status = $this->normalizeSteadfastStatus((string) ($consignment['status'] ?? 'in_review')) ?? CourierBooking::STATUS_BOOKING_PENDING;
        $booking = CourierBooking::query()->create([
            'lot_count' => max(1, (int) ($data['total_lot'] ?? 1)),
            'company_id' => $order->company_id,
            'courier_provider_id' => $provider->getKey(),
            'order_id' => $order->getKey(),
            'tracking_id' => $consignment['tracking_code'],
            'tracking_link' => $this->trackingLinkFrom($response),
            'provider_reference' => (string) ($consignment['consignment_id'] ?? ''),
            'recipient_name' => $consignment['recipient_name'] ?? $payload['recipient_name'],
            'recipient_phone' => $consignment['recipient_phone'] ?? $payload['recipient_phone'],
            'recipient_address' => $consignment['recipient_address'] ?? $payload['recipient_address'],
            'cod_amount' => $consignment['cod_amount'] ?? $payload['cod_amount'],
            'status' => $status,
            'booked_at' => now(),
            'note' => $payload['note'] ?? null,
        ]);

        $this->logStatus($booking, null, $status, $response['message'] ?? 'Steadfast consignment created.');
        $this->syncOrderDeliveryStatus($order, $status, $response['message'] ?? 'Steadfast consignment created.');
        $this->applyMargin($booking, $order, $provider);

        return $booking;
    }

    public function syncSteadfastStatus(CourierBooking $booking): CourierBooking
    {
        $booking->loadMissing('provider', 'order');

        if ($booking->provider?->driver !== CourierProvider::DRIVER_STEADFAST) {
            throw ValidationException::withMessages([
                'provider' => __('Only Steadfast bookings can be synced with Steadfast.'),
            ]);
        }

        $response = $this->callCourier('Steadfast', fn (): array => filled($booking->tracking_id)
            ? app(SteadfastCourierClient::class)->statusByTrackingCode($booking->provider, $booking->tracking_id)
            : app(SteadfastCourierClient::class)->statusByInvoice($booking->provider, $booking->order->order_number));

        if (($response['status'] ?? null) !== 200 || blank($response['delivery_status'] ?? null)) {
            throw ValidationException::withMessages([
                'steadfast' => __('Unable to sync Steadfast delivery status.'),
            ]);
        }

        $this->rememberTrackingLink($booking, $response);

        $status = $this->normalizeSteadfastStatus((string) $response['delivery_status']);

        // "unknown" means Steadfast itself can't say — keep what we have.
        if ($status === null) {
            return $booking;
        }

        return $this->updateStatus(
            $booking,
            $status,
            'Synced from Steadfast: '.$response['delivery_status'],
            providerStatus: (string) $response['delivery_status'],
        );
    }

    /**
     * The public tracking page a courier's API handed back, if its answer has one: any web address under a key that names
     * a tracking link/url, or any Steadfast /tl/ address. Null when the answer holds none (never a guessed address).
     */
    public function trackingLinkFrom(array $response): ?string
    {
        $found = null;

        array_walk_recursive($response, function ($value, $key) use (&$found): void {
            if ($found !== null || ! is_string($value) || ! preg_match('#^https?://\S{8,490}$#i', $value)) {
                return;
            }

            if (preg_match('/track.*(link|url)|(link|url).*track/i', (string) $key) || preg_match('#^https?://[^/]*(steadfast\.com\.bd|packzy\.com)/tl/#i', $value)) {
                $found = $value;
            }
        });

        return $found;
    }

    protected function rememberTrackingLink(CourierBooking $booking, array $response): void
    {
        $link = $this->trackingLinkFrom($response);

        if ($link !== null && $link !== $booking->tracking_link) {
            $booking->forceFill(['tracking_link' => $link])->save();
        }
    }

    public function createPathaoBooking(Order $order, CourierProvider $provider, array $data = []): CourierBooking
    {
        $order->loadMissing(['customer', 'items.product', 'company']);
        $this->assertUsesCourier($order);
        app(CustomerRiskService::class)->assertNotBlacklisted($order);
        $this->assertProviderUsable($order, $provider, CourierProvider::DRIVER_PATHAO, 'Pathao');

        $payload = array_filter([
            'store_id' => (int) ($data['store_id'] ?? ($provider->settings['default_store_id'] ?? 0)),
            'merchant_order_id' => $order->order_number,
            'recipient_name' => $data['recipient_name'] ?? $order->customer_name ?? $order->customer?->name,
            'recipient_phone' => $data['recipient_phone'] ?? $order->customer?->phone,
            'recipient_address' => $data['recipient_address'] ?? $order->deliveryAddress(),
            'recipient_city' => isset($data['recipient_city']) ? (int) $data['recipient_city'] : null,
            'recipient_zone' => isset($data['recipient_zone']) ? (int) $data['recipient_zone'] : null,
            'recipient_area' => isset($data['recipient_area']) ? (int) $data['recipient_area'] : null,
            'delivery_type' => (int) ($data['delivery_type'] ?? 48),
            'item_type' => (int) ($data['item_type'] ?? 2),
            'item_quantity' => (int) ($data['item_quantity'] ?? max(1, (int) $order->items->sum('quantity'))),
            'item_weight' => (float) ($data['item_weight'] ?? $order->courierWeightKg()),
            'amount_to_collect' => (float) ($data['cod_amount'] ?? $order->courierCodAmount()),
            'item_description' => $data['item_description'] ?? $this->itemDescription($order),
            'special_instruction' => $this->courierNote($order, $data['note'] ?? null),
        ], fn ($value): bool => $value !== null && $value !== '');

        $response = $this->callCourier('Pathao', fn (): array => app(PathaoCourierClient::class)->createOrder($provider, $payload));
        $consignment = $response['data'] ?? [];

        if (blank($consignment['consignment_id'] ?? null)) {
            throw ValidationException::withMessages([
                'pathao' => $response['message'] ?? __('Pathao order creation failed.'),
            ]);
        }

        $status = $this->normalizePathaoStatus((string) ($consignment['order_status'] ?? 'Pending'));

        return $this->storeBooking($order, $provider, [
            'lot_count' => max(1, (int) ($data['total_lot'] ?? 1)),
            'tracking_id' => (string) $consignment['consignment_id'],
            'provider_reference' => (string) $consignment['consignment_id'],
            'recipient_name' => $payload['recipient_name'] ?? 'Customer',
            'recipient_phone' => $payload['recipient_phone'] ?? null,
            'recipient_address' => $payload['recipient_address'] ?? null,
            'cod_amount' => $payload['amount_to_collect'],
            // Pathao answers a new order with the delivery fee it will charge for it.
            'courier_charge' => is_numeric($consignment['delivery_fee'] ?? null) ? round((float) $consignment['delivery_fee'], 2) : null,
            'note' => $payload['special_instruction'] ?? null,
        ], $status, $response['message'] ?? 'Pathao consignment created.');
    }

    public function syncPathaoStatus(CourierBooking $booking): CourierBooking
    {
        $booking->loadMissing('provider', 'order');

        if ($booking->provider?->driver !== CourierProvider::DRIVER_PATHAO) {
            throw ValidationException::withMessages([
                'provider' => __('Only Pathao bookings can be synced with Pathao.'),
            ]);
        }

        $response = $this->callCourier('Pathao', fn (): array => app(PathaoCourierClient::class)->orderInfo($booking->provider, (string) $booking->tracking_id));
        $orderStatus = $response['data']['order_status'] ?? null;

        if (blank($orderStatus)) {
            throw ValidationException::withMessages([
                'pathao' => __('Unable to sync Pathao delivery status.'),
            ]);
        }

        return $this->updateStatus(
            $booking,
            $this->normalizePathaoStatus((string) $orderStatus),
            'Synced from Pathao: '.$orderStatus,
            providerStatus: (string) $orderStatus,
        );
    }

    public function normalizePathaoStatus(string $status): string
    {
        $status = str($status)->lower()->toString();

        return match (true) {
            str_contains($status, 'partial') => CourierBooking::STATUS_PARTIAL_DELIVERED,
            str_contains($status, 'delivered') => CourierBooking::STATUS_DELIVERED,
            str_contains($status, 'return') => CourierBooking::STATUS_RETURNED,
            str_contains($status, 'cancel') => CourierBooking::STATUS_CANCELLED,
            str_contains($status, 'picked') => CourierBooking::STATUS_PICKED_UP,
            str_contains($status, 'transit'), str_contains($status, 'hub') => CourierBooking::STATUS_IN_TRANSIT,
            str_contains($status, 'pending') && ! str_contains($status, 'pickup') => CourierBooking::STATUS_BOOKING_PENDING,
            default => CourierBooking::STATUS_BOOKED,
        };
    }

    public function createRedxBooking(Order $order, CourierProvider $provider, array $data = []): CourierBooking
    {
        $order->loadMissing(['customer', 'items.product', 'company']);
        $this->assertUsesCourier($order);
        app(CustomerRiskService::class)->assertNotBlacklisted($order);
        $this->assertProviderUsable($order, $provider, CourierProvider::DRIVER_REDX, 'RedX');

        $payload = array_filter([
            'customer_name' => $data['recipient_name'] ?? $order->customer_name ?? $order->customer?->name,
            'customer_phone' => $data['recipient_phone'] ?? $order->customer?->phone,
            'customer_address' => $data['recipient_address'] ?? $order->deliveryAddress(),
            'delivery_area' => $data['delivery_area'] ?? null,
            'delivery_area_id' => isset($data['delivery_area_id']) ? (int) $data['delivery_area_id'] : null,
            'merchant_invoice_id' => $order->order_number,
            'cash_collection_amount' => (string) (float) ($data['cod_amount'] ?? $order->courierCodAmount()),
            'parcel_weight' => (int) ($data['parcel_weight'] ?? round($order->courierWeightKg() * 1000)),
            'instruction' => $this->courierNote($order, $data['note'] ?? null),
            'value' => (string) (float) ($order->total_amount ?? 0),
        ], fn ($value): bool => $value !== null && $value !== '');

        $response = $this->callCourier('RedX', fn (): array => app(RedxCourierClient::class)->createParcel($provider, $payload));
        $trackingId = $response['tracking_id'] ?? null;

        if (blank($trackingId)) {
            throw ValidationException::withMessages([
                'redx' => $response['message'] ?? __('RedX parcel creation failed.'),
            ]);
        }

        return $this->storeBooking($order, $provider, [
            'lot_count' => max(1, (int) ($data['total_lot'] ?? 1)),
            'tracking_id' => (string) $trackingId,
            'provider_reference' => (string) $trackingId,
            'recipient_name' => $payload['customer_name'] ?? 'Customer',
            'recipient_phone' => $payload['customer_phone'] ?? null,
            'recipient_address' => $payload['customer_address'] ?? null,
            'cod_amount' => (float) $payload['cash_collection_amount'],
            'note' => $payload['instruction'] ?? null,
        ], CourierBooking::STATUS_BOOKED, 'RedX parcel created.');
    }

    public function syncRedxStatus(CourierBooking $booking): CourierBooking
    {
        $booking->loadMissing('provider', 'order');

        if ($booking->provider?->driver !== CourierProvider::DRIVER_REDX) {
            throw ValidationException::withMessages([
                'provider' => __('Only RedX bookings can be synced with RedX.'),
            ]);
        }

        $response = $this->callCourier('RedX', fn (): array => app(RedxCourierClient::class)->parcelInfo($booking->provider, (string) $booking->tracking_id));
        $status = $response['parcel']['status'] ?? null;

        if (blank($status)) {
            throw ValidationException::withMessages([
                'redx' => __('Unable to sync RedX delivery status.'),
            ]);
        }

        return $this->updateStatus(
            $booking,
            $this->normalizeRedxStatus((string) $status),
            'Synced from RedX: '.$status,
            providerStatus: (string) $status,
        );
    }

    public function normalizeRedxStatus(string $status): string
    {
        $status = str($status)->lower()->replace('_', '-')->toString();

        return match (true) {
            str_contains($status, 'partial') => CourierBooking::STATUS_PARTIAL_DELIVERED,
            str_contains($status, 'delivered') => CourierBooking::STATUS_DELIVERED,
            str_contains($status, 'return') => CourierBooking::STATUS_RETURNED,
            str_contains($status, 'cancel') => CourierBooking::STATUS_CANCELLED,
            str_contains($status, 'picked') => CourierBooking::STATUS_PICKED_UP,
            str_contains($status, 'sorting'), str_contains($status, 'transit'),
            str_contains($status, 'delivery-in-progress'), str_contains($status, 'hold') => CourierBooking::STATUS_IN_TRANSIT,
            str_contains($status, 'pickup-pending') => CourierBooking::STATUS_BOOKING_PENDING,
            default => CourierBooking::STATUS_BOOKED,
        };
    }

    public function createECourierBooking(Order $order, CourierProvider $provider, array $data = []): CourierBooking
    {
        $order->loadMissing(['customer', 'items.product', 'company']);
        $this->assertUsesCourier($order);
        app(CustomerRiskService::class)->assertNotBlacklisted($order);
        $this->assertProviderUsable($order, $provider, CourierProvider::DRIVER_ECOURIER, 'E-Courier');

        $payload = array_filter([
            'recipient_name' => $data['recipient_name'] ?? $order->customer_name ?? $order->customer?->name,
            'recipient_mobile' => $data['recipient_phone'] ?? $order->customer?->phone,
            'recipient_city' => $data['recipient_city'] ?? null,
            'recipient_thana' => $data['recipient_thana'] ?? null,
            'recipient_zip' => $data['recipient_zip'] ?? null,
            'recipient_area' => $data['recipient_area'] ?? null,
            'recipient_address' => $data['recipient_address'] ?? $order->deliveryAddress(),
            'package_code' => $data['package_code'] ?? ($provider->settings['default_package_code'] ?? null),
            'product_price' => (string) (float) ($data['cod_amount'] ?? $order->courierCodAmount()),
            'payment_method' => $data['payment_method'] ?? 'COD',
            'number_of_item' => (int) ($data['item_quantity'] ?? max(1, (int) $order->items->sum('quantity'))),
            'product_id' => $order->order_number,
            'comments' => $this->courierNote($order, $data['note'] ?? $this->itemDescription($order)),
        ], fn ($value): bool => $value !== null && $value !== '');

        $response = $this->callCourier('E-Courier', fn (): array => app(ECourierClient::class)->placeOrder($provider, $payload));
        $trackingId = $response['ID'] ?? $response['id'] ?? null;

        if (($response['success'] ?? true) === false || blank($trackingId)) {
            throw ValidationException::withMessages([
                'ecourier' => $response['message'] ?? __('E-Courier order placement failed.'),
            ]);
        }

        return $this->storeBooking($order, $provider, [
            'lot_count' => max(1, (int) ($data['total_lot'] ?? 1)),
            'tracking_id' => (string) $trackingId,
            'provider_reference' => (string) $trackingId,
            'recipient_name' => $payload['recipient_name'] ?? 'Customer',
            'recipient_phone' => $payload['recipient_mobile'] ?? null,
            'recipient_address' => $payload['recipient_address'] ?? null,
            'cod_amount' => (float) $payload['product_price'],
            'note' => $this->courierNote($order, $data['note'] ?? null),
        ], CourierBooking::STATUS_BOOKED, $response['message'] ?? 'E-Courier order placed.');
    }

    public function syncECourierStatus(CourierBooking $booking): CourierBooking
    {
        $booking->loadMissing('provider', 'order');

        if ($booking->provider?->driver !== CourierProvider::DRIVER_ECOURIER) {
            throw ValidationException::withMessages([
                'provider' => __('Only E-Courier bookings can be synced with E-Courier.'),
            ]);
        }

        $response = $this->callCourier('E-Courier', fn (): array => app(ECourierClient::class)->track($booking->provider, (string) $booking->tracking_id));
        $status = $response['status'] ?? data_get($response, 'query_data.status');

        if (is_array($status)) {
            $status = collect($status)->last()['status'] ?? null;
        }

        if (blank($status)) {
            throw ValidationException::withMessages([
                'ecourier' => __('Unable to sync E-Courier delivery status.'),
            ]);
        }

        return $this->updateStatus(
            $booking,
            $this->normalizeECourierStatus((string) $status),
            'Synced from E-Courier: '.$status,
            providerStatus: (string) $status,
        );
    }

    public function normalizeECourierStatus(string $status): string
    {
        $status = str($status)->lower()->toString();

        return match (true) {
            str_contains($status, 'partial') => CourierBooking::STATUS_PARTIAL_DELIVERED,
            str_contains($status, 'delivered') => CourierBooking::STATUS_DELIVERED,
            str_contains($status, 'return') => CourierBooking::STATUS_RETURNED,
            str_contains($status, 'cancel') => CourierBooking::STATUS_CANCELLED,
            str_contains($status, 'picked') => CourierBooking::STATUS_PICKED_UP,
            str_contains($status, 'transit'), str_contains($status, 'shipped') => CourierBooking::STATUS_IN_TRANSIT,
            default => CourierBooking::STATUS_BOOKED,
        };
    }

    /**
     * The courier clients ->throw() on an HTTP error, so a booking the
     * courier refuses (bad phone, wrong keys, duplicate invoice, ...) used
     * to surface as a raw exception: no readable message on the Book
     * courier popup, and a bulk booking stopped at that order. Turn it into
     * a validation error carrying the courier's own reason. Status syncs go
     * through here too.
     *
     * @param  Closure(): mixed  $call
     */
    /**
     * The courier's own words for why it said no. Steadfast answers a refused booking with HTTP 200 and the reason in
     * `errors` (a list per field) rather than in `message`, so the message alone was often empty: "Steadfast order
     * creation failed." with no reason (owner report 2026-12-12). Null when the answer holds no text at all.
     *
     * @param  array<string, mixed>  $response
     */
    protected function refusalReason(array $response): ?string
    {
        $reason = collect([$response['message'] ?? null, $response['errors'] ?? null, $response['error'] ?? null])
            ->flatten()
            ->filter(fn ($value): bool => is_string($value) && filled($value))
            ->unique()
            ->implode(' ');

        return $reason !== '' ? $reason : null;
    }

    protected function callCourier(string $courier, Closure $call): array
    {
        try {
            return (array) $call();
        } catch (RequestException $exception) {
            $body = $exception->response->json();
            $reason = collect(is_array($body) ? [$body['message'] ?? null, $body['errors'] ?? null, $body['error'] ?? null] : [])
                ->flatten()
                ->filter(fn ($value): bool => is_string($value) && filled($value))
                ->unique()
                ->implode(' ');

            throw ValidationException::withMessages([
                'courier' => __(':courier refused the booking: :reason', [
                    'courier' => $courier,
                    'reason' => $reason !== '' ? $reason : 'HTTP '.$exception->response->status(),
                ]),
            ]);
        } catch (ConnectionException) {
            throw ValidationException::withMessages([
                'courier' => __('Could not reach :courier. Check the internet connection and try again.', ['courier' => $courier]),
            ]);
        }
    }

    protected function assertProviderUsable(Order $order, CourierProvider $provider, string $driver, string $label): void
    {
        if ($provider->driver !== $driver) {
            throw ValidationException::withMessages([
                'provider' => __('Please select a :courier courier provider.', ['courier' => $label]),
            ]);
        }

        if ((int) $provider->company_id !== (int) $order->company_id) {
            throw ValidationException::withMessages([
                'provider' => __('The courier provider must belong to the same company as the order.'),
            ]);
        }
    }

    protected function storeBooking(Order $order, CourierProvider $provider, array $attributes, string $status, string $logNote): CourierBooking
    {
        $booking = CourierBooking::query()->create(array_merge([
            'company_id' => $order->company_id,
            'courier_provider_id' => $provider->getKey(),
            'order_id' => $order->getKey(),
            'status' => $status,
            'booked_at' => now(),
        ], $attributes));

        $this->logStatus($booking, null, $status, $logNote);
        $this->syncOrderDeliveryStatus($order, $status, $logNote);
        $this->applyMargin($booking, $order, $provider);

        return $booking;
    }

    /**
     * Records what we charge the customer for delivery versus what the
     * courier actually costs us, so bookings carry their own profit margin
     * instead of that only being visible inside the provider's settings.
     * Reads settings.delivery_fees / settings.delivery_costs (both keyed by
     * the same inside/outside/suburb zones as ShippingFeeService::ZONES)
     * plus settings.cod_charge_percent, all optional — bookings for
     * providers that haven't configured these simply keep null margin
     * fields rather than failing.
     */
    protected function applyMargin(CourierBooking $booking, Order $order, CourierProvider $provider): void
    {
        // The order's zone, else the one found in the delivery address (CourierCostService::zoneFor()).
        [$zone] = app(CourierCostService::class)->zoneFor($booking, $order);
        $settings = $provider->settings ?? [];

        $deliveryFee = data_get($settings, "delivery_fees.{$zone}");
        // The rate kept for this parcel stays (a later COD change must not re-price its delivery).
        $deliveryCost = (float) $booking->delivery_cost > 0 ? (float) $booking->delivery_cost : data_get($settings, "delivery_costs.{$zone}");
        $codPercent = data_get($settings, 'cod_charge_percent');

        if ($deliveryFee === null && $deliveryCost === null && $codPercent === null) {
            // No rates on the provider: a charge the courier itself reported still goes on the order.
            app(CourierCostService::class)->sync($booking);

            return;
        }

        $codAmount = (float) $booking->cod_amount;
        $codChargeAmount = $codPercent !== null ? round($codAmount * ((float) $codPercent / 100), 2) : null;
        $margin = $deliveryFee !== null
            ? round((float) $deliveryFee - (float) ($deliveryCost ?? 0) - (float) ($codChargeAmount ?? 0), 2)
            : null;

        $booking->forceFill([
            'delivery_fee_charged' => $deliveryFee !== null ? (float) $deliveryFee : null,
            'delivery_cost' => $deliveryCost !== null ? (float) $deliveryCost : null,
            'cod_charge_amount' => $codChargeAmount,
            'margin' => $margin,
        ])->save();

        // The courier's delivery charge and COD charge become costs on the order (its profit and the reports).
        app(CourierCostService::class)->sync($booking);
    }

    /**
     * The note every courier booking carries in the courier's own note
     * field (owner's rule): "Order placed from {company name}", followed by
     * any note staff typed. Never duplicated when staff kept the prefilled
     * line. Always English — it is read by the courier, not shown in the UI.
     */
    public function courierNote(Order $order, ?string $note = null): ?string
    {
        $order->loadMissing('company');
        $note = trim((string) $note);
        $companyName = trim((string) $order->company?->name);

        if ($companyName === '') {
            return $note === '' ? null : $note;
        }

        $line = "Order placed from {$companyName}";

        if ($note === '') {
            return $line;
        }

        return str_contains(mb_strtolower($note), mb_strtolower($line)) ? $note : "{$line} | {$note}";
    }

    protected function itemDescription(Order $order): string
    {
        return $order->items
            ->map(fn ($item): string => trim(($item->product?->name ?? 'Item').' x '.$item->quantity))
            ->filter()
            ->implode(', ');
    }

    /**
     * Requests a return/reverse-pickup for a Steadfast booking through the
     * live API and records the request locally so staff can browse/filter
     * return history without leaving the ERP. Returns the created record.
     */
    public function requestReturn(CourierBooking $booking, array $data = []): CourierReturn
    {
        $booking->loadMissing('provider', 'order');

        if ($booking->provider?->driver !== CourierProvider::DRIVER_STEADFAST) {
            throw ValidationException::withMessages([
                'provider' => __('Return requests are currently only supported for Steadfast bookings.'),
            ]);
        }

        $response = app(SteadfastCourierClient::class)->createReturnRequest($booking->provider, array_filter([
            'consignment_id' => $booking->provider_reference,
            'tracking_code' => $booking->tracking_id,
            'reason' => $data['reason'] ?? null,
        ], fn ($value): bool => $value !== null && $value !== ''));

        if (($response['status'] ?? null) !== 200) {
            throw ValidationException::withMessages([
                'steadfast' => $response['message'] ?? __('Steadfast return request failed.'),
            ]);
        }

        $return = CourierReturn::query()->create([
            'company_id' => $booking->company_id,
            'courier_provider_id' => $booking->courier_provider_id,
            'courier_booking_id' => $booking->getKey(),
            'provider_reference' => (string) (data_get($response, 'return.id') ?? data_get($response, 'return_id') ?? ''),
            'reason' => $data['reason'] ?? null,
            'note' => $response['message'] ?? 'Return requested from ERP.',
        ]);

        $this->logStatus($booking, $booking->status, $booking->status, 'Return requested: '.($response['message'] ?? 'submitted to Steadfast.'));

        return $return;
    }

    /**
     * @param  string|null  $providerStatus  What the courier itself called the status (the raw word from its status
     *                                       check or webhook). Pass it for every update that comes from the courier:
     *                                       the same courier status seen again is not a new event, so it writes no
     *                                       activity line (owner request 2026-11-07: the 30-minute check must not
     *                                       repeat "In Transit" and bury the lines that matter). Staff actions
     *                                       leave it null and are always recorded.
     */
    /**
     * Keeps the delivery charge a courier reported for a parcel (Steadfast sends `delivery_charge` with its status
     * calls) and puts it on the order's costs. A missing or non-number value changes nothing.
     */
    public function recordCourierCharge(CourierBooking $booking, mixed $charge): void
    {
        if (! is_numeric($charge) || (float) $charge < 0) {
            return;
        }

        $charge = round((float) $charge, 2);

        if ($booking->courier_charge !== null && round((float) $booking->courier_charge, 2) === $charge) {
            return;
        }

        $booking->forceFill(['courier_charge' => $charge])->saveQuietly();
        app(CourierCostService::class)->sync($booking);
    }

    public function updateStatus(CourierBooking $booking, string $status, ?string $note = null, bool $syncOrder = true, ?string $providerStatus = null): CourierBooking
    {
        if (! array_key_exists($status, CourierBooking::STATUSES)) {
            throw ValidationException::withMessages([
                'status' => __('Please select a valid courier status.'),
            ]);
        }

        $fromStatus = $booking->status;
        $providerStatus = filled($providerStatus) ? mb_substr(trim($providerStatus), 0, 120) : null;

        if ($providerStatus !== null && $fromStatus === $status) {
            $known = $booking->provider_status;

            if ($known === null || strcasecmp($known, $providerStatus) === 0) {
                // Nothing new from the courier: remember when we asked (and what it said, for a booking that predates this
                // column) and leave the activity alone.
                $booking->forceFill(array_filter(['provider_status' => $known === null ? $providerStatus : null, 'last_synced_at' => now()], fn ($value): bool => $value !== null))->saveQuietly();

                return $booking;
            }
        }

        $booking->forceFill([
            'status' => $status,
            'provider_status' => $providerStatus ?? $booking->provider_status,
            'delivered_at' => $status === CourierBooking::STATUS_DELIVERED ? now() : $booking->delivered_at,
            'returned_at' => $status === CourierBooking::STATUS_RETURNED ? now() : $booking->returned_at,
            'note' => $note ?? $booking->note,
        ])->save();

        $this->logStatus($booking, $fromStatus, $status, $note);
        // A returned / cancelled parcel changes what the courier charges (no COD charge, a return charge).
        app(CourierCostService::class)->sync($booking);
        $this->expectReturnedParcel($booking, $fromStatus, $status, $providerStatus);
        if ($syncOrder && $booking->order) {
            // Only what the courier itself said (it passes its own word) cancels an order; a staff click on the booking does not.
            $this->syncOrderDeliveryStatus($booking->order, $status, $note, $providerStatus !== null);
        }

        if ($booking->order) {
            app(CustomerRiskService::class)->recordDeliveryEvent($booking->order, $status);
        }

        return $booking->refresh();
    }

    /** Courier states that mean "a parcel exists at the courier": an order still in Draft is confirmed by them. */
    private const CONFIRMING_COURIER_STATUSES = [
        CourierBooking::STATUS_BOOKING_PENDING,
        CourierBooking::STATUS_BOOKED,
        CourierBooking::STATUS_PICKED_UP,
        CourierBooking::STATUS_IN_TRANSIT,
        CourierBooking::STATUS_PARTIAL_DELIVERED,
        CourierBooking::STATUS_DELIVERED,
    ];

    /**
     * Booking a parcel confirms the order, and a courier saying "in transit" makes it Processing (owner request
     * 2026-11-13, automatic). The second half is the Shipping stage below (its stored status is Processing); this is
     * the first half, and also lets a draft order that already has a parcel follow the courier from now on. It only
     * moves a Draft forward: a Confirmed or Processing order is never taken back by a booking, and an order that
     * cannot be confirmed (not enough stock) stays as it is and keeps the old behaviour.
     */
    protected function confirmDraftOrder(Order $order, string $status): void
    {
        if ($order->status !== Order::STATUS_DRAFT || ! in_array($status, self::CONFIRMING_COURIER_STATUSES, true)) {
            return;
        }

        try {
            app(OrderStatusWorkflowService::class)->transition($order, Order::STAGE_CONFIRMED, 'Confirmed automatically because the courier parcel was booked.', 'courier');
        } catch (ValidationException) {
            return;
        }

        $order->refresh();
    }

    /** Courier states that mean the parcel had left the warehouse, so a Cancelled after one of them is a parcel on its way back. */
    private const PARCEL_LEFT_STATUSES = [
        CourierBooking::STATUS_PICKED_UP,
        CourierBooking::STATUS_IN_TRANSIT,
        CourierBooking::STATUS_PARTIAL_DELIVERED,
    ];

    /**
     * A parcel coming back is listed as an expected return (owner request 2026-11-21), one record per booking, so
     * the warehouse can scan it in on Scan returns and the Courier Returns page shows what the courier reported by
     * webhook, not only the returns requested from the ERP. It is made when the courier says Returned, when it says
     * Cancelled for a parcel that had left, and when a partly delivered parcel starts coming back
     * (`partial_delivered_return_*`: the pieces the customer kept are not part of it, staff count what arrives).
     */
    protected function expectReturnedParcel(CourierBooking $booking, ?string $fromStatus, string $status, ?string $providerStatus): void
    {
        $comingBack = $status === CourierBooking::STATUS_RETURNED
            || ($status === CourierBooking::STATUS_CANCELLED && in_array($fromStatus, self::PARCEL_LEFT_STATUSES, true))
            || ($status === CourierBooking::STATUS_PARTIAL_DELIVERED && str_contains(strtolower((string) $providerStatus), '_return'));

        if (! $comingBack || $booking->returns()->exists()) {
            return;
        }

        CourierReturn::query()->create([
            'company_id' => $booking->company_id,
            'courier_provider_id' => $booking->courier_provider_id,
            'courier_booking_id' => $booking->getKey(),
            'provider_reference' => (string) ($booking->provider_reference ?? ''),
            'status' => CourierReturn::STATUS_EXPECTED,
            'reason' => 'Courier reported: '.($providerStatus ?: CourierBooking::STATUSES[$status]),
            'note' => 'Parcel is coming back from the courier. Scan it in on Scan returns when it arrives.',
        ]);
    }

    protected function syncOrderDeliveryStatus(Order $order, string $status, ?string $note = null, bool $fromCourier = false): void
    {
        $this->confirmDraftOrder($order, $status);

        $stage = match ($status) {
            CourierBooking::STATUS_PICKED_UP,
            CourierBooking::STATUS_IN_TRANSIT,
            CourierBooking::STATUS_PARTIAL_DELIVERED => Order::STAGE_SHIPPING,
            CourierBooking::STATUS_DELIVERED => Order::STAGE_DELIVERED,
            CourierBooking::STATUS_RETURNED => Order::STAGE_RETURNED,
            // Owner decision 2026-11-21: a courier's Cancelled cancels the order too.
            CourierBooking::STATUS_CANCELLED => $fromCourier ? Order::STAGE_CANCELLED : null,
            default => null,
        };

        if ($stage && in_array($stage, $order->allowedWorkflowStages(), true)) {
            app(OrderStatusWorkflowService::class)->transition(
                $order,
                $stage,
                match ($stage) {
                    Order::STAGE_RETURNED => $note ?: 'Courier reported the order as returned.',
                    Order::STAGE_CANCELLED => $note ?: 'Courier reported the order as cancelled.',
                    default => $note,
                },
                'courier',
            );

            return;
        }

        if ($order->delivery_status === $status) {
            return;
        }

        $order->statusTransitionStage = $stage;
        $order->statusTransitionReason = $note;
        $order->statusTransitionSource = 'courier';
        $order->statusTransitionActorId = Auth::id();

        try {
            $order->forceFill(['delivery_status' => $status])->save();
        } finally {
            $order->clearStatusTransitionContext();
        }
    }

    protected function manualTrackingId(Order $order): string
    {
        return 'MAN-'.$order->getKey().'-'.now()->format('YmdHis');
    }

    /** Steadfast takes at most 400 characters of item description (its own parcel form says so). */
    public const STEADFAST_ITEM_DESCRIPTION_MAX = 400;

    /**
     * The item description Steadfast accepts: the lines (or a text typed by hand) kept whole while they fit, the rest
     * counted as "+N more" (owner report 2026-12-12: an order of 12 long product names made 869 characters and was refused).
     *
     * @param  array<int, string>|string  $lines
     */
    protected function steadfastItemDescription(array|string $lines): string
    {
        $max = self::STEADFAST_ITEM_DESCRIPTION_MAX;

        if (is_string($lines)) {
            return mb_strlen($lines) <= $max ? $lines : rtrim(mb_substr($lines, 0, $max - 1)).'…';
        }

        $text = implode(', ', $lines);

        if (mb_strlen($text) <= $max) {
            return $text;
        }

        $kept = [];

        foreach ($lines as $index => $line) {
            $candidate = implode(', ', [...$kept, $line]);
            $more = count($lines) - $index - 1;

            if (mb_strlen($candidate) + ($more > 0 ? mb_strlen(', +'.$more.' more') : 0) > $max) {
                break;
            }

            $kept[] = $line;
        }

        if ($kept === []) {
            return rtrim(mb_substr($lines[0], 0, $max - 12)).'… +'.(count($lines) - 1).' more';
        }

        $left = count($lines) - count($kept);

        return implode(', ', $kept).($left > 0 ? ', +'.$left.' more' : '');
    }

    protected function steadfastPayload(Order $order, array $data): array
    {
        $itemDescription = $this->steadfastItemDescription(
            $data['item_description'] ?? $order->items
                ->map(fn ($item): string => trim(($item->product?->name ?? 'Item').' x '.$item->quantity))
                ->filter()
                ->all(),
        );

        return array_filter([
            'invoice' => $order->order_number,
            'recipient_name' => $data['recipient_name'] ?? $order->customer_name ?? $order->customer?->name,
            'recipient_phone' => $data['recipient_phone'] ?? $order->customer?->phone,
            'alternative_phone' => $data['alternative_phone'] ?? null,
            'recipient_email' => $data['recipient_email'] ?? $order->customer?->email,
            'recipient_address' => $data['recipient_address'] ?? $order->deliveryAddress(),
            'cod_amount' => $data['cod_amount'] ?? $order->courierCodAmount(),
            'note' => $this->courierNote($order, $data['note'] ?? $order->note),
            'item_description' => $itemDescription,
            // Cartons handed over, never the pieces inside: a 24-piece order in one carton is one lot. The pieces used
            // to be sent here and Steadfast asked for 24 parcels (owner report 2026-12-23).
            'total_lot' => max(1, (int) ($data['total_lot'] ?? 1)),
            'delivery_type' => $data['delivery_type'] ?? 0,
        ], fn ($value): bool => $value !== null && $value !== '');
    }

    /**
     * Maps Steadfast's statuses (merchant API guide, September 2026) onto
     * ours. Anything ending `_approval_pending` is only the rider's word —
     * the guide says not to settle books on it — so it stays In Transit
     * until Steadfast confirms delivered / partial_delivered / cancelled.
     * The `*_return_*` statuses come from status_with_return_status_by_cid
     * for a parcel that didn't fully arrive. `unknown` ("not a state this
     * API recognises — ask us") returns null: keep the current status.
     */
    public function normalizeSteadfastStatus(string $status): ?string
    {
        return match (strtolower(trim($status))) {
            'delivered' => CourierBooking::STATUS_DELIVERED,
            'partial_delivered',
            'partial_delivered_return_processing',
            'partial_delivered_return_rider_assigned',
            'partial_delivered_return_received' => CourierBooking::STATUS_PARTIAL_DELIVERED,
            'cancelled',
            'cancelled_return_processing',
            'cancelled_return_rider_assigned' => CourierBooking::STATUS_CANCELLED,
            'cancelled_return_received' => CourierBooking::STATUS_RETURNED,
            'in_review' => CourierBooking::STATUS_BOOKING_PENDING,
            'pending', 'hold',
            'delivered_approval_pending',
            'partial_delivered_approval_pending',
            'cancelled_approval_pending',
            'unknown_approval_pending' => CourierBooking::STATUS_IN_TRANSIT,
            'exception' => CourierBooking::STATUS_FAILED,
            'unknown', '' => null,
            default => CourierBooking::STATUS_BOOKED,
        };
    }

    protected function logStatus(CourierBooking $booking, ?string $fromStatus, string $toStatus, ?string $note = null): void
    {
        CourierStatusLog::query()->create([
            'company_id' => $booking->company_id,
            'courier_booking_id' => $booking->getKey(),
            'from_status' => $fromStatus,
            'to_status' => $toStatus,
            'note' => $note,
            'created_by' => Auth::id(),
        ]);
    }
}
