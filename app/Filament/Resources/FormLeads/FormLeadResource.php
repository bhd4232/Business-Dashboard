<?php

namespace App\Filament\Resources\FormLeads;

use App\Filament\Clusters\Crm;
use App\Filament\Concerns\TrashFollowsDelete;
use App\Filament\Resources\FormLeads\Pages\ListFormLeads;
use App\Filament\Resources\FormLeads\Pages\TrashedFormLeads;
use App\Filament\Resources\Leads\LeadResource;
use App\Models\FormLead;
use App\Services\Crm\FormLeadService;
use App\Support\Lang;
use App\Support\PhoneLinks;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

/**
 * CRM → Unfinished forms (Noor Solar move, step 1b): visitors who typed their phone or e-mail into a form of the website
 * and did not send it. Staff call them, set a status and a note, or turn a row into a website lead. Opening needs CRM
 * view, changing CRM manage, deleting (Trash) the CRM delete permission (`Gate::before` in AppServiceProvider). Rows
 * still being typed ("captured", the first 15 minutes) are not listed.
 */
class FormLeadResource extends Resource
{
    use TrashFollowsDelete;

    protected static ?string $model = FormLead::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    protected static ?string $cluster = Crm::class;

    protected static ?int $navigationSort = 1;

    public static function getNavigationLabel(): string
    {
        return __('Unfinished forms');
    }

    public static function getModelLabel(): string
    {
        return __('Unfinished form');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Unfinished forms');
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->listed();
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function hasRecordTitle(): bool
    {
        return true;
    }

    public static function getRecordTitle(?Model $record): string|Htmlable|null
    {
        return $record instanceof FormLead ? $record->displayName() : null;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['lead', 'contactedByUser']))
            ->defaultSort('updated_at', 'desc')
            ->columns([
                TextColumn::make('visitor')
                    ->label(__('Visitor'))
                    ->state(fn (FormLead $record): string => $record->displayName())
                    ->searchable(['name', 'phone', 'email'])
                    // A visitor with no name is shown by phone or e-mail: that one is not repeated underneath.
                    ->description(fn (FormLead $record): ?string => collect([$record->phone, $record->email])->filter()->reject(fn (string $value): bool => $value === $record->displayName())->implode(' · ') ?: null),
                TextColumn::make('form_id')
                    ->label(__('Form'))
                    ->badge()
                    ->color('gray')
                    ->formatStateUsing(fn (FormLead $record): string => $record->formLabel())
                    ->description(fn (FormLead $record): ?string => $record->product_name),
                TextColumn::make('status')
                    ->label(__('Status'))
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => Lang::map(FormLead::STATUSES)[$state] ?? (string) $state)
                    ->color(fn (?string $state): string => match ($state) {
                        FormLead::STATUS_ABANDONED => 'warning',
                        FormLead::STATUS_CONTACTED => 'info',
                        FormLead::STATUS_CONVERTED => 'success',
                        FormLead::STATUS_SPAM => 'danger',
                        default => 'gray',
                    })
                    // The note sits under the status: most rows have none, so a column of its own was mostly dashes.
                    ->description(fn (FormLead $record): ?string => collect([
                        $record->known_customer ? __('Already a customer or lead') : null,
                        filled($record->note) ? Str::limit($record->note, 60) : null,
                    ])->filter()->implode(' · ') ?: null),
                TextColumn::make('page_path')
                    ->label(__('Page'))
                    ->limit(40)
                    ->placeholder('—')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('lead.reference')
                    ->label(__('Lead'))
                    ->placeholder('—')
                    // Not on the tabs that can never hold a converted row.
                    ->visible(fn (ListRecords $livewire): bool => ! in_array($livewire->activeTab, ['open', 'contacted', 'dismissed'], true))
                    ->url(fn (FormLead $record): ?string => $record->lead_id && $record->lead && ! $record->lead->trashed() ? LeadResource::getUrl('view', ['record' => $record->lead_id]) : null),
                TextColumn::make('updated_at')
                    ->label(__('Last activity'))
                    ->since()
                    ->sortable(),
                ViewColumn::make('phone_card')
                    ->view('filament.form-leads.list-card')
                    ->label('')
                    ->hiddenFrom('md'),
            ])
            ->filters([
                SelectFilter::make('form_id')
                    ->label(__('Form'))
                    ->options(Lang::map(FormLead::FORMS)),
            ])
            ->recordActions([
                Action::make('call')
                    ->label(__('Call'))
                    ->icon(Heroicon::OutlinedPhone)
                    ->button()
                    ->color('gray')
                    ->visible(fn (FormLead $record): bool => PhoneLinks::telUrl($record->phone) !== null)
                    ->url(fn (FormLead $record): ?string => PhoneLinks::telUrl($record->phone)),
                ActionGroup::make([
                    Action::make('whatsapp')
                        ->label(__('WhatsApp'))
                        ->icon(Heroicon::OutlinedChatBubbleLeftEllipsis)
                        ->visible(fn (FormLead $record): bool => PhoneLinks::whatsappUrl($record->phone) !== null)
                        ->url(fn (FormLead $record): ?string => PhoneLinks::whatsappUrl($record->phone), shouldOpenInNewTab: true),
                    Action::make('setStatus')
                        ->label(__('Set status'))
                        ->icon(Heroicon::OutlinedPencilSquare)
                        ->visible(fn (FormLead $record): bool => static::canEdit($record) && $record->status !== FormLead::STATUS_CONVERTED)
                        ->modalSubmitActionLabel(__('Save changes'))
                        ->fillForm(fn (FormLead $record): array => ['status' => in_array($record->status, FormLead::STAFF_STATUSES, true) ? $record->status : FormLead::STATUS_CONTACTED, 'note' => $record->note])
                        ->schema([
                            Select::make('status')
                                ->label(__('Status'))
                                ->options(collect(FormLead::STAFF_STATUSES)->mapWithKeys(fn (string $status): array => [$status => __(FormLead::STATUSES[$status])])->all())
                                ->required()
                                ->native(false),
                            Textarea::make('note')
                                ->label(__('Note'))
                                ->rows(3)
                                ->maxLength(2000),
                        ])
                        ->action(function (FormLead $record, array $data): void {
                            static::setStatus($record, (string) $data['status'], $data['note'] ?? null);

                            Notification::make()->title(__('Saved'))->success()->send();
                        }),
                    Action::make('convertToLead')
                        ->label(__('Convert to lead'))
                        ->icon(Heroicon::OutlinedUserPlus)
                        ->color('success')
                        ->visible(fn (FormLead $record): bool => static::canEdit($record) && $record->lead_id === null)
                        ->requiresConfirmation()
                        ->modalDescription(__('A website lead is made with this visitor\'s details, page and campaign, and this row is marked converted.'))
                        ->action(function (FormLead $record): void {
                            [$lead] = app(FormLeadService::class)->convertToLead($record, Auth::user());

                            Notification::make()
                                ->title(__('Lead :reference made', ['reference' => (string) $lead->reference]))
                                ->success()
                                ->actions([
                                    Action::make('openLead')
                                        ->label(__('Open lead'))
                                        ->url(LeadResource::getUrl('view', ['record' => $lead])),
                                ])
                                ->send();
                        }),
                    DeleteAction::make(),
                ])
                    ->icon('heroicon-o-ellipsis-horizontal')
                    ->color('gray')
                    ->iconButton(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ])
            ->emptyStateHeading(__('No unfinished forms'));
    }

    /** Staff set the status (and the note) of a row; "contacted" also notes who and when. */
    public static function setStatus(FormLead $record, string $status, ?string $note): void
    {
        abort_unless(in_array($status, FormLead::STAFF_STATUSES, true), 422);

        $record->fill([
            'status' => $status,
            'note' => filled($note) ? mb_substr(trim($note), 0, 2000) : null,
        ]);

        if ($status === FormLead::STATUS_CONTACTED) {
            $record->contacted_by = Auth::id();
            $record->contacted_at = now();
        }

        $record->save();
    }

    public static function getPages(): array
    {
        return [
            'index' => ListFormLeads::route('/'),
            'trash' => TrashedFormLeads::route('/trash'),
        ];
    }
}
