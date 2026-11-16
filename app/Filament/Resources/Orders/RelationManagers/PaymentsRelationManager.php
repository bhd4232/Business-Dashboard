<?php

namespace App\Filament\Resources\Orders\RelationManagers;

use App\Filament\Concerns\HasTrashView;
use App\Models\OrderPayment;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\Summarizers\Sum;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Livewire\Attributes\On;
use App\Support\Lang;

/**
 * Order-level "Payments History" ledger (OrderPayment) — every add/edit/
 * delete here recomputes Order::paid_amount/due_amount via
 * OrderPayment::booted() -> Order::recalculatePaidAmount(). See
 * Order::payments() and OrderForm's dehydrated(false)-on-edit paid_amount/
 * due_amount fields for the rest of this flow.
 *
 * Each action below dispatches 'order-payment-updated' after it completes,
 * so EditOrder/ViewOrder (the pages that embed this relation manager) can
 * refresh their own display of paid_amount/due_amount immediately — those
 * two fields live on the *parent* record, not this table, so nothing here
 * would otherwise tell the parent page anything changed underneath it.
 *
 * Delete moves a payment to this table's Trash (owner request 2026-11-01): the
 * order's paid / due amounts and the account balance drop at once, and Restore
 * puts them back (OrderPayment::booted() saved / deleted handlers).
 */
class PaymentsRelationManager extends RelationManager
{
    use HasTrashView;

    protected static string $relationship = 'payments';

    protected static ?string $title = 'Payments History';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('Payments History');
    }

    /**
     * The edit page changes the ledger when staff type a new Advance / paid amount (OrderPaidAmountService); having a
     * listener makes this table draw itself again so the rows shown are the rows saved.
     */
    #[On('order-payment-updated')]
    public function redrawAfterPaymentChange(): void {}

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('type')->label(__('Type'))
                ->options(Lang::map(OrderPayment::TYPES))
                ->default(OrderPayment::TYPE_ADVANCE)
                ->native(false)
                ->required(),
            // The payment method is the account the money came into (Cash,
            // bKash, bank… from the Accounts page), so the payment posts to
            // that account's ledger and finance updates by itself. The
            // generic method list is only a fallback for a company that has
            // no money accounts set up yet.
            Select::make('account_id')
                ->label(__('Payment Method'))
                ->options(fn (): array => OrderPayment::accountOptions())
                ->searchable()
                ->native(false)
                ->visible(fn (): bool => OrderPayment::accountOptions() !== [])
                ->required(fn (): bool => OrderPayment::accountOptions() !== [])
                ->infoTip(__('The account the payment was received into. Its balance updates automatically.')),
            Select::make('method')->label(__('Method'))
                ->options(Lang::map(OrderPayment::METHODS))
                ->default('cash')
                ->native(false)
                ->visible(fn (): bool => OrderPayment::accountOptions() === [])
                ->required(fn (): bool => OrderPayment::accountOptions() === []),
            TextInput::make('amount')->label(__('Amount'))
                ->numeric()
                ->prefix('৳')
                ->minValue(0.01)
                ->required(),
            DatePicker::make('paid_at')->label(__('Paid at'))
                ->default(now())
                ->native(false)
                ->required(),
            Textarea::make('note')->label(__('Note'))
                ->rows(2)
                ->columnSpanFull(),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->extraAttributes(['class' => 'zz-rm-table zz-rm-payments'])
            ->modifyQueryUsing(fn (Builder $query): Builder => $this->trashQuery($query->with('account')))
            // A payment has no name: the Delete confirmation asks for "Payment #12 (150.00)".
            ->recordTitle(fn (OrderPayment $record): string => __('Payment').' #'.$record->getKey().' ('.$record->amount.')')
            ->recordActionsColumnLabel(__('Action'))
            ->columns([
                ViewColumn::make('card')
                    ->label('')
                    ->view('filament.orders.relation-cards.payment')
                    ->hiddenFrom('md'),
                TextColumn::make('type')->label(__('Type'))
                    ->badge()
                    ->visibleFrom('md')
                    ->formatStateUsing(fn (string $state): string => Lang::map(OrderPayment::TYPES)[$state] ?? str($state)->headline()->toString()),
                TextColumn::make('method')
                    ->label(__('Payment Method'))
                    ->badge()
                    ->visibleFrom('md')
                    ->formatStateUsing(fn (OrderPayment $record, string $state): string => $record->account?->name
                        ?? Lang::map(OrderPayment::METHODS)[$state]
                        ?? str($state)->headline()->toString()),
                TextColumn::make('amount')->label(__('Amount'))
                    ->moneyWithoutTrailingZeroes('BDT')
                    ->visibleFrom('md')
                    ->summarize(Sum::make()->moneyWithoutTrailingZeroes('BDT')->hidden(fn (): bool => $this->showTrash)),
                TextColumn::make('paid_at')->label(__('Paid at'))->date()->visibleFrom('md'),
                TextColumn::make('receivedBy.name')->label(__('Received By'))->placeholder(__('System'))->visibleFrom('md'),
                TextColumn::make('note')->label(__('Note'))->limit(40)->placeholder('-')->visibleFrom('md')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('paid_at', 'desc')
            ->headerActions([
                $this->trashToggleAction(),
                CreateAction::make()
                    ->hidden(fn (): bool => $this->showTrash)
                    ->after(fn () => $this->dispatch('order-payment-updated')),
            ])
            ->recordActions([
                EditAction::make()
                    ->hidden(fn (): bool => $this->showTrash)
                    ->after(fn () => $this->dispatch('order-payment-updated')),
                DeleteAction::make()
                    ->modalDescription(__('This payment will be moved to Trash. The order\'s paid and due amounts and the account balance update at once. Open Trash above this table to restore it, or to delete it permanently.'))
                    ->after(fn () => $this->dispatch('order-payment-updated')),
                // Restoring brings the payment back into the paid amount and the account.
                ...array_map(
                    fn ($action) => $action->after(fn () => $this->dispatch('order-payment-updated')),
                    $this->trashRecordActions(),
                ),
            ]);
    }
}
