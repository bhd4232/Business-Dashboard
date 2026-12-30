<?php

namespace App\Filament\Pages;

use App\Filament\Clusters\Inventory;
use App\Filament\Pages\StockDeskWidgets\StockDeskSummary;
use App\Models\Lead;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\Inventory\StockDeskService;
use App\Support\BanglaDigits;
use App\Support\InfoTip;
use App\Support\Lang;
use App\Support\MoneyFormatter;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

/**
 * Inventory → Stock desk (Noor Solar move, step 1b part 2; the "Stock" screen of the Noor staff app): record goods in, a
 * sale, a return or a count correction in one small form, see the day's and month's numbers, and read the ledger between
 * two dates (Dhaka days). Everything is a row of the ERP's stock ledger (StockDeskService); this page only shows it.
 *
 * Opening needs `inventory.view`. A sale or a return needs `inventory.sell` (or `inventory.create`); goods in and count
 * corrections need `inventory.create`. Buying prices (profit, stock value, goods-in lines) need `inventory.update`.
 */
class StockDesk extends Page implements HasTable
{
    use InteractsWithTable;

    protected static ?string $cluster = Inventory::class;

    protected static ?int $navigationSort = 5;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalculator;

    protected string $view = 'filament.pages.stock-desk';

    public static function getNavigationLabel(): string
    {
        return __('Stock desk');
    }

    public function getTitle(): string
    {
        return __('Stock desk');
    }

    public function getHeading(): string|Htmlable
    {
        return InfoTip::heading(
            __('Stock desk'),
            __('Record goods in, a sale, a return or a counted stock in one step. Each entry is a row of the stock ledger, so the product\'s stock, the website and the low-stock alert follow at once. A sale can never take the stock below 0. Dates are Dhaka days.'),
        );
    }

    /** @return array<int, string> */
    public function getPageClasses(): array
    {
        return [...parent::getPageClasses(), 'zz-card-list-page', 'zz-stock-desk-page'];
    }

    public static function canAccess(): bool
    {
        return Auth::user()?->hasPermission('inventory.view') ?? false;
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);
    }

    protected function getHeaderWidgets(): array
    {
        return [StockDeskSummary::class];
    }

    protected function getHeaderActions(): array
    {
        return [
            $this->deskAction(StockDeskService::KIND_SALE, Heroicon::OutlinedShoppingCart, 'success'),
            $this->deskAction(StockDeskService::KIND_IN, Heroicon::OutlinedArrowDownTray, 'primary'),
            $this->deskAction(StockDeskService::KIND_RETURN, Heroicon::OutlinedArrowUturnLeft, 'warning'),
            $this->deskAction(StockDeskService::KIND_ADJUST, Heroicon::OutlinedClipboardDocumentCheck, 'gray'),
        ];
    }

    public function table(Table $table): Table
    {
        $desk = app(StockDeskService::class);
        $today = now(StockDeskService::TIMEZONE);

        return $table
            ->query(fn (): Builder => $desk->ledgerQuery(null, null, null, $this->user())->with(['product', 'lead', 'creator']))
            ->heading(__('Ledger'))
            // info-tip:keep (live totals of the filtered ledger)
            ->description(fn (): string => $this->totalsLine())
            ->columns([
                TextColumn::make('created_at')
                    ->label(__('Date'))
                    ->dateTime(),
                TextColumn::make('type')
                    ->label(__('Entry'))
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => self::typeLabel($state))
                    ->color(fn (string $state): string => self::typeColor($state)),
                TextColumn::make('product.name')
                    ->label(__('Product'))
                    ->searchable()
                    ->wrap(),
                TextColumn::make('quantity')
                    ->label(__('Quantity'))
                    ->state(fn (StockMovement $record): int => $record->signed_quantity)
                    ->numeric(),
                TextColumn::make('unit_price')
                    ->label(__('Price'))
                    ->formatStateUsing(fn ($state): string => MoneyFormatter::screenCurrency((float) $state))
                    ->placeholder('—'),
                TextColumn::make('amount')
                    ->label(__('Amount'))
                    ->state(fn (StockMovement $record): ?string => $record->unit_price === null ? null : MoneyFormatter::screenCurrency(abs((int) $record->quantity) * (float) $record->unit_price))
                    ->placeholder('—'),
                TextColumn::make('customer_name')
                    ->label(__('Customer'))
                    ->description(fn (StockMovement $record): ?string => $record->customer_phone)
                    ->placeholder('—')
                    ->toggleable(),
                TextColumn::make('lead.reference')
                    ->label(__('Lead'))
                    ->state(fn (StockMovement $record): ?string => $record->lead ? ($record->lead->reference ?: $record->lead->name) : null)
                    ->placeholder('—')
                    ->toggleable(),
                TextColumn::make('creator.name')
                    ->label(__('By'))
                    ->placeholder('—')
                    ->toggleable(),
                TextColumn::make('note')
                    ->label(__('Note'))
                    ->limit(60)
                    ->placeholder('—')
                    ->toggleable(),
                ViewColumn::make('phone_card')
                    ->view('filament.stock-desk.ledger-card')
                    ->label('')
                    ->hiddenFrom('md'),
            ])
            ->filters([
                Filter::make('dates')
                    ->label(__('Dates'))
                    ->schema([
                        DatePicker::make('from')->label(__('From'))->default($today->copy()->startOfMonth()->toDateString()),
                        DatePicker::make('to')->label(__('To'))->default($today->toDateString()),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when($desk->dayStart($data['from'] ?? null), fn (Builder $inner, $start) => $inner->where('created_at', '>=', $start))
                        ->when($desk->dayStart($data['to'] ?? null), fn (Builder $inner, $end) => $inner->where('created_at', '<', $end->addDay()))),
                SelectFilter::make('type')
                    ->label(__('Entry'))
                    ->options(fn (): array => collect($desk->seesBuyingPrices($this->user()) ? StockDeskService::LEDGER_TYPES : ['sale', 'return'])
                        ->mapWithKeys(fn (string $type): array => [$type => self::typeLabel($type)])
                        ->all()),
            ])
            ->defaultSort('created_at', 'desc')
            ->emptyStateHeading(__('Nothing recorded in these dates'));
    }

    /** The totals line above the ledger: what the filters show now. */
    public function totalsLine(): string
    {
        $totals = app(StockDeskService::class)->ledgerTotals($this->getFilteredTableQuery());

        return __(':entries entries · :units pieces · :amount', [
            'entries' => BanglaDigits::numberFormat($totals['entries']),
            'units' => BanglaDigits::numberFormat($totals['units']),
            'amount' => MoneyFormatter::screenCurrency($totals['amount']),
        ]);
    }

    protected function deskAction(string $kind, Heroicon $icon, string $color): Action
    {
        $label = __(StockDeskService::KIND_LABELS[$kind]);
        $desk = app(StockDeskService::class);

        $fields = [
            Select::make('product_id')
                ->label(__('Product'))
                ->required()
                ->searchable()
                ->getSearchResultsUsing(fn (string $search): array => Product::query()
                    ->where('has_variants', false)
                    ->where(fn (Builder $query) => $query->where('name', 'like', '%'.addcslashes($search, '%_\\').'%')->orWhere('sku', 'like', '%'.addcslashes($search, '%_\\').'%'))
                    ->orderBy('name')
                    ->limit(50)
                    ->get(['id', 'name', 'stock'])
                    ->mapWithKeys(fn (Product $product): array => [$product->getKey() => $product->name.' ('.__('stock :count', ['count' => (int) $product->stock]).')'])
                    ->all())
                ->getOptionLabelUsing(fn ($value): ?string => Product::query()->find($value)?->name),
        ];

        if ($kind === StockDeskService::KIND_ADJUST) {
            $fields[] = TextInput::make('counted')
                ->label(__('Counted quantity'))
                ->required()
                ->integer()
                ->minValue(0)
                ->infoTip(__('The number of pieces actually on the shelf. The stock is set to this number.'));
            $fields[] = Textarea::make('note')
                ->label(__('Why'))
                ->required()
                ->maxLength(1000);
        } else {
            $fields[] = TextInput::make('quantity')
                ->label(__('Quantity'))
                ->required()
                ->integer()
                ->minValue(1)
                ->maxValue(StockDeskService::MAX_QUANTITY);
            $fields[] = TextInput::make('unit_price')
                ->label(__('Price of one piece'))
                ->numeric()
                ->minValue(0);

            if ($kind !== StockDeskService::KIND_IN) {
                $fields[] = TextInput::make('customer_name')->label(__('Customer name'))->maxLength(120);
                $fields[] = TextInput::make('customer_phone')->label(__('Customer phone'))->tel()->maxLength(30);
                $fields[] = Select::make('lead_id')
                    ->label(__('Lead'))
                    ->searchable()
                    ->getSearchResultsUsing(fn (string $search): array => Lead::query()
                        ->where(fn (Builder $query) => $query
                            ->where('name', 'like', '%'.addcslashes($search, '%_\\').'%')
                            ->orWhere('phone', 'like', '%'.addcslashes($search, '%_\\').'%')
                            ->orWhere('reference', 'like', '%'.addcslashes($search, '%_\\').'%'))
                        ->latest('id')
                        ->limit(30)
                        ->get(['id', 'name', 'reference'])
                        ->mapWithKeys(fn (Lead $lead): array => [$lead->getKey() => trim(($lead->reference ? $lead->reference.' · ' : '').$lead->name)])
                        ->all())
                    ->getOptionLabelUsing(fn ($value): ?string => Lead::query()->find($value)?->name);
            }

            $fields[] = Textarea::make('note')->label(__('Note'))->maxLength(1000);
        }

        return Action::make('desk_'.$kind)
            ->label($label)
            ->icon($icon)
            ->color($color)
            // The sale is the everyday entry: it stays a button on a phone, the others are in the page menu.
            ->extraAttributes($kind === StockDeskService::KIND_SALE ? ['data-header-pinned' => true] : [])
            ->modalHeading($label)
            ->visible(fn (): bool => ($user = $this->user()) !== null && $desk->canRecord($user, $kind))
            ->schema($fields)
            ->action(function (array $data, Action $action) use ($kind, $desk): void {
                $product = Product::query()->find($data['product_id'] ?? null);

                if ($product === null) {
                    Notification::make()->title(__('Choose a product.'))->danger()->send();
                    $action->halt();

                    return;
                }

                try {
                    $movement = $desk->record($product, $kind, $data, $this->user());
                } catch (ValidationException $exception) {
                    Notification::make()->title(collect($exception->errors())->flatten()->first() ?: __('The stock change was not saved.'))->danger()->send();
                    $action->halt();

                    return;
                }

                Notification::make()
                    ->title(__('Saved: :product now has :count in stock.', ['product' => $product->name, 'count' => (int) $product->fresh()->stock]))
                    ->body($movement->type === 'adjustment' ? __('Corrected by :count.', ['count' => $movement->quantity]) : null)
                    ->success()
                    ->send();
            });
    }

    public static function typeColor(string $type): string
    {
        return match ($type) {
            'sale' => 'success',
            'purchase' => 'primary',
            'return' => 'warning',
            default => 'gray',
        };
    }

    public static function typeLabel(string $type): string
    {
        $kind = array_search($type, StockDeskService::KINDS, true);

        return $kind === false ? (Lang::map(StockMovement::TYPES)[$type] ?? $type) : __(StockDeskService::KIND_LABELS[$kind]);
    }

    protected function user(): ?User
    {
        $user = Auth::user();

        return $user instanceof User ? $user : null;
    }
}
