<?php

namespace App\Services;

use App\Models\AppSetting;
use App\Models\Company;
use App\Support\MoneyFormatter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use InvalidArgumentException;
use LogicException;

class CompanySettingsService
{
    protected const MAX_EMBEDDED_PUBLIC_IMAGE_BYTES = 5 * 1024 * 1024;

    public const NAME = 'company.name';

    public const LOGO = 'company.logo';

    public const DARK_LOGO = 'company.dark_logo';

    public const ADDRESS = 'company.address';

    public const PHONE = 'company.phone';

    public const EMAIL = 'company.email';

    public const CURRENCY = 'company.currency';

    public const TIMEZONE = 'company.timezone';

    public const DATE_FORMAT = 'company.date_format';

    public function name(?Company $company = null): string
    {
        $company ??= $this->currentCompany();

        if ($company) {
            return (string) ($company->name ?: config('app.name', 'Business Dashboard'));
        }

        return (string) $this->value(self::NAME, config('app.name', 'Business Dashboard'));
    }

    public function profile(?Company $company = null): array
    {
        $company ??= $this->currentCompany();

        if ($company) {
            return $this->companyProfile($company);
        }

        return [
            'name' => $this->name(),
            'logo' => $this->value(self::LOGO),
            'dark_logo' => $this->value(self::DARK_LOGO),
            'logo_url' => $this->logoUrl(),
            'dark_logo_url' => $this->darkLogoUrl(),
            'logo_path' => $this->logoPath(),
            'dark_logo_path' => $this->darkLogoPath(),
            'address' => $this->value(self::ADDRESS),
            'phone' => $this->value(self::PHONE),
            'email' => $this->value(self::EMAIL),
            'currency' => $this->value(self::CURRENCY, 'BDT'),
            'timezone' => $this->value(self::TIMEZONE, config('app.timezone', 'UTC')),
            'date_format' => $this->value(self::DATE_FORMAT, 'd M Y'),
            'invoice_prefix' => 'INV',
            'dashboard_color' => DynamicColorService::DEFAULT_COLOR,
            'dashboard_color_foreground' => DynamicColorService::FOREGROUND_AUTO,
            'shipping_zones' => ['inside' => [], 'outside' => [], 'suburb' => []],
        ];
    }

    public const INVOICE_DEFAULTS = [
        'hotline' => '',
        'support_hotline' => '',
        'facebook_url' => '',
        'facebook_label' => '',
        'whatsapp' => '',
        'website' => '',
        'thank_you' => 'Thank You For Purchasing From Us.',
        'show_images' => true,
        'show_weight' => true,
        'show_barcode' => true,
        'show_slip' => true,
    ];

    public function invoice(?Company $company = null): array
    {
        $company ??= $this->currentCompany();
        $stored = (array) (((array) $company?->settings)['invoice'] ?? []);

        $merged = array_merge(self::INVOICE_DEFAULTS, array_intersect_key($stored, self::INVOICE_DEFAULTS));

        foreach (['show_images', 'show_weight', 'show_barcode', 'show_slip'] as $flag) {
            $merged[$flag] = (bool) $merged[$flag];
        }

        return $merged;
    }

    public function saveInvoice(array $data, ?Company $company = null): void
    {
        $company ??= $this->currentCompany();

        if (! $company) {
            throw new LogicException('Select a company before saving invoice settings.');
        }

        $invoice = self::INVOICE_DEFAULTS;

        foreach ($invoice as $key => $default) {
            if (is_bool($default)) {
                $invoice[$key] = (bool) ($data[$key] ?? $default);
            } else {
                $invoice[$key] = trim((string) ($data[$key] ?? $default));
            }
        }

        $settings = $company->settings ?? [];
        $settings['invoice'] = $invoice;

        $company->forceFill(['settings' => $settings])->save();
    }

    public function save(array $data, ?Company $company = null): void
    {
        $company ??= $this->currentCompany();

        if ($company) {
            $invoicePrefix = Str::upper(trim((string) ($data['invoice_prefix'] ?? $company->invoice_prefix)));

            Validator::make(
                ['invoice_prefix' => $invoicePrefix],
                [
                    'invoice_prefix' => [
                        'required',
                        'string',
                        'max:20',
                        'regex:/^[A-Z0-9-]+$/',
                        Rule::unique('companies', 'invoice_prefix')->ignore($company->getKey()),
                    ],
                ],
            )->validate();

            $settings = $company->settings ?? [];
            $settings['dark_logo'] = trim((string) ($data['dark_logo'] ?? ''));
            $settings['favicon'] = trim((string) ($data['favicon'] ?? ''));
            $settings['date_format'] = trim((string) ($data['date_format'] ?? 'd M Y'));

            if (isset($data['shipping_zones'])) {
                $settings['shipping_zones'] = [
                    'inside' => array_values((array) ($data['shipping_zones']['inside'] ?? [])),
                    'outside' => array_values((array) ($data['shipping_zones']['outside'] ?? [])),
                    'suburb' => array_values((array) ($data['shipping_zones']['suburb'] ?? [])),
                ];
            }

            $company->fill([
                'name' => trim((string) ($data['name'] ?? '')),
                'logo' => trim((string) ($data['logo'] ?? '')),
                'address' => trim((string) ($data['address'] ?? '')),
                'phone' => trim((string) ($data['phone'] ?? '')),
                'email' => trim((string) ($data['email'] ?? '')),
                'currency' => trim((string) ($data['currency'] ?? 'BDT')),
                'timezone' => trim((string) ($data['timezone'] ?? config('app.timezone', 'UTC'))),
                'invoice_prefix' => $invoicePrefix,
                'dashboard_color' => trim((string) ($data['dashboard_color'] ?? ($company->dashboard_color ?: DynamicColorService::DEFAULT_COLOR))),
                'dashboard_color_foreground' => in_array(
                    $data['dashboard_color_foreground'] ?? $company->dashboard_color_foreground,
                    DynamicColorService::FOREGROUNDS,
                    true,
                )
                    ? (string) ($data['dashboard_color_foreground'] ?? $company->dashboard_color_foreground)
                    : DynamicColorService::FOREGROUND_AUTO,
                'settings' => $settings,
            ])->save();

            return;
        }

        AppSetting::setValue(self::NAME, trim((string) ($data['name'] ?? '')));
        AppSetting::setValue(self::LOGO, trim((string) ($data['logo'] ?? '')));
        AppSetting::setValue(self::DARK_LOGO, trim((string) ($data['dark_logo'] ?? '')));
        AppSetting::setValue(self::ADDRESS, trim((string) ($data['address'] ?? '')));
        AppSetting::setValue(self::PHONE, trim((string) ($data['phone'] ?? '')));
        AppSetting::setValue(self::EMAIL, trim((string) ($data['email'] ?? '')));
        AppSetting::setValue(self::CURRENCY, trim((string) ($data['currency'] ?? 'BDT')));
        AppSetting::setValue(self::TIMEZONE, trim((string) ($data['timezone'] ?? config('app.timezone', 'UTC'))));
        AppSetting::setValue(self::DATE_FORMAT, trim((string) ($data['date_format'] ?? 'd M Y')));
    }

    /**
     * Default boilerplate wording for the Purchase module's printed trade
     * documents (Proforma Invoice, Commercial Invoice, Packing List) — kept
     * admin-editable here rather than hardcoded in the Blade views, per
     * CLAUDE.md's rule that such content must be manageable from the
     * Filament admin panel. A purchase's own `terms_conditions` /
     * `pl_certification_note` fields override these per-purchase; when
     * blank, the printed document falls back to this default.
     */
    public const PURCHASE_DOCUMENT_DEFAULTS = [
        'pi_end_use_declaration' => 'capital machinery for 100% export textile industry',
        'pi_goods_heading' => 'ELECTRONICS GOOGDS & OTHERS',
        'pi_payment_terms' => "COUNTRY OF ORIGIN: {country_of_origin}\nSHIPMENT: {port_of_loading}\nPARTIAL SHIPMENT ALLOWED,TRANS SHIPMENT ALLOWED.\n01. L/C should be irrevocable at sight payment.\n02. Tolerance Limit : 10% + / - acceptable on Value and Quantity\n03. Negotiation period : 21 days from the shipment date.\n04. Partial and Transshipment Allowed.\n05. L/C Should state that minor discrepancies in the documents are acceptable.\n06.PI validity:30 days.",
        'pi_declaration' => 'We declare that this invoice shows the actual price of the goods described and that all particulars are true and correct.',
        'ci_terms_conditions' => "1. COUNTRY OF ORIGIN: {country_of_origin}\n2. DELIVERY TIME: IN 30 DAYS AFTER RECEIVING 100% CLEAN LC AT SIGHT.\n3. VALIDITY TIME: 45 DAYS.\n4. PARTIAL SHIPMENT: ALLOWED.\n5. PAYMENT:100% IRREVOCABLE L/C AT SIGHT",
        'ci_goods_heading' => 'CAPITAL MACHINERIES',
        'ci_footer_clauses' => "8. CERTIFICATE OF ORIGIN ISSUED BY THE COMPETENT AUTHORITY.\n9. PRE- SHIPMENT INSPECTION FOR QUANTITY , QUALITY, DESCRIPTION, CLASSIFICATION AUDITED BY SGS/ITS/ BV AND PRESENTING INSPECTION REPORT TO THE EFFECT THAT MACHIENS HAVE 10 (TEN) YEARS ECONOMIC LIFE FROM THE DATE OF SHIPMENT.",
        'pl_total_suffix' => '& ALL ACCESSORIES',
        'pl_certification_note' => "WE HEREBY TO CERTIFYING THAT THE MERCHANDISE TO BE OF {country_of_origin} ORIGIN AND THE PACKING OF GOODS TO BE PACKED IN EXPORT STANDARD SEA WORTHY PACKING.\n\nWE HERE BY TO CERTIFYING THAT THE EFFECT THAT THE GOODS SUPPLIER ARE STRICTLY AS PER ABOVE MENTIONED PROFORMA INVOICE NO: {pi_number} DATE: {pi_date}",
    ];

    /**
     * The wording this feature shipped with before the PI / CI / PL layouts were matched to the owner's sample
     * documents (2026-12-01). A company that never edited a text (its stored copy is still exactly this) gets the
     * new default instead, so a company that only ever pressed Save in Company Settings does not keep the old
     * wording — nor print the CI closing clauses twice. A text the company did edit is never touched.
     */
    protected const LEGACY_PURCHASE_DOCUMENT_DEFAULTS = [
        'pi_payment_terms' => "1. 100% TT in advance.\n2. PI validity 30 days.",
        'ci_terms_conditions' => "1. DELIVERY TIME: IN 30 DAYS AFTER RECEIVING 100% CLEAN LC AT SIGHT.\n2. VALIDITY TIME: 45 DAYS.\n3. PARTIAL SHIPMENT: ALLOWED.\n4. PAYMENT: 100% IRREVOCABLE L/C AT SIGHT.\n5. CERTIFICATE OF ORIGIN ISSUED BY THE COMPETENT AUTHORITY.\n6. PRE-SHIPMENT INSPECTION FOR QUANTITY, QUALITY, DESCRIPTION, CLASSIFICATION AUDITED BY SGS/ITS/BV AND PRESENTING INSPECTION REPORT TO THE EFFECT THAT MACHINES HAVE 10 (TEN) YEARS ECONOMIC LIFE FROM THE DATE OF SHIPMENT.",
        'pl_certification_note' => "WE HEREBY CERTIFY THAT THE MERCHANDISE TO BE OF {country_of_origin} ORIGIN AND THE PACKING OF GOODS TO BE PACKED IN EXPORT STANDARD SEA WORTHY PACKING.\n\nWE HEREBY CERTIFY THAT THE GOODS SUPPLIED ARE STRICTLY AS PER THE ABOVE MENTIONED PROFORMA INVOICE NO: {pi_number} DATE: {pi_date}.",
    ];

    public function purchaseDocuments(?Company $company = null): array
    {
        $company ??= $this->currentCompany();
        $stored = array_intersect_key(
            (array) (((array) $company?->settings)['purchase_documents'] ?? []),
            self::PURCHASE_DOCUMENT_DEFAULTS,
        );

        foreach (self::LEGACY_PURCHASE_DOCUMENT_DEFAULTS as $key => $legacy) {
            if (($stored[$key] ?? null) === $legacy) {
                unset($stored[$key]);
            }
        }

        return array_merge(self::PURCHASE_DOCUMENT_DEFAULTS, $stored);
    }

    public function savePurchaseDocuments(array $data, ?Company $company = null): void
    {
        $company ??= $this->currentCompany();

        if (! $company) {
            throw new LogicException('Select a company before saving purchase document settings.');
        }

        $purchaseDocuments = self::PURCHASE_DOCUMENT_DEFAULTS;

        // A text left empty on the form stays empty (that line is not printed); only a key the form did not send
        // at all keeps its default.
        foreach ($purchaseDocuments as $key => $default) {
            $purchaseDocuments[$key] = array_key_exists($key, $data) ? trim((string) $data[$key]) : $default;
        }

        $settings = $company->settings ?? [];
        $settings['purchase_documents'] = $purchaseDocuments;

        $company->forceFill(['settings' => $settings])->save();
    }

    /**
     * Resolves an uploaded image (company/supplier signature, logo, ...) to
     * a DomPDF-safe filesystem path or base64 data URI — never a remote
     * URL, since DomPDF cannot fetch those. Shared by the invoice PDF and
     * the Purchase PI/CI/PL PDFs.
     */
    public function documentImagePath(?string $path, Company $company): ?string
    {
        return $this->publicPath($path, $company);
    }

    public function logoUrl(?Company $company = null): ?string
    {
        $company ??= $this->currentCompany();

        if ($company) {
            return $this->publicUrl($company->logo, $company);
        }

        return $this->publicUrl($this->value(self::LOGO));
    }

    public function darkLogoUrl(bool $fallbackToLight = true, ?Company $company = null): ?string
    {
        $company ??= $this->currentCompany();

        if ($company) {
            $settings = (array) $company->settings;
            $darkLogo = $this->publicUrl($settings['dark_logo'] ?? null, $company);

            return $darkLogo ?: ($fallbackToLight ? $this->logoUrl($company) : null);
        }

        return $this->publicUrl($this->value(self::DARK_LOGO)) ?: ($fallbackToLight ? $this->logoUrl() : null);
    }

    public function faviconUrl(?Company $company = null): ?string
    {
        $company ??= $this->currentCompany();

        if ($company) {
            return $this->publicUrl(((array) $company->settings)['favicon'] ?? null, $company);
        }

        return null;
    }

    public function logoPath(?Company $company = null): ?string
    {
        $company ??= $this->currentCompany();

        if ($company) {
            return $this->publicPath($company->logo, $company);
        }

        return $this->publicPath($this->value(self::LOGO));
    }

    public function darkLogoPath(bool $fallbackToLight = true, ?Company $company = null): ?string
    {
        $company ??= $this->currentCompany();

        if ($company) {
            $settings = (array) $company->settings;
            $darkLogo = $this->publicPath($settings['dark_logo'] ?? null, $company);

            return $darkLogo ?: ($fallbackToLight ? $this->logoPath($company) : null);
        }

        return $this->publicPath($this->value(self::DARK_LOGO)) ?: ($fallbackToLight ? $this->logoPath() : null);
    }

    public function invoiceImagePath(?string $path, Company $company): ?string
    {
        return $this->publicPath($path, $company);
    }

    protected function publicUrl(?string $path, ?Company $company = null): ?string
    {
        try {
            return app(CompanyStorageService::class)->publicUrl($path, $company);
        } catch (InvalidArgumentException) {
            return null;
        }
    }

    protected function publicPath(?string $path, ?Company $company = null): ?string
    {
        try {
            $location = app(CompanyStorageService::class)->locatePublic($path, $company);
        } catch (InvalidArgumentException) {
            return null;
        }

        if ($location === null) {
            return null;
        }

        $disk = Storage::disk($location['disk']);

        if (config("filesystems.disks.{$location['disk']}.driver") === 'local') {
            return $disk->path($location['path']);
        }

        try {
            if ($disk->size($location['path']) > self::MAX_EMBEDDED_PUBLIC_IMAGE_BYTES) {
                return null;
            }

            $contents = $disk->get($location['path']);
            $reportedMimeType = $disk->mimeType($location['path']);
        } catch (\Throwable) {
            return null;
        }

        if (strlen($contents) > self::MAX_EMBEDDED_PUBLIC_IMAGE_BYTES) {
            return null;
        }

        $mimeType = match (strtolower(pathinfo($location['path'], PATHINFO_EXTENSION))) {
            'gif' => 'image/gif',
            'jpg', 'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'svg' => 'image/svg+xml',
            'webp' => 'image/webp',
            default => is_string($reportedMimeType) && str_starts_with($reportedMimeType, 'image/')
                ? $reportedMimeType
                : null,
        };

        return $mimeType === null
            ? null
            : 'data:'.$mimeType.';base64,'.base64_encode($contents);
    }

    public function formatMoney(float|int|string|null $amount): string
    {
        return MoneyFormatter::currency($amount, (string) $this->profile()['currency']);
    }

    public function formatDate($date): string
    {
        if (! $date) {
            return '-';
        }

        return $date->timezone($this->profile()['timezone'])->format($this->profile()['date_format']);
    }

    protected function value(string $key, mixed $default = null): mixed
    {
        if (! Schema::hasTable('app_settings')) {
            return $default;
        }

        return AppSetting::getValue($key, $default);
    }

    protected function currentCompany(): ?Company
    {
        if (! app()->bound(CompanyContext::class) || ! app(CompanyContext::class)->hasCompany()) {
            return null;
        }

        return app(CompanyContext::class)->company();
    }

    protected function companyProfile(Company $company): array
    {
        $settings = (array) $company->settings;

        return [
            'name' => $this->name($company),
            'logo' => $company->logo,
            'dark_logo' => $settings['dark_logo'] ?? null,
            'favicon' => $settings['favicon'] ?? null,
            'logo_url' => $this->logoUrl($company),
            'dark_logo_url' => $this->darkLogoUrl(company: $company),
            'logo_path' => $this->logoPath($company),
            'dark_logo_path' => $this->darkLogoPath(company: $company),
            'address' => $company->address,
            'phone' => $company->phone,
            'email' => $company->email,
            'currency' => $company->currency ?: 'BDT',
            'timezone' => $company->timezone ?: config('app.timezone', 'UTC'),
            'date_format' => $settings['date_format'] ?? 'd M Y',
            'invoice_prefix' => $company->invoice_prefix ?: 'INV',
            'dashboard_color' => $company->dashboard_color ?: DynamicColorService::DEFAULT_COLOR,
            'dashboard_color_foreground' => $company->dashboard_color_foreground ?: DynamicColorService::FOREGROUND_AUTO,
            'shipping_zones' => [
                'inside' => $settings['shipping_zones']['inside'] ?? [],
                'outside' => $settings['shipping_zones']['outside'] ?? [],
                'suburb' => $settings['shipping_zones']['suburb'] ?? [],
            ],
        ];
    }
}
