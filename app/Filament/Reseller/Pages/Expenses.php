<?php

namespace App\Filament\Reseller\Pages;

use App\Filament\Reseller\Concerns\ForApprovedResellers;
use App\Models\ResellerExpense;
use App\Support\InfoTip;
use App\Support\MoneyFormatter;
use App\Support\TypeToConfirmDelete;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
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
 * Phase 2: the reseller's own expenses (advertising, packaging,
 * transport...). Only this reseller's records are listed, added or
 * deleted; the total feeds the net profit on the Profit report page
 * (commission profit minus own expenses). No company expense or cost
 * price is involved.
 */
class Expenses extends Page implements HasTable
{
    use ForApprovedResellers;
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedReceiptPercent;

    protected static ?int $navigationSort = 18;

    protected string $view = 'filament.reseller.pages.expenses';

    public static function getNavigationLabel(): string
    {
        return __('My expenses');
    }

    public function getTitle(): string
    {
        return __('My expenses');
    }

    public function getHeading(): string|Htmlable
    {
        return InfoTip::heading(
            __('My expenses'),
            __('Your own shop expenses. Net profit on the Profit report page subtracts these from your profit.'),
        );
    }

    public function table(Table $table): Table
    {
        $resellerId = (int) $this->reseller()->getKey();
        $currency = $this->currency();

        return $table
            ->stackedOnMobile()
            ->query(fn (): Builder => ResellerExpense::query()
                ->where('customer_id', $resellerId))
            ->defaultSort('expense_date', 'desc')
            ->columns([
                TextColumn::make('expense_date')
                    ->label(__('Date'))
                    ->date('j M Y')
                    ->sortable(),
                TextColumn::make('title')
                    ->label(__('Expense'))
                    ->searchable(),
                TextColumn::make('note')
                    ->label(__('Note'))
                    ->placeholder('—'),
                TextColumn::make('amount')
                    ->label(__('Amount'))
                    ->alignEnd()
                    ->state(fn (ResellerExpense $record): string => MoneyFormatter::screenCurrency(
                        (float) $record->amount,
                        $currency,
                    )),
            ])
            ->headerActions([
                Action::make('addExpense')
                    ->label(__('Add expense'))
                    ->icon(Heroicon::OutlinedPlus)
                    ->modalSubmitActionLabel(__('Add'))
                    ->schema([
                        TextInput::make('title')
                            ->label(__('Expense'))
                            ->placeholder(__('For example: Facebook ad'))
                            ->maxLength(120)
                            ->required(),
                        TextInput::make('amount')
                            ->label(__('Amount'))
                            ->numeric()
                            ->minValue(0.01)
                            ->required(),
                        DatePicker::make('expense_date')
                            ->label(__('Date'))
                            ->default(now())
                            ->required(),
                        TextInput::make('note')
                            ->label(__('Note'))
                            ->maxLength(255),
                    ])
                    ->action(function (array $data): void {
                        ResellerExpense::query()->create([
                            'company_id' => $this->reseller()->company_id,
                            'customer_id' => $this->reseller()->getKey(),
                            'title' => trim((string) $data['title']),
                            'amount' => round((float) $data['amount'], 2),
                            'expense_date' => $data['expense_date'],
                            'note' => filled($data['note'] ?? null) ? trim((string) $data['note']) : null,
                        ]);

                        Notification::make()
                            ->success()
                            ->title(__('Expense added'))
                            ->send();
                    }),
            ])
            ->recordActions([
                TypeToConfirmDelete::apply(Action::make('deleteExpense')
                    ->label(__('Delete'))
                    ->icon(Heroicon::OutlinedTrash)
                    ->button()
                    ->color('gray')
                    ->size(Size::Small)
                    ->requiresConfirmation()
                    ->modalHeading(__('Delete this expense?'))
                    ->action(function (ResellerExpense $record): void {
                        abort_unless((int) $record->customer_id === (int) $this->reseller()->getKey(), 404);

                        $record->delete();

                        Notification::make()
                            ->success()
                            ->title(__('Expense deleted'))
                            ->send();
                    })),
            ])
            ->searchPlaceholder(__('Search expenses...'));
    }
}
