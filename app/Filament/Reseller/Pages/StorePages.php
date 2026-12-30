<?php

namespace App\Filament\Reseller\Pages;

use App\Filament\Reseller\Concerns\ForApprovedResellers;
use App\Models\ResellerStorePage;
use App\Models\StorefrontPage;
use App\Support\InfoTip;
use App\Support\TypeToConfirmDelete;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Component;
use Filament\Support\Enums\Size;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Phase 3 CMS: pages the reseller writes for their own store
 * (delivery info, return policy, FAQ...). Only this reseller's pages
 * are listed, added, edited, published or deleted, and a page only
 * ever shows on this reseller's store. About / Privacy / Contact keep
 * their built-in pages, so those addresses cannot be taken here.
 */
class StorePages extends Page implements HasTable
{
    use ForApprovedResellers;
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

    protected static ?int $navigationSort = 20;

    protected string $view = 'filament.reseller.pages.store-pages';

    public static function getNavigationLabel(): string
    {
        return __('My pages');
    }

    public function getTitle(): string
    {
        return __('My pages');
    }

    public function getHeading(): string|Htmlable
    {
        return InfoTip::heading(
            __('My pages'),
            __('Pages for your own store, for example delivery information or your return policy. A published page shows only on your store.'),
        );
    }

    public function table(Table $table): Table
    {
        $resellerId = (int) $this->reseller()->getKey();

        return $table
            ->stackedOnMobile()
            ->query(fn (): Builder => ResellerStorePage::query()
                ->where('reseller_customer_id', $resellerId))
            ->defaultSort('sort_order')
            ->columns([
                TextColumn::make('title')
                    ->label(__('Title'))
                    ->searchable(),
                TextColumn::make('slug')
                    ->label(__('Address'))
                    ->state(fn (ResellerStorePage $record): string => '/pages/'.$record->slug),
                TextColumn::make('is_published')
                    ->label(__('Status'))
                    ->state(fn (ResellerStorePage $record): string => $record->is_published ? __('Published') : __('Draft')),
                TextColumn::make('updated_at')
                    ->label(__('Updated'))
                    ->dateTime('j M Y')
                    ->sortable(),
            ])
            ->headerActions([
                Action::make('addPage')
                    ->label(__('Add page'))
                    ->icon(Heroicon::OutlinedPlus)
                    ->schema($this->pageForm())
                    ->modalSubmitActionLabel(__('Add'))
                    ->action(function (array $data): void {
                        ResellerStorePage::query()->create([
                            'company_id' => $this->reseller()->company_id,
                            'reseller_customer_id' => $this->reseller()->getKey(),
                            'title' => trim((string) $data['title']),
                            'slug' => StorefrontPage::normalizeSlug($data['slug'] ?? $data['title']),
                            'content' => trim((string) $data['content']),
                            'is_published' => (bool) ($data['is_published'] ?? false),
                            'sort_order' => (int) ($data['sort_order'] ?? 0),
                        ]);

                        Notification::make()
                            ->success()
                            ->title(__('Page added'))
                            ->send();
                    }),
            ])
            ->recordActions([
                Action::make('editPage')
                    ->label(__('Edit'))
                    ->modalHeading(__('Edit page'))
                    ->button()
                    ->color('gray')
                    ->size(Size::Small)
                    ->modalSubmitActionLabel(__('Save changes'))
                    ->fillForm(fn (ResellerStorePage $record): array => [
                        'title' => $record->title,
                        'slug' => $record->slug,
                        'content' => $record->content,
                        'is_published' => $record->is_published,
                        'sort_order' => $record->sort_order,
                    ])
                    ->schema(fn (ResellerStorePage $record): array => $this->pageForm($record))
                    ->action(function (ResellerStorePage $record, array $data): void {
                        abort_unless((int) $record->reseller_customer_id === (int) $this->reseller()->getKey(), 404);

                        $record->update([
                            'title' => trim((string) $data['title']),
                            'slug' => StorefrontPage::normalizeSlug($data['slug'] ?? $data['title']),
                            'content' => trim((string) $data['content']),
                            'is_published' => (bool) ($data['is_published'] ?? false),
                            'sort_order' => (int) ($data['sort_order'] ?? 0),
                        ]);

                        Notification::make()
                            ->success()
                            ->title(__('Page saved'))
                            ->send();
                    }),
                Action::make('togglePage')
                    ->label(fn (ResellerStorePage $record): string => $record->is_published ? __('Unpublish') : __('Publish'))
                    ->button()
                    ->color('gray')
                    ->size(Size::Small)
                    ->action(function (ResellerStorePage $record): void {
                        abort_unless((int) $record->reseller_customer_id === (int) $this->reseller()->getKey(), 404);

                        $record->update(['is_published' => ! $record->is_published]);
                    }),
                TypeToConfirmDelete::apply(Action::make('deletePage')
                    ->label(__('Delete'))
                    ->icon(Heroicon::OutlinedTrash)
                    ->button()
                    ->color('gray')
                    ->size(Size::Small)
                    ->requiresConfirmation()
                    ->modalHeading(__('Delete this page?'))
                    ->action(function (ResellerStorePage $record): void {
                        abort_unless((int) $record->reseller_customer_id === (int) $this->reseller()->getKey(), 404);

                        $record->delete();

                        Notification::make()
                            ->success()
                            ->title(__('Page deleted'))
                            ->send();
                    })),
            ])
            ->searchPlaceholder(__('Search pages...'));
    }

    /** @return list<Component> */
    protected function pageForm(?ResellerStorePage $record = null): array
    {
        return [
            TextInput::make('title')
                ->label(__('Title'))
                ->placeholder(__('For example: Delivery information'))
                ->maxLength(255)
                ->required(),
            TextInput::make('slug')
                ->label(__('Page link'))
                ->placeholder('delivery-information')
                ->maxLength(120)
                ->infoTip(__('The page address on your store: /pages/this-address. Leave empty to use the title.'))
                ->rule(fn (): \Closure => function (string $attribute, mixed $value, \Closure $fail) use ($record): void {
                    if (blank($value)) {
                        return;
                    }

                    $slug = StorefrontPage::normalizeSlug((string) $value);

                    if (in_array($slug, ResellerStorePage::RESERVED_SLUGS, true)) {
                        $fail(__('That address is already used by your About, Privacy or Contact page.'));

                        return;
                    }

                    $exists = ResellerStorePage::query()
                        ->where('reseller_customer_id', $this->reseller()->getKey())
                        ->where('slug', $slug)
                        ->when($record !== null, fn (Builder $query): Builder => $query->whereKeyNot($record->getKey()))
                        ->exists();

                    if ($exists) {
                        $fail(__('You already have a page with this address.'));
                    }
                }),
            Textarea::make('content')
                ->label(__('Text'))
                ->rows(10)
                ->required()
                ->infoTip(__('Plain text. Leave an empty line between paragraphs.')),
            Toggle::make('is_published')
                ->label(__('Published'))
                ->default(false),
            TextInput::make('sort_order')
                ->label(__('Sort order'))
                ->numeric()
                ->minValue(0)
                ->default(0),
        ];
    }
}
