<?php

namespace App\Filament\Ims\Office\Pages;

use App\Filament\Resources\InvestmentProjects\InvestmentProjectResource;
use App\Filament\Resources\ProjectSettlements\ProjectSettlementResource;
use App\Services\Investment\SettlementAudit;
use App\Support\ImsNumbers;
use App\Support\ImsPanelLinks;
use App\Support\InfoTip;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Pages\Page;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;

/**
 * Settlement check (owner, 2027-01-02): the records of settlements and payouts
 * that do not add up, found by `SettlementAudit`. Read only.
 */
class SettlementCheck extends Page implements HasActions, HasSchemas, HasTable
{
    use InteractsWithActions;
    use InteractsWithSchemas;
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShieldCheck;

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $slug = 'settlement-check';

    protected string $view = 'filament.ims.office.pages.settlement-check';

    public static function canAccess(): bool
    {
        return auth()->user()?->hasPermission('investments.view') ?? false;
    }

    public function getTitle(): string|Htmlable
    {
        return InfoTip::heading(__('Settlement check'), __('Looks through every settlement and payout of this company for figures that do not add up. It changes nothing. Open a line, check it against your own papers, and correct it from there.'));
    }

    public function table(Table $table): Table
    {
        return $table
            ->records(fn (): array => app(SettlementAudit::class)->findings()->all())
            ->columns([
                TextColumn::make('kind')->label(__('Problem'))->badge()->color('warning')->wrap()
                    ->formatStateUsing(fn (string $state): string => SettlementAudit::label($state)),
                TextColumn::make('project')->label(__('Where'))->placeholder('—')->wrap(),
                TextColumn::make('person')->label(__('Who'))->placeholder('—')->wrap(),
                TextColumn::make('amount')->label(__('Amount'))->formatStateUsing(fn ($state): string => ImsNumbers::money($state)),
            ])
            ->recordActions([
                Action::make('open')
                    ->label(__('Open'))
                    ->icon('heroicon-o-arrow-top-right-on-square')
                    ->url(fn (array $record): ?string => match (true) {
                        $record['settlement_id'] !== null => ProjectSettlementResource::getUrl('view', ['record' => $record['settlement_id']]),
                        $record['project_id'] !== null => InvestmentProjectResource::getUrl('view', ['record' => $record['project_id']]),
                        $record['voucher_id'] !== null => ImsPanelLinks::voucher($record['voucher_id']),
                        default => null,
                    }),
            ])
            ->paginated(false)
            ->emptyStateIcon('heroicon-o-check-circle')
            ->emptyStateHeading(__('Everything adds up'));
    }
}
