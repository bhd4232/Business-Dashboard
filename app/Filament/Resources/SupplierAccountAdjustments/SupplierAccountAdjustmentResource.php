<?php

namespace App\Filament\Resources\SupplierAccountAdjustments;

use App\Filament\Clusters\Purchasing;
use App\Filament\Concerns\TrashFollowsDelete;
use App\Filament\Resources\SupplierAccountAdjustments\Pages\ManageSupplierAccountAdjustments;
use App\Filament\Resources\SupplierAccountAdjustments\Pages\TrashedSupplierAccountAdjustments;
use App\Models\SupplierAccountAdjustment;
use App\Support\BanglaDigits;
use App\Support\Lang;
use BackedEnum;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;

/**
 * Cash, shipping and ad cost of a supplier account that live outside the
 * ledgers (the old workbook, or a correction). New money is better recorded as
 * a supplier payment or an expense, which move an account balance.
 */
class SupplierAccountAdjustmentResource extends Resource
{
    protected static ?string $model = SupplierAccountAdjustment::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedAdjustmentsHorizontal;

    protected static ?string $cluster = Purchasing::class;

    protected static ?int $navigationSort = 5;

    use TrashFollowsDelete;

    protected static ?string $recordTitleAttribute = 'external_reference';

    /** An entry has no name of its own (a typed-in one has no reference): the supplier, the type and the amount name it. */
    public static function hasRecordTitle(?Model $record = null): bool
    {
        return true;
    }

    public static function getRecordTitle(?Model $record): string|Htmlable|null
    {
        if (! $record instanceof SupplierAccountAdjustment) {
            return null;
        }

        return filled($record->external_reference)
            ? (string) $record->external_reference
            : trim(($record->supplier?->name ?? __('Supplier')).' · '.__(Lang::map(SupplierAccountAdjustment::TYPES)[$record->type] ?? (string) $record->type).' · '.BanglaDigits::numberFormat((float) $record->amount, 2));
    }

    public static function getNavigationLabel(): string
    {
        return __('Account Entries');
    }

    public static function getModelLabel(): string
    {
        return __('Account Entry');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Account Entries');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            Select::make('supplier_id')
                ->label(__('Supplier'))
                ->relationship('supplier', 'name', fn ($query) => $query->where('is_active', true))
                ->searchable(['name', 'phone', 'company_name'])
                ->preload()
                ->required(),
            DatePicker::make('entry_date')
                ->label(__('Date'))
                ->default(now())
                ->required(),
            Select::make('type')
                ->label(__('Type'))
                ->options(fn (): array => collect(SupplierAccountAdjustment::TYPES)
                    ->map(fn (string $label): string => __($label))
                    ->all())
                ->required(),
            TextInput::make('amount')
                ->label(__('Amount'))
                ->numeric()
                ->prefix('৳')
                ->minValue(0.01)
                ->required(),
            Textarea::make('note')
                ->label(__('Note'))
                ->rows(2)
                ->columnSpanFull()
                ->infoTip(__('Figures kept outside the ledgers: old workbook totals or a correction. New cash, shipping or ad cost is better recorded as a supplier payment or an expense.')),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('entry_date', 'desc')
            ->columns([
                TextColumn::make('supplier.name')
                    ->label(__('Supplier'))
                    ->searchable()
                    ->sortable()
                    ->icon('heroicon-o-building-storefront')
                    ->extraCellAttributes(['class' => 'zz-identity-cell'])
                    ->description(fn (SupplierAccountAdjustment $record): string => __('Entry date').': '.($record->entry_date?->localFormat('d M Y') ?? '—')),

                TextColumn::make('type')
                    ->label(__('Type'))
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => __(Lang::map(SupplierAccountAdjustment::TYPES)[$state] ?? $state))
                    ->color(fn (string $state): string => match ($state) {
                        SupplierAccountAdjustment::TYPE_CASH => 'warning',
                        SupplierAccountAdjustment::TYPE_SHIPPING => 'success',
                        SupplierAccountAdjustment::TYPE_AD_COST => 'danger',
                        default => 'gray',
                    }),

                TextColumn::make('amount')->label(__('Amount'))->moneyWithoutTrailingZeroes('BDT')->alignEnd()->sortable(),

                TextColumn::make('entry_date')->label(__('Date'))->date()->sortable()->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('note')->label(__('Note'))->wrap()->limit(80)->toggleable()->visibleFrom('xl'),

                ViewColumn::make('phone_card')
                    ->view('filament.supplier-account-adjustments.list-card')
                    ->label('')
                    ->hiddenFrom('md'),
            ])
            ->filters([
                SelectFilter::make('supplier_id')
                    ->label(__('Supplier'))
                    ->relationship('supplier', 'name')
                    ->searchable(),
            ])
            ->recordActions([
                EditAction::make()->button()->color('primary'),
                ActionGroup::make([
                    DeleteAction::make(),
                ])
                    ->icon('heroicon-o-ellipsis-horizontal')
                    ->color('gray')
                    ->iconButton(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageSupplierAccountAdjustments::route('/'),
            'trash' => TrashedSupplierAccountAdjustments::route('/trash'),
        ];
    }
}
