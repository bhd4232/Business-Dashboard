<?php

namespace App\Filament\Resources\StorefrontRedirects;

use App\Filament\Clusters\Storefront;
use App\Filament\Concerns\ManagesWebsiteContent;
use App\Filament\Resources\StorefrontRedirects\Pages\CreateStorefrontRedirect;
use App\Filament\Resources\StorefrontRedirects\Pages\EditStorefrontRedirect;
use App\Filament\Resources\StorefrontRedirects\Pages\ListStorefrontRedirects;
use App\Filament\Resources\StorefrontRedirects\Pages\TrashedStorefrontRedirects;
use App\Filament\Support\PhoneCardColumn;
use App\Models\StorefrontRedirect;
use App\Services\CompanyContext;
use BackedEnum;
use Closure;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * Site → Website content → Redirects (Tasneem move, step 2a): old addresses of the Next.js website that send the
 * visitor on to a new one, served to the website's middleware by `GET /api/v1/storefront/redirects`. Settings managers
 * add and change them; only a Super Admin deletes (Trash). Access is also answered in `Gate::before`.
 */
class StorefrontRedirectResource extends Resource
{
    use ManagesWebsiteContent;

    protected static ?string $model = StorefrontRedirect::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowUturnRight;

    protected static ?string $cluster = Storefront::class;

    // After the other website lists (Blog posts 10 … Blog subscribers 18).
    protected static ?int $navigationSort = 22;

    protected static ?string $recordTitleAttribute = 'source';

    public static function getNavigationLabel(): string
    {
        return __('Redirects');
    }

    public static function getModelLabel(): string
    {
        return __('Redirect');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Redirects');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make(__('Redirect'))
                ->columnSpanFull()
                ->infoTip(__('A visitor who opens the old address is sent on to the new one. Use it when a page moved or was renamed, so links already shared and search results keep working.'))
                ->schema([
                    static::companyField(__('redirect')),
                    TextInput::make('source')
                        ->label(__('Old address'))
                        ->required()
                        ->maxLength(300)
                        ->placeholder('/old-page')
                        ->live(onBlur: true)
                        ->afterStateUpdated(fn (Set $set, ?string $state) => filled($state) ? $set('source', StorefrontRedirect::normalizeSource($state)) : null)
                        ->rule(fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                            if (StorefrontRedirect::normalizeSource((string) $value) === '/') {
                                $fail(__('The home page itself cannot be redirected.'));
                            }
                        })
                        ->unique(table: 'storefront_redirects', column: 'source', ignoreRecord: true, modifyRuleUsing: fn ($rule, Get $get) => $rule->where('company_id', $get('company_id') ?: app(CompanyContext::class)->id()))
                        ->validationMessages([
                            'unique' => __('This is already used, possibly by an item in Trash. Use another one, or restore or permanently delete the one in Trash.'),
                        ])
                        ->infoTip(__('The path on the website that should move, for example "/old-page". A full link to the website is cut down to its path.'))
                        ->columnSpanFull(),
                    TextInput::make('destination')
                        ->label(__('New address'))
                        ->required()
                        ->maxLength(500)
                        ->placeholder('/new-page')
                        ->rule(fn (Get $get): Closure => function (string $attribute, mixed $value, Closure $fail) use ($get): void {
                            if (! StorefrontRedirect::isValidDestination((string) $value)) {
                                $fail(__('Write a path that starts with "/" or a full link that starts with http:// or https://.'));

                                return;
                            }

                            if (filled($get('source')) && StorefrontRedirect::normalizeSource((string) $value) === StorefrontRedirect::normalizeSource((string) $get('source')) && str_starts_with(trim((string) $value), '/')) {
                                $fail(__('The new address must be different from the old one.'));
                            }
                        })
                        ->infoTip(__('Where the visitor goes instead: a path on the same website ("/machines") or a full link to another website.'))
                        ->columnSpanFull(),
                    Toggle::make('is_permanent')
                        ->label(__('Permanent'))
                        ->default(true)
                        ->infoTip(__('On: the page moved for good (search engines move it to the new address). Off: a temporary move.')),
                    Toggle::make('is_active')
                        ->label(__('Active'))
                        ->default(true)
                        ->infoTip(__('Turn off to stop the redirect without deleting it.')),
                    TextInput::make('reason')
                        ->label(__('Reason'))
                        ->maxLength(255)
                        ->infoTip(__('For staff only: why the redirect exists. The website does not show it.'))
                        ->columnSpanFull(),
                ])
                ->columns(2),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                PhoneCardColumn::make(fn (StorefrontRedirect $record): array => [
                    'title' => $record->source,
                    'badge' => $record->is_active ? null : __('Inactive'),
                    'body' => '→ '.$record->destination,
                    'meta' => [$record->is_permanent ? __('Permanent') : __('Temporary')],
                    'note' => $record->reason,
                ]),
                TextColumn::make('source')
                    ->label(__('Old address'))
                    ->searchable()
                    ->sortable()
                    ->limit(60),
                TextColumn::make('destination')
                    ->label(__('New address'))
                    ->searchable()
                    ->limit(60),
                IconColumn::make('is_permanent')
                    ->label(__('Permanent'))
                    ->boolean(),
                TextColumn::make('reason')
                    ->label(__('Reason'))
                    ->limit(40)
                    ->toggleable(isToggledHiddenByDefault: true),
                static::companyColumn(),
                static::activeColumn(),
            ])
            ->defaultSort('source')
            ->recordActions([
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ])
            ->emptyStateHeading(__('No redirects yet'));
    }

    public static function getPages(): array
    {
        return [
            'index' => ListStorefrontRedirects::route('/'),
            'trash' => TrashedStorefrontRedirects::route('/trash'),
            'create' => CreateStorefrontRedirect::route('/create'),
            'edit' => EditStorefrontRedirect::route('/{record}/edit'),
        ];
    }
}
