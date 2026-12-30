<?php

namespace App\Filament\Resources\InvestorDrafts;

use App\Filament\Clusters\Investments;
use App\Filament\Concerns\HasGuardedNavigationBadge;
use App\Filament\Concerns\TrashFollowsDelete;
use App\Filament\Resources\InvestorDrafts\Pages\EditInvestorDraft;
use App\Filament\Resources\InvestorDrafts\Pages\ListInvestorDrafts;
use App\Filament\Resources\InvestorDrafts\Pages\TrashedInvestorDrafts;
use App\Models\ChannelPartner;
use App\Models\Investment;
use App\Models\InvestmentDocument;
use App\Models\InvestmentProject;
use App\Models\Investor;
use App\Models\InvestorDraft;
use App\Models\InvestorGroup;
use App\Services\Investment\InvestorImportService;
use App\Services\InvestorOnboardingService;
use App\Support\ImsPanelLinks;
use App\Support\InvestorIdentity;
use App\Support\MoneyFormatter;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/**
 * Investors read from an Excel/CSV file or pasted text wait here as drafts.
 * Staff open each one (the investor form, pre-filled), fix it, and confirm
 * it; only then does it become an Investor in the main list.
 */
class InvestorDraftResource extends Resource
{
    use HasGuardedNavigationBadge;
    use TrashFollowsDelete;

    protected static ?string $model = InvestorDraft::class;

    protected static ?string $cluster = Investments::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentArrowUp;

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?int $navigationSort = 3;

    public static function getNavigationLabel(): string
    {
        return __('Investor Drafts');
    }

    public static function getModelLabel(): string
    {
        return __('investor draft');
    }

    public static function getPluralModelLabel(): string
    {
        return __('investor drafts');
    }

    protected static function navigationBadge(): ?string
    {
        if (! static::canViewAny()) {
            return null;
        }

        $count = InvestorDraft::query()->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make(__('Review before confirming'))
                ->icon('heroicon-o-clipboard-document-check')
                ->extraAttributes(['class' => 'zz-pv zz-pf-card'])
                ->infoTip(__('Check every field against the original. Nothing is added to the investor list until you confirm.'))
                ->schema([
                    TextEntry::make('blocking_issues')
                        ->label(__('Must be fixed before confirming'))
                        ->state(fn (?InvestorDraft $record): array => $record?->blockingIssues() ?? [])
                        ->listWithLineBreaks()->bulleted()->color('danger')
                        ->visible(fn (?InvestorDraft $record): bool => $record !== null && $record->blockingIssues() !== []),
                    TextEntry::make('import_note_messages')
                        ->label(__('Notes from the import'))
                        ->state(fn (?InvestorDraft $record): array => $record?->importNoteMessages() ?? [])
                        ->listWithLineBreaks()->bulleted()->color('warning')
                        ->visible(fn (?InvestorDraft $record): bool => $record !== null && $record->importNoteMessages() !== []),
                    TextEntry::make('source')
                        ->label(__('Imported from'))
                        ->state(fn (?InvestorDraft $record): string => $record ? static::sourceDescription($record) : '-'),
                    TextEntry::make('portal_documents')
                        ->label(__('Documents uploaded with the application'))
                        ->visible(fn (?InvestorDraft $record): bool => $record?->source === InvestorDraft::SOURCE_PORTAL)
                        ->state(fn (?InvestorDraft $record): array => $record?->documents()->get()
                            ->map(fn (InvestmentDocument $document): string => '<a class="text-primary-600 underline" target="_blank" href="'.e(ImsPanelLinks::route('investment-documents.download', $document)).'">'.e(InvestmentDocument::categoryLabel($document->category)).'</a>')
                            ->all() ?? [])
                        ->html()
                        ->listWithLineBreaks()
                        ->placeholder(__('None')),
                    Select::make('existing_investor_id')
                        ->label(__('Add to an existing investor'))
                        ->relationship('existingInvestor', 'name')
                        ->searchable(['name', 'phone'])
                        ->getSearchResultsUsing(fn (string $search): array => Investor::query()
                            ->where(fn ($query) => $query
                                ->where('name', 'like', "%{$search}%")
                                ->orWhere('phone', 'like', "%{$search}%")
                                ->orWhere('nid_hash', InvestorIdentity::hash($search) ?? '-'))
                            ->limit(50)->get()
                            ->mapWithKeys(fn (Investor $investor): array => [$investor->getKey() => "{$investor->name} ({$investor->phone})"])
                            ->all())
                        ->getOptionLabelFromRecordUsing(fn (Investor $record): string => "{$record->name} ({$record->phone})")
                        ->live()
                        ->infoTip(__('Pick an investor who already exists to add only the investment below to them. Their details are not changed. Leave empty to create a new investor.')),
                ]),
            Section::make(__('Investment'))
                ->icon('heroicon-o-banknotes')
                ->extraAttributes(['class' => 'zz-pv zz-pf-card'])
                ->infoTip(__('Filled in when a project and amount are set. Confirming then records the investment, with the stamp and cheque numbers as its security instrument.'))
                ->schema(static::investmentFields(withAmount: true))
                ->columns(['default' => 1, 'md' => 2]),
            Section::make(__('Investor Identity'))
                ->icon('heroicon-o-identification')
                ->extraAttributes(['class' => 'zz-pv zz-pf-card'])
                ->visible(fn (Get $get): bool => blank($get('existing_investor_id')))
                ->schema([
                    TextInput::make('name')->label(__('Name'))->maxLength(255),
                    TextInput::make('display_name')->label(__('Display / Pseudonym'))->maxLength(255),
                    TextInput::make('guardian_name')->label(__('Father / Spouse Name'))->maxLength(255),
                    DatePicker::make('date_of_birth')->label(__('Date of Birth'))->maxDate(now()),
                    TextInput::make('phone')->label(__('Phone'))->tel()->maxLength(255),
                    TextInput::make('email')->label(__('Email'))->email()->maxLength(255),
                    TextInput::make('nid_number')->label(__('NID / Passport')),
                    Select::make('channel_partner_id')
                        ->label(__('Channel Partner'))
                        ->relationship('channelPartner', 'name')
                        ->searchable()->preload(),
                    Textarea::make('address')->label(__('Address'))->columnSpanFull(),
                ])->columns(['default' => 1, 'md' => 2]),
            Section::make(__('Nominee'))
                ->icon('heroicon-o-users')
                ->extraAttributes(['class' => 'zz-pv zz-pf-card'])
                ->visible(fn (Get $get): bool => blank($get('existing_investor_id')))
                ->schema([
                    TextInput::make('nominee_name')->label(__('Nominee Name'))->maxLength(255),
                    TextInput::make('nominee_nid_or_passport')->label(__('Nominee NID / Passport')),
                    TextInput::make('nominee_phone')->label(__('Nominee Phone'))->tel()->maxLength(255),
                    TextInput::make('nominee_relation')->label(__('Relation to Investor'))->maxLength(255),
                    Textarea::make('nominee_address')->label(__('Nominee Address'))->columnSpanFull(),
                ])->columns(['default' => 1, 'md' => 2])->collapsible(),
            Section::make(__('Bank account'))
                ->icon('heroicon-o-building-library')
                ->extraAttributes(['class' => 'zz-pv zz-pf-card'])
                ->infoTip(__('Read from the file\'s A/C Name, Bank, Branch, A/C Number and Routing columns. Confirming makes an approved payment account for the investor. Fill in all five or clear them all; the routing number has 9 digits.'))
                ->schema([
                    TextInput::make('bank_account_name')->label(__('Account name'))->maxLength(255),
                    TextInput::make('bank_name')->label(__('Bank name'))->maxLength(255),
                    TextInput::make('bank_branch')->label(__('Branch name'))->maxLength(255),
                    TextInput::make('bank_account_number')->label(__('Account number')),
                    TextInput::make('bank_routing_number')->label(__('Routing number'))->maxLength(20),
                ])->columns(['default' => 1, 'md' => 2])->collapsible(),
            Section::make(__('Security Documents'))
                ->icon('heroicon-o-shield-check')
                ->extraAttributes(['class' => 'zz-pv zz-pf-card'])
                ->schema([
                    TextInput::make('stamp_number')->label(__('Stamp No.'))->maxLength(255),
                    TextInput::make('cheque_number')->label(__('Cheque No.'))->maxLength(255),
                ])->columns(['default' => 1, 'md' => 2])->collapsible(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with([
                'existingInvestor:id,name,phone',
                'project:id,project_code,name',
                'group:id,group_code,name',
            ]))
            ->columns([
                TextColumn::make('name')
                    ->label(__('Name'))
                    ->placeholder(__('Missing'))
                    ->searchable(['name', 'phone'])
                    ->sortable()
                    ->description(fn (InvestorDraft $record): string => $record->phone ?: '—'),
                TextColumn::make('review_status')
                    ->label(__('Review'))
                    ->badge()
                    ->state(fn (InvestorDraft $record): string => $record->blockingIssues() === [] ? __('Ready to confirm') : __('Needs fixing'))
                    ->color(fn (InvestorDraft $record): string => $record->blockingIssues() === [] ? 'success' : 'danger')
                    ->tooltip(fn (InvestorDraft $record): ?string => implode("\n", [...$record->blockingIssues(), ...$record->importNoteMessages()]) ?: null),
                TextColumn::make('existingInvestor.name')
                    ->label(__('Existing investor'))
                    ->badge()
                    ->state(fn (InvestorDraft $record): string => $record->existingInvestor?->name ?: __('New investor'))
                    ->color(fn (InvestorDraft $record): string => $record->existing_investor_id ? 'info' : 'gray'),
                TextColumn::make('investment_target')
                    ->label(__('Investment'))
                    ->state(function (InvestorDraft $record): string {
                        if ($record->group) {
                            return $record->group->group_code ?: $record->group->name;
                        }

                        if ($record->project) {
                            return $record->project->project_code ?: $record->project->name;
                        }

                        return '—';
                    })
                    ->description(fn (InvestorDraft $record): ?string => (float) $record->investment_amount > 0 ? MoneyFormatter::screenCurrency((float) $record->investment_amount, 'BDT') : null),
                TextColumn::make('source')
                    ->label(__('Imported from'))
                    ->state(fn (InvestorDraft $record): string => InvestorDraft::sourceLabel($record->source))
                    ->description(fn (InvestorDraft $record): ?string => collect([
                        $record->source_name,
                        $record->source_row ? __('Row :row', ['row' => $record->source_row]) : null,
                    ])->filter()->implode(' · ') ?: null),
                TextColumn::make('created_at')->label(__('Imported at'))->dateTime()->sortable(),
                TextColumn::make('nid_number')
                    ->label(__('NID / Passport'))
                    ->formatStateUsing(fn (?string $state): ?string => InvestorIdentity::normalize($state))
                    ->placeholder(__('Missing'))
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('address')->label(__('Address'))->placeholder('-')->toggleable(isToggledHiddenByDefault: true)->wrap(),
                TextColumn::make('guardian_name')->label(__('Father / Spouse Name'))->placeholder('-')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('nominee_name')->label(__('Nominee Name'))->placeholder('-')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('nominee_nid_or_passport')
                    ->label(__('Nominee NID / Passport'))
                    ->formatStateUsing(fn (?string $state): ?string => InvestorIdentity::normalize($state))
                    ->placeholder('-')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('nominee_phone')->label(__('Nominee Phone'))->placeholder('-')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('bank_name')->label(__('Bank name'))->placeholder('-')->toggleable(isToggledHiddenByDefault: true)
                    ->description(fn (InvestorDraft $record): ?string => $record->bank_branch),
                TextColumn::make('bank_account_number')->label(__('Account number'))->placeholder('-')->toggleable(isToggledHiddenByDefault: true)
                    // Only the last four digits in the list; the review form has the whole number.
                    ->formatStateUsing(fn (?string $state): ?string => filled($state) ? '••••'.substr((string) preg_replace('/\D+/', '', $state), -4) : null),
                TextColumn::make('stamp_number')->label(__('Stamp No.'))->placeholder('-')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('cheque_number')->label(__('Cheque No.'))->placeholder('-')->toggleable(isToggledHiddenByDefault: true),
                ViewColumn::make('phone_card')
                    ->view('filament.investor-drafts.list-card')
                    ->label('')
                    ->hiddenFrom('md'),
            ])
            ->filters([
                SelectFilter::make('source')->label(__('Imported from'))->options([
                    InvestorDraft::SOURCE_EXCEL => InvestorDraft::sourceLabel(InvestorDraft::SOURCE_EXCEL),
                    InvestorDraft::SOURCE_CSV => InvestorDraft::sourceLabel(InvestorDraft::SOURCE_CSV),
                    InvestorDraft::SOURCE_TEXT => InvestorDraft::sourceLabel(InvestorDraft::SOURCE_TEXT),
                    InvestorDraft::SOURCE_PORTAL => InvestorDraft::sourceLabel(InvestorDraft::SOURCE_PORTAL),
                ]),
            ])
            ->recordActions([
                EditAction::make()->label(__('Review'))->button()->color('primary'),
                ActionGroup::make([
                    Action::make('confirm')
                        ->label(__('Confirm'))
                        ->icon(Heroicon::OutlinedCheckCircle)
                        ->color('success')
                        ->requiresConfirmation()
                        ->modalHeading(__('Add this investor to the investor list?'))
                        ->action(function (InvestorDraft $record, InvestorImportService $imports): void {
                            $message = static::confirmedMessage($record);

                            try {
                                $imports->confirm($record);
                            } catch (ValidationException $exception) {
                                Notification::make()->title(__('Could not confirm this draft'))->body(implode("\n", $exception->validator->errors()->all()))->danger()->send();

                                return;
                            }

                            Notification::make()->title($message)->success()->send();
                        }),
                    static::rejectApplicationAction(),
                    DeleteAction::make()->label(__('Delete draft'))->visible(fn (InvestorDraft $record): bool => $record->source !== InvestorDraft::SOURCE_PORTAL),
                ])
                    ->icon('heroicon-o-ellipsis-horizontal')
                    ->color('gray')
                    ->iconButton(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('confirmSelected')
                        ->label(__('Confirm selected'))
                        ->icon(Heroicon::OutlinedCheckCircle)
                        ->color('success')
                        ->requiresConfirmation()
                        ->modalDescription(__('Each selected draft that has no problems is added to the investor list. Drafts that still need fixing stay here.'))
                        ->action(function (Collection $records, InvestorImportService $imports): void {
                            static::confirmMany($records, $imports);
                        })
                        ->deselectRecordsAfterCompletion(),
                    BulkAction::make('setInvestment')
                        ->label(__('Set project / payment / channel partner'))
                        ->icon(Heroicon::OutlinedBanknotes)
                        ->schema([...static::investmentFields(withAmount: false), static::channelPartnerField()])
                        ->action(function (Collection $records, array $data): void {
                            $changes = array_filter($data, fn ($value): bool => filled($value));

                            foreach ($records as $draft) {
                                $draft->update($changes);
                            }

                            Notification::make()->title(__(':count drafts updated', ['count' => $records->count()]))->success()->send();
                        })
                        ->deselectRecordsAfterCompletion(),
                    DeleteBulkAction::make()->label(__('Discard selected')),
                ]),
            ])
            ->defaultSort('id');
    }

    /**
     * Project / amount / payment method / date fields, shared by the review
     * form, the import dialogs and the "Set project / payment" bulk action.
     *
     * @return list<Component|Field>
     */
    public static function investmentFields(bool $withAmount): array
    {
        return array_values(array_filter([
            Select::make('group_id')
                ->label(__('Group'))
                ->options(fn (): array => InvestorGroup::query()->open()->orderBy('id')->get()
                    ->mapWithKeys(fn (InvestorGroup $group): array => [$group->getKey() => trim($group->group_code.' — '.$group->name)])
                    ->all())
                ->searchable()
                ->infoTip(__('New money joins a group that is still open.')),
            Select::make('project_id')
                ->label(__('Project (not in a group)'))
                ->options(fn (): array => InvestmentProject::query()
                    ->ungrouped()
                    ->whereIn('status', InvestorDraft::OPEN_PROJECT_STATUSES)
                    ->orderByDesc('id')
                    ->get()
                    ->mapWithKeys(fn (InvestmentProject $project): array => [$project->getKey() => trim(($project->project_code ? $project->project_code.' — ' : '').$project->name)])
                    ->all())
                ->searchable(),
            $withAmount ? TextInput::make('investment_amount')->label(__('Investment amount'))->numeric()->minValue(0.01)->prefix('৳') : null,
            Select::make('payment_method')
                ->label(__('Payment Method'))
                ->options(collect(Investment::PAYMENT_METHODS)->map(fn (string $label): string => __($label))->all()),
            DatePicker::make('invested_at')->label(__('Investment date'))->maxDate(now()),
        ]));
    }

    /** Channel partner picker shared by the import dialogs and the bulk action. */
    public static function channelPartnerField(): Select
    {
        return Select::make('channel_partner_id')
            ->label(__('Channel Partner'))
            ->options(fn (): array => ChannelPartner::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all())
            ->searchable()
            ->infoTip(__('Applied to the new investors in this import. A row with its own channel partner column keeps that one; investors who already exist are not changed.'));
    }

    /**
     * @param  Collection<int, InvestorDraft>  $records
     */
    public static function confirmMany(Collection $records, InvestorImportService $imports): void
    {
        $confirmed = 0;
        $failed = [];

        foreach ($records as $draft) {
            try {
                $imports->confirm($draft);
                $confirmed++;
            } catch (ValidationException $exception) {
                $failed[] = ($draft->name ?: __('Row :row', ['row' => $draft->source_row ?? $draft->id])).': '.implode(' ', $exception->validator->errors()->all());
            }
        }

        Notification::make()
            ->title(__(':count drafts confirmed', ['count' => $confirmed]))
            ->body($failed === [] ? null : __('Still in drafts:')."\n".implode("\n", $failed))
            ->status($failed === [] ? 'success' : 'warning')
            ->persistent($failed !== [])
            ->send();
    }

    /** Success message for a draft, worked out before confirming deletes it. */
    public static function confirmedMessage(InvestorDraft $draft): string
    {
        $name = $draft->existingInvestor?->name ?? (string) $draft->name;

        if (! $draft->willCreateInvestment()) {
            return __('Investor :name added to the investor list', ['name' => $name]);
        }

        $amount = \App\Support\BanglaDigits::numberFormat((float) $draft->investment_amount);

        return $draft->existing_investor_id
            ? __('New investment of :amount added for :name', ['amount' => $amount, 'name' => $name])
            : __('Investor :name added with an investment of :amount', ['name' => $name, 'amount' => $amount]);
    }

    /** Turns a portal sign-up down with a reason the applicant sees when they sign in. */
    public static function rejectApplicationAction(): Action
    {
        return Action::make('rejectApplication')
            ->label(__('Reject application'))
            ->icon(Heroicon::OutlinedXCircle)
            ->color('danger')
            ->visible(fn (InvestorDraft $record): bool => $record->source === InvestorDraft::SOURCE_PORTAL)
            ->schema([
                Textarea::make('reason')
                    ->label(__('Reason (the applicant sees this)'))
                    ->required()
                    ->maxLength(1000),
            ])
            ->action(function (InvestorDraft $record, array $data): void {
                abort_unless(auth()->user()?->hasPermission('investments.manage'), 403);

                app(InvestorOnboardingService::class)->reject($record, (string) $data['reason']);
                // A turned-down application is closed, not kept in Trash (its files are already gone).
                $record->forceDelete();

                Notification::make()->title(__('Application rejected'))->success()->send();
            });
    }

    public static function sourceDescription(InvestorDraft $record): string
    {
        $parts = [InvestorDraft::sourceLabel($record->source)];

        if (filled($record->source_name)) {
            $parts[] = $record->source_name;
        }

        if ($record->source_row) {
            $parts[] = __('Row :row', ['row' => $record->source_row]);
        }

        return implode(' · ', $parts);
    }

    public static function canViewAny(): bool
    {
        return auth()->user()?->hasPermission('investments.manage') ?? false;
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return static::canViewAny();
    }

    public static function canDelete(Model $record): bool
    {
        return static::canViewAny();
    }

    public static function canDeleteAny(): bool
    {
        return static::canViewAny();
    }

    /** Whether the signed-in user may import drafts (same as creating investors). */
    public static function canImport(): bool
    {
        return static::canViewAny() && (auth()->user()?->can('create', Investor::class) ?? false);
    }

    public static function getPages(): array
    {
        return ['index' => ListInvestorDrafts::route('/'), 'trash' => TrashedInvestorDrafts::route('/trash'), 'edit' => EditInvestorDraft::route('/{record}/edit')];
    }
}
