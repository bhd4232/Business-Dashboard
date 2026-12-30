<?php

namespace App\Filament\Pages;

use App\Filament\Clusters\AiTools;
use App\Services\CompanyContext;
use App\Services\ImageGeneration\ImageGovernanceService;
use App\Support\InfoTip;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\Auth;

/**
 * 11_AI_TOOL_MENU_IMAGE_GENERATION_PLAN.md §11 Phase 5 — governance & polish.
 *
 * Super-admin screen with two halves:
 *  - Controls: a monthly image cap per built-in role (0 = unlimited) and the
 *    roles whose generations need a reviewer's sign-off before they can be
 *    attached to a product / offer. All default to off — the owner sets real
 *    numbers here, the same way every external credential is plugged in.
 *  - Usage: this calendar month's image count and estimated spend, broken
 *    down by user and by provider (estimate uses each provider profile's
 *    admin-set "approx. cost per image" — nothing is read from a billing API).
 *
 * Super-admin-only, consistent with the other AI Tools configuration pages
 * (Image Providers, Prompt Enhancer). Kept out of the sidebar — the AI Tools
 * menu lists only the tools — and opened from the "Image Governance" header
 * button on the Tool Menu.
 */
class ImageGovernance extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShieldCheck;

    protected static ?string $cluster = AiTools::class;

    protected static bool $shouldRegisterNavigation = false;

    protected static ?int $navigationSort = 6;

    protected static ?string $navigationLabel = 'Image Governance';

    protected static ?string $title = 'Image Governance';

    protected string $view = 'filament.pages.image-governance';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        return Auth::user()?->isSuperAdmin() ?? false;
    }

    public function getTitle(): string|Htmlable
    {
        return __('Image Governance');
    }

    public static function getNavigationLabel(): string
    {
        return __('Image Governance');
    }

    public function getHeading(): string|Htmlable
    {
        return InfoTip::heading('Image Governance', __('Set monthly image limits and choose which roles need approval before attaching.'));
    }

    public function getPageClasses(): array
    {
        return [...parent::getPageClasses(), 'zz-image-governance-page'];
    }

    public function hasSelectedCompany(): bool
    {
        $context = app(CompanyContext::class);

        return $context->hasCompany() && ! $context->isAllCompanies();
    }

    public function mount(): void
    {
        if (! $this->hasSelectedCompany()) {
            $this->form->fill();

            return;
        }

        $config = app(ImageGovernanceService::class)->all(app(CompanyContext::class)->company());

        $fill = [
            'review_roles' => $config['review_roles'],
            'allow_self_approval' => $config['allow_self_approval'],
            'draft_missing_photos' => $config['draft_missing_photos'],
            'drafts_per_night' => $config['drafts_per_night'],
        ];

        foreach (array_keys(ImageGovernanceService::governableRoles()) as $role) {
            $fill[$this->capField($role)] = $config['monthly_caps'][$role] ?? 0;
        }

        $this->form->fill($fill);
    }

    public function form(Schema $schema): Schema
    {
        $roles = ImageGovernanceService::governableRoles();

        return $schema
            ->statePath('data')
            ->components([
                Section::make(__('Monthly image cap per role'))
                    ->icon('heroicon-o-calculator')
                    ->extraAttributes(['class' => 'zz-ig-card'])
                    ->infoTip(__('The most images a user in each role may generate per calendar month for this company. 0 means unlimited. Super admins are always unlimited. Failed generations do not count.'))
                    ->columns(2)
                    ->schema(collect($roles)->map(fn (string $label, string $role): TextInput => TextInput::make($this->capField($role))
                        ->label(__($label))
                        ->numeric()
                        ->minValue(0)
                        ->step(1)
                        ->default(0))->values()->all()),
                Section::make(__('Approval before attaching'))
                    ->icon('heroicon-o-shield-check')
                    ->extraAttributes(['class' => 'zz-ig-card'])
                    ->infoTip(__('Generations made by these roles land as “pending review”. The image is still generated, but it cannot be set as a product or offer image until someone with the “approve others’ images” permission approves it on the Image Library.'))
                    ->schema([
                        CheckboxList::make('review_roles')
                            ->hiddenLabel()
                            ->options(collect($roles)->map(fn (string $label): string => __($label))->all())
                            ->columns(2),
                        Toggle::make('allow_self_approval')
                            ->label(__('Reviewers may approve their own work'))
                            ->infoTip(__('On by default. Turn off so another reviewer has to approve what a reviewer makes.'))
                            ->default(true),
                    ]),
                Section::make(__('Draft pictures for products without a photo'))
                    ->icon('heroicon-o-photo')
                    ->extraAttributes(['class' => 'zz-ig-card'])
                    ->infoTip(__('Each night, a few active products that have no photo get one AI picture made from their name and description. Every picture waits for a reviewer and is never added to a product by itself. An AI picture may not look like the real product, so check it before using it.'))
                    ->columns(2)
                    ->schema([
                        Toggle::make('draft_missing_photos')
                            ->label(__('Make draft pictures at night'))
                            ->default(false),
                        TextInput::make('drafts_per_night')
                            ->label(__('Products per night'))
                            ->numeric()
                            ->integer()
                            ->minValue(1)
                            ->maxValue(ImageGovernanceService::MAX_DRAFTS_PER_NIGHT)
                            ->default(ImageGovernanceService::DEFAULT_DRAFTS_PER_NIGHT)
                            ->infoTip(__('Each picture is one paid request to your image provider.')),
                    ]),
            ]);
    }

    protected function capField(string $role): string
    {
        return 'cap_'.$role;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('save')
                ->label(__('Save'))
                ->icon(Heroicon::OutlinedCheck)
                ->visible(fn (): bool => $this->hasSelectedCompany())
                ->action('save'),
        ];
    }

    public function save(): void
    {
        if (! $this->hasSelectedCompany()) {
            Notification::make()->title(__('Select a company first'))->warning()->send();

            return;
        }

        $state = $this->form->getState();

        $caps = [];
        foreach (array_keys(ImageGovernanceService::governableRoles()) as $role) {
            $caps[$role] = (int) ($state[$this->capField($role)] ?? 0);
        }

        app(ImageGovernanceService::class)->save(app(CompanyContext::class)->company(), [
            'monthly_caps' => $caps,
            'review_roles' => is_array($state['review_roles'] ?? null) ? $state['review_roles'] : [],
            'allow_self_approval' => (bool) ($state['allow_self_approval'] ?? true),
            'draft_missing_photos' => (bool) ($state['draft_missing_photos'] ?? false),
            'drafts_per_night' => $state['drafts_per_night'] ?? ImageGovernanceService::DEFAULT_DRAFTS_PER_NIGHT,
        ]);

        $this->mount();

        Notification::make()->title(__('Governance settings saved'))->success()->send();
    }

    /**
     * @return array{images: int, cost: float, by_user: array<int, array<string, mixed>>, by_provider: array<int, array<string, mixed>>}
     */
    public function usage(): array
    {
        if (! $this->hasSelectedCompany()) {
            return ['images' => 0, 'cost' => 0.0, 'by_user' => [], 'by_provider' => []];
        }

        return app(ImageGovernanceService::class)->usageSummary(app(CompanyContext::class)->company());
    }
}
