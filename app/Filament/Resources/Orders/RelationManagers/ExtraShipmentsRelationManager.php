<?php

namespace App\Filament\Resources\Orders\RelationManagers;

use App\Models\Order;
use App\Models\OrderExtraShipment;
use App\Models\Product;
use App\Services\CompanyStorageService;
use App\Services\OrderExtraShipmentService;
use App\Support\CompanyMedia;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use App\Support\Lang;

/**
 * Things sent to the customer after the order -- a missing item, a bag, a gift -- with the delivery charge, who paid
 * it, and photo / video proof (owner request 2026-11-15). A record can be changed until the order is delivered (the stock, cost and reseller charge follow); it is never deleted.
 */
class ExtraShipmentsRelationManager extends RelationManager
{
    protected static string $relationship = 'extraShipments';

    protected static ?string $title = 'Extra shipments';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('Extra shipments');
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('reason')
                ->label(__('Why is this being sent?'))
                ->options(fn (): array => collect(OrderExtraShipment::REASONS)->map(fn (string $label): string => __($label))->all())
                ->required()
                ->native(false),
            DatePicker::make('sent_on')->label(__('Sent on'))->default(now())->required(),
            Repeater::make('items')
                ->label(__('What is being sent'))
                ->schema([
                    Select::make('product_id')
                        ->label(__('Product (leaves stock)'))
                        ->options(fn (): array => Product::query()->where('is_active', true)->orderBy('name')->limit(200)->pluck('name', 'id')->all())
                        ->searchable()
                        ->getSearchResultsUsing(fn (string $search): array => Product::query()->where('is_active', true)->where('name', 'like', "%{$search}%")->limit(50)->pluck('name', 'id')->all())
                        ->live(),
                    TextInput::make('name')
                        ->label(__('Name'))
                        ->infoTip(__('For something that is not a product in the list, such as a bag, type its name. A product picked from the list is taken out of stock.'))
                        ->required(fn (Get $get): bool => blank($get('product_id')))
                        ->maxLength(255),
                    TextInput::make('quantity')->label(__('Quantity'))->numeric()->integer()->minValue(1)->default(1)->required(),
                ])
                ->columns(['default' => 1, 'md' => 3])
                ->minItems(1)
                ->defaultItems(1)
                ->columnSpanFull(),
            Select::make('charge_paid_by')
                ->label(__('Delivery charge'))
                ->options([
                    OrderExtraShipment::PAID_BY_NONE => __(Lang::map(OrderExtraShipment::PAID_BY)['none']),
                    OrderExtraShipment::PAID_BY_CUSTOMER => __(Lang::map(OrderExtraShipment::PAID_BY)['customer']),
                    OrderExtraShipment::PAID_BY_SHOP => __(Lang::map(OrderExtraShipment::PAID_BY)['shop']),
                ])
                ->default(OrderExtraShipment::PAID_BY_NONE)
                ->required()
                ->native(false)
                ->live()
                ->infoTip(fn (?Order $record): ?string => $record?->reseller_customer_id
                    ? __('This is a reseller\'s order: a charge we paid is taken from the reseller\'s balance.')
                    : __('A charge we paid is added to this order\'s costs.')),
            TextInput::make('delivery_charge')
                ->label(__('Charge amount'))
                ->numeric()
                ->prefix('৳')
                ->minValue(0)
                ->visible(fn (Get $get): bool => $get('charge_paid_by') !== OrderExtraShipment::PAID_BY_NONE)
                ->required(fn (Get $get): bool => $get('charge_paid_by') !== OrderExtraShipment::PAID_BY_NONE),
            TextInput::make('courier_name')->label(__('Courier'))->maxLength(255),
            TextInput::make('tracking_id')->label(__('Tracking ID'))->maxLength(255),
            TextInput::make('tracking_link')->label(__('Tracking link'))->url()->maxLength(1000)->columnSpanFull(),
            FileUpload::make('proofs')
                ->label(__('Proof (photo or video)'))
                ->infoTip(__('At least one photo or video is required, for example the parcel being packed or the handover receipt.'))
                ->multiple()
                ->required()
                ->minFiles(1)
                ->maxFiles(8)
                ->maxSize(12288)
                ->validationMessages(['max' => __('This file is larger than 12 MB. Please compress it first, then upload it again.')])
                ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp', 'video/mp4', 'video/quicktime', 'video/webm'])
                ->disk(fn (): string => CompanyMedia::publicDiskName())
                ->directory(fn (): string => app(CompanyStorageService::class)->publicDirectory($this->getOwnerRecord()->company, 'extra-shipment-proofs'))
                ->fetchFileInformation(false)
                ->getUploadedFileUsing(CompanyMedia::publicFileMetadataCallback())
                ->columnSpanFull(),
            Textarea::make('note')->label(__('Note'))->rows(2)->columnSpanFull(),
        ])->columns(['default' => 1, 'md' => 2]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->extraAttributes(['class' => 'zz-rm-table zz-rm-extra'])
            ->recordActionsColumnLabel(__('Action'))
            ->modifyQueryUsing(fn ($query) => $query->with('items'))
            ->columns([
                ViewColumn::make('card')
                    ->label('')
                    ->view('filament.orders.relation-cards.extra-shipment')
                    ->hiddenFrom('md'),
                TextColumn::make('sent_on')->label(__('Sent on'))->date('d M Y')->sortable()->visibleFrom('md'),
                TextColumn::make('reason')->label(__('Why'))->badge()->visibleFrom('md')->formatStateUsing(fn (string $state): string => __(Lang::map(OrderExtraShipment::REASONS)[$state] ?? $state)),
                TextColumn::make('items_text')->label(__('Sent'))->state(fn (OrderExtraShipment $record): string => $record->itemsText())->wrap()->visibleFrom('md'),
                TextColumn::make('delivery_charge')
                    ->label(__('Delivery charge'))
                    ->moneyWithoutTrailingZeroes('BDT')
                    ->visibleFrom('md')
                    ->description(fn (OrderExtraShipment $record): string => __(Lang::map(OrderExtraShipment::PAID_BY)[$record->charge_paid_by] ?? $record->charge_paid_by)),
                TextColumn::make('tracking_id')->label(__('Tracking ID'))->placeholder('-')->copyable()->visibleFrom('md'),
                TextColumn::make('proofs')->label(__('Proof'))->state(fn (OrderExtraShipment $record): string => (string) count($record->proofs ?? []))->visibleFrom('md'),
            ])
            ->defaultSort('sent_on', 'desc')
            ->headerActions([
                CreateAction::make()
                    ->label(__('Record extra shipment'))
                    ->using(function (array $data) {
                        return app(OrderExtraShipmentService::class)->record($this->getOwnerRecord(), $data, auth()->user());
                    }),
            ])
            ->recordActions([
                EditAction::make()
                    ->visible(fn (OrderExtraShipment $record): bool => $record->isEditable())
                    ->mutateRecordDataUsing(function (array $data, OrderExtraShipment $record): array {
                        $data['items'] = $record->items->map(fn ($item): array => [
                            'product_id' => $item->product_id,
                            'name' => $item->name,
                            'quantity' => $item->quantity,
                        ])->all();
                        $data['proofs'] = collect($record->proofs ?? [])->pluck('path')->all();

                        return $data;
                    })
                    ->using(fn (OrderExtraShipment $record, array $data) => app(OrderExtraShipmentService::class)->update($record, $data, auth()->user())),
                Action::make('proof')
                    ->label(__('See proof'))
                    ->icon('heroicon-o-photo')
                    ->modalHeading(__('Proof'))
                    ->modalContent(fn (OrderExtraShipment $record): View => view('filament.orders.extra-shipment-proofs', ['shipment' => $record]))
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel(__('Close')),
            ]);
    }
}
