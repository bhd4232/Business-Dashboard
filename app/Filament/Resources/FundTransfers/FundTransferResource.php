<?php

namespace App\Filament\Resources\FundTransfers;

use App\Filament\Clusters\Finance;
use App\Models\FundTransfer;
use App\Services\FundTransferService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Auth;
use App\Support\Lang;

class FundTransferResource extends Resource
{
    protected static ?string $model = FundTransfer::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowsRightLeft;

    protected static ?string $cluster = Finance::class;

    protected static ?string $navigationLabel = 'Fund Transfers';

    protected static ?int $navigationSort = 2;

    protected static bool $shouldRegisterNavigation = false;

    public static function getModelLabel(): string
    {
        return __('fund transfer');
    }

    public static function getPluralModelLabel(): string
    {
        return __('fund transfers');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make(__('Fund Transfer'))->columnSpanFull()->schema([
                Select::make('from_account_id')->relationship('fromAccount', 'name', fn ($query) => $query->manual())->label(__('From Account'))->required(),
                Select::make('to_account_id')->relationship('toAccount', 'name', fn ($query) => $query->manual())->label(__('To Account'))->required(),
                TextInput::make('amount')->numeric()->prefix('৳')->required(),
                TextInput::make('transaction_cost')->label(__('Transaction Cost'))->numeric()->prefix('৳')->default(0)->minValue(0)->required(),
            ])->columns(2),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('transfer_number')->label(__('Transfer #'))->searchable()->sortable(),
                TextColumn::make('fromAccount.name')->label(__('From')),
                TextColumn::make('toAccount.name')->label(__('To')),
                TextColumn::make('amount')->moneyWithoutTrailingZeroes('BDT')->sortable(),
                TextColumn::make('transaction_cost')->label(__('Transaction Cost'))->moneyWithoutTrailingZeroes('BDT')->sortable(),
                TextColumn::make('status')->badge()
                    ->formatStateUsing(fn (string $state): string => Lang::map(FundTransfer::STATUSES)[$state] ?? $state)
                    ->color(fn (string $state) => match ($state) {
                        'approved' => 'success',
                        'rejected' => 'danger',
                        default => 'warning',
                    }),
                TextColumn::make('requester.name')->label(__('Requested By')),
                TextColumn::make('created_at')->dateTime()->sortable(),
            ])
            ->filters([SelectFilter::make('status')->options(Lang::map(FundTransfer::STATUSES))])
            ->recordActions([
                Action::make('approve')
                    ->label(__('Approve'))
                    ->color('success')
                    ->icon(Heroicon::OutlinedCheck)
                    ->visible(fn (FundTransfer $record): bool => $record->status === FundTransfer::STATUS_PENDING && (Auth::user()?->canApproveFundTransfer() ?? false))
                    ->requiresConfirmation()
                    ->action(function (FundTransfer $record): void {
                        app(FundTransferService::class)->approve($record, Auth::user());
                        Notification::make()->title(__('Fund transfer approved.'))->success()->send();
                    }),
                Action::make('reject')
                    ->label(__('Reject'))
                    ->color('danger')
                    ->icon(Heroicon::OutlinedXMark)
                    ->visible(fn (FundTransfer $record): bool => $record->status === FundTransfer::STATUS_PENDING && (Auth::user()?->canApproveFundTransfer() ?? false))
                    ->requiresConfirmation()
                    ->action(function (FundTransfer $record): void {
                        app(FundTransferService::class)->reject($record, Auth::user());
                        Notification::make()->title(__('Fund transfer rejected.'))->warning()->send();
                    }),
            ]);
    }

    public static function canViewAny(): bool
    {
        return (Auth::user()?->canCreateFundTransfer() ?? false) || (Auth::user()?->canApproveFundTransfer() ?? false);
    }

    public static function canCreate(): bool
    {
        return Auth::user()?->canCreateFundTransfer() ?? false;
    }

    public static function canEdit($record): bool
    {
        return false;
    }

    public static function canDelete($record): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return [];
    }
}
