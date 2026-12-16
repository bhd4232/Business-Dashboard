<?php

namespace App\Filament\Resources\Purchases\Schemas;

use App\Models\Purchase;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\View;
use Filament\Schemas\Components\Wizard\Step;

/**
 * The "Create purchase" page as five short steps (owner request 2026-11-05, design Option B): Supplier, Items, Costs,
 * Trade documents (optional) and Review. It reuses the field definitions and the total rules of {@see PurchaseForm}, so a
 * purchase made here is saved exactly like one made in the edit form; only the layout and the way products are added differ.
 */
class PurchaseWizard extends PurchaseForm
{
    /** Status choices on a new purchase — Cancelled makes no sense before anything exists. */
    public const NEW_STATUSES = [
        Purchase::STATUS_DRAFT => 'Draft',
        Purchase::STATUS_CHINA_PURCHASED => 'China purchased',
    ];

    /**
     * @return array<int, Step>
     */
    public static function steps(): array
    {
        return [
            self::supplierStep(),
            self::itemsStep(),
            self::costsStep(),
            self::tradeStep(),
            self::reviewStep(),
        ];
    }

    protected static function supplierStep(): Step
    {
        return Step::make(__('Supplier'))
            ->key('supplier')
            // info-tip:keep (step subtitle: names what the step is for)
            ->description(__('Who you buy from'))
            ->icon('heroicon-o-building-storefront')
            ->schema([
                self::supplierField(),

                DatePicker::make('purchase_date')
                    ->label(__('Purchase Date'))
                    ->default(now())
                    ->live()
                    ->required(),

                self::warehouseField(),

                TextInput::make('purchase_number')
                    ->label(__('Purchase Number'))
                    ->default(fn (): string => Purchase::nextPurchaseNumber())
                    ->live(onBlur: true)
                    ->required()
                    ->unique(ignoreRecord: true)
                    // A purchase in Trash still holds its number (the unique index is unchanged).
                    ->validationMessages(['unique' => __('This is already used, possibly by an item in Trash. Use another one, or restore or permanently delete the one in Trash.')])
                    ->maxLength(255),
            ])
            ->columns(['default' => 1, 'md' => 2]);
    }

    protected static function itemsStep(): Step
    {
        return Step::make(__('Items'))
            ->key('items')
            // info-tip:keep (step subtitle: names what the step is for)
            ->description(__('What you buy'))
            ->icon('heroicon-o-cube')
            ->schema([
                self::productSearchField(),

                self::itemCardsRepeater(),

                View::make('filament.purchases.wizard-items')
                    ->columnSpanFull(),
            ])
            ->columns(1);
    }

    protected static function costsStep(): Step
    {
        return Step::make(__('Costs'))
            ->key('costs')
            // info-tip:keep (step subtitle: names what the step is for)
            ->description(__('China to Bangladesh'))
            ->icon('heroicon-o-truck')
            ->schema([
                Section::make(__('China to BD Costs'))
                    ->infoTip(__('Leave a cost at 0 if it does not apply to this purchase.'))
                    ->schema([
                        ...self::chinaToBdCostFields(),
                        Actions::make([
                            self::addCustomCostFieldAction(),
                        ])->columnSpanFull(),
                        self::customCostsRepeater(),
                    ])
                    ->columns(['default' => 1, 'sm' => 2, 'lg' => 3]),

                Section::make(__('Costs After Arrival'))
                    ->infoTip(__('Packaging, ad and other costs paid per product after the goods reached the house. They feed the Supplier Report and do not change the purchase total.'))
                    ->collapsible()
                    ->collapsed()
                    ->schema([
                        self::productCostsRepeater(),
                    ]),
            ])
            ->columns(1);
    }

    protected static function tradeStep(): Step
    {
        return Step::make(__('Trade documents'))
            ->key('trade')
            // info-tip:keep (step subtitle: names what the step is for)
            ->description(__('Optional'))
            ->icon('heroicon-o-document-text')
            ->schema([
                Section::make(__('Trade Documents'))
                    ->infoTip(__('Feeds the printable PI / CI / PL documents (Purchase > Generate PI/CI/PL). CI and PL also need Delivery Terms, Port of Loading, and Port of Discharge filled in below before they can be generated.'))
                    ->schema(self::tradeDocumentFields())
                    ->columns(['default' => 1, 'md' => 2]),

                Section::make(__('Document Tracking'))
                    ->collapsible()
                    ->collapsed()
                    ->schema(self::documentNumberFields())
                    ->columns(['default' => 1, 'md' => 3]),
            ])
            ->columns(1);
    }

    protected static function reviewStep(): Step
    {
        return Step::make(__('Review'))
            ->key('review')
            // info-tip:keep (step subtitle: names what the step is for)
            ->description(__('Check and create'))
            ->icon('heroicon-o-check-circle')
            ->schema([
                View::make('filament.purchases.wizard-review')
                    ->columnSpanFull(),

                Section::make(__('Status'))
                    ->schema([
                        ToggleButtons::make('status')
                            ->hiddenLabel()
                            ->options(array_map(fn (string $label): string => __($label), self::NEW_STATUSES))
                            ->default('draft')
                            ->inline()
                            ->grouped()
                            ->required()
                            ->live(),

                        View::make('filament.purchases.wizard-status-hint'),

                        Toggle::make('update_cost_price')
                            ->label(__('Update product cost price'))
                            ->default(false),
                    ])
                    ->columns(1),

                Section::make(__('Totals'))
                    ->schema([
                        // Worked out by setPurchaseTotals() and shown in the summary above; kept as hidden state so they are saved.
                        Hidden::make('subtotal'),
                        Hidden::make('total_amount'),
                        Hidden::make('due_amount'),

                        TextInput::make('discount')
                            ->label(__('Discount'))
                            ->numeric()
                            ->prefix('৳')
                            ->default(0)
                            ->minValue(0)
                            ->required()
                            ->live(onBlur: true)
                            ->afterStateUpdated(fn (Get $get, Set $set) => self::setPurchaseTotals($get, $set)),

                        TextInput::make('vat')
                            ->label(__('VAT'))
                            ->numeric()
                            ->prefix('৳')
                            ->default(0)
                            ->minValue(0)
                            ->required()
                            ->live(onBlur: true)
                            ->afterStateUpdated(fn (Get $get, Set $set) => self::setPurchaseTotals($get, $set)),

                        TextInput::make('paid_amount')
                            ->label(__('Paid now'))
                            ->numeric()
                            ->prefix('৳')
                            ->default(0)
                            ->minValue(0)
                            ->required()
                            ->live(onBlur: true)
                            ->afterStateUpdated(fn (Get $get, Set $set) => self::setPurchaseTotals($get, $set)),
                    ])
                    ->columns(['default' => 1, 'sm' => 3]),

                Section::make(__('Note'))
                    // info-tip:keep (a one-word label, not an instruction)
                    ->description(__('Optional'))
                    ->collapsible()
                    ->schema([
                        Textarea::make('note')
                            ->hiddenLabel()
                            ->rows(3),
                    ]),
            ])
            ->columns(1);
    }
}
