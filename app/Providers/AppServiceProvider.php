<?php

namespace App\Providers;

use App\Filament\Auth\PanelLoginResponse;
use App\Filament\Resources\CategoryResource\Pages\CreateCategory;
use App\Filament\Resources\CategoryResource\Pages\EditCategory;
use App\Filament\Resources\CategoryResource\Pages\ListCategories;
use App\Filament\Resources\Products\Pages\CreateProduct;
use App\Filament\Resources\Products\Pages\EditProduct;
use App\Filament\Resources\Products\Pages\ListProducts;
use App\Http\Controllers\Auth\PanelLogoutController;
use App\Models\Account;
use App\Models\AgreementTemplate;
use App\Models\AiContentDraft;
use App\Models\Category;
use App\Models\ChannelPartner;
use App\Models\ChannelPartnerPayout;
use App\Models\ChatLabel;
use App\Models\Company;
use App\Models\CompanyFaq;
use App\Models\Customer;
use App\Models\CustomerBlacklist;
use App\Models\CustomerPayment;
use App\Models\DocumentationArticle;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\FormLead;
use App\Models\Investment;
use App\Models\InvestmentDocument;
use App\Models\InvestmentProject;
use App\Models\InvestmentWithdrawalNotice;
use App\Models\InvestmentWitness;
use App\Models\Investor;
use App\Models\InvestorBankAccount;
use App\Models\InvestorCycleElection;
use App\Models\InvestorGroup;
use App\Models\InvestorGroupMember;
use App\Models\InvestorRequest;
use App\Models\InvestorSecurityInstrument;
use App\Models\KnowledgeDocument;
use App\Models\Lead;
use App\Models\LeadActivity;
use App\Models\Media;
use App\Models\Order;
use App\Models\OrderCost;
use App\Models\OrderItem;
use App\Models\OrderPayment;
use App\Models\OrderSample;
use App\Models\PayoutBatch;
use App\Models\PayoutBatchItem;
use App\Models\Product;
use App\Models\ProjectCostItem;
use App\Models\ProjectMilestone;
use App\Models\ProjectReport;
use App\Models\ProjectSettlement;
use App\Models\ProjectUpdate;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\QuickReply;
use App\Models\Quotation;
use App\Models\ResellerDepositEntry;
use App\Models\SettlementPayout;
use App\Models\SharedDocument;
use App\Models\StaffSheet;
use App\Models\StockMovement;
use App\Models\StorefrontBlogComment;
use App\Models\StorefrontBlogSubscriber;
use App\Models\StorefrontCaseStudy;
use App\Models\StorefrontPage;
use App\Models\StorefrontPortalRequest;
use App\Models\StorefrontRedirect;
use App\Models\StorefrontSetting;
use App\Models\StorefrontTeamMember;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Models\TransactionLedger;
use App\Models\User;
use App\Observers\AuditObserver;
use App\Observers\CompanyNotificationObserver;
use App\Observers\OrderNotificationObserver;
use App\Services\CompanyContext;
use App\Services\CompanyStorageService;
use App\Services\ResellerPricing;
use App\Services\StorageSettingsService;
use App\Support\DefaultTableSort;
use App\Support\FileUploadClearAction;
use App\Support\GuardedViewManager;
use App\Support\InfoTip;
use App\Support\ModuleHealth;
use App\Support\MoneyFormatter;
use App\Support\ResellerReturningVisitor;
use App\Support\ResellerStaffPreview;
use App\Support\TypeToConfirmDelete;
use Filament\Auth\Http\Controllers\LogoutController;
use Filament\Auth\Http\Responses\Contracts\LoginResponse as LoginResponseContract;
use Filament\Facades\Filament;
use Filament\Forms\Components\FileUpload;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Livewire\Notifications;
use Filament\Support\View\ViewManager;
use Filament\Tables\Columns\Summarizers\Summarizer;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Auth\Events\Login as AuthLogin;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Events\MigrationsEnded;
use Illuminate\Http\Request;
use Illuminate\Queue\Events\JobExceptionOccurred;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;
use Throwable;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Every time bound into a query is written in the app's one timezone (owner rule 2026-12-17).
        \Illuminate\Database\Connection::resolverFor('mysql', fn ($pdo, $database, $prefix, $config) => new \App\Database\MySqlConnection($pdo, $database, $prefix, $config));
        \Illuminate\Database\Connection::resolverFor('mariadb', fn ($pdo, $database, $prefix, $config) => new \App\Database\MariaDbConnection($pdo, $database, $prefix, $config));
        \Illuminate\Database\Connection::resolverFor('sqlite', fn ($pdo, $database, $prefix, $config) => new \App\Database\SQLiteConnection($pdo, $database, $prefix, $config));

        $this->app->singleton(CompanyContext::class);
        $this->app->alias(CompanyContext::class, 'company.context');

        // Bangla digits for dates, times and Filament's counts (owner request 2026-11-16); identifiers stay Latin.
        $this->app->bind(\Filament\Tables\Columns\TextColumn::class, \App\Filament\Tables\Columns\LocalizedTextColumn::class);
        $this->app->bind(\Filament\Infolists\Components\TextEntry::class, \App\Filament\Infolists\Components\LocalizedTextEntry::class);
        $this->app->bind(\Filament\Widgets\StatsOverviewWidget\Stat::class, \App\Filament\Widgets\Support\LocalizedStat::class);
        $this->app->bind(\Filament\Schemas\Components\Tabs\Tab::class, \App\Filament\Schemas\LocalizedTab::class);
        $this->app->extend('translator', function ($translator) {
            $counting = new \App\Support\BanglaCountTranslator($translator->getLoader(), $translator->getLocale());
            $counting->setFallback($translator->getFallback());

            return $counting;
        });
        $this->app->singleton(StorageSettingsService::class);
        $this->app->singleton(CompanyStorageService::class);
        $this->app->scoped(ResellerPricing::class);
        $this->app->scoped(ModuleHealth::class);

        // Every Filament render hook runs through ModuleGuard: one failing hook
        // must not break every page (extend() works whichever provider binds first).
        $this->app->extend(ViewManager::class, fn (): GuardedViewManager => new GuardedViewManager);
    }

    /**
     * The two IMS panels share one session on the IMS domain: neither sign-in
     * lands on, or signs out of, the other (App\Support\ImsPanelSessions).
     * Bound in boot() so they win over Filament's own bindings.
     */
    protected function bindPanelSignInResponses(): void
    {
        $this->app->bind(LoginResponseContract::class, PanelLoginResponse::class);
        $this->app->bind(LogoutController::class, PanelLogoutController::class);
    }

    public function boot(): void
    {
        // One timezone (owner rule 2026-12-17): every date the app makes through Laravel's Date factory -- which is
        // what models use when a time is saved or read, and what now() returns -- is in the app's timezone. A time
        // that arrives with another offset (a courier or Meta webhook "...Z", a release manifest "+00:00") is moved
        // to it before it is written, instead of its UTC clock time being stored as if it were local.
        \Illuminate\Support\Facades\Date::useCallable(
            fn (\Carbon\CarbonInterface $date): \Carbon\CarbonInterface => $date->getTimezone()->getName() === \App\Support\LocalTime::zone()
                ? $date
                : $date->setTimezone(\App\Support\LocalTime::zone()),
        );

        $this->bindPanelSignInResponses();

        // Every reseller portal sign-in (form, application, password reset) marks the browser, so the
        // portal's front page can send a returning reseller to the sign-in page (ResellerReturningVisitor).
        Event::listen(AuthLogin::class, function (AuthLogin $event): void {
            if ($event->guard === 'customer' && $event->user instanceof Customer && in_array($event->user->reseller_status, ['pending', 'approved', 'rejected'], true) && ! ResellerStaffPreview::current()) {
                ResellerReturningVisitor::remember();
            }
        });

        // A migration run may have created a missing table: re-check (ModuleHealth).
        // A queued job chooses its own company and clears it when it ends. On a worker
        // that is right; on the sync queue (tests, local development) the job runs inside
        // the caller's request, so the caller's company is put back when the job is done
        // (audit SEC-18).
        $companyBeforeJob = [];
        Event::listen(JobProcessing::class, function (JobProcessing $event) use (&$companyBeforeJob): void {
            $companyBeforeJob[spl_object_id($event->job)] = app(CompanyContext::class)->snapshot();
        });
        Event::listen([JobProcessed::class, JobFailed::class, JobExceptionOccurred::class], function ($event) use (&$companyBeforeJob): void {
            $key = spl_object_id($event->job);

            if (isset($companyBeforeJob[$key])) {
                app(CompanyContext::class)->restore($companyBeforeJob[$key]);
                unset($companyBeforeJob[$key]);
            }
        });

        Event::listen(MigrationsEnded::class, function (): void {
            ModuleHealth::forget();
        });

        // The headless Next.js storefront reads the catalog from ONE server, so
        // the default per-IP limiter would put every visitor in a single bucket.
        // Bucket by the presented API token instead (this runs before the key is
        // resolved, so a wrong key is throttled too) and keep a high per-IP
        // ceiling as a backstop against anyone hammering the endpoint.
        RateLimiter::for('storefront-api', fn (Request $request): array => [
            Limit::perMinute(600)->by('storefront-api:token:'.sha1((string) $request->bearerToken())),
            Limit::perMinute(3000)->by('storefront-api:ip:'.$request->ip()),
        ]);

        // The StorX reseller panel: one server speaks for every reseller, so each login has its own limit too.
        RateLimiter::for('reseller-api', fn (Request $request): array => [
            Limit::perMinute(3000)->by('reseller-api:token:'.sha1((string) $request->bearerToken())),
            Limit::perMinute(240)->by('reseller-api:login:'.sha1($request->header('X-Customer-Token') ?: 'none:'.($request->input('client_ip') ?: $request->ip()))),
        ]);

        // Resellers' stores on StorX. Pages are cached there, so only a visitor's own cart and checkout (which send
        // client_ip) are counted per visitor.
        RateLimiter::for('store-api', fn (Request $request): array => array_filter([
            Limit::perMinute(6000)->by('store-api:token:'.sha1((string) $request->bearerToken())),
            $request->isMethod('GET') ? null : Limit::perMinute(60)->by('store-api:visitor:'.($request->input('client_ip') ?: $request->ip())),
        ]));

        // Sign-in, registration, one-time codes and password resets from the
        // Next.js site: every visitor reaches the ERP from the website's one
        // server address, so the limit is per VISITOR (the IP the website
        // forwards as client_ip), not per caller. Wrong passwords, codes and
        // resets are additionally counted per account (CustomerAccountService).
        RateLimiter::for('storefront-auth', fn (Request $request): Limit => Limit::perMinute(20)->by(
            'storefront-auth:'.sha1((string) $request->bearerToken()).':'.($request->input('client_ip') ?: $request->ip())
        ));

        // Quotation requests from the Next.js site's quote form: counted per VISITOR (client_ip),
        // like sign-in, so one visitor cannot flood the sales team and use up the website's key.
        // IMS app sign-in (password or SMS code): 10 a minute per address, on a counter of its own.
        // The route group's general limit is keyed the same way, so on a shared counter ordinary app
        // traffic used up the sign-in limit and a correct password got a bare 429 (owner report 2026-12-14).
        // The answer is the app's own "wait" reply, so the app can say how long.
        RateLimiter::for('app-sign-in', fn (Request $request): Limit => Limit::perMinute(10)
            ->by('app-sign-in:'.$request->path().':'.$request->ip())
            ->response(fn (Request $request, array $headers) => response()->json([
                'ok' => false,
                'error' => 'too_many_attempts',
                'retry_after' => (int) ($headers['Retry-After'] ?? 60),
                'message' => __('Too many login attempts. Please try again in :seconds seconds.', ['seconds' => (int) ($headers['Retry-After'] ?? 60)]),
            ], 429, $headers)));

        RateLimiter::for('storefront-lead', fn (Request $request): Limit => Limit::perMinute(10)->by(
            'storefront-lead:'.sha1((string) $request->bearerToken()).':'.($request->input('client_ip') ?: $request->ip())
        ));

        // A product review from a visitor with no account: 5 in 10 minutes per VISITOR (client_ip), the limit the
        // Noor Solar website had before it moved onto the ERP.
        RateLimiter::for('storefront-review', fn (Request $request): Limit => Limit::perMinutes(10, 5)->by(
            'storefront-review:'.sha1((string) $request->bearerToken()).':'.($request->input('client_ip') ?: $request->ip())
        ));

        // The guest-post / backlink portal (Tasneem move, step 2a): 5 requests in 15 minutes per VISITOR (client_ip), the
        // Tasneem Knit website's own limit. Public quote tracking: 30 in 15 minutes per visitor, also the website's own.
        RateLimiter::for('storefront-portal', fn (Request $request): Limit => Limit::perMinutes(15, 5)->by(
            'storefront-portal:'.sha1((string) $request->bearerToken()).':'.($request->input('client_ip') ?: $request->ip())
        ));
        RateLimiter::for('storefront-quote-track', fn (Request $request): Limit => Limit::perMinutes(15, 30)->by(
            'storefront-quote-track:'.sha1((string) $request->bearerToken()).':'.($request->input('client_ip') ?: $request->ip())
        ));

        // Unfinished website forms (Noor Solar move, step 1b): 30 in 10 minutes per VISITOR (client_ip), the limit the
        // Noor Solar website's own /api/lead-capture had.
        RateLimiter::for('storefront-capture', fn (Request $request): Limit => Limit::perMinutes(10, 30)->by(
            'storefront-capture:'.sha1((string) $request->bearerToken()).':'.($request->input('client_ip') ?: $request->ip())
        ));

        // Blog engagement from the Next.js site (Noor Solar move, step 1b): per VISITOR (client_ip), the limits the Noor
        // Solar website's own /api/blog routes had. A like counts per visitor and post, a comment like per visitor and comment.
        $visitor = fn (Request $request): string => sha1((string) $request->bearerToken()).':'.($request->input('client_ip') ?: $request->ip());
        RateLimiter::for('storefront-blog-comment', fn (Request $request): Limit => Limit::perMinutes(10, 8)->by('storefront-blog-comment:'.$visitor($request)));
        RateLimiter::for('storefront-blog-like', fn (Request $request): Limit => Limit::perMinute(30)->by('storefront-blog-like:'.$visitor($request).':'.$request->route('slug')));
        RateLimiter::for('storefront-blog-comment-like', fn (Request $request): Limit => Limit::perMinute(20)->by('storefront-blog-comment-like:'.$visitor($request).':'.$request->route('comment')));
        RateLimiter::for('storefront-blog-subscribe', fn (Request $request): Limit => Limit::perMinutes(10, 5)->by('storefront-blog-subscribe:'.$visitor($request)));
        // A view counts at most 10 times a minute per visitor and article (the website's own limit, step 1b part 2). Past
        // it the call still answers 200 like the website did, only with no count, so a reader never sees an error.
        RateLimiter::for('storefront-blog-view', fn (Request $request): Limit => Limit::perMinute(\App\Http\Controllers\Api\V1\StorefrontBlogEngagementController::VIEWS_PER_MINUTE)
            ->by('storefront-blog-view:'.$visitor($request).':'.$request->route('slug'))
            ->response(fn (Request $request, array $headers) => response()->json(['data' => ['views_count' => null]], 200, $headers)));

        // ->infoTip('text') on fields, entries and sections: instruction text in
        // an ⓘ icon (CLAUDE.md "Instruction text goes in an ⓘ icon").
        InfoTip::register();

        // Every Filament Delete asks for the record's name first (owner request 2026-11-01).
        TypeToConfirmDelete::register();

        TextColumn::macro('moneyWithoutTrailingZeroes', function (string|\BackedEnum|\Closure|null $currency = null, int|\Closure $divideBy = 0, string|\BackedEnum|\Closure|null $locale = null, int|\Closure|null $decimalPlaces = null): static {
            $this->formatStateUsing(static function (TextColumn $column, $state) use ($currency, $divideBy, $decimalPlaces): ?string {
                if (blank($state)) {
                    return null;
                }

                if (! is_numeric($state)) {
                    return $state;
                }

                $resolvedCurrency = $column->evaluate($currency) ?? $column->getTable()->getDefaultCurrency() ?? 'BDT';
                $resolvedDecimals = $column->evaluate($decimalPlaces) ?? 2;

                if ($resolvedCurrency instanceof \BackedEnum) {
                    $resolvedCurrency = (string) $resolvedCurrency->value;
                }

                if ($resolvedDivideBy = $column->evaluate($divideBy)) {
                    $state /= $resolvedDivideBy;
                }

                return MoneyFormatter::screenCurrency($state, (string) $resolvedCurrency, $resolvedDecimals);
            });

            return $this;
        });

        TextEntry::macro('moneyWithoutTrailingZeroes', function (string|\BackedEnum|\Closure|null $currency = null, int|\Closure $divideBy = 0, string|\BackedEnum|\Closure|null $locale = null, int|\Closure|null $decimalPlaces = null): static {
            $this->formatStateUsing(static function (TextEntry $entry, $state) use ($currency, $divideBy, $decimalPlaces): ?string {
                if (blank($state)) {
                    return null;
                }

                if (! is_numeric($state)) {
                    return $state;
                }

                $resolvedCurrency = $entry->evaluate($currency) ?? $entry->getContainer()->getDefaultCurrency() ?? 'BDT';
                $resolvedDecimals = $entry->evaluate($decimalPlaces) ?? 2;

                if ($resolvedCurrency instanceof \BackedEnum) {
                    $resolvedCurrency = (string) $resolvedCurrency->value;
                }

                if ($resolvedDivideBy = $entry->evaluate($divideBy)) {
                    $state /= $resolvedDivideBy;
                }

                return MoneyFormatter::screenCurrency($state, (string) $resolvedCurrency, $resolvedDecimals);
            });

            return $this;
        });

        Summarizer::macro('moneyWithoutTrailingZeroes', function (string|\BackedEnum|\Closure|null $currency = null, int $divideBy = 0, string|\BackedEnum|\Closure|null $locale = null, int|\Closure|null $decimalPlaces = null): static {
            $this->formatStateUsing(static function ($state, Summarizer $summarizer) use ($currency, $divideBy, $decimalPlaces): ?string {
                if (blank($state)) {
                    return null;
                }

                if (! is_numeric($state)) {
                    return $state;
                }

                $resolvedCurrency = $summarizer->evaluate($currency) ?? $summarizer->getTable()->getDefaultCurrency() ?? 'BDT';
                $resolvedDecimals = $summarizer->evaluate($decimalPlaces) ?? 2;

                if ($resolvedCurrency instanceof \BackedEnum) {
                    $resolvedCurrency = (string) $resolvedCurrency->value;
                }

                if ($divideBy) {
                    $state /= $divideBy;
                }

                return MoneyFormatter::screenCurrency($state, (string) $resolvedCurrency, $resolvedDecimals);
            });

            return $this;
        });

        if (str_starts_with((string) config('app.url'), 'https://')) {
            URL::forceScheme('https');
        }

        // App-wide "newest first" default for every Filament table that
        // doesn't set its own ->defaultSort() -- see DefaultTableSort's
        // docblock for why this is needed at all.
        Table::configureUsing(function (Table $table): void {
            $table->defaultSort(fn (Builder $query): string => DefaultTableSort::column($query), 'desc');
            // IMS on phones (IMS-V2/DESIGN.md §6.2): every list is a stack of
            // cards with labels instead of a table that scrolls sideways. The
            // Trade Portal is phone first too. A table that draws its own phone card
            // (a phone_card column) is left alone, or every record shows twice.
            $table->stackedOnMobile(fn (): bool => in_array(Filament::getCurrentPanel()?->getId(), ['office', 'investor', 'trade'], true)
                && $table->getColumn('phone_card') === null);
        });

        // A date the screens print by hand: Carbon's format() is always English, localFormat() follows the admin's
        // language (month names, and Bangla digits in Bangla). Identifiers are never printed through it.
        foreach ([\Carbon\Carbon::class, \Carbon\CarbonImmutable::class] as $carbonClass) {
            $carbonClass::macro('localFormat', function (string $format): string {
                /** @var \Carbon\CarbonInterface $this */
                return \App\Support\BanglaDigits::formatDate($this, $format);
            });
        }

        // Filament's default date, date-time and time formats (owner rule 2026-12-17): the one local style from the
        // configuration (LocalTime, "17 Dec 2026, 08:30 PM"), never the US "Dec 17, 2026"; month names in Bangla.
        // Times are in the app's one timezone (config/app.php), so nothing is shown in UTC.
        Table::configureUsing(function (Table $table): void {
            $table->defaultDateDisplayFormat(fn (): string => \App\Support\LocalTime::filamentFormat(\App\Support\LocalTime::dateFormat()))
                ->defaultDateTimeDisplayFormat(fn (): string => \App\Support\LocalTime::filamentFormat(\App\Support\LocalTime::dateTimeFormat()))
                ->defaultTimeDisplayFormat(fn (): string => \App\Support\LocalTime::timeFormat());

            // The filter button carries how many filters are on, so the theme can hide its badge while none is.
            $table->filtersTriggerAction(fn (\Filament\Actions\Action $action): \Filament\Actions\Action => $action
                ->extraAttributes(fn (): array => ['data-active-filters' => $table->getActiveFiltersCount()], merge: true));
        });
        \Filament\Schemas\Schema::configureUsing(function (\Filament\Schemas\Schema $schema): void {
            $schema->defaultDateDisplayFormat(fn (): string => \App\Support\LocalTime::filamentFormat(\App\Support\LocalTime::dateFormat()))
                ->defaultDateTimeDisplayFormat(fn (): string => \App\Support\LocalTime::filamentFormat(\App\Support\LocalTime::dateTimeFormat()))
                ->defaultTimeDisplayFormat(fn (): string => \App\Support\LocalTime::timeFormat());
        });
        // Date pickers show the same local style on every phone and computer: a browser's own date box shows the
        // browser's style (often the US month-first one), so Filament's picker is used, with the configured format.
        \Filament\Forms\Components\DateTimePicker::configureUsing(function (\Filament\Forms\Components\DateTimePicker $picker): void {
            $format = match (true) {
                $picker instanceof \Filament\Forms\Components\DatePicker => \App\Support\LocalTime::dateFormat(),
                $picker instanceof \Filament\Forms\Components\TimePicker => \App\Support\LocalTime::timeFormat(),
                default => \App\Support\LocalTime::dateTimeFormat(),
            };

            $picker->native(false)->displayFormat($format);
        });

        // Bangla admin (owner request 2026-11-16): a label Filament builds itself from a field or column name
        // ("Tracking id", "Cod amount") is translated like a hand-written one. A name with no key in
        // lang/bn.json stays English, so this never hides a label. AdminSidebarBanglaTest-style key checks
        // are in AutoLabelTranslationTest.
        \Filament\Forms\Components\Field::configureUsing(fn (\Filament\Forms\Components\Field $field) => $field->translateLabel());
        // An empty field says "choose", "enter" or "add" by its kind on a Bangla screen.
        \Filament\Forms\Components\Field::configureUsing(fn (\Filament\Forms\Components\Field $field) => $field->validationMessages(\App\Support\FieldErrors::messages()));
        \Filament\Infolists\Components\Entry::configureUsing(fn (\Filament\Infolists\Components\Entry $entry) => $entry->translateLabel());
        \Filament\Tables\Columns\Column::configureUsing(fn (\Filament\Tables\Columns\Column $column) => $column->translateLabel());
        \Filament\Tables\Filters\BaseFilter::configureUsing(fn (\Filament\Tables\Filters\BaseFilter $filter) => $filter->translateLabel());
        // An action's label built from its name ("Generate woocommerce webhook secret") is translated the same way.
        \Filament\Actions\Action::configureUsing(fn (\Filament\Actions\Action $action) => $action->translateLabel());
        // A table that is not told what its records are called takes the model's name ("No order costs", "New order
        // cost"): that name is translated too. A resource or relation manager that sets its own name still wins.
        \Filament\Tables\Table::configureUsing(function (\Filament\Tables\Table $table): void {
            $name = fn (): ?string => ($model = $table->getModel()) ? \Filament\Support\get_model_label($model) : null;

            $table->modelLabel(fn (): ?string => ($one = $name()) ? __($one) : null);
            $table->pluralModelLabel(fn (): ?string => ($one = $name()) ? __(\Illuminate\Support\Str::plural($one)) : null);
        });

        // Every FileUpload gets a label-row "Remove" action so an image whose
        // preview is stuck loading (slow/failing media URL, offline webview)
        // can still be cleared -- FilePond's native "×" only appears once a
        // file has finished loading. See App\Support\FileUploadClearAction.
        // A Closure (not a shared Action instance) so each field gets its own.
        FileUpload::configureUsing(function (FileUpload $upload): void {
            $upload->hintAction(fn () => FileUploadClearAction::make());
            // The upload widget has no Bangla of its own, so the drop area's words come from the app. A field that
            // sets its own placeholder keeps it.
            $upload->placeholder(fn (): ?string => app()->getLocale() === 'bn'
                ? e(__('Drag a file here or')).' <span class="filepond--label-action">'.e(__('Choose a file')).'</span>'
                : null);
        });

        $this->configureCloudStorage();

        // Queue workers are long-lived. Refresh DB-backed storage settings
        // before each worker loop so an admin disk switch does not leave chat
        // media jobs writing with stale credentials until a process restart.
        Queue::looping(function (): void {
            try {
                $settings = $this->app->make(StorageSettingsService::class);
                $settings->forgetCachedSettings();
                $settings->configureNamedDisks();
                $this->app->make(CompanyStorageService::class)->forgetLocations();
            } catch (Throwable) {
                // The worker will surface the actual storage/database error on
                // the job; a failed refresh must not terminate its loop.
            }
        });

        Gate::before(function (User $user, string $ability, array $arguments = []): ?bool {
            $subject = $arguments[0] ?? null;
            $modelClass = is_object($subject) ? $subject::class : $subject;

            // Leads, quotations, a lead's follow-up activities and unfinished website forms have no module of their own
            // (opening and editing them is open to whoever sees the CRM), but deleting them,
            // and using their Trash, needs the CRM delete permission (owner decision 2026-11-03).
            if (in_array($modelClass, [Lead::class, LeadActivity::class, Quotation::class, FormLead::class, ChatLabel::class], true)
                && in_array($ability, ['delete', 'deleteAny', 'restore', 'restoreAny', 'forceDelete', 'forceDeleteAny'], true)) {
                return $user->canDeleteCrmRecords();
            }

            // Knowledge-base documents and documentation articles likewise have no module: deleting
            // them, and using their Trash, needs `content.delete` (owner decision 2026-11-07).
            if (in_array($modelClass, [KnowledgeDocument::class, DocumentationArticle::class], true)
                && in_array($ability, ['delete', 'deleteAny', 'restore', 'restoreAny', 'forceDelete', 'forceDeleteAny'], true)) {
                return $user->canDeleteContentRecords();
            }

            // Milestones, project reports and project updates are not in MODEL_MODULES (reports and updates belong
            // to the IMS Office staff, not to the investments module): only deleting them, and their Trash, is decided here.
            // Project updates: whoever writes them (ims.updates.manage) deletes them (owner 2026-12-17).
            if (in_array($modelClass, [ProjectMilestone::class, ProjectReport::class, ProjectUpdate::class], true)
                && in_array($ability, ['delete', 'deleteAny', 'restore', 'restoreAny', 'forceDelete', 'forceDeleteAny'], true)) {
                return $user->isSuperAdmin()
                    || $user->hasPermission($modelClass === ProjectMilestone::class ? 'investments.manage' : 'ims.updates.manage');
            }

            // Blog comments and newsletter subscribers sit with the website content (Site → Website content): whoever
            // manages settings opens and moderates them; only a Super Admin deletes them and uses their Trash, as for
            // the blog posts themselves (Noor Solar move, step 1b).
            // The Tasneem Knit move (step 2a) adds verified reviews, the management team, redirects and guest-post requests
            // to the same rule.
            if (in_array($modelClass, [
                StorefrontBlogComment::class, StorefrontBlogSubscriber::class,
                StorefrontCaseStudy::class, StorefrontTeamMember::class, StorefrontRedirect::class, StorefrontPortalRequest::class,
            ], true)) {
                return in_array($ability, ['delete', 'deleteAny', 'restore', 'restoreAny', 'forceDelete', 'forceDeleteAny'], true)
                    ? $user->isSuperAdmin()
                    : $user->canManageSettings();
            }

            // Staff sheets (Noor Solar move, step 1b part 2): whoever uses sheets opens, adds and edits them (a private
            // sheet only its owner); a sheet is deleted, restored or deleted permanently by its owner, or by someone who
            // manages users when it is a team sheet.
            if ($modelClass === StaffSheet::class) {
                if (! $user->hasPermission('sheets.use')) {
                    return false;
                }

                if (! $subject instanceof StaffSheet) {
                    return true;
                }

                return in_array($ability, ['delete', 'restore', 'forceDelete'], true)
                    ? $subject->canBeDeletedBy($user)
                    : $subject->isOpenTo($user);
            }

            // Models with no module of their own (audit SEC-04, owner decision 2026-11-12). Without a
            // rule here the Gate answers null and Filament lets any signed-in staff member through.
            // Leads and quotations: CRM view to open, CRM manage to add or change. FAQs and quick
            // replies: CRM manage. Media Hub and Shared documents sit in Settings: Settings manage. AI content drafts: the
            // Content Creation permission.
            $openModelPermission = match (true) {
                in_array($modelClass, [Lead::class, LeadActivity::class, Quotation::class, FormLead::class, ChatLabel::class], true) => in_array($ability, ['view', 'viewAny'], true) ? 'crm.view' : 'crm.manage',
                in_array($modelClass, [CompanyFaq::class, QuickReply::class], true) => 'crm.manage',
                $modelClass === AiContentDraft::class => 'ai_tools.content_creation',
                in_array($modelClass, [Media::class, SharedDocument::class], true) => 'settings.manage',
                default => null,
            };

            if ($openModelPermission !== null) {
                return $user->isSuperAdmin() || $user->hasPermission($openModelPermission);
            }

            if (! is_string($modelClass) || ! array_key_exists($modelClass, User::MODEL_MODULES)) {
                return null;
            }

            // A model whose table is missing (e.g. a failed migration) has its
            // pages turned off instead of failing; super admins are told.
            if (! app(ModuleHealth::class)->modelAvailable($modelClass)) {
                return false;
            }

            if ($subject instanceof User && ! $user->canSeeUser($subject)) {
                return false;
            }

            if ($subject instanceof User && ! in_array($ability, ['view', 'viewAny'], true) && ! $user->canModifyUser($subject)) {
                return false;
            }

            return $user->canPerformModelAbility($ability, $modelClass);
        });

        foreach ([
            Account::class,
            Category::class,
            Company::class,
            Customer::class,
            CustomerPayment::class,
            CustomerBlacklist::class,
            Expense::class,
            ExpenseCategory::class,
            InvestmentProject::class,
            Investor::class,
            Investment::class,
            ProjectCostItem::class,
            InvestorSecurityInstrument::class,
            InvestmentWitness::class,
            InvestmentDocument::class,
            InvestorCycleElection::class,
            InvestorGroup::class,
            InvestorGroupMember::class,
            InvestmentWithdrawalNotice::class,
            ProjectSettlement::class,
            SettlementPayout::class,
            ChannelPartner::class,
            ChannelPartnerPayout::class,
            InvestorBankAccount::class,
            InvestorRequest::class,
            AgreementTemplate::class,
            PayoutBatch::class,
            PayoutBatchItem::class,
            Order::class,
            OrderItem::class,
            OrderPayment::class,
            OrderCost::class,
            OrderSample::class,
            Product::class,
            Purchase::class,
            PurchaseItem::class,
            ResellerDepositEntry::class,
            StockMovement::class,
            StorefrontPage::class,
            StorefrontSetting::class,
            Supplier::class,
            SupplierPayment::class,
            TransactionLedger::class,
            User::class,
        ] as $model) {
            $model::observe(AuditObserver::class);
        }

        Order::observe(OrderNotificationObserver::class);
        Company::observe(CompanyNotificationObserver::class);

        Livewire::component('app.filament.resources.products.pages.list-products', ListProducts::class);
        Livewire::component('app.filament.resources.products.pages.create-product', CreateProduct::class);
        Livewire::component('app.filament.resources.products.pages.edit-product', EditProduct::class);
        Livewire::component('app.filament.resources.category-resource.pages.list-categories', ListCategories::class);
        Livewire::component('app.filament.resources.category-resource.pages.create-category', CreateCategory::class);
        Livewire::component('app.filament.resources.category-resource.pages.edit-category', EditCategory::class);
        Livewire::component('filament.livewire.notifications', Notifications::class);
    }

    /**
     * Hydrate the stable R2 disk names from encrypted database settings.
     * The local "public" and "local" disks retain their configured meaning
     * so legacy objects can still be located and migrated safely.
     *
     * Wrapped defensively because this also runs before fresh installs have
     * a database or app_settings table.
     */
    protected function configureCloudStorage(): void
    {
        try {
            $this->app->make(StorageSettingsService::class)->configureNamedDisks();
        } catch (Throwable) {
            // Database not reachable yet (fresh install, artisan key:generate,
            // etc.) — fall back to the default local "public" disk.
        }
    }
}
