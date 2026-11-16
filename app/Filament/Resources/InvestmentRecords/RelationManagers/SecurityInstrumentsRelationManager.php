<?php

namespace App\Filament\Resources\InvestmentRecords\RelationManagers;

use App\Filament\Concerns\HasTrashView;
use App\Models\InvestorSecurityInstrument;
use App\Services\CompanyStorageService;
use App\Support\CompanyMedia;
use App\Support\ImsPanelLinks;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use App\Support\Lang;

class SecurityInstrumentsRelationManager extends RelationManager
{
    use HasTrashView;

    protected static string $relationship = 'securityInstruments';

    /**
     * `InvestmentRecordResource` never registers an Edit page (the investment
     * itself is edited from the project's InvestmentsRelationManager) — it
     * has only a View page. Filament's panel-wide default freezes relation
     * managers on any ViewRecord page, which would make this one permanently
     * read-only with no writable page to fall back to (v3 P3 audit — no
     * security instrument could ever be recorded through the admin UI).
     * Always writable here; real authorization still comes from the
     * `investments` Gate on InvestorSecurityInstrument's create/update/delete
     * abilities.
     */
    public function isReadOnly(): bool
    {
        return false;
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(__('Contract (deed paper)'))->schema([
                DatePicker::make('contract_date'),
                TextInput::make('contract_reference')->placeholder(__('Project-01/2026-INV-01'))
                    ->default(fn (): ?string => $this->getOwnerRecord()->project?->project_code),
                TagsInput::make('stamp_serial_numbers')
                    ->label(__('Stamp Serial Numbers'))
                    ->infoTip(__('Serial numbers of the 3 Tk 100 stamps — type each one and press Enter.'))
                    ->columnSpanFull(),
                FileUpload::make('contract_document_path')
                    ->label(__('Signed Contract Scan'))
                    ->acceptedFileTypes(['application/pdf', 'image/jpeg', 'image/png', 'image/webp'])
                    ->maxSize(10240)
                    ->disk(fn (): string => app(CompanyStorageService::class)->privateDiskName())
                    ->directory(fn (): string => app(CompanyStorageService::class)->privateDirectory(CompanyMedia::require($this->getOwnerRecord()), 'investor-contracts'))
                    ->columnSpanFull(),
            ])->columns(2),
            Section::make(__('Security Cheque'))->schema([
                TextInput::make('cheque_number'),
                TextInput::make('cheque_bank_name')->label(__('Bank')),
                TextInput::make('cheque_branch')->label(__('Branch')),
                TextInput::make('cheque_account_number'),
                TextInput::make('cheque_account_holder')->placeholder(__('TASNEEM KNITTING INDUSTRY')),
                TextInput::make('cheque_amount')->numeric()->prefix('৳')->default(fn (): float => (float) $this->getOwnerRecord()->amount)
                    ->infoTip(__('Usually equal to the investment amount (100% of the capital).')),
                Select::make('cheque_status')->options(Lang::map(InvestorSecurityInstrument::CHEQUE_STATUSES))->default('held_by_investor')->required(),
                Toggle::make('investor_signed_cheque_terms')
                    ->label(__('Investor signed "won\'t cash unless breach"'))
                    ->infoTip(__('Clause 7 of the agreement — the investor has signed that they will not cash the cheque unless the agreement is breached.')),
            ])->columns(2),
            Section::make(__('Guarantor'))->schema([
                TextInput::make('guarantor_name'),
                TextInput::make('guarantor_nid')->label(__('Guarantor NID / Passport')),
                TextInput::make('guarantor_phone')->tel(),
                TextInput::make('guarantor_relation')->label(__('Relation')),
                Textarea::make('guarantor_address')->columnSpanFull(),
            ])->columns(2),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table->modifyQueryUsing(fn (Builder $query): Builder => $this->trashQuery($query))
            // A security instrument has no name: the Delete confirmation asks for its cheque number.
            ->recordTitle(fn (InvestorSecurityInstrument $record): string => (filled($record->cheque_number) ? __('Cheque').' '.$record->cheque_number : __('Security instrument')).' #'.$record->getKey())
            ->columns([
                TextColumn::make('cheque_number')->placeholder('-'),
                TextColumn::make('cheque_bank_name')->label(__('Bank'))->placeholder('-'),
                TextColumn::make('cheque_amount')->moneyWithoutTrailingZeroes('BDT')->placeholder('-'),
                TextColumn::make('cheque_status')->badge(),
                TextColumn::make('guarantor_name')->placeholder('-'),
                TextColumn::make('contract_document_path')->label(__('Contract'))->formatStateUsing(fn (?string $state): string => $state ? 'Uploaded' : 'Not uploaded')->badge(),
            ])->headerActions([
                $this->trashToggleAction(),
                CreateAction::make()->hidden(fn (): bool => $this->showTrash)->mutateDataUsing(fn (array $data): array => [...$data, 'company_id' => $this->getOwnerRecord()->company_id]),
            ])
            ->recordActions([
                Action::make('downloadContract')
                    ->label(__('Download Contract'))
                    ->icon('heroicon-o-arrow-down-tray')
                    ->url(fn (InvestorSecurityInstrument $record): string => ImsPanelLinks::route('investor-security-instruments.contract', $record))
                    ->openUrlInNewTab()
                    ->visible(fn (InvestorSecurityInstrument $record): bool => filled($record->contract_document_path)),
                EditAction::make()->hidden(fn (): bool => $this->showTrash),
                DeleteAction::make(),
                ...$this->trashRecordActions(),
            ]);
    }
}
