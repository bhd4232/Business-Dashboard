<?php

namespace App\Filament\Pages;

use App\Filament\Clusters\Ads;
use App\Models\AiContentDraft;
use App\Models\MetaAdAccount;
use App\Models\MetaAdProposal;
use App\Models\Product;
use App\Services\CompanyContext;
use App\Services\MetaAdsCreationService;
use App\Support\MoneyFormatter;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Url;
use Throwable;

/**
 * Phase C: creates one real Campaign + Ad Set + Ad on Meta, tied to one
 * Product. Reached via MetaAdsDashboard's "New Campaign" header action —
 * not in the sidebar, same "linked but hidden" pattern as BulkUpdateStock.
 *
 * Deliberately narrow scope (see the Meta Ads plan): one objective
 * (OUTCOME_TRAFFIC), Bangladesh-only geo targeting, age range + gender
 * only, and the ad image always comes from the selected Product's own
 * image (no separate manual upload). Every object MetaAdsCreationService
 * creates lands PAUSED — this page never activates anything; that's a
 * separate, explicit Resume from the dashboard (Phase B).
 *
 * Phase D: also reachable via a MetaAdProposal's "Review & Launch" action
 * (?proposalId=...), which prefills the form from the AI's draft — the
 * owner still reviews/edits and explicitly submits here, the AI itself
 * never calls this page's submit() or any Meta endpoint.
 */
class CreateMetaAdCampaign extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPlusCircle;

    protected static ?string $cluster = Ads::class;

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $title = 'New Meta Ad Campaign';

    protected string $view = 'filament.pages.create-meta-ad-campaign';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    #[Url]
    public ?int $proposalId = null;

    #[Url]
    public ?int $draftId = null;

    public function getPageClasses(): array
    {
        return [...parent::getPageClasses(), 'zz-mac-page'];
    }

    public function getTitle(): string|\Illuminate\Contracts\Support\Htmlable
    {
        return __('New Meta Ad Campaign');
    }

    public static function canAccess(): bool
    {
        return Auth::user()?->hasPermission('marketing.create') ?? false;
    }

    public function mount(): void
    {
        $defaults = [
            'account_id' => $this->accounts()->first()?->getKey(),
            'age_min' => 18,
            'age_max' => 65,
            'gender' => 'all',
            'call_to_action' => 'SHOP_NOW',
        ];
        $this->form->fill($defaults);

        $proposal = $this->proposal();

        if (! $proposal) {
            if ($draft = $this->approvedDraft()) {
                $this->form->fill([...$defaults, ...$this->fromDraft($draft)]);
            }

            return;
        }

        $this->form->fill([
            'account_id' => $proposal->meta_ad_account_id,
            'campaign_name' => $proposal->product?->name ? "{$proposal->product->name} Campaign" : null,
            'daily_budget' => (float) $proposal->suggested_budget,
            'age_min' => $proposal->targeting['age_min'] ?? 18,
            'age_max' => $proposal->targeting['age_max'] ?? 65,
            'gender' => $proposal->targeting['gender'] ?? 'all',
            'product_id' => $proposal->product_id,
            'headline' => $proposal->headline,
            'primary_text' => $proposal->primary_text,
            'description_text' => $proposal->description_text,
            'call_to_action' => $proposal->call_to_action ?: 'SHOP_NOW',
        ]);
    }

    /** The approved Content Creation text this page was opened from, if any. */
    private function approvedDraft(): ?AiContentDraft
    {
        if (! $this->draftId || ! (Auth::user()?->hasPermission('ai_tools.content_creation') ?? false)) {
            return null;
        }

        return AiContentDraft::query()
            ->where('status', AiContentDraft::STATUS_APPROVED)
            ->with('product')
            ->find($this->draftId);
    }

    /** @return array<string, mixed> what the draft fills in; the person still checks every field before creating */
    private function fromDraft(AiContentDraft $draft): array
    {
        $product = $draft->product !== null && filled($draft->product->image) && ! $draft->product->trashed() ? $draft->product : null;

        return [
            // The draft's own company's account, also when a Super Admin looks at all companies at once.
            'account_id' => $this->accounts()->firstWhere('company_id', $draft->company_id)?->getKey(),
            'campaign_name' => $draft->product?->name ? "{$draft->product->name} Campaign" : null,
            'product_id' => $product?->getKey(),
            'headline' => $draft->headline ?: ($product ? Str::limit((string) $product->name, 40, '') : null),
            'primary_text' => Str::limit($draft->content, 2000, ''),
        ];
    }

    /** The company-scoped draft proposal this page was opened from, if any. */
    public function proposal(): ?MetaAdProposal
    {
        if (! $this->proposalId) {
            return null;
        }

        return MetaAdProposal::query()
            ->where('status', MetaAdProposal::STATUS_DRAFT)
            ->find($this->proposalId);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->columns(1)
            ->components([
                Section::make(__('Campaign'))
                    ->icon('heroicon-o-megaphone')
                    ->extraAttributes(['class' => 'zz-pf-card'])
                    ->columnSpanFull()
                    ->schema([
                        Select::make('account_id')
                            ->label(__('Ad Account'))
                            ->options(fn (): array => $this->accounts()->pluck('name', 'id')->all())
                            ->required()
                            ->native(false)
                            ->dehydratedWhenHidden()
                            ->visible(fn (): bool => $this->accounts()->count() > 1),
                        TextInput::make('campaign_name')
                            ->label(__('Campaign Name'))
                            ->required()
                            ->maxLength(255),
                        TextInput::make('daily_budget')
                            ->label(__('Daily Budget'))
                            ->numeric()
                            ->minValue(1)
                            ->required()
                            ->infoTip(__('In the ad account\'s own currency.')),
                    ])
                    ->columns(2)
                    ->collapsible(),

                Section::make(__('Audience'))
                    ->icon('heroicon-o-user-group')
                    ->extraAttributes(['class' => 'zz-pf-card'])
                    ->columnSpanFull()
                    ->infoTip(__('Bangladesh only for now — interest/behavior targeting isn\'t supported yet.'))
                    ->schema([
                        TextInput::make('age_min')
                            ->label(__('Min Age'))
                            ->numeric()
                            ->integer()
                            ->minValue(13)
                            ->maxValue(65)
                            ->required(),
                        TextInput::make('age_max')
                            ->label(__('Max Age'))
                            ->numeric()
                            ->integer()
                            ->minValue(13)
                            ->maxValue(65)
                            ->gte('age_min')
                            ->required(),
                        Select::make('gender')
                            ->label(__('Gender'))
                            ->options(['all' => __('All'), 'male' => __('Male'), 'female' => __('Female')])
                            ->required()
                            ->native(false),
                    ])
                    ->columns(3)
                    ->collapsible(),

                Section::make(__('Ad'))
                    ->icon('heroicon-o-photo')
                    ->extraAttributes(['class' => 'zz-pf-card'])
                    ->columnSpanFull()
                    ->schema([
                        Select::make('product_id')
                            ->label(__('Product'))
                            ->options(fn (): array => $this->eligibleProducts()->pluck('name', 'id')->all())
                            ->searchable()
                            ->required()
                            ->live()
                            ->infoTip(__('Only products with an image can be advertised.'))
                            ->afterStateUpdated(function (Set $set, mixed $state): void {
                                $product = $state ? $this->eligibleProducts()->firstWhere('id', (int) $state) : null;

                                if (! $product) {
                                    return;
                                }

                                $set('headline', str($product->name)->limit(40, '')->toString());
                                $price = MoneyFormatter::screenNumber((float) ($product->sale_price ?? $product->price));
                                $set('primary_text', "Get {$product->name} now for just ৳{$price}!");
                            }),
                        Select::make('call_to_action')
                            ->label(__('Call To Action'))
                            ->options([
                                'SHOP_NOW' => __('Shop Now'),
                                'BUY_NOW' => __('Buy Now'),
                                'ORDER_NOW' => __('Order Now'),
                                'LEARN_MORE' => __('Learn More'),
                            ])
                            ->required()
                            ->native(false),
                        TextInput::make('headline')
                            ->label(__('Headline'))
                            ->required()
                            ->maxLength(255)
                            ->columnSpanFull(),
                        Textarea::make('primary_text')
                            ->label(__('Primary Text'))
                            ->required()
                            ->maxLength(2000)
                            ->rows(3)
                            ->columnSpanFull(),
                        Textarea::make('description_text')
                            ->label(__('Description'))
                            ->maxLength(200)
                            ->rows(2)
                            ->columnSpanFull(),
                    ])
                    ->columns(2)
                    ->collapsible(),
            ]);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('create')
                ->label(__('Create Campaign (Paused)'))
                ->icon(Heroicon::OutlinedPlusCircle)
                ->action(fn () => $this->submit()),
        ];
    }

    public function submit(): void
    {
        $data = $this->form->getState();
        $account = $this->accounts()->firstWhere('id', $data['account_id'] ?? null);

        if (! $account) {
            Notification::make()->title(__('Select an ad account first'))->danger()->send();

            return;
        }

        try {
            $campaign = app(MetaAdsCreationService::class)->create($account, $data);
        } catch (Throwable $exception) {
            Notification::make()
                ->title(__('Campaign creation failed'))
                ->body($this->exceptionMessage($exception))
                ->danger()
                ->send();

            return;
        }

        $this->proposal()?->forceFill([
            'status' => MetaAdProposal::STATUS_LAUNCHED,
            'meta_ad_campaign_id' => $campaign->getKey(),
        ])->save();

        Notification::make()
            ->title(__('Campaign created — paused'))
            ->body(__('Review it on the dashboard, then click Resume when you\'re ready for it to start spending.'))
            ->success()
            ->send();

        $this->redirect(MetaAdsDashboard::getUrl().'?accountId='.$account->getKey().'&campaignId='.$campaign->getKey());
    }

    /** @return Collection<int, MetaAdAccount> */
    public function accounts(): Collection
    {
        $companyId = app(CompanyContext::class)->id();

        return MetaAdAccount::query()
            ->when($companyId, fn ($query) => $query->where('company_id', $companyId))
            ->where('is_active', true)
            ->orderBy('name')
            ->get();
    }

    /** @return Collection<int, Product> */
    public function eligibleProducts(): Collection
    {
        $companyId = app(CompanyContext::class)->id();

        return Product::query()
            ->when($companyId, fn ($query) => $query->where('company_id', $companyId))
            ->whereNotNull('image')
            ->where('image', '!=', '')
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'image', 'price', 'sale_price']);
    }

    protected function exceptionMessage(Throwable $exception): string
    {
        return $exception instanceof ValidationException
            ? collect($exception->errors())->flatten()->implode(' ')
            : $exception->getMessage();
    }
}
