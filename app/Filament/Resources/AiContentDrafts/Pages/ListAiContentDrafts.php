<?php

namespace App\Filament\Resources\AiContentDrafts\Pages;

use App\Filament\Concerns\HasListPageDesign;
use App\Filament\Resources\AiContentDrafts\AiContentDraftResource;
use App\Filament\Resources\Pages\TrashedRecords;
use App\Models\AiContentDraft;
use App\Models\Company;
use App\Models\Product;
use App\Services\Ai\AiWritingStyle;
use App\Services\Ai\ContentWriter;
use App\Services\CompanyContext;
use App\Support\InfoTip;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\Auth;
use RuntimeException;

class ListAiContentDrafts extends ListRecords
{
    use HasListPageDesign;

    protected static string $resource = AiContentDraftResource::class;

    public function getTitle(): string
    {
        return __('Content Creation');
    }

    public function getHeading(): string|Htmlable
    {
        return InfoTip::heading('Content Creation', __('AI writes drafts from a product\'s real details and your notes. You check and approve each one; then you can make a picture for it and create a paused ad. Nothing is posted or spent by itself.'));
    }

    public function content(Schema $schema): Schema
    {
        return parent::content($schema)->components([
            EmbeddedTable::make(),
        ]);
    }

    protected function getHeaderActions(): array
    {
        return [
            TrashedRecords::linkAction(AiContentDraftResource::class),
            $this->writeAction(),
        ];
    }

    protected function writeAction(): Action
    {
        return Action::make('write')
            ->label(__('Write drafts'))
            ->icon(Heroicon::OutlinedSparkles)
            ->extraAttributes(['data-header-pinned' => true])
            ->visible(fn (): bool => $this->company() !== null)
            ->modalHeading(__('Write drafts'))
            ->modalSubmitActionLabel(__('Write'))
            ->fillForm(fn (): array => [
                'type' => AiContentDraft::TYPE_CAPTION,
                'with_price' => true,
                'language' => app(AiWritingStyle::class)->settings($this->company())['language'] ?: AiWritingStyle::LANGUAGE_BANGLA,
                'versions' => 2,
            ])
            ->schema([
                Select::make('type')
                    ->label(__('What to write'))
                    ->options(array_map(__(...), AiContentDraft::TYPES))
                    ->required()
                    ->native(false),
                Select::make('product_id')
                    ->label(__('Product'))
                    ->searchable()
                    ->live()
                    ->getSearchResultsUsing(fn (string $search): array => Product::query()
                        ->where('is_active', true)
                        ->where(fn ($query) => $query->where('name', 'like', "%{$search}%")->orWhere('sku', 'like', "%{$search}%"))
                        ->orderBy('name')
                        ->limit(30)
                        ->pluck('name', 'id')
                        ->all())
                    ->getOptionLabelUsing(fn ($value): ?string => Product::query()->find($value)?->name)
                    ->infoTip(__('The AI writes only from this product\'s real name, description and price.')),
                Toggle::make('with_price')
                    ->label(__('Mention the price'))
                    ->visible(fn (Get $get): bool => filled($get('product_id'))),
                Textarea::make('notes')
                    ->label(__('What to say'))
                    ->rows(3)
                    ->maxLength(1000)
                    ->required(fn (Get $get): bool => blank($get('product_id')))
                    ->infoTip(__('For example an offer, an occasion or who it is for. With no product picked, this is all the AI knows.')),
                Select::make('language')
                    ->label(__('Language'))
                    ->options(array_map(__(...), AiWritingStyle::LANGUAGES))
                    ->required()
                    ->native(false),
                Select::make('versions')
                    ->label(__('How many versions'))
                    ->options([1 => '1', 2 => '2', 3 => '3'])
                    ->required()
                    ->native(false),
            ])
            ->action(function (array $data, ContentWriter $writer): void {
                $product = filled($data['product_id'] ?? null) ? Product::query()->find($data['product_id']) : null;

                try {
                    $drafts = $writer->write(
                        $this->company(),
                        (string) $data['type'],
                        (string) $data['language'],
                        $product,
                        (string) ($data['notes'] ?? ''),
                        (bool) ($data['with_price'] ?? false),
                        (int) $data['versions'],
                        Auth::id(),
                    );
                } catch (RuntimeException $exception) {
                    Notification::make()->title(__('Nothing was written'))->body($exception->getMessage())->danger()->persistent()->send();

                    return;
                }

                $this->resetPage();

                Notification::make()
                    ->title(__(':count drafts written', ['count' => $drafts->count()]))
                    ->body(__('Read them, change what you like, then approve the one you want to use.'))
                    ->success()
                    ->send();
            });
    }

    /** Drafts belong to one company, so the person picks one first. */
    private function company(): ?Company
    {
        $context = app(CompanyContext::class);

        return $context->hasCompany() && ! $context->isAllCompanies() ? $context->company() : null;
    }
}
