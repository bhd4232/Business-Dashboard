<?php

namespace App\Filament\Resources\ProjectSettlements\RelationManagers;

use App\Filament\Actions\PayoutProofAction;
use App\Filament\Resources\ChannelPartners\ChannelPartnerResource;
use App\Models\ChannelPartnerPayout;
use App\Models\Voucher;
use App\Services\Investment\PayoutCompletionService;
use App\Support\CompanyMedia;
use App\Support\ImsPanelLinks;
use App\Support\Lang;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class ChannelPartnerPayoutsRelationManager extends RelationManager
{
    protected static string $relationship = 'channelPartnerPayouts';

    protected static ?string $title = 'Channel Partner Payout';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('Channel Partner Payout');
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('payment_method')->options(['cash' => __('Cash'), 'bkash' => 'bKash', 'bank' => __('Bank'), 'other' => __('Other')]),
            TextInput::make('payment_reference'),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('channelPartner.name')->label(__('Channel Partner'))->url(fn (ChannelPartnerPayout $record): ?string => $record->channel_partner_id ? ChannelPartnerResource::getUrl('view', ['record' => $record->channel_partner_id]) : null),
            TextColumn::make('amount')->moneyWithoutTrailingZeroes('BDT'),
            TextColumn::make('payment_status')->label(__('Payment status'))->badge()
                ->formatStateUsing(fn (?string $state): string => match ($state) {
                    'paid' => __('Paid'),
                    'pending' => __('Pending'),
                    default => (string) $state,
                }),
            TextColumn::make('paid_at')->date()->placeholder('-'),
            TextColumn::make('voucher.status')
                ->label(__('Voucher'))
                ->badge()
                ->formatStateUsing(fn (?string $state): string => Lang::map(Voucher::STATUSES)[$state ?? ''] ?? (string) $state)
                ->placeholder('-')
                ->url(fn (ChannelPartnerPayout $record): ?string => $record->voucher_id ? ImsPanelLinks::voucher($record->voucher_id) : null),
            PayoutProofAction::column(),
            ViewColumn::make('phone_card')
                ->view('filament.project-settlements.relation-channel-payout-card')
                ->label('')
                ->hiddenFrom('md'),
        ])->extraAttributes(['class' => 'zz-project-relation'])->recordActions([
            Action::make('markPaid')->label(__('Mark as Paid'))->icon('heroicon-o-check-circle')->color('success')
                ->visible(fn ($record): bool => $this->getOwnerRecord()->status === 'confirmed' && $record->payment_status === 'pending' && (auth()->user()?->hasPermission('investments.settle') ?? false))
                ->schema([
                    Select::make('payment_method')->options(['cash' => __('Cash'), 'bkash' => 'bKash', 'bank' => __('Bank'), 'other' => __('Other')])->required(),
                    TextInput::make('payment_reference'),
                    PayoutProofAction::field(fn () => CompanyMedia::require($this->getOwnerRecord())),
                ])->requiresConfirmation()->action(function (ChannelPartnerPayout $record, array $data): void {
                    $proof = $data['payment_proof'] ?? null;
                    unset($data['payment_proof']);

                    try {
                        app(PayoutCompletionService::class)->markPaid($record, auth()->user(), $data);
                    } catch (ValidationException $exception) {
                        PayoutProofAction::discard($proof);
                        Notification::make()->danger()->title(__('Could not mark the payout paid'))->body(collect($exception->errors())->flatten()->first())->send();

                        return;
                    }

                    PayoutProofAction::attach($record->fresh(), $proof);

                    Notification::make()->success()->title(__('Channel payout marked paid'))->send();
                }),
            PayoutProofAction::uploadAction(fn () => CompanyMedia::require($this->getOwnerRecord())),
        ]);
    }
}
