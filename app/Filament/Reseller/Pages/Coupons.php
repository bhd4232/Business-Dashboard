<?php

namespace App\Filament\Reseller\Pages;

use App\Filament\Reseller\Concerns\ForApprovedResellers;
use App\Models\ResellerCoupon;
use App\Support\BanglaDigits;
use App\Support\InfoTip;
use App\Support\MoneyFormatter;
use App\Support\TypeToConfirmDelete;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Enums\Size;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Phase 2 coupons: the reseller's own discount codes for their own
 * store. The discount comes off the reseller's own profit (never below
 * zero on an order); ZamZam's base price is unchanged. Only this
 * reseller's coupons are listed, added, switched on/off or deleted.
 */
class Coupons extends Page implements HasTable
{
    use ForApprovedResellers;
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTag;

    protected static ?int $navigationSort = 19;

    protected string $view = 'filament.reseller.pages.coupons';

    public static function getNavigationLabel(): string
    {
        return __('My coupons');
    }

    public function getTitle(): string
    {
        return __('My coupons');
    }

    public function getHeading(): string|Htmlable
    {
        return InfoTip::heading(
            __('My coupons'),
            __('Discount codes for your own store. The discount comes off your own profit on that order, never more than your profit on it.'),
        );
    }

    public function table(Table $table): Table
    {
        $resellerId = (int) $this->reseller()->getKey();

        return $table
            ->stackedOnMobile()
            ->query(fn (): Builder => ResellerCoupon::query()
                ->where('reseller_customer_id', $resellerId))
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('code')
                    ->label(__('Code'))
                    ->searchable(),
                TextColumn::make('discount')
                    ->label(__('Discount'))
                    ->state(fn (ResellerCoupon $record): string => $record->type === ResellerCoupon::TYPE_FIXED
                        ? MoneyFormatter::screenCurrency((float) $record->value, $this->currency())
                        : BanglaDigits::number(rtrim(rtrim(number_format((float) $record->value, 2), '0'), '.')).'%'),
                TextColumn::make('is_active')
                    ->label(__('Status'))
                    ->state(fn (ResellerCoupon $record): string => $record->is_active ? __('On') : __('Off')),
                TextColumn::make('used')
                    ->label(__('Used'))
                    ->state(fn (ResellerCoupon $record): string => BanglaDigits::number($record->usedCount()
                        .($record->usage_limit !== null ? ' / '.$record->usage_limit : ''))),
                TextColumn::make('expires_at')
                    ->label(__('Expires'))
                    ->dateTime('j M Y')
                    ->placeholder('—')
                    ->sortable(),
            ])
            ->headerActions([
                Action::make('addCoupon')
                    ->label(__('Add coupon'))
                    ->icon(Heroicon::OutlinedPlus)
                    ->modalSubmitActionLabel(__('Add'))
                    ->schema([
                        TextInput::make('code')
                            ->label(__('Code'))
                            ->placeholder(__('For example: EID10'))
                            ->maxLength(40)
                            ->required()
                            ->rule(fn (): \Closure => function (string $attribute, mixed $value, \Closure $fail): void {
                                $exists = ResellerCoupon::query()
                                    ->where('reseller_customer_id', $this->reseller()->getKey())
                                    ->where('code', ResellerCoupon::normalizeCode((string) $value))
                                    ->exists();

                                if ($exists) {
                                    $fail(__('You already have a coupon with this code.'));
                                }
                            }),
                        Select::make('type')
                            ->label(__('Discount type'))
                            ->options([
                                ResellerCoupon::TYPE_PERCENT => __('Percentage (%)'),
                                ResellerCoupon::TYPE_FIXED => __('Fixed amount'),
                            ])
                            ->default(ResellerCoupon::TYPE_PERCENT)
                            ->required(),
                        TextInput::make('value')
                            ->label(__('Discount'))
                            ->numeric()
                            ->minValue(0.01)
                            ->required()
                            ->infoTip(__('On each order the discount is capped at your profit on that order.')),
                        DateTimePicker::make('starts_at')
                            ->label(__('Starts'))
                            ->nullable(),
                        DateTimePicker::make('expires_at')
                            ->label(__('Expires'))
                            ->nullable()
                            ->after('starts_at'),
                        TextInput::make('usage_limit')
                            ->label(__('Usage limit'))
                            ->numeric()
                            ->minValue(1)
                            ->nullable()
                            ->infoTip(__('Leave empty for no limit.')),
                    ])
                    ->action(function (array $data): void {
                        ResellerCoupon::query()->create([
                            'company_id' => $this->reseller()->company_id,
                            'reseller_customer_id' => $this->reseller()->getKey(),
                            'code' => ResellerCoupon::normalizeCode($data['code']),
                            'type' => $data['type'],
                            'value' => round((float) $data['value'], 2),
                            'is_active' => true,
                            'starts_at' => $data['starts_at'] ?? null,
                            'expires_at' => $data['expires_at'] ?? null,
                            'usage_limit' => filled($data['usage_limit'] ?? null) ? (int) $data['usage_limit'] : null,
                        ]);

                        Notification::make()
                            ->success()
                            ->title(__('Coupon added'))
                            ->send();
                    }),
            ])
            ->recordActions([
                Action::make('toggleCoupon')
                    ->label(fn (ResellerCoupon $record): string => $record->is_active ? __('Turn off') : __('Turn on'))
                    ->button()
                    ->color('gray')
                    ->size(Size::Small)
                    ->action(function (ResellerCoupon $record): void {
                        abort_unless((int) $record->reseller_customer_id === (int) $this->reseller()->getKey(), 404);

                        $record->update(['is_active' => ! $record->is_active]);
                    }),
                TypeToConfirmDelete::apply(Action::make('deleteCoupon')
                    ->label(__('Delete'))
                    ->icon(Heroicon::OutlinedTrash)
                    ->button()
                    ->color('gray')
                    ->size(Size::Small)
                    ->requiresConfirmation()
                    ->modalHeading(__('Delete this coupon?'))
                    ->action(function (ResellerCoupon $record): void {
                        abort_unless((int) $record->reseller_customer_id === (int) $this->reseller()->getKey(), 404);

                        $record->delete();

                        Notification::make()
                            ->success()
                            ->title(__('Coupon deleted'))
                            ->send();
                    })),
            ])
            ->searchPlaceholder(__('Search coupons...'));
    }
}
