<?php

namespace App\Filament\Resources\StorefrontTeamMembers;

use App\Filament\Clusters\Storefront;
use App\Filament\Concerns\ManagesWebsiteContent;
use App\Filament\Forms\BanglaCompanion;
use App\Filament\Resources\StorefrontTeamMembers\Pages\CreateStorefrontTeamMember;
use App\Filament\Resources\StorefrontTeamMembers\Pages\EditStorefrontTeamMember;
use App\Filament\Resources\StorefrontTeamMembers\Pages\ListStorefrontTeamMembers;
use App\Filament\Resources\StorefrontTeamMembers\Pages\TrashedStorefrontTeamMembers;
use App\Filament\Support\PhoneCardColumn;
use App\Models\StorefrontTeamMember;
use App\Support\CompanyMedia;
use App\Support\StorefrontApi\Media;
use BackedEnum;
use Closure;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;

/**
 * Site → Website content → Management team (Tasneem move, step 2a): the people the website's management page shows,
 * served by `GET /api/v1/storefront/team`. Settings managers add and change them; only a Super Admin deletes (Trash).
 */
class StorefrontTeamMemberResource extends Resource
{
    use ManagesWebsiteContent;

    protected static ?string $model = StorefrontTeamMember::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    protected static ?string $cluster = Storefront::class;

    protected static ?int $navigationSort = 20;

    public static function getNavigationLabel(): string
    {
        return __('Management team');
    }

    public static function getModelLabel(): string
    {
        return __('Team member');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Management team');
    }

    public static function hasRecordTitle(): bool
    {
        return true;
    }

    /** The name, or the role while the name is not confirmed, so the delete box always has something to type. */
    public static function getRecordTitle(?Model $record): string|Htmlable|null
    {
        return $record instanceof StorefrontTeamMember ? (filled($record->name) ? $record->name : $record->role) : null;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make(__('Team member'))
                ->columnSpanFull()
                ->infoTip(__('A person the website shows on its management page. Leave the name empty until it is confirmed: the website then shows the role only.'))
                ->schema([
                    static::companyField(__('team member')),
                    ...static::listingFields(),
                    ...BanglaCompanion::pair(TextInput::make('name')->label(__('Name'))->maxLength(191)->columnSpanFull(), 'name'),
                    ...BanglaCompanion::pair(TextInput::make('role')->label(__('Role'))->required()->maxLength(191)->infoTip(__('The person\'s position, for example "Finance Director".'))->columnSpanFull(), 'role'),
                    ...BanglaCompanion::pair(Textarea::make('bio')->label(__('Short bio'))->rows(3)->maxLength(1500)->columnSpanFull(), 'bio'),
                    TextInput::make('profile_url')
                        ->label(__('Profile page'))
                        ->maxLength(500)
                        ->rule(fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                            $value = trim((string) $value);

                            if ($value !== '' && ! (str_starts_with($value, '/') && ! str_starts_with($value, '//')) && preg_match('#^https?://\S+$#i', $value) !== 1) {
                                $fail(__('Write a path that starts with "/" or a full link that starts with http:// or https://.'));
                            }
                        })
                        ->infoTip(__('Optional: the page with more about the person, a path on the website such as "/founder" or a full link.'))
                        ->columnSpanFull(),
                    static::pictureUpload('photo', __('Photo'), 'storefront/team', __('A portrait, shown on the management page.'))
                        ->columnSpanFull(),
                ])
                ->columns(2),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                PhoneCardColumn::make(fn (StorefrontTeamMember $record): array => [
                    'title' => $record->name ?: $record->role,
                    'sub' => $record->name ? $record->role : null,
                    'image' => CompanyMedia::filamentPublicUrl($record->photo, $record),
                    'badge' => $record->is_active ? null : __('Inactive'),
                ]),
                ImageColumn::make('photo')
                    ->label(__('Photo'))
                    ->getStateUsing(fn (StorefrontTeamMember $record): ?string => Media::url($record->photo, $record->company))
                    ->circular()
                    ->toggleable(),
                TextColumn::make('name')
                    ->label(__('Name'))
                    ->searchable()
                    ->placeholder('-'),
                TextColumn::make('role')
                    ->label(__('Role'))
                    ->searchable()
                    ->limit(50),
                static::companyColumn(),
                static::activeColumn(),
                static::sortOrderColumn(),
            ])
            ->defaultSort('sort_order')
            ->reorderable('sort_order')
            ->recordActions([
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListStorefrontTeamMembers::route('/'),
            'trash' => TrashedStorefrontTeamMembers::route('/trash'),
            'create' => CreateStorefrontTeamMember::route('/create'),
            'edit' => EditStorefrontTeamMember::route('/{record}/edit'),
        ];
    }
}
