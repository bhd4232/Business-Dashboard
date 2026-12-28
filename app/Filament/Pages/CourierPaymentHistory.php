<?php

namespace App\Filament\Pages;

use App\Filament\Clusters\Courier;
use App\Filament\Concerns\HasCardListPage;
use App\Filament\Resources\CourierProviders\CourierProviderResource;
use App\Models\CourierProvider;
use App\Services\CompanyContext;
use App\Services\SteadfastCourierClient;
use App\Support\BanglaDigits;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Pages\Page;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Section;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Read-only Steadfast payment/settlement history, fetched live from the
 * official API and cached briefly — this data changes rarely, so there is
 * no local table for it (unlike bookings/returns, which are recorded as
 * they happen). Columns are still derived from whatever keys the response
 * actually returns rather than a hardcoded schema, but the real shape is now
 * confirmed live (2026-08-14, real merchant account): `/payments` returns a
 * flat list with `payment_id`, `amount`, `method`, `due_bills`, `paid_bills`,
 * `charges`, `total`, `status_label`, `created_at`, `ready_at`, `paid_at`;
 * `/payments/{payment_id}` wraps the same fields plus a `consignments[]`
 * array under a top-level `payment` key (sibling to `status`/`message`).
 */
class CourierPaymentHistory extends Page implements HasTable
{
    use HasCardListPage;
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    protected static ?string $cluster = Courier::class;

    protected static ?string $navigationLabel = 'Payments';

    protected static ?int $navigationSort = 5;

    protected static ?string $title = 'Payment / Settlement History';

    protected string $view = 'filament.pages.courier-payment-history';

    public ?string $fetchError = null;

    public static function canAccess(): bool
    {
        return Auth::user()?->hasPermission('sales.view') ?? false;
    }

    public function activeProvider(): ?CourierProvider
    {
        $companyId = app(CompanyContext::class)->id();

        return CourierProvider::query()
            ->when($companyId, fn ($query) => $query->where('company_id', $companyId))
            ->where('driver', CourierProvider::DRIVER_STEADFAST)
            ->where('is_active', true)
            ->first();
    }

    protected function records(): array
    {
        $provider = $this->activeProvider();

        if (! $provider) {
            return [];
        }

        try {
            return Cache::remember(
                "courier-payments:{$provider->getKey()}",
                now()->addMinutes(10),
                function () use ($provider): array {
                    $response = app(SteadfastCourierClient::class)->payments($provider);

                    $rows = data_get($response, 'data') ?? data_get($response, 'payments') ?? $response;

                    return is_array($rows) ? array_values(array_filter($rows, 'is_array')) : [];
                },
            );
        } catch (Throwable $exception) {
            $this->fetchError = $exception->getMessage();

            return [];
        }
    }

    public function table(Table $table): Table
    {
        $records = $this->records();

        $columns = $records === []
            ? [TextColumn::make('note')->label('')]
            : [
                ...$this->paymentColumns(array_keys($records[0])),
                ViewColumn::make('phone_card')
                    ->view('filament.courier-payments.card')
                    ->label('')
                    ->hiddenFrom('md'),
            ];

        return $table
            ->records(fn (): array => collect($records)
                ->mapWithKeys(fn (array $row, int $index): array => ["payment-{$index}" => $row])
                ->all())
            ->columns($columns)
            ->headerActions([
                Action::make('refresh')
                    ->label(__('Refresh'))
                    ->icon(Heroicon::ArrowPath)
                    ->color('gray')
                    ->visible(fn (): bool => $this->activeProvider() !== null)
                    ->action(function (): void {
                        if ($provider = $this->activeProvider()) {
                            Cache::forget("courier-payments:{$provider->getKey()}");
                        }
                    }),
            ])
            ->recordActions([$this->viewPaymentDetailsAction()])
            ->paginated(false)
            ->emptyStateHeading($this->activeProvider() ? __('No payment history found') : __('No active Steadfast provider'))
            ->emptyStateDescription($this->fetchError
                ?? ($this->activeProvider()
                    ? __('Steadfast has not returned any settlement records yet.')
                    : __('Configure and activate a Steadfast courier provider with API credentials first.')))
            ->emptyStateIcon(Heroicon::OutlinedBanknotes)
            ->emptyStateActions([
                Action::make('setUpCourier')
                    ->label(__('Set up a courier'))
                    ->icon(Heroicon::OutlinedTruck)
                    ->url(fn (): string => CourierProviderResource::getUrl())
                    ->visible(fn (): bool => $this->activeProvider() === null && CourierProviderResource::canViewAny()),
            ]);
    }

    /** Fields of a settlement shown in the list; the rest are behind the column button and in View. */
    protected const LISTED_FIELDS = ['created_at', 'payment_id', 'amount', 'charges', 'total', 'status_label'];

    protected const MONEY_FIELDS = ['amount', 'due_bills', 'paid_bills', 'charges', 'total'];

    /**
     * One column for each key Steadfast returns, the known ones named and formatted. A response with none of the
     * known keys is shown whole, so nothing is lost if its shape changes.
     *
     * @param  list<string>  $keys
     * @return list<TextColumn>
     */
    protected function paymentColumns(array $keys): array
    {
        $known = array_values(array_intersect(self::LISTED_FIELDS, $keys));
        $ordered = [...$known, ...array_values(array_diff($keys, $known))];

        return array_map(function (string $key) use ($known): TextColumn {
            $column = TextColumn::make($key)
                ->label(self::fieldLabel($key))
                ->placeholder('-')
                ->wrap()
                ->toggleable(isToggledHiddenByDefault: $known !== [] && ! in_array($key, self::LISTED_FIELDS, true));

            return match (true) {
                in_array($key, self::MONEY_FIELDS, true) => $column->moneyWithoutTrailingZeroes('BDT'),
                in_array($key, self::TIMELINE_FIELDS, true) => $column->dateTime(),
                $key === 'status_label' => $column->badge()
                    ->formatStateUsing(fn (?string $state): string => self::paymentStatusLabel($state))
                    ->color(fn (?string $state): string => self::paymentStatusColor($state)),
                default => $column,
            };
        }, $ordered);
    }

    public static function fieldLabel(string $key): string
    {
        return match ($key) {
            'payment_id' => __('Payment ID'),
            'status_label' => __('Status'),
            'method' => __('Method'),
            'total' => __('Total'),
            'amount' => __('Amount'),
            'charges' => __('Charges'),
            'due_bills' => __('Due bills'),
            'paid_bills' => __('Paid bills'),
            'created_at' => __('Created at'),
            'ready_at' => __('Ready at'),
            'paid_at' => __('Paid at'),
            default => str($key)->headline()->toString(),
        };
    }

    /** Steadfast's two usual states in the screen's language; anything else as it came. */
    public static function paymentStatusLabel(?string $status): string
    {
        return match (strtolower((string) $status)) {
            'paid' => __('Paid'),
            'pending' => __('Pending'),
            default => (string) $status,
        };
    }

    public static function paymentStatusColor(?string $status): string
    {
        return match (strtolower((string) $status)) {
            'paid' => 'success',
            'pending' => 'warning',
            default => 'gray',
        };
    }

    /**
     * Mirrors the Steadfast merchant app's "Payment Details" screen — which
     * consignments were cleared under a given settlement. Confirmed live
     * (2026-08-14) that the list response identifies each row by
     * `payment_id`; a few other candidates are kept as a fallback in case a
     * different Steadfast account ever returns a different key, and the
     * action simply stays hidden on a row where none of them resolve.
     */
    protected function viewPaymentDetailsAction(): Action
    {
        return Action::make('viewPaymentDetails')
            ->label(__('View'))
            ->icon(Heroicon::OutlinedEye)
            ->button()
            ->color('gray')
            ->visible(fn (array $record): bool => $this->extractPaymentId($record) !== null)
            ->modalHeading(__('Payment Details'))
            ->modalWidth(Width::TwoExtraLarge)
            ->modalSubmitAction(false)
            ->modalCancelActionLabel(__('Close'))
            ->schema(fn (array $record): array => $this->paymentDetailEntries($record));
    }

    protected function extractPaymentId(array $record): int|string|null
    {
        foreach (['payment_id', 'id', 'invoice_id', 'invoice', 'reference_id', 'sf_id'] as $key) {
            if (filled($record[$key] ?? null)) {
                return $record[$key];
            }
        }

        return null;
    }

    /**
     * Known Steadfast settlement fields (confirmed live 2026-08-14) and how
     * each should render — money for amounts, dates for timestamps, a badge
     * for the status. Anything Steadfast returns beyond this set is still
     * shown (in a collapsed "Additional Details" section below) rather than
     * silently dropped, in case the response shape changes later.
     */
    protected const SUMMARY_FIELD_TYPES = [
        'payment_id' => 'text',
        'status_label' => 'badge',
        'method' => 'badge',
        'total' => 'money',
        'amount' => 'money',
        'charges' => 'money',
        'due_bills' => 'money',
        'paid_bills' => 'money',
    ];

    protected const TIMELINE_FIELDS = ['created_at', 'ready_at', 'paid_at'];

    /**
     * @return array<int, Component>
     */
    protected function paymentDetailEntries(array $record): array
    {
        $provider = $this->activeProvider();
        $id = $this->extractPaymentId($record);

        if (! $provider || $id === null) {
            return [TextEntry::make('error')->label('')->state(__('Unable to determine this payment\'s reference.'))];
        }

        try {
            $detail = Cache::remember(
                "courier-payment-detail:{$provider->getKey()}:{$id}",
                now()->addMinutes(10),
                fn (): array => app(SteadfastCourierClient::class)->payment($provider, $id),
            );
        } catch (Throwable $exception) {
            return [TextEntry::make('error')->label('')->state($exception->getMessage())];
        }

        // Confirmed live 2026-08-14: the real response wraps the settlement
        // under a top-level "payment" key (sibling to status/alert_class/
        // message), not "data" — prefer it, falling back for safety.
        $body = data_get($detail, 'payment') ?? data_get($detail, 'data') ?? $detail;

        if (! is_array($body) || $body === []) {
            return [TextEntry::make('empty')->label('')->state(__('Steadfast returned no details for this payment.'))];
        }

        $sections = [];

        $summaryFields = collect(self::SUMMARY_FIELD_TYPES)->only(array_keys($body));

        if ($summaryFields->isNotEmpty()) {
            $sections[] = Section::make(__('Settlement Summary'))
                ->columns(4)
                ->schema($summaryFields
                    ->map(fn (string $type, string $key): TextEntry => $this->summaryEntry($key, $type, $body[$key]))
                    ->values()
                    ->all());
        }

        $timelineFields = collect(self::TIMELINE_FIELDS)->filter(fn (string $key): bool => array_key_exists($key, $body));

        if ($timelineFields->isNotEmpty()) {
            $sections[] = Section::make(__('Timeline'))
                ->columns(3)
                ->schema($timelineFields
                    ->map(fn (string $key): TextEntry => TextEntry::make($key)
                        ->label(self::fieldLabel($key))
                        ->state($body[$key])
                        ->dateTime()
                        ->placeholder('—'))
                    ->values()
                    ->all());
        }

        $consignments = $body['consignments'] ?? null;

        if (is_array($consignments) && $consignments !== []) {
            $sections[] = Section::make(__('Consignments'))
                // info-tip:keep (a live count)
                ->description(__(':count consignments cleared under this settlement', ['count' => BanglaDigits::number(count($consignments))]))
                ->schema([$this->consignmentsRepeater($consignments)]);
        }

        $shownKeys = [...array_keys($summaryFields->all()), ...$timelineFields->all(), 'consignments'];
        $leftover = collect($body)->except($shownKeys);

        if ($leftover->isNotEmpty()) {
            $sections[] = Section::make(__('Additional Details'))
                ->collapsed()
                ->schema($leftover
                    ->map(fn (mixed $value, int|string $key): TextEntry => TextEntry::make((string) $key)
                        ->label(str((string) $key)->headline())
                        ->state($this->formatDetailValue($value))
                        ->columnSpanFull())
                    ->values()
                    ->all());
        }

        return $sections !== [] ? $sections : [TextEntry::make('empty')->label('')->state(__('Steadfast returned no details for this payment.'))];
    }

    protected function summaryEntry(string $key, string $type, mixed $value): TextEntry
    {
        $entry = TextEntry::make($key)->label(self::fieldLabel($key))->state($value)->placeholder('—');

        return match ($type) {
            'money' => $entry->moneyWithoutTrailingZeroes('BDT')->weight($key === 'total' ? 'bold' : null)->color($key === 'total' ? 'success' : null),
            'badge' => $entry->badge()
                ->formatStateUsing(fn (?string $state): ?string => $key === 'status_label' ? self::paymentStatusLabel($state) : $state)
                ->color(fn (?string $state): string => $key === 'status_label' ? self::paymentStatusColor($state) : 'gray'),
            default => $entry->weight('bold'),
        };
    }

    /**
     * @param  array<int, array<string, mixed>>  $consignments
     */
    protected function consignmentsRepeater(array $consignments): RepeatableEntry
    {
        return RepeatableEntry::make('consignments')
            ->hiddenLabel()
            ->state($consignments)
            ->contained(true)
            ->schema([
                TextEntry::make('tracking_code')->label(__('Tracking Code'))->badge()->color('primary')->placeholder('—'),
                TextEntry::make('invoice')->label(__('Invoice'))->placeholder('—'),
                TextEntry::make('status')
                    ->label(__('Status'))
                    ->badge()
                    ->placeholder('—')
                    ->color(fn (?string $state): string => match ($state) {
                        'delivered' => 'success',
                        'cancelled', 'lost', 'damaged' => 'danger',
                        'partial_delivered' => 'warning',
                        default => 'gray',
                    }),
                TextEntry::make('cod_amount')->label(__('COD Amount'))->moneyWithoutTrailingZeroes('BDT')->placeholder('—'),
                TextEntry::make('recipient_name')->label(__('Recipient'))->placeholder('—'),
                TextEntry::make('recipient_phone')->label(__('Phone'))->placeholder('—'),
                TextEntry::make('recipient_address')->label(__('Address'))->placeholder('—')->wrap()->columnSpanFull(),
            ])
            ->columns(3);
    }

    /**
     * Renders a scalar as-is; a list of objects as one "key: value ·
     * key: value" line per row; and any other nested object (recursively) as
     * "key: value; key: value" — a generic fallback for any field outside
     * the confirmed shape above.
     */
    protected function formatDetailValue(mixed $value): string
    {
        if (! is_array($value)) {
            return (string) $value;
        }

        if (array_is_list($value) && isset($value[0]) && is_array($value[0])) {
            return collect($value)
                ->map(fn (array $row): string => collect($row)
                    ->map(fn ($cell, $cellKey): string => "{$cellKey}: {$this->formatDetailValue($cell)}")
                    ->implode(' · '))
                ->implode("\n");
        }

        return collect($value)
            ->map(fn ($cell, $cellKey): string => "{$cellKey}: {$this->formatDetailValue($cell)}")
            ->implode('; ');
    }
}
