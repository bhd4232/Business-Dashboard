<?php

namespace App\Filament\Resources\Investors\RelationManagers;

use App\Models\InvestmentWithdrawalNotice;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * 60-day written exit notices (v3 P2.4, deed clauses 5-6). Tracking only —
 * nothing else in the system is blocked by a pending notice.
 */
class WithdrawalNoticesRelationManager extends RelationManager
{
    protected static string $relationship = 'withdrawalNotices';

    protected static ?string $title = 'Withdrawal Notices';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('Withdrawal Notices');
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            DatePicker::make('notice_given_at')->label(__('Notice date'))->default(now())->required()
                ->infoTip(__('Effective date is automatically set to 60 days after this.')),
            Select::make('project_id')
                ->label(__('Project (optional)'))
                ->relationship('project', 'name')
                ->searchable()
                ->infoTip(__('Leave blank if this is a general exit notice, not tied to one project.')),
            Textarea::make('reason')->rows(2)->columnSpanFull(),
        ]);
    }

    /** A notice's status in the screen's language (the table and its phone card). */
    public static function statusLabel(?string $status): string
    {
        return match ($status) {
            'pending' => __('Pending'),
            'honored' => __('Honored'),
            'cancelled' => __('Cancelled'),
            default => (string) $status,
        };
    }

    public function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('notice_given_at')->label(__('Given'))->date(),
            TextColumn::make('effective_at')->label(__('Effective'))->date(),
            TextColumn::make('group.name')->label(__('Group'))->placeholder('-'),
            TextColumn::make('project.name')->label(__('Project'))->placeholder('-'),
            TextColumn::make('reason')->limit(30)->placeholder('-'),
            TextColumn::make('status')->badge()
                ->formatStateUsing(fn (string $state): string => self::statusLabel($state)),
            ViewColumn::make('phone_card')
                ->view('filament.investors.relation-withdrawal-card')
                ->label('')
                ->hiddenFrom('md'),
        ])->extraAttributes(['class' => 'zz-project-relation'])->headerActions([
            CreateAction::make()->mutateDataUsing(fn (array $data): array => [...$data, 'company_id' => $this->getOwnerRecord()->company_id]),
        ])->recordActions([
            // A group notice is honored by itself at the end of the project it matures in.
            Action::make('honor')->label(__('Mark Honored'))->icon('heroicon-o-check-circle')->color('success')
                ->visible(fn (InvestmentWithdrawalNotice $record): bool => $record->status === 'pending' && blank($record->group_id))
                ->requiresConfirmation()
                ->action(function (InvestmentWithdrawalNotice $record): void {
                    $record->update(['status' => 'honored']);
                    Notification::make()->success()->title(__('Notice marked honored'))->send();
                }),
            Action::make('cancel')->label(__('Cancel Notice'))->icon('heroicon-o-x-circle')->color('danger')
                ->visible(fn (InvestmentWithdrawalNotice $record): bool => $record->status === 'pending')
                ->requiresConfirmation()
                ->action(function (InvestmentWithdrawalNotice $record): void {
                    $record->update(['status' => 'cancelled']);
                    Notification::make()->success()->title(__('Notice cancelled'))->send();
                }),
        ]);
    }
}
