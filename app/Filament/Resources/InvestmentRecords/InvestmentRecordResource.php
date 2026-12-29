<?php

namespace App\Filament\Resources\InvestmentRecords;

use App\Filament\Clusters\Investments;
use App\Filament\Forms\Components\FundSourceSelect;
use App\Filament\Resources\InvestmentProjects\InvestmentProjectResource;
use App\Filament\Resources\InvestmentProjects\RelationManagers\DocumentsRelationManager;
use App\Filament\Resources\InvestmentRecords\Pages\ViewInvestmentRecord;
use App\Filament\Resources\InvestmentRecords\RelationManagers\SecurityInstrumentsRelationManager;
use App\Filament\Resources\InvestmentRecords\RelationManagers\WitnessesRelationManager;
use App\Filament\Resources\InvestmentRecords\Schemas\InvestmentRecordInfolist;
use App\Models\Investment;
use App\Services\Investment\InvestmentWithdrawalService;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use App\Support\Lang;

class InvestmentRecordResource extends Resource
{
    protected static ?string $model = Investment::class;

    protected static ?string $cluster = Investments::class;

    protected static bool $shouldRegisterNavigation = false;

    public static function getModelLabel(): string
    {
        return __('investment');
    }

    public static function getPluralModelLabel(): string
    {
        return __('investments');
    }

    public static function infolist(Schema $schema): Schema
    {
        return InvestmentRecordInfolist::configure($schema);
    }

    public static function statusLabel(?string $status): string
    {
        return __(Lang::map(Investment::STATUSES)[$status ?? Investment::STATUS_ACTIVE] ?? (string) $status);
    }

    public static function statusColor(?string $status): string
    {
        return match ($status) {
            Investment::STATUS_WITHDRAWN => 'gray',
            Investment::STATUS_PENDING => 'warning',
            default => 'success',
        };
    }

    /**
     * "Withdraw principal": creates the withdrawal voucher and only then marks
     * the investment withdrawn (owner's fixed rule). Shared by the investment
     * page and the investments tabs of the investor and the project.
     */
    public static function withdrawAction(): Action
    {
        return Action::make('withdrawPrincipal')
            ->label(__('Withdraw principal'))
            ->icon(Heroicon::OutlinedArrowUturnLeft)
            ->color('warning')
            ->visible(fn (Investment $record): bool => ! $record->isWithdrawn() && ! $record->isPending() && (Auth::user()?->hasPermission('investments.manage') ?? false))
            ->modalHeading(fn (Investment $record): string => __('Withdraw :amount from :project', ['amount' => \App\Support\BanglaDigits::numberFormat((float) $record->amount), 'project' => (string) ($record->project?->project_code ?: $record->project?->name)]))
            ->modalDescription(__('Use this when the investor has taken their principal back. A pending debit voucher (Investor Payout) is created in Finance for the full amount, and only then is the investment marked withdrawn. The investment stays in the records; it is not deleted.'))
            ->schema([
                DatePicker::make('withdrawn_at')->label(__('Withdrawn on'))->default(now())->maxDate(now())->required(),
                FundSourceSelect::make('fund_source_id')
                    ->label(__('Paid from (fund source)'))
                    ->default(fn (Investment $record): ?int => $record->project?->payout_fund_source_id)
                    ->required(),
                Select::make('payment_method')
                    ->label(__('Payment Method'))
                    ->options(collect(Investment::PAYMENT_METHODS)->map(fn (string $label): string => __($label))->all())
                    ->default(fn (Investment $record): ?string => $record->payment_method)
                    ->required(),
                TextInput::make('payment_reference')->label(__('Payment reference (transaction ID)'))->maxLength(255),
                Textarea::make('note')->label(__('Note'))->rows(2),
            ])
            ->action(function (Investment $record, array $data): void {
                abort_unless(Auth::user()?->hasPermission('investments.manage'), 403);

                $voucher = app(InvestmentWithdrawalService::class)->withdraw($record, $data, Auth::user());

                Notification::make()
                    ->title(__('Investment marked withdrawn. Voucher :number is waiting for approval in Finance.', ['number' => $voucher->voucher_number]))
                    ->success()
                    ->send();
            });
    }

    public static function getRelations(): array
    {
        return [SecurityInstrumentsRelationManager::class, WitnessesRelationManager::class, DocumentsRelationManager::class];
    }

    public static function getPages(): array
    {
        return ['view' => ViewInvestmentRecord::route('/{record}')];
    }

    public static function getIndexUrl(array $parameters = [], bool $isAbsolute = true, ?string $panel = null, ?Model $tenant = null, bool $shouldGuessMissingParameters = false): string
    {
        return InvestmentProjectResource::getUrl(
            'index',
            $parameters,
            $isAbsolute,
            $panel,
            $tenant,
            $shouldGuessMissingParameters,
        );
    }
}
