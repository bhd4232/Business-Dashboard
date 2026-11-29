<?php

namespace App\Filament\Pages;

use App\Filament\Clusters\Courier;
use App\Filament\Resources\CourierBookings\CourierBookingResource;
use App\Filament\Resources\CourierReturns\CourierReturnResource;
use App\Filament\Resources\CourierStatusLogs\CourierStatusLogResource;
use App\Filament\Resources\CourierWebhookLogs\CourierWebhookLogResource;
use App\Models\CourierBooking;
use App\Models\CourierProvider;
use App\Models\CourierReturn;
use App\Models\CourierStatusLog;
use App\Models\CourierWebhookLog;
use App\Services\CompanyContext;
use App\Services\CourierManager;
use App\Services\CourierReportService;
use App\Support\BanglaDigits;
use App\Support\Lang;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Pages\Page;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Livewire\Attributes\Url;
use Throwable;

/**
 * Single-screen "merchant dashboard" so staff never need to open any
 * courier's own website: live balance, recent consignments, delivery/return
 * performance, and recent return requests, with quick links out to the
 * full Providers/Bookings/Returns/Status Logs/Webhook Logs/Payments
 * resources for anything that needs deeper drill-down.
 *
 * Multi-courier aware: every section defaults to "All Couriers" (aggregated
 * across every provider the company has configured) and can be scoped to
 * one specific provider via the Filament `Select` bound to `providerFilter`.
 * The property remains a string (`'all'` or the provider id as a string)
 * so the explicit "All Couriers" sentinel and URL query state stay stable.
 * `selectedProviderId()` is the single place that turns it into a real
 * `?int` for every query below. Every Recent
 * Consignments row and Booking Status Summary entry also shows which
 * courier it belongs to, so "All Couriers" never hides that.
 *
 * Every Booking Status Summary card is clickable and opens a modal listing
 * that status's own bookings (bookingStatusAction()). An earlier version
 * tried deep-linking to CourierBookingResource with ?tableFilters=...; that
 * was abandoned after confirming live in a browser that this Filament
 * install doesn't apply table filters from a cold GET request. Since
 * Filament\Pages\Page already implements HasActions/InteractsWithActions
 * (via BasePage), a modal action defined directly on this page needed no
 * extra scaffolding.
 */
class CourierMerchantDashboard extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleGroup;

    protected static ?string $cluster = Courier::class;

    protected static ?string $navigationLabel = 'Dashboard';

    protected static ?int $navigationSort = 0;

    protected static ?string $title = 'Courier Merchant Dashboard';

    protected string $view = 'filament.pages.courier-merchant-dashboard';

    #[Url(as: 'courier')]
    public string $providerFilter = 'all';

    public static function canAccess(): bool
    {
        return Auth::user()?->hasPermission('sales.view') ?? false;
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('providerFilter')
                    ->label(__('Courier'))
                    ->options(fn (): array => $this->courierProviderOptions())
                    ->native(false)
                    ->live()
                    ->maxWidth(Width::ExtraSmall)
                    ->visible(fn (): bool => $this->hasMultipleActiveProviders())
                    ->selectablePlaceholder(false),
            ]);
    }

    public function hasMultipleActiveProviders(): bool
    {
        return $this->providers()->where('is_active', true)->count() > 1;
    }

    /** @return array<string|int, string> */
    protected function courierProviderOptions(): array
    {
        return ['all' => 'All Couriers'] + $this->providers()
            ->mapWithKeys(fn (CourierProvider $provider): array => [
                $provider->getKey() => $provider->name.' ('.__(CourierProvider::DRIVERS[$provider->driver] ?? $provider->driver).')',
            ])
            ->all();
    }

    public function selectedProviderId(): ?int
    {
        return ($this->providerFilter !== 'all' && is_numeric($this->providerFilter))
            ? (int) $this->providerFilter
            : null;
    }

    /**
     * Every courier provider the current company has configured — powers
     * the "Courier" selector (All Couriers + one option per provider) plus
     * every provider lookup on this page.
     */
    public function providers(): Collection
    {
        $companyId = app(CompanyContext::class)->id();

        return CourierProvider::query()
            ->when($companyId, fn ($query) => $query->where('company_id', $companyId))
            ->orderBy('name')
            ->get();
    }

    /**
     * Computed fresh on every render (not cached in a public property) —
     * confirmed live that storing this in a public Collection property is
     * unsafe: `providerPerformance()`'s rows are raw stdClass results from
     * a manual `->select()`, which Livewire's wire:snapshot hydration
     * doesn't reliably round-trip on a subsequent AJAX request (e.g.
     * closing the Booking Status Summary modal silently reset it to an
     * empty collection even though the underlying data hadn't changed — a
     * fresh full page load then rendered it correctly again). Recomputing
     * per render, the same way `statusCounts()`/`providers()` already do,
     * sidesteps the whole hydration question.
     *
     * @return Collection<int, array{provider: CourierProvider, amount: ?float, error: ?string, supported: bool}>
     */
    public function balances(): Collection
    {
        $selectedId = $this->selectedProviderId();

        $providers = $selectedId
            ? $this->providers()->where('id', $selectedId)
            : $this->providers()->where('is_active', true)->whereIn('driver', CourierProvider::API_DRIVERS);

        return $providers
            ->map(fn (CourierProvider $provider): array => $this->fetchBalance($provider))
            // "not supported by this courier" rows only get hidden in the
            // All Couriers view — a courier the owner explicitly selected
            // should still say so rather than showing nothing at all.
            ->when($selectedId === null, fn (Collection $rows) => $rows->filter(fn (array $row): bool => $row['supported']))
            ->values();
    }

    /**
     * @return array{provider: CourierProvider, amount: ?float, error: ?string, supported: bool}
     */
    protected function fetchBalance(CourierProvider $provider): array
    {
        try {
            $response = Cache::remember(
                "courier-balance:{$provider->getKey()}",
                now()->addMinutes(5),
                fn (): ?array => app(CourierManager::class)->adapter($provider)->balance($provider),
            );
        } catch (Throwable $exception) {
            return ['provider' => $provider, 'amount' => null, 'error' => $exception->getMessage(), 'supported' => true];
        }

        // AbstractCourierAdapter::balance() returns null outright for
        // couriers with no balance endpoint wired up (currently everything
        // except Steadfast) — distinct from a real API error below.
        if ($response === null) {
            return ['provider' => $provider, 'amount' => null, 'error' => null, 'supported' => false];
        }

        $amount = isset($response['current_balance']) ? (float) $response['current_balance'] : null;

        return [
            'provider' => $provider,
            'amount' => $amount,
            'error' => $amount === null ? ($response['message'] ?? 'Balance unavailable.') : null,
            'supported' => true,
        ];
    }

    public function refreshBalance(int $providerId): void
    {
        // No stored property to update — balances() is recomputed on the
        // re-render Livewire triggers after any public method call, so
        // busting the cache here is the only work needed.
        Cache::forget("courier-balance:{$providerId}");
    }

    public function performance(): Collection
    {
        $selectedId = $this->selectedProviderId();

        return app(CourierReportService::class)->providerPerformance()
            ->when($selectedId, fn (Collection $rows) => $rows->filter(fn ($row): bool => (int) $row->id === $selectedId));
    }

    public function recentReturns(): Collection
    {
        return CourierReturn::query()
            ->when($this->selectedProviderId(), fn ($query, int $providerId) => $query->where('courier_provider_id', $providerId))
            ->with(['booking.order', 'provider'])
            ->latest()
            ->limit(4)
            ->get();
    }

    public function recentConsignments(): Collection
    {
        return CourierBooking::query()
            ->when($this->selectedProviderId(), fn ($query, int $providerId) => $query->where('courier_provider_id', $providerId))
            ->with(['order.customer', 'provider'])
            ->latest('booked_at')
            ->limit(4)
            ->get();
    }

    /**
     * The five Manage destinations, with their existing provider-scoped
     * counts, rendered as one compact list instead of the old wide stat
     * cards. The failed-webhook count keeps its danger signal.
     *
     * @return array<int, array{label: string, value: string, icon: Heroicon, url: string, tone: string}>
     */
    public function quickLinks(): array
    {
        $providerId = $this->selectedProviderId();

        $bookings = CourierBooking::query()
            ->when($providerId, fn ($query, int $id) => $query->where('courier_provider_id', $id))
            ->count();

        $statusLogs = CourierStatusLog::query()
            ->when($providerId, fn ($query, int $id) => $query->whereHas('booking', fn ($booking) => $booking->where('courier_provider_id', $id)))
            ->count();

        $returns = CourierReturn::query()
            ->when($providerId, fn ($query, int $id) => $query->where('courier_provider_id', $id))
            ->count();

        $failedWebhooks = CourierWebhookLog::query()
            ->when($providerId, fn ($query, int $id) => $query->where('courier_provider_id', $id))
            ->where('status', 'failed')
            ->count();

        return [
            [
                'label' => __('Bookings'),
                'value' => BanglaDigits::numberFormat($bookings),
                'icon' => Heroicon::OutlinedClipboardDocumentCheck,
                'url' => CourierBookingResource::getUrl(),
                'tone' => 'primary',
            ],
            [
                'label' => __('Status Logs'),
                'value' => BanglaDigits::numberFormat($statusLogs),
                'icon' => Heroicon::OutlinedListBullet,
                'url' => CourierStatusLogResource::getUrl(),
                'tone' => 'info',
            ],
            [
                'label' => __('Returns'),
                'value' => BanglaDigits::numberFormat($returns),
                'icon' => Heroicon::OutlinedArrowUturnLeft,
                'url' => CourierReturnResource::getUrl(),
                'tone' => 'warning',
            ],
            [
                'label' => __('Webhook Logs'),
                'value' => BanglaDigits::numberFormat($failedWebhooks),
                'icon' => Heroicon::OutlinedSignal,
                'url' => CourierWebhookLogResource::getUrl(),
                'tone' => $failedWebhooks > 0 ? 'danger' : 'gray',
            ],
            [
                'label' => __('Payments'),
                'value' => __('View'),
                'icon' => Heroicon::OutlinedBanknotes,
                'url' => CourierPaymentHistory::getUrl(),
                'tone' => 'success',
            ],
        ];
    }

    /**
     * One read of the status counts and provider performance for the page
     * header cards, so the four KPI values and the performance section share
     * the same snapshot instead of querying twice.
     *
     * @return array{counts: array<string, int>, performance: Collection, delivered_cod: float, margin: ?float}
     */
    public function summary(): array
    {
        $counts = $this->statusCounts();
        $performance = $this->performance();

        return [
            'counts' => $counts,
            'performance' => $performance,
            'delivered_cod' => (float) $performance->sum(fn ($row): float => (float) ($row->delivered_cod ?? 0)),
            'margin' => $performance->contains(fn ($row): bool => $row->total_margin !== null)
                ? (float) $performance->sum(fn ($row): float => (float) ($row->total_margin ?? 0))
                : null,
        ];
    }

    public function getPageClasses(): array
    {
        return [...parent::getPageClasses(), 'zz-list-page', 'zz-atlas-page'];
    }

    public function getSubheading(): ?string
    {
        return __('Bookings, delivery performance and settlements at a glance.');
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('viewAllBookings')
                ->label(__('View all bookings'))
                ->icon(Heroicon::OutlinedArrowTopRightOnSquare)
                ->url(CourierBookingResource::getUrl())
                ->color('primary'),
        ];
    }

    /**
     * @return array<string, array{label: string, icon: Heroicon, color: string, statuses: array<int, string>|null, description: string}>
     */
    public function statusCardDefinitions(): array
    {
        return [
            'all' => [
                'label' => __('All Bookings'),
                'icon' => Heroicon::OutlinedArchiveBox,
                'color' => 'primary',
                'statuses' => null,
                'description' => __('Every consignment booked from ZamZam'),
            ],
            'in_progress' => [
                'label' => __('In Progress'),
                'icon' => Heroicon::OutlinedTruck,
                'color' => 'info',
                'statuses' => CourierBooking::ACTIVE_STATUSES,
                'description' => __('Pending, booked, picked up, or in transit'),
            ],
            'delivered' => [
                'label' => __('Delivered'),
                'icon' => Heroicon::OutlinedCheckCircle,
                'color' => 'success',
                'statuses' => [CourierBooking::STATUS_DELIVERED],
                'description' => __('Successfully delivered'),
            ],
            'partial_delivered' => [
                'label' => __('Partial Delivered'),
                'icon' => Heroicon::OutlinedExclamationCircle,
                'color' => 'warning',
                'statuses' => [CourierBooking::STATUS_PARTIAL_DELIVERED],
                'description' => __('Delivered with a reduced amount'),
            ],
            'returned' => [
                'label' => __('Returned'),
                'icon' => Heroicon::OutlinedArrowUturnLeft,
                'color' => 'gray',
                'statuses' => [CourierBooking::STATUS_RETURNED],
                'description' => __('Sent back to ZamZam'),
            ],
            'cancelled' => [
                'label' => __('Cancelled'),
                'icon' => Heroicon::OutlinedXCircle,
                'color' => 'danger',
                'statuses' => [CourierBooking::STATUS_CANCELLED],
                'description' => __('Cancelled before or during delivery'),
            ],
            'failed' => [
                'label' => __('Failed'),
                'icon' => Heroicon::OutlinedNoSymbol,
                'color' => 'danger',
                'statuses' => [CourierBooking::STATUS_FAILED],
                'description' => __('Delivery attempt failed'),
            ],
        ];
    }

    /**
     * Semi-transparent, Filament-palette-based background tint —
     * [resting classes, hover classes] — used by the compact Booking Status
     * Summary buttons so each status keeps its own colour. Only Filament's
     * default-registered colour names are safe here (`primary`, `info`,
     * `success`, `warning`, `danger`, `gray` — see
     * `Filament\Support\Colors\ColorManager::$defaultColors`); anything
     * else silently renders with no matching CSS variable.
     *
     * @return array{0: string, 1: string}
     */
    public static function statCardTint(string $color): array
    {
        return match ($color) {
            'primary' => ['!bg-primary-50 dark:!bg-primary-400/10', 'hover:!bg-primary-100 dark:hover:!bg-primary-400/20'],
            'info' => ['!bg-info-50 dark:!bg-info-400/10', 'hover:!bg-info-100 dark:hover:!bg-info-400/20'],
            'success' => ['!bg-success-50 dark:!bg-success-400/10', 'hover:!bg-success-100 dark:hover:!bg-success-400/20'],
            'warning' => ['!bg-warning-50 dark:!bg-warning-400/10', 'hover:!bg-warning-100 dark:hover:!bg-warning-400/20'],
            'danger' => ['!bg-danger-50 dark:!bg-danger-400/10', 'hover:!bg-danger-100 dark:hover:!bg-danger-400/20'],
            default => ['!bg-gray-50 dark:!bg-white/5', 'hover:!bg-gray-100 dark:hover:!bg-white/10'],
        };
    }

    /**
     * @return array<string, int>
     */
    public function statusCounts(): array
    {
        $counts = CourierBooking::query()
            ->when($this->selectedProviderId(), fn ($query, int $providerId) => $query->where('courier_provider_id', $providerId))
            ->selectRaw('status, count(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');

        $result = ['all' => (int) $counts->sum()];

        foreach ($this->statusCardDefinitions() as $key => $definition) {
            if ($key === 'all') {
                continue;
            }

            $result[$key] = (int) collect($definition['statuses'])->sum(fn (string $status) => $counts->get($status, 0));
        }

        return $result;
    }

    public function bookingStatusAction(): Action
    {
        return Action::make('bookingStatus')
            ->modalHeading(fn (array $arguments): string => $this->statusCardDefinitions()[$arguments['key'] ?? 'all']['label'] ?? 'Bookings')
            ->modalWidth(Width::TwoExtraLarge)
            ->modalSubmitAction(false)
            ->modalCancelActionLabel(__('Close'))
            ->schema(fn (array $arguments): array => $this->bookingStatusEntries($arguments['key'] ?? 'all'));
    }

    /**
     * A courier row in Delivery performance opens that courier's own
     * bookings, even when the page itself is scoped to another courier.
     */
    public function courierBookingsAction(): Action
    {
        return Action::make('courierBookings')
            ->modalHeading(function (array $arguments): string {
                $id = (int) ($arguments['provider'] ?? 0);

                return $this->providers()->firstWhere('id', $id)?->name ?? __('Bookings');
            })
            ->modalWidth(Width::TwoExtraLarge)
            ->modalSubmitAction(false)
            ->modalCancelActionLabel(__('Close'))
            ->schema(fn (array $arguments): array => $this->bookingStatusEntries('all', (int) ($arguments['provider'] ?? 0)));
    }

    /**
     * Recent returns have no resource view page, so the row opens this
     * read-only modal instead of linking to the returns list.
     */
    public function returnDetailsAction(): Action
    {
        return Action::make('returnDetails')
            ->modalHeading(__('Return details'))
            ->modalWidth(Width::Large)
            ->modalSubmitAction(false)
            ->modalCancelActionLabel(__('Close'))
            ->schema(function (array $arguments): array {
                $return = CourierReturn::query()
                    ->with(['booking.order', 'provider'])
                    ->find((int) ($arguments['return'] ?? 0));

                if (! $return) {
                    return [TextEntry::make('empty')->label('')->state(__('No return request found.'))];
                }

                $status = __(Lang::map(CourierReturn::STATUSES)[$return->status] ?? str($return->status)->headline()->toString());

                return [
                    TextEntry::make('tracking_id')
                        ->label(__('Tracking ID'))
                        ->badge()
                        ->color('primary')
                        ->state($return->booking?->tracking_id ?: '—'),
                    TextEntry::make('invoice')
                        ->label(__('Invoice'))
                        ->state($return->booking?->order?->order_number ?: '—'),
                    TextEntry::make('provider')
                        ->label(__('Courier'))
                        ->state($return->provider?->name ?: '—'),
                    TextEntry::make('status')
                        ->label(__('Status'))
                        ->badge()
                        ->color(match ($return->status) {
                            CourierReturn::STATUS_COMPLETED => 'success',
                            CourierReturn::STATUS_APPROVED => 'info',
                            CourierReturn::STATUS_REJECTED => 'danger',
                            default => 'warning',
                        })
                        ->state($status),
                    TextEntry::make('provider_reference')
                        ->label(__('Provider Reference'))
                        ->state($return->provider_reference ?: '—'),
                    TextEntry::make('requested_at')
                        ->label(__('Requested At'))
                        ->state($return->requested_at?->localFormat('d M Y, H:i') ?: '—'),
                    TextEntry::make('reason')
                        ->label(__('Reason'))
                        ->state($return->reason ?: '—')
                        ->columnSpanFull(),
                    TextEntry::make('resolved_at')
                        ->label(__('Resolved At'))
                        ->state($return->resolved_at?->localFormat('d M Y, H:i') ?: '—')
                        ->columnSpanFull(),
                ];
            });
    }

    /**
     * @return array<int, Component>
     */
    protected function bookingStatusEntries(string $key, ?int $providerId = null): array
    {
        $statuses = $this->statusCardDefinitions()[$key]['statuses'] ?? null;
        $providerId ??= $this->selectedProviderId();

        $query = CourierBooking::query()
            ->when($providerId, fn ($q, int $id) => $q->where('courier_provider_id', $id))
            ->when($statuses !== null, fn ($q) => $q->whereIn('status', $statuses))
            ->with(['order', 'provider']);

        $total = $query->count();
        $bookings = $query->latest('booked_at')->limit(50)->get();

        if ($bookings->isEmpty()) {
            return [TextEntry::make('empty')->label('')->state('No bookings in this status yet.')];
        }

        $entries = [
            RepeatableEntry::make('bookings')
                ->hiddenLabel()
                ->state($bookings->map(fn (CourierBooking $booking): array => [
                    'tracking_id' => $booking->tracking_id,
                    'courier' => $booking->provider?->name,
                    'invoice' => $booking->order?->order_number,
                    'recipient_name' => $booking->recipient_name,
                    'recipient_phone' => $booking->recipient_phone,
                    'cod_amount' => $booking->cod_amount,
                    'status' => $booking->status,
                    'booked_at' => $booking->booked_at,
                ])->all())
                ->contained(true)
                ->schema([
                    TextEntry::make('tracking_id')->label(__('Tracking ID'))->badge()->color('primary')->placeholder('—'),
                    TextEntry::make('courier')->label(__('Courier'))->badge()->color('gray')->placeholder('—'),
                    TextEntry::make('invoice')->label(__('Invoice'))->placeholder('—'),
                    TextEntry::make('status')
                        ->label(__('Status'))
                        ->badge()
                        ->formatStateUsing(fn (?string $state): string => Lang::map(CourierBooking::STATUSES)[$state ?? ''] ?? str($state)->headline()->toString())
                        ->color(fn (?string $state): string => match ($state) {
                            CourierBooking::STATUS_DELIVERED => 'success',
                            CourierBooking::STATUS_RETURNED, CourierBooking::STATUS_CANCELLED, CourierBooking::STATUS_FAILED => 'danger',
                            CourierBooking::STATUS_BOOKED, CourierBooking::STATUS_PICKED_UP, CourierBooking::STATUS_IN_TRANSIT => 'warning',
                            default => 'gray',
                        }),
                    TextEntry::make('cod_amount')->label(__('COD Amount'))->moneyWithoutTrailingZeroes('BDT')->placeholder('—'),
                    TextEntry::make('recipient_name')->label(__('Recipient'))->placeholder('—'),
                    TextEntry::make('recipient_phone')->label(__('Phone'))->placeholder('—'),
                    TextEntry::make('booked_at')->label(__('Booked At'))->dateTime()->placeholder('—'),
                ])
                ->columns(3),
        ];

        if ($total > $bookings->count()) {
            array_unshift($entries, TextEntry::make('note')
                ->label('')
                ->state("Showing the latest {$bookings->count()} of {$total} — open Bookings for the full list.")
                ->color('gray'));
        }

        return $entries;
    }
}
