<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\RestoresFromTrashWhenTheyReturn;
use App\Models\Concerns\ValidatesEmailAddress;
use App\Services\CompanyContext;
use App\Services\CustomerCreditService;
use App\Services\ResellerNotificationService;
use App\Services\ResellerStaffAlertService;
use App\Support\CompanyMedia;
use App\Support\Lang;
use Filament\Models\Contracts\FilamentUser;
use Filament\Models\Contracts\HasName;
use Filament\Panel;
use Illuminate\Auth\Authenticatable;
use Illuminate\Contracts\Auth\Authenticatable as AuthenticatableContract;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use LogicException;

/**
 * Also doubles as the storefront customer-login Authenticatable (guard
 * "customer" in config/auth.php). A Customer row starts as a plain CRM/order
 * record with no password; it only becomes a login-capable account once
 * CustomerAccountService::register() sets one, so admin/checkout-created
 * customers are unaffected.
 *
 * Also the reseller-portal Filament user (panel "reseller"). The portal's own
 * middleware resolves the company that owns the current portal host into
 * CompanyContext before auth runs, so canAccessPanel() only has to check that
 * this record belongs to that same company.
 */
class Customer extends Model implements AuthenticatableContract, FilamentUser, HasName
{
    use Authenticatable, BelongsToCompany, Notifiable, RestoresFromTrashWhenTheyReturn, SoftDeletes, ValidatesEmailAddress;

    public const TYPES = [
        'regular' => 'Regular',
        'retail' => 'Retail',
        'wholesale' => 'Wholesale',
        'vip' => 'VIP',
    ];

    public const SOURCES = [
        'walk_in' => 'Walk-in',
        'facebook' => 'Facebook',
        'website' => 'Website',
        'referral' => 'Referral',
        'phone_call' => 'Phone Call',
        'other' => 'Other',
    ];

    protected $fillable = [
        'company_id',
        'name',
        'phone',
        'email',
        'address',
        'customer_type',
        'customer_source',
        'reseller_status',
        'reseller_level_id',
        'business_name',
        'reseller_note',
        'reseller_rejection_reason',
        'reseller_slug',
        'storx_label',
        'storx_previous_label',
        'storx_shifted_at',
        'reseller_subdomain',
        'reseller_subdomain_changed_at',
        'reseller_subdomain_live_at',
        'reseller_custom_domain',
        'reseller_custom_domain_verified_at',
        'reseller_store_name',
        'reseller_sms_off',
        'reseller_tiktok_pixel_id',
        'reseller_share_text',
        'reseller_share_image',
        'reseller_logo',
        'reseller_logo_dark',
        'reseller_banner_image',
        'reseller_hero_slides',
        'reseller_welcome_text',
        'reseller_brand_color',
        'reseller_color_mode',
        'reseller_logo_palette',
        'reseller_about',
        'reseller_whatsapp',
        'reseller_phone',
        'reseller_facebook',
        'reseller_ga_measurement_id',
        'reseller_meta_pixel_id',
        'reseller_setup_snoozed_until',
        'reseller_advance_enabled',
        'reseller_company_name',
        'reseller_company_address',
        'reseller_company_email',
        'reseller_company_license',
        'opening_balance',
        'current_balance',
        'is_active',
        'opted_out_at',
    ];

    protected $hidden = [
        'password',
        'remember_token',
        'password_reset_code',
        'login_otp_code',
        'referral_ip_hash',
    ];

    public const RESELLER_STATUSES = [
        'none' => 'Not a reseller',
        'pending' => 'Application pending',
        'approved' => 'Approved reseller',
        'rejected' => 'Rejected',
    ];

    /** Store colour modes (storefront redesign, DESIGN.md §5.3). Null on an older row means theme, or custom when a colour is set. */
    public const RESELLER_COLOR_THEME = 'theme';

    public const RESELLER_COLOR_PRESET = 'preset';

    public const RESELLER_COLOR_CUSTOM = 'custom';

    public const RESELLER_COLOR_LOGO = 'logo';

    public const RESELLER_COLOR_MODES = [
        self::RESELLER_COLOR_THEME => 'Theme colour',
        self::RESELLER_COLOR_PRESET => 'Ready colour',
        self::RESELLER_COLOR_CUSTOM => 'Own colour',
        self::RESELLER_COLOR_LOGO => 'Match my logo',
    ];

    /** Whether this reseller leads a team (21_RESELLER_TEAM_REFERRAL_PLAN.md). */
    public const LEADER_NONE = 'none';

    public const LEADER_APPROVED = 'approved';

    public const LEADER_BLOCKED = 'blocked';

    /**
     * The ready store colours a reseller can tap. Each one is checked for white text at a contrast of at least
     * 4.5:1 (LogoPaletteTest), so buttons and links stay readable.
     */
    public const RESELLER_COLOR_PRESETS = [
        'indigo' => ['label' => 'Indigo', 'hex' => '#4B3EC4'],
        'ocean' => ['label' => 'Ocean blue', 'hex' => '#0B63B6'],
        'emerald' => ['label' => 'Emerald', 'hex' => '#047857'],
        'sunset' => ['label' => 'Sunset orange', 'hex' => '#C2410C'],
        'rose' => ['label' => 'Rose', 'hex' => '#BE123C'],
        'charcoal' => ['label' => 'Charcoal', 'hex' => '#374151'],
    ];

    protected $casts = [
        'opening_balance' => 'decimal:2',
        'current_balance' => 'decimal:2',
        'is_active' => 'boolean',
        'password_reset_expires_at' => 'datetime',
        'reseller_setup_snoozed_until' => 'datetime',
        'reseller_advance_enabled' => 'boolean',
        'login_otp_expires_at' => 'datetime',
        'login_otp_sent_at' => 'datetime',
        'login_otp_attempts' => 'integer',
        'opted_out_at' => 'datetime',
        'reseller_custom_domain_verified_at' => 'datetime',
        'storx_shifted_at' => 'datetime',
        'reseller_subdomain_changed_at' => 'datetime',
        'reseller_subdomain_live_at' => 'datetime',
        'reseller_guide_seen_at' => 'datetime',
        'reseller_logo_palette' => 'array',
        'reseller_hero_slides' => 'array',
        'team_leader_approved_at' => 'datetime',
        'team_leader_blocked_at' => 'datetime',
        'referred_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::saving(function (Customer $customer): void {
            static::validateEmailAttribute($customer);

            $customer->keepReferrerLocked();

            // A rejection reason belongs to the rejection it was written for.
            if ($customer->isDirty('reseller_status') && $customer->reseller_status !== 'rejected') {
                $customer->reseller_rejection_reason = null;
            }

            // A corrected StorX address: the old one is kept so its links lead here (one step back only).
            $oldLabel = $customer->getOriginal('storx_label');
            if ($customer->exists && $customer->isDirty('storx_label') && filled($oldLabel)) {
                $customer->storx_previous_label = $customer->storx_label === $customer->storx_previous_label ? null : $oldLabel;
            }
        });

        static::saved(function (Customer $customer): void {
            $customer->syncCurrentBalance();
        });

        // A customer in Trash keeps its phone. If someone signed up (or was added) with the same
        // number meanwhile, bringing the old record back would leave two customers on one phone,
        // so the Trash page says so instead (owner default 2026-11-01).
        static::restoring(function (Customer $customer): void {
            if (blank($customer->phone)) {
                return;
            }

            $taken = static::withoutGlobalScopes()
                ->withoutTrashed()
                ->where('company_id', $customer->company_id)
                ->where('phone', $customer->phone)
                ->whereKeyNot($customer->getKey())
                ->exists();

            if ($taken) {
                throw ValidationException::withMessages([
                    'phone' => __('A customer with this phone number already exists, so this one cannot be restored. Delete it permanently, or change the other customer\'s phone first.'),
                ]);
            }
        });

        // A new application, in the ERP bell and the staff's phone apps (owner request 2026-12-17).
        static::created(function (Customer $customer): void {
            if ($customer->reseller_status === 'pending') {
                app(ResellerStaffAlertService::class)->applied($customer);
            }
        });

        static::updated(function (Customer $customer): void {
            if (! $customer->wasChanged('reseller_status')) {
                return;
            }

            // Someone who was not a reseller (or was turned down) applied.
            if ($customer->reseller_status === 'pending') {
                app(ResellerStaffAlertService::class)->applied($customer);
            }

            // A turned-down application (not an approved reseller being switched off) is told why.
            if ($customer->reseller_status === 'rejected' && $customer->getOriginal('reseller_status') === 'pending') {
                app(ResellerNotificationService::class)->notify(ResellerNotificationService::EVENT_APPLICATION_REJECTED, $customer);
            }

            if ($customer->reseller_status === 'approved') {
                // The approval SMS (wording set in Reseller Settings; empty = not sent) and the bell in the portal.
                app(ResellerNotificationService::class)->notify(ResellerNotificationService::EVENT_APPROVED, $customer);
                app(ResellerStaffAlertService::class)->approved($customer);

                if ($customer->referrer?->isTeamLeader()) {
                    app(ResellerNotificationService::class)->notify(ResellerNotificationService::EVENT_TEAM_MEMBER, $customer->referrer, (int) $customer->getKey(), 'team-member-'.$customer->getKey());
                }
            }
        });
    }

    /**
     * Overrides Notifiable's relation so the bell of the reseller portal only shows what belongs to the
     * company of the portal being used (DatabaseNotification's global scope), like the staff bell.
     */
    public function notifications(): MorphMany
    {
        return $this->morphMany(DatabaseNotification::class, 'notifiable')->latest();
    }

    /**
     * Whether this record has a storefront login (password set). Every
     * Customer starts as a plain CRM/order record with no login.
     */
    public function isRegistered(): bool
    {
        return filled($this->password);
    }

    /** A reseller, or somebody who applied to be one (also a rejected one: they can sign in and apply again). */
    public function isReseller(): bool
    {
        return filled($this->reseller_status) && $this->reseller_status !== 'none';
    }

    /**
     * Somebody signs in with this record. An order form that only holds its phone number may not change it:
     * the e-mail and phone are where the sign-in codes go (App\Services\OrderBuyerService).
     */
    public function hasSignIn(): bool
    {
        return $this->isRegistered() || $this->isReseller();
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    /**
     * Orders placed through this reseller's storefront (distinct from
     * orders() above, which is every order where this Customer is the
     * buyer -- a reseller and their storefront's buyers are never
     * conflated, even when the reseller buys from their own store).
     */
    public function resellerOrders(): HasMany
    {
        return $this->hasMany(Order::class, 'reseller_customer_id');
    }

    public function resellerProducts(): HasMany
    {
        return $this->hasMany(ResellerProduct::class);
    }

    /**
     * Products this reseller has picked for their storefront, regardless
     * of the pivot's is_active flag -- callers filtering for the public
     * storefront should additionally constrain wherePivot('is_active', true).
     */
    public function resellerCatalog(): BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'reseller_products')
            ->withPivot(['is_active'])
            ->withTimestamps();
    }

    public function depositEntries(): HasMany
    {
        return $this->hasMany(ResellerDepositEntry::class);
    }

    public function resellerCommissions(): HasMany
    {
        return $this->hasMany(ResellerCommission::class);
    }

    public function resellerPayoutRequests(): HasMany
    {
        return $this->hasMany(ResellerPayoutRequest::class);
    }

    public function resellerLevel(): BelongsTo
    {
        return $this->belongsTo(ResellerLevel::class, 'reseller_level_id');
    }

    /**
     * What a returned order costs this reseller: their level's own return charge
     * when the level sets one, otherwise the company's amount from Reseller
     * Settings (owner decision 2026-10-16).
     */
    public function resellerReturnCharge(): float
    {
        $own = $this->resellerLevel?->return_charge;

        if ($own !== null) {
            return round((float) $own, 2);
        }

        return round((float) (StorefrontSetting::bladeFor((int) $this->company_id)?->reseller_return_charge ?? 0), 2);
    }

    /** The smallest withdrawal this reseller may ask for: their level's amount when it sets one, else the company's. */
    public function resellerMinWithdrawal(): float
    {
        $own = $this->resellerLevel?->min_withdrawal;

        if ($own !== null) {
            return round((float) $own, 2);
        }

        return round((float) (StorefrontSetting::bladeFor((int) $this->company_id)?->reseller_min_withdrawal ?? 0), 2);
    }

    public function resellerPayoutAccounts(): HasMany
    {
        return $this->hasMany(ResellerPayoutAccount::class);
    }

    /** The team leader who brought this reseller in (null: they came to the store directly). */
    public function referrer(): BelongsTo
    {
        return $this->belongsTo(self::class, 'referred_by_customer_id')->withTrashed();
    }

    /** The resellers this leader brought in (applicants included). */
    public function teamMembers(): HasMany
    {
        return $this->hasMany(self::class, 'referred_by_customer_id');
    }

    /** The leader's share booked for this leader, one row per delivered or running member order. */
    public function teamCommissions(): HasMany
    {
        return $this->hasMany(ResellerTeamCommission::class, 'leader_id');
    }

    /** The shares this reseller's own orders gave their leader. */
    public function memberCommissions(): HasMany
    {
        return $this->hasMany(ResellerTeamCommission::class, 'member_id');
    }

    public function teamApplications(): HasMany
    {
        return $this->hasMany(ResellerTeamApplication::class);
    }

    /** A leader whose link brings people in. */
    public function isTeamLeader(): bool
    {
        return $this->team_leader_status === self::LEADER_APPROVED && $this->isApprovedReseller() && $this->is_active;
    }

    public function isBlockedLeader(): bool
    {
        return $this->team_leader_status === self::LEADER_BLOCKED;
    }

    /** Buys at a leader's own rate: an approved leader, and a blocked one (the block stops the commission, not the price). */
    public function hasLeaderRate(): bool
    {
        return in_array($this->team_leader_status, [self::LEADER_APPROVED, self::LEADER_BLOCKED], true);
    }

    /**
     * Who brought a reseller in is written once, with their application, and never changes (owner rule 2026-12-18):
     * no screen, import or staff action may move a member to another leader or put an existing reseller under one.
     */
    protected function keepReferrerLocked(): void
    {
        if (! $this->exists || ! $this->isDirty('referred_by_customer_id')) {
            return;
        }

        if ($this->getRawOriginal('referred_by_customer_id') !== null
            || in_array($this->getRawOriginal('reseller_status'), ['pending', 'approved'], true)) {
            throw new LogicException('The team leader of a reseller is set once, when they apply, and cannot be changed.');
        }
    }

    /** Approved, and not switched off by staff ("Active" on the reseller's form): what the portal, the store and their orders ask. */
    public function isApprovedReseller(): bool
    {
        return $this->reseller_status === 'approved' && $this->is_active !== false;
    }

    /** Resellers whose store is open to visitors: approved and not switched off by staff. */
    public function scopeOpenStores(Builder $query): Builder
    {
        return $query->where('reseller_status', 'approved')->where('is_active', true);
    }

    /** Phase 3: this record's staff membership, if it is a reseller's staff login. */
    public function resellerStaffMembership(): HasOne
    {
        return $this->hasOne(ResellerStaff::class, 'customer_id');
    }

    /** Phase 3: staff logins this reseller owns. */
    public function resellerStaff(): HasMany
    {
        return $this->hasMany(ResellerStaff::class, 'reseller_customer_id');
    }

    /**
     * Phase 3: the approved reseller this login works for -- itself when it
     * is the owner, its owner when it is an active staff login of an
     * approved reseller in the same company, otherwise null. A deactivated
     * staff row, or an owner who is no longer approved, ends access.
     */
    public function actingReseller(): ?Customer
    {
        if ($this->isApprovedReseller()) {
            return $this;
        }

        $membership = $this->resellerStaffMembership;

        if (! $membership || ! $membership->is_active || ! $this->is_active) {
            return null;
        }

        $owner = $membership->reseller;

        return $owner instanceof Customer
            && $owner->isApprovedReseller()
            && $owner->is_active
            && (int) $owner->company_id === (int) $this->company_id
            ? $owner
            : null;
    }

    /** Phase 3: signed in as a reseller's staff member, not the owner. */
    public function isResellerStaff(): bool
    {
        return ! $this->isApprovedReseller() && $this->actingReseller() !== null;
    }

    /**
     * The public address of this reseller's own store,
     * {company-domain}/store/{slug} -- null until they have a slug and the
     * company has a domain.
     */
    public function resellerStoreUrl(): ?string
    {
        if ($this->hasLiveCustomDomain()) {
            return 'https://'.$this->reseller_custom_domain;
        }

        $subdomainHost = $this->company?->resellerSubdomainHost($this->reseller_subdomain);

        // While a new subdomain is still being set up, share the long link
        // (which already works) instead of an address that does not open yet.
        if ($subdomainHost && $this->resellerSubdomainIsReady()) {
            return 'https://'.$subdomainHost;
        }

        $domain = $this->company?->domain;

        if (blank($this->reseller_slug) || blank($domain)) {
            return null;
        }

        return 'https://'.$domain.route('storefront.reseller_store.products.index', $this->reseller_slug, false);
    }

    /** Public URL of the store-header logo for light mode (falls back to the dark one if only that was uploaded). */
    public function resellerLogoUrl(): ?string
    {
        return $this->logoUrl($this->reseller_logo) ?? $this->logoUrl($this->reseller_logo_dark);
    }

    /** Dark-mode logo; only set when there is a light one too, so the header can switch between them. */
    public function resellerLogoDarkUrl(): ?string
    {
        return filled($this->reseller_logo) ? $this->logoUrl($this->reseller_logo_dark) : null;
    }

    /** Public URL of the banner shown above the store's product list. */
    /** The picture of this reseller's store link when it is shared: their own choice, else their banner or logo. */
    public function resellerShareImageUrl(): ?string
    {
        return $this->logoUrl($this->reseller_share_image) ?? $this->resellerBannerUrl() ?? $this->resellerLogoUrl();
    }

    public function resellerBannerUrl(): ?string
    {
        return $this->logoUrl($this->reseller_banner_image);
    }

    /** The mode the store colour is in, also for rows saved before modes existed. */
    public function resellerColorMode(): string
    {
        if (array_key_exists((string) $this->reseller_color_mode, self::RESELLER_COLOR_MODES)) {
            return $this->reseller_color_mode;
        }

        return filled($this->reseller_brand_color) ? self::RESELLER_COLOR_CUSTOM : self::RESELLER_COLOR_THEME;
    }

    protected function logoUrl(?string $path): ?string
    {
        return filled($path) ? CompanyMedia::publicUrl($path, $this->company) : null;
    }

    /**
     * A chosen subdomain is ready once its DNS + SSL answered (live_at), or
     * the company's set-up time has passed since it was chosen. A subdomain
     * chosen before this was tracked (no changed_at) is already live.
     */
    public function resellerSubdomainIsReady(): bool
    {
        if (blank($this->reseller_subdomain)) {
            return false;
        }

        if ($this->reseller_subdomain_live_at !== null || $this->reseller_subdomain_changed_at === null) {
            return true;
        }

        return ! $this->resellerSubdomainReadyAt()->isFuture();
    }

    /** When a newly chosen subdomain is expected to be live (changed_at + the company's set-up minutes). */
    public function resellerSubdomainReadyAt(): ?Carbon
    {
        if ($this->reseller_subdomain_changed_at === null) {
            return null;
        }

        $minutes = (int) ($this->company?->storefrontSetting?->reseller_subdomain_setup_minutes ?? 10);

        return $this->reseller_subdomain_changed_at->copy()->addMinutes(max(1, $minutes));
    }

    /** Their own domain is saved, verified, and the company still allows custom domains. */
    public function hasLiveCustomDomain(): bool
    {
        return filled($this->reseller_custom_domain)
            && $this->reseller_custom_domain_verified_at !== null
            && (bool) $this->company?->reseller_custom_domains_enabled
            && (bool) $this->company?->reseller_module_enabled;
    }

    /**
     * The name shown in the header of this reseller's own store -- only the
     * reseller's own name/brand, never the company's (owner's answer,
     * 13_RESELLER_PORTAL_PLAN.md §2.1 Q3).
     */
    public function resellerStoreName(): string
    {
        return filled($this->reseller_store_name)
            ? $this->reseller_store_name
            : ($this->business_name ?: $this->name);
    }

    public function canAccessPanel(Panel $panel): bool
    {
        if ($panel->getId() !== 'reseller' || ! $this->is_active) {
            return false;
        }

        // Anyone who has applied may sign in (rejected too, owner decision 2026-12-23): until approved, the portal
        // Dashboard only shows their status, and every other page checks isApprovedReseller() itself. An active staff
        // login of an approved reseller may sign in too; deactivating the staff row ends that at once.
        if (! in_array($this->reseller_status, ['pending', 'approved', 'rejected'], true) && ! $this->isResellerStaff()) {
            return false;
        }

        $company = app(CompanyContext::class)->company();

        return $company !== null
            && $company->getKey() === $this->company_id
            && $company->reseller_module_enabled;
    }

    public function getFilamentName(): string
    {
        return $this->business_name ?: $this->name;
    }

    /**
     * Generates a company-unique reseller_slug from business_name (falling
     * back to name) the first time a reseller is approved. Never overwrites
     * an existing slug -- once set, changing it is the reseller's own call
     * via the self-service store page.
     */
    public function ensureResellerSlug(): void
    {
        if (filled($this->reseller_slug)) {
            return;
        }

        $base = Str::slug($this->business_name ?: $this->name) ?: 'store';
        $slug = $base;
        $suffix = 2;

        while (
            static::query()
                ->where('company_id', $this->company_id)
                ->where('reseller_slug', $slug)
                ->when($this->exists, fn ($query) => $query->whereKeyNot($this->getKey()))
                ->exists()
        ) {
            $slug = "{$base}-{$suffix}";
            $suffix++;
        }

        $this->reseller_slug = $slug;
    }

    public function storefrontActivities(): HasMany
    {
        return $this->hasMany(StorefrontCustomerActivity::class);
    }

    /** Movements of the customer's credit (CustomerCreditService::balance() is their sum). */
    public function creditEntries(): HasMany
    {
        return $this->hasMany(CustomerCreditEntry::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(CustomerPayment::class);
    }

    public function riskProfile(): HasOne
    {
        return $this->hasOne(CustomerRiskProfile::class)->latestOfMany();
    }

    public function originLead(): HasOne
    {
        return $this->hasOne(Lead::class, 'converted_customer_id');
    }

    public static function typeOptions(): array
    {
        $customTypes = static::query()
            ->whereNotNull('customer_type')
            ->where('customer_type', '!=', '')
            ->distinct()
            ->pluck('customer_type')
            ->mapWithKeys(fn (string $type): array => [$type => static::typeLabel($type)])
            ->all();

        return Lang::map(self::TYPES) + $customTypes;
    }

    public static function typeKey(string $type): string
    {
        $type = trim($type);

        return Str::limit($type, 50, '') ?: 'regular';
    }

    public static function typeLabel(?string $type): ?string
    {
        if (blank($type)) {
            return null;
        }

        if (array_key_exists($type, self::TYPES)) {
            return __(self::TYPES[$type]);
        }

        if (str_contains($type, ' ') && preg_match('/[A-Z]/', $type)) {
            return $type;
        }

        return Str::of($type)->replace(['_', '-'], ' ')->title()->toString();
    }

    public static function sourceOptions(): array
    {
        $customSources = static::query()
            ->whereNotNull('customer_source')
            ->where('customer_source', '!=', '')
            ->distinct()
            ->pluck('customer_source')
            ->mapWithKeys(fn (string $source): array => [$source => static::sourceLabel($source)])
            ->all();

        return Lang::map(self::SOURCES) + $customSources;
    }

    public static function sourceKey(string $source): string
    {
        $source = trim($source);

        return Str::limit($source, 50, '') ?: 'other';
    }

    public static function sourceLabel(?string $source): ?string
    {
        if (blank($source)) {
            return null;
        }

        if (array_key_exists($source, self::SOURCES)) {
            return __(self::SOURCES[$source]);
        }

        if (str_contains($source, ' ') && preg_match('/[A-Z]/', $source)) {
            return $source;
        }

        return Str::of($source)->replace(['_', '-'], ' ')->title()->toString();
    }

    public function syncCurrentBalance(): void
    {
        // What the customer owes; below zero is money we hold for them. Their credit (paid above an order's total,
        // less what it already paid) lowers it (CustomerCreditService, owner request 2026-12-17).
        $balance = (float) $this->opening_balance + (float) $this->orders()
            ->whereIn('status', Order::ACCOUNTED_STATUSES)
            ->sum('due_amount') - (float) $this->payments()->sum('amount')
            - app(CustomerCreditService::class)->balance($this);

        if ($this->current_balance != $balance) {
            $this->forceFill(['current_balance' => $balance])->saveQuietly();
        }
    }
}
