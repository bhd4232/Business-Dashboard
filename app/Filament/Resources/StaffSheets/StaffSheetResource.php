<?php

namespace App\Filament\Resources\StaffSheets;

use App\Filament\Clusters\Crm;
use App\Filament\Concerns\TrashFollowsDelete;
use App\Filament\Resources\StaffSheets\Pages\CreateStaffSheet;
use App\Filament\Resources\StaffSheets\Pages\EditStaffSheet;
use App\Filament\Resources\StaffSheets\Pages\ListStaffSheets;
use App\Filament\Resources\StaffSheets\Pages\TrashedStaffSheets;
use App\Models\StaffSheet;
use App\Services\StaffSheetService;
use App\Support\BanglaDigits;
use App\Support\Lang;
use App\Support\LocalTime;
use BackedEnum;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

/**
 * CRM → Staff sheets (Noor Solar move, step 1b part 2; the "Sheets" of the Noor staff app): small grids staff keep
 * together, such as a price list. The list shows team sheets and the person's own; the editor is a plain table of rows
 * (one text box per cell) with the column titles above it. Opening and editing need `sheets.use`; deleting (Trash) the
 * owner, or someone who manages users for a team sheet (`Gate::before` in AppServiceProvider). A save that comes after
 * someone else's is refused (StaffSheetService), so nobody's work is overwritten unseen.
 */
class StaffSheetResource extends Resource
{
    use TrashFollowsDelete;

    protected static ?string $model = StaffSheet::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTableCells;

    protected static ?string $cluster = Crm::class;

    protected static ?int $navigationSort = 90;

    protected static ?string $recordTitleAttribute = 'title';

    public static function getNavigationLabel(): string
    {
        return __('Staff sheets');
    }

    public static function getModelLabel(): string
    {
        return __('Staff sheet');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Staff sheets');
    }

    /** Team sheets and the person's own: a private sheet of someone else is not there at all. */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->visibleTo(Auth::user());
    }

    /** The cells of one row: c0, c1, … as many as the sheet has columns. */
    public static function cellCount(?StaffSheet $sheet): int
    {
        return max(1, (int) ($sheet?->col_count ?? 0), count((array) ($sheet?->data['columns'] ?? [])));
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make(__('Staff sheet'))
                ->infoTip(__('A small table the staff keep together, such as a price list. Team sheets are open to everyone who uses sheets; "Only me" keeps it to you.'))
                ->columns(2)
                ->schema([
                    TextInput::make('title')
                        ->label(__('Title'))
                        ->required()
                        ->maxLength(StaffSheetService::MAX_TITLE),
                    Select::make('visibility')
                        ->label(__('Who sees it'))
                        ->options(Lang::map(StaffSheet::VISIBILITIES))
                        ->default(StaffSheet::VISIBILITY_TEAM)
                        ->required()
                        ->selectablePlaceholder(false)
                        ->disabled(fn (?StaffSheet $record): bool => $record !== null && (int) $record->owner_id !== (int) Auth::id())
                        ->dehydrated(fn (?StaffSheet $record): bool => $record === null || (int) $record->owner_id === (int) Auth::id()),
                    Select::make('template')
                        ->label(__('Start from'))
                        ->options(Lang::map(StaffSheetService::TEMPLATES))
                        ->default(StaffSheetService::TEMPLATE_BLANK)
                        ->selectablePlaceholder(false)
                        ->visibleOn('create'),
                    Hidden::make('base_updated_at'),
                ]),
            Section::make(__('Rows'))
                ->visibleOn('edit')
                ->schema(fn (?StaffSheet $record): array => [
                    Repeater::make('rows')
                        ->hiddenLabel()
                        ->extraAttributes(['class' => 'zz-sheet-grid'])
                        ->table(array_map(
                            fn (string $title): TableColumn => TableColumn::make($title),
                            static::columnTitles($record),
                        ))
                        // The name is in the box too: on a narrow screen the header row is not drawn.
                        ->schema(array_map(
                            fn (int $i, string $title): TextInput => TextInput::make('c'.$i)->hiddenLabel()->prefix($title)->maxLength(2000),
                            array_keys(static::columnTitles($record)),
                            static::columnTitles($record),
                        ))
                        ->addActionLabel(__('Add row'))
                        ->reorderable()
                        ->defaultItems(0),
                ]),
            Section::make(__('Columns'))
                ->visibleOn('edit')
                ->collapsible()
                ->collapsed()
                ->schema([
                    Repeater::make('column_titles')
                        ->hiddenLabel()
                        ->simple(TextInput::make('title')->maxLength(100))
                        ->addable(false)
                        ->deletable(false)
                        ->reorderable(false)
                        ->grid(4),
                ]),
        ]);
    }

    /**
     * The name of each column: its title, or its letter while it has none.
     *
     * @return list<string>
     */
    public static function columnTitles(?StaffSheet $sheet): array
    {
        $columns = array_values((array) ($sheet?->data['columns'] ?? []));

        return array_map(function (int $i) use ($columns): string {
            $title = trim((string) (is_array($columns[$i] ?? null) ? ($columns[$i]['title'] ?? '') : ''));

            return $title !== '' ? $title : static::columnLetter($i);
        }, range(0, static::cellCount($sheet) - 1));
    }

    public static function size(StaffSheet $sheet): string
    {
        return __(':rows rows × :cols columns', ['rows' => BanglaDigits::number((int) $sheet->row_count), 'cols' => BanglaDigits::number((int) $sheet->col_count)]);
    }

    public static function columnLetter(int $index): string
    {
        $letters = '';

        for ($n = $index + 1; $n > 0; $n = intdiv($n - 1, 26)) {
            $letters = chr(65 + (($n - 1) % 26)).$letters;
        }

        return $letters;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['owner', 'updater']))
            ->defaultSort('updated_at', 'desc')
            ->columns([
                TextColumn::make('title')
                    ->label(__('Title'))
                    ->searchable()
                    ->weight('medium')
                    ->description(fn (StaffSheet $record): string => static::size($record)),
                TextColumn::make('visibility')
                    ->label(__('Who sees it'))
                    ->formatStateUsing(fn (?string $state): string => Lang::map(StaffSheet::VISIBILITIES)[$state] ?? (string) $state)
                    ->description(fn (StaffSheet $record): ?string => $record->owner?->name),
                TextColumn::make('updated_at')
                    ->label(__('Last saved'))
                    ->formatStateUsing(fn (StaffSheet $record): string => LocalTime::todayOrDateTime($record->updated_at))
                    ->description(fn (StaffSheet $record): ?string => $record->updater?->name)
                    ->sortable(),
                ViewColumn::make('phone_card')
                    ->view('filament.staff-sheets.card')
                    ->label('')
                    ->hiddenFrom('md'),
            ])
            ->filters([
                SelectFilter::make('scope')
                    ->label(__('Show'))
                    ->options(['mine' => __('My sheets'), 'team' => __('Team sheets')])
                    ->query(fn (Builder $query, array $data): Builder => match ($data['value'] ?? null) {
                        'mine' => $query->where('owner_id', Auth::id()),
                        'team' => $query->where('visibility', StaffSheet::VISIBILITY_TEAM),
                        default => $query,
                    }),
            ])
            ->recordActions([
                EditAction::make()->label(__('Open action'))->button()->color('gray'),
                ActionGroup::make([DeleteAction::make()])
                    ->icon(Heroicon::EllipsisHorizontal)
                    ->color('gray')
                    ->iconButton(),
            ])
            ->emptyStateHeading(__('No sheets yet'));
    }

    public static function getPages(): array
    {
        return [
            'index' => ListStaffSheets::route('/'),
            'create' => CreateStaffSheet::route('/create'),
            'trash' => TrashedStaffSheets::route('/trash'),
            'edit' => EditStaffSheet::route('/{record}/edit'),
        ];
    }
}
