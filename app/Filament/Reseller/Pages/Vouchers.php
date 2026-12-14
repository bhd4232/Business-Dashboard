<?php

namespace App\Filament\Reseller\Pages;

use App\Filament\Reseller\Concerns\ForApprovedResellers;
use App\Models\ResellerBalanceVoucher;
use App\Support\InfoTip;
use App\Support\MoneyFormatter;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Support\Enums\Size;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;

/**
 * The vouchers (payment receipts) staff made when they paid one of the
 * reseller's zero-condition orders from the reseller's balance. Read-only;
 * each can be downloaded as a PDF. Every query is scoped to the logged-in
 * reseller, so another reseller's voucher can't be seen by id.
 */
class Vouchers extends Page implements HasTable
{
    use ForApprovedResellers;
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedReceiptPercent;

    protected static ?int $navigationSort = 8;

    protected string $view = 'filament.reseller.pages.vouchers';

    public function getTitle(): string
    {
        return __('Vouchers');
    }

    public function getHeading(): string|Htmlable
    {
        return InfoTip::heading(
            __('Vouchers'),
            __('When the store pays one of your zero-condition orders from your balance, a voucher is made here. It shows what was taken for the products and the delivery charge, and from which part of your balance. You can download each one.'),
        );
    }

    public static function getNavigationLabel(): string
    {
        return __('Vouchers');
    }

    public function table(Table $table): Table
    {
        $currency = $this->currency();

        return $table
            ->query(fn (): Builder => ResellerBalanceVoucher::query()
                ->with('order')
                ->where('customer_id', $this->reseller()->getKey()))
            ->extraAttributes(['class' => 'rp-card-table rp-list-table'])
            ->columns([
                // Phone: one card per voucher with its own Download button (the other columns show from md up).
                ViewColumn::make('card')
                    ->label('')
                    ->view('filament.reseller.columns.voucher-card')
                    ->viewData(['currency' => $currency])
                    ->hiddenFrom('md'),
                TextColumn::make('voucher_number')
                    ->label(__('Voucher'))
                    ->description(fn (ResellerBalanceVoucher $record): ?string => $record->created_at?->translatedFormat('j M Y, g:i A'))
                    ->searchable()
                    ->weight('bold')
                    ->visibleFrom('md'),
                TextColumn::make('order.order_number')
                    ->label(__('Order'))
                    ->searchable()
                    ->visibleFrom('md'),
                TextColumn::make('product_amount')
                    ->label(__('Products'))
                    ->formatStateUsing(fn ($state): string => MoneyFormatter::screenCurrency((float) $state, $currency))
                    ->visibleFrom('md'),
                TextColumn::make('delivery_charge')
                    ->label(__('Delivery charge'))
                    ->formatStateUsing(fn ($state): string => MoneyFormatter::screenCurrency((float) $state, $currency))
                    ->visibleFrom('md'),
                TextColumn::make('from_deposit')
                    ->label(__('From deposit'))
                    ->formatStateUsing(fn ($state): string => MoneyFormatter::screenCurrency((float) $state, $currency))
                    ->visibleFrom('md'),
                TextColumn::make('from_earnings')
                    ->label(__('From earnings'))
                    ->formatStateUsing(fn ($state): string => MoneyFormatter::screenCurrency((float) $state, $currency))
                    ->visibleFrom('md'),
                TextColumn::make('total')
                    ->label(__('Total taken'))
                    ->state(fn (ResellerBalanceVoucher $record): string => MoneyFormatter::screenCurrency($record->totalAmount(), $currency))
                    ->weight('bold')
                    ->visibleFrom('md'),
            ])
            ->recordActions([
                Action::make('download')
                    ->label(__('Download'))
                    ->icon(Heroicon::OutlinedArrowDownTray)
                    ->button()
                    ->color('gray')
                    ->size(Size::Small)
                    ->url(fn (ResellerBalanceVoucher $record): string => route('reseller.portal.vouchers.pdf', $record)),
            ])
            ->defaultSort('id', 'desc')
            ->emptyStateHeading(__('No vouchers yet'))
            ->emptyStateDescription(__('When the store pays one of your zero-condition orders from your balance, the voucher appears here with its PDF download.'))
            ->emptyStateIcon(Heroicon::OutlinedReceiptPercent)
            ->paginated([10, 25, 50]);
    }
}
