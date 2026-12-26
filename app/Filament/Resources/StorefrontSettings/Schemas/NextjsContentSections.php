<?php

namespace App\Filament\Resources\StorefrontSettings\Schemas;

use App\Filament\Forms\BanglaCompanion;
use App\Filament\Resources\StorefrontSettings\StorefrontSettingResource;
use App\Models\Product;
use App\Models\StorefrontSetting;
use App\Services\CompanyContext;
use App\Support\CompanyMedia;
use App\Support\StorefrontApi\StorefrontWebsiteContent;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;

/**
 * The "Website Content" tab of the Next.js row in Site → Storefront Settings (Noor Solar move, step 2): the
 * company-wide text, photos and links a website shows on several pages, each text written in English and in Bangla on
 * its own. They are served by `GET /api/v1/storefront/site` as `content` and `contact`; every field is optional, and
 * a field left empty sends nothing, so the website keeps its own default.
 */
final class NextjsContentSections
{
    /** @return list<Section> */
    public static function sections(): array
    {
        return [
            self::company(),
            self::companyProfile(),
            self::process(),
            self::closingCallToAction(),
            self::about(),
            self::photos(),
            self::google(),
            self::warranty(),
            self::portal(),
            self::brands(),
        ];
    }

    private static function company(): Section
    {
        return Section::make(__('Company details'))
            ->columnSpanFull()
            ->infoTip(__('The short line under the company name, the address and the phone lines the website shows in its header, footer and Contact page. The main phone, WhatsApp, email and hours are in the Publishing tab.'))
            ->schema([
                ...BanglaCompanion::pair(
                    TextInput::make('tagline')
                        ->label(__('Tagline'))
                        ->maxLength(191)
                        ->infoTip(__('One short line that says what the company does, for example "Direct importer and bulk B2B supplier".'))
                        ->columnSpanFull(),
                    'tagline',
                ),
                ...BanglaCompanion::pair(
                    Textarea::make('contact_address')
                        ->label(__('Address'))
                        ->rows(2)
                        ->maxLength(500)
                        ->infoTip(__('The office address shown on the Contact page and in the footer.'))
                        ->columnSpanFull(),
                    'contact_address',
                ),
                Repeater::make('contact_lines')
                    ->label(__('Phone lines'))
                    ->columnSpanFull()
                    ->infoTip(__('Each line is a labelled number, for example "Sales desk" or "Owner". The website uses it for a call and for WhatsApp. Leave the WhatsApp number empty when it is the same as the call number.'))
                    ->schema([
                        ...BanglaCompanion::pair(
                            TextInput::make('label')
                                ->label(__('Label'))
                                ->maxLength(60)
                                ->columnSpanFull(),
                            'label',
                        ),
                        TextInput::make('phone')
                            ->label(__('Call number'))
                            ->tel()
                            ->required()
                            ->maxLength(40),
                        TextInput::make('whatsapp')
                            ->label(__('WhatsApp number'))
                            ->tel()
                            ->maxLength(40),
                    ])
                    ->columns(2)
                    ->maxItems(StorefrontWebsiteContent::MAX_CONTACT_LINES)
                    ->reorderable()
                    ->collapsible()
                    ->itemLabel(fn (array $state): ?string => filled($state['label'] ?? null) ? $state['label'] : ($state['phone'] ?? null))
                    ->addActionLabel(__('Add a phone line'))
                    ->defaultItems(0),
            ])
            ->collapsible();
    }

    /**
     * Tasneem move, step 2a: the company facts the Tasneem Knit website kept in its code (COMPANY_INFO): the registered
     * name, the offices, registration numbers and memberships, more e-mail addresses, and the map. Served by `/site` as
     * `content.company`.
     */
    private static function companyProfile(): Section
    {
        return Section::make(__('Company profile'))
            ->columnSpanFull()
            ->infoTip(__('Offices, registration numbers and other company facts the website shows on its About, Contact and footer. Every part is optional.'))
            ->schema([
                TextInput::make('legal_name')
                    ->label(__('Registered name'))
                    ->maxLength(191)
                    ->infoTip(__('The name as written on the trade licence, if it differs from the company name.'))
                    ->columnSpanFull(),
                Repeater::make('offices')
                    ->label(__('Offices'))
                    ->columnSpanFull()
                    ->infoTip(__('Each office the website lists, for example the head office, a showroom or a sourcing office abroad. The first one is the main office.'))
                    ->schema([
                        TextInput::make('key')
                            ->label(__('Key'))
                            ->maxLength(40)
                            ->regex('/^[a-z0-9_]*$/')
                            ->infoTip(__('Optional short name the website uses to find this office, for example "head_office" or "showroom". Lower-case English letters, numbers and _ only.')),
                        TextInput::make('map_url')
                            ->label(__('Map link'))
                            ->url()
                            ->maxLength(500),
                        ...BanglaCompanion::pair(TextInput::make('name')->label(__('Office name'))->required()->maxLength(120)->columnSpanFull(), 'name'),
                        ...BanglaCompanion::pair(TextInput::make('title')->label(__('Line under the name'))->maxLength(191)->columnSpanFull(), 'title'),
                        ...BanglaCompanion::pair(Textarea::make('address')->label(__('Address'))->rows(2)->maxLength(500)->columnSpanFull(), 'address'),
                        ...BanglaCompanion::pair(TextInput::make('short_address')->label(__('Short address'))->maxLength(191)->columnSpanFull(), 'short_address'),
                    ])
                    ->columns(2)
                    ->maxItems(StorefrontWebsiteContent::MAX_OFFICES)
                    ->reorderable()
                    ->collapsible()
                    ->collapsed()
                    ->itemLabel(fn (array $state): ?string => $state['name'] ?? null)
                    ->addActionLabel(__('Add an office'))
                    ->defaultItems(0),
                Repeater::make('registration_details')
                    ->label(__('Registration numbers and memberships'))
                    ->columnSpanFull()
                    ->infoTip(__('For example the BIN, e-TIN, trade licence, import registration (IRC) or a chamber membership, each with its number, how long it is valid and a link to the certificate.'))
                    ->schema([
                        TextInput::make('key')
                            ->label(__('Key'))
                            ->maxLength(40)
                            ->regex('/^[a-z0-9_]*$/')
                            ->infoTip(__('Optional short name the website uses to find this entry, for example "bin", "etin" or "trade_licence". Lower-case English letters, numbers and _ only.')),
                        TextInput::make('value')
                            ->label(__('Number'))
                            ->required()
                            ->maxLength(191),
                        ...BanglaCompanion::pair(TextInput::make('label')->label(__('Label'))->required()->maxLength(120)->columnSpanFull(), 'label'),
                        ...BanglaCompanion::pair(TextInput::make('valid_until')->label(__('Validity'))->maxLength(120)->infoTip(__('Typed as you want it shown, for example "Through 30.06.2026".'))->columnSpanFull(), 'valid_until'),
                        TextInput::make('document_url')
                            ->label(__('Certificate link'))
                            ->maxLength(500)
                            ->infoTip(__('A link to the certificate, or a path on the website such as "/images/certificates/irc.jpg".'))
                            ->columnSpanFull(),
                    ])
                    ->columns(2)
                    ->maxItems(StorefrontWebsiteContent::MAX_REGISTRATION_DETAILS)
                    ->reorderable()
                    ->collapsible()
                    ->collapsed()
                    ->itemLabel(fn (array $state): ?string => $state['label'] ?? null)
                    ->addActionLabel(__('Add a registration'))
                    ->defaultItems(0),
                Repeater::make('contact_emails')
                    ->label(__('More email addresses'))
                    ->columnSpanFull()
                    ->infoTip(__('Email addresses besides the main one in the Publishing tab, each with a label such as "Business enquiries".'))
                    ->schema([
                        ...BanglaCompanion::pair(TextInput::make('label')->label(__('Label'))->maxLength(60)->columnSpanFull(), 'label'),
                        TextInput::make('email')
                            ->label(__('Email'))
                            ->email()
                            ->required()
                            ->maxLength(191)
                            ->columnSpanFull(),
                    ])
                    ->maxItems(StorefrontWebsiteContent::MAX_CONTACT_EMAILS)
                    ->reorderable()
                    ->collapsible()
                    ->itemLabel(fn (array $state): ?string => $state['email'] ?? null)
                    ->addActionLabel(__('Add an email address'))
                    ->defaultItems(0),
                TextInput::make('google_maps_embed_url')
                    ->label(__('Map embed link'))
                    ->url()
                    ->maxLength(1000)
                    ->infoTip(__('The "Embed a map" link from Google Maps (it starts with https://www.google.com/maps/embed). The Contact page shows the map with it.'))
                    ->columnSpanFull(),
                TextInput::make('geo_latitude')
                    ->label(__('Latitude'))
                    ->numeric()
                    ->minValue(-90)
                    ->maxValue(90)
                    ->infoTip(__('The place on the map, for search engines. Copy it from Google Maps, for example 23.6290744.')),
                TextInput::make('geo_longitude')
                    ->label(__('Longitude'))
                    ->numeric()
                    ->minValue(-180)
                    ->maxValue(180),
            ])
            ->columns(2)
            ->collapsed()
            ->collapsible();
    }

    /**
     * Tasneem move, step 2a: the guest-post / backlink portal. Served by `GET /api/v1/storefront/portal`; the requests
     * are under Site → Website content → Guest-post requests.
     */
    private static function portal(): Section
    {
        return Section::make(__('Guest-post portal'))
            ->columnSpanFull()
            ->infoTip(__('A page where other websites ask for a backlink exchange, a guest post, a page or an ad. The requests arrive under Website → Reviews & complaints → Guest-post requests, and the portal\'s email address is told about each one.'))
            ->schema([
                Toggle::make('portal_is_open')
                    ->label(__('Taking requests'))
                    ->infoTip(__('Off: the portal page says it is closed and no request is accepted.'))
                    ->columnSpanFull(),
                TextInput::make('portal_domain_rating')
                    ->label(__('Our domain rating'))
                    ->numeric()
                    ->integer()
                    ->minValue(0)
                    ->maxValue(100)
                    ->infoTip(__('The website\'s own domain rating (0 to 100). A backlink exchange needs the other website to have at least this rating. Empty: no minimum.')),
                DatePicker::make('portal_dr_checked_at')
                    ->label(__('Rating checked on')),
                TextInput::make('portal_contact_phone')
                    ->label(__('Phone'))
                    ->tel()
                    ->maxLength(40),
                TextInput::make('portal_contact_whatsapp')
                    ->label(__('WhatsApp number'))
                    ->tel()
                    ->maxLength(40),
                TextInput::make('portal_contact_email')
                    ->label(__('Email'))
                    ->email()
                    ->maxLength(191)
                    ->infoTip(__('Shown on the portal page, and told about every new request.')),
                TextInput::make('portal_niches')
                    ->label(__('Niches accepted'))
                    ->maxLength(500)
                    ->infoTip(__('Topics separated by commas, for example "textile, garments, machinery".')),
            ])
            ->columns(2)
            ->collapsed()
            ->collapsible();
    }

    private static function process(): Section
    {
        return Section::make(__('How it works'))
            ->columnSpanFull()
            ->infoTip(__('The ordered steps a buyer follows, with a heading above them. Drag the steps to change their order.'))
            ->schema([
                ...BanglaCompanion::pair(
                    TextInput::make('process_headline')
                        ->label(__('Heading'))
                        ->maxLength(191)
                        ->columnSpanFull(),
                    'process_headline',
                ),
                ...BanglaCompanion::pair(
                    Textarea::make('process_subheadline')
                        ->label(__('Text under the heading'))
                        ->rows(2)
                        ->maxLength(500)
                        ->columnSpanFull(),
                    'process_subheadline',
                ),
                Repeater::make('process_steps')
                    ->label(__('Steps'))
                    ->columnSpanFull()
                    ->schema([
                        ...BanglaCompanion::pair(
                            TextInput::make('title')
                                ->label(__('Step title'))
                                ->required()
                                ->maxLength(120)
                                ->columnSpanFull(),
                            'title',
                        ),
                        ...BanglaCompanion::pair(
                            Textarea::make('description')
                                ->label(__('Step text'))
                                ->rows(2)
                                ->maxLength(400)
                                ->columnSpanFull(),
                            'description',
                        ),
                    ])
                    ->maxItems(StorefrontWebsiteContent::MAX_PROCESS_STEPS)
                    ->reorderable()
                    ->collapsible()
                    ->itemLabel(fn (array $state): ?string => $state['title'] ?? null)
                    ->addActionLabel(__('Add a step'))
                    ->defaultItems(0),
            ])
            ->collapsed()
            ->collapsible();
    }

    private static function closingCallToAction(): Section
    {
        return Section::make(__('Closing call to action'))
            ->columnSpanFull()
            ->infoTip(__('The heading and the line above the quotation form at the bottom of the pages.'))
            ->schema([
                ...BanglaCompanion::pair(
                    TextInput::make('closing_cta_headline')
                        ->label(__('Heading'))
                        ->maxLength(191)
                        ->columnSpanFull(),
                    'closing_cta_headline',
                ),
                ...BanglaCompanion::pair(
                    Textarea::make('closing_cta_subheadline')
                        ->label(__('Text under the heading'))
                        ->rows(3)
                        ->maxLength(600)
                        ->columnSpanFull(),
                    'closing_cta_subheadline',
                ),
            ])
            ->collapsed()
            ->collapsible();
    }

    private static function about(): Section
    {
        return Section::make(__('About us'))
            ->columnSpanFull()
            ->infoTip(__('The heading and the introduction at the top of the About page.'))
            ->schema([
                ...BanglaCompanion::pair(
                    TextInput::make('about_headline')
                        ->label(__('Heading'))
                        ->maxLength(191)
                        ->columnSpanFull(),
                    'about_headline',
                ),
                ...BanglaCompanion::pair(
                    Textarea::make('about_body')
                        ->label(__('Introduction'))
                        ->rows(5)
                        ->maxLength(3000)
                        ->columnSpanFull(),
                    'about_body',
                ),
            ])
            ->collapsed()
            ->collapsible();
    }

    private static function photos(): Section
    {
        return Section::make(__('Business photos'))
            ->columnSpanFull()
            ->infoTip(__('Photos of the business that the website places on its pages, one for each place. A place left empty keeps the website\'s own picture.'))
            ->schema(collect(StorefrontSetting::BUSINESS_PHOTO_SLOTS)
                ->map(fn (string $label, string $slot) => StorefrontSettingResource::designImageUpload('business_photos.'.$slot, __($label))
                    ->directory(fn (?StorefrontSetting $record): string => CompanyMedia::publicDirectory('storefront/photos', $record)))
                ->values()
                ->all())
            ->columns(3)
            ->collapsed()
            ->collapsible();
    }

    /**
     * The brands the website shows as "Top brands", in this order, each with its logo (`GET /brands`, 2026-12-18). The
     * brand list itself comes from the products' Brand field; a brand not listed here still appears, without a logo.
     */
    private static function brands(): Section
    {
        return Section::make(__('Brands'))
            ->columnSpanFull()
            ->infoTip(__('The brands the website shows in its "Top brands" row, in this order, with their logos. Every brand written on a visible product is listed on the website\'s brand filter even when it is not here; a brand here without a visible product is not shown.'))
            ->schema([
                Repeater::make('brand_logos')
                    ->label(__('Top brands'))
                    ->schema([
                        Select::make('brand')
                            ->label(__('Brand'))
                            ->options(fn (?StorefrontSetting $record): array => self::productBrands($record))
                            ->searchable()
                            ->required()
                            ->distinct(),
                        StorefrontSettingResource::designImageUpload('logo', __('Logo'))
                            ->directory(fn (?StorefrontSetting $record): string => CompanyMedia::publicDirectory('storefront/brands', $record)),
                    ])
                    ->columns(2)
                    ->reorderable()
                    ->collapsible()
                    ->defaultItems(0)
                    ->itemLabel(fn (array $state): ?string => $state['brand'] ?? null)
                    ->addActionLabel(__('Add brand')),
            ])
            ->collapsed()
            ->collapsible();
    }

    /**
     * The brand names written on the company's products (letter case as first written), for the brand picker.
     *
     * @return array<string, string>
     */
    private static function productBrands(?StorefrontSetting $record): array
    {
        $companyId = $record?->company_id ?? app(CompanyContext::class)->id();

        if (! $companyId) {
            return [];
        }

        return Product::withoutGlobalScopes()
            ->withoutTrashed()
            ->where('company_id', $companyId)
            ->whereNotNull('brand')
            ->pluck('brand')
            ->map(fn ($brand): string => trim((string) $brand))
            ->filter()
            ->unique(fn (string $brand): string => mb_strtolower($brand))
            ->sort(SORT_NATURAL | SORT_FLAG_CASE)
            ->mapWithKeys(fn (string $brand): array => [$brand => $brand])
            ->all();
    }

    private static function google(): Section
    {
        return Section::make(__('Google business'))
            ->columnSpanFull()
            ->infoTip(__('The company\'s Google listing: the links for the map and for leaving a review, and the place ID.'))
            ->schema([
                TextInput::make('google_business_profile_url')
                    ->label(__('Google Business Profile link'))
                    ->url()
                    ->maxLength(500),
                TextInput::make('google_maps_url')
                    ->label(__('Google Maps link'))
                    ->url()
                    ->maxLength(500),
                TextInput::make('google_review_url')
                    ->label(__('Google review link'))
                    ->url()
                    ->maxLength(500),
                TextInput::make('google_place_id')
                    ->label(__('Google place ID'))
                    ->maxLength(191),
            ])
            ->columns(2)
            ->collapsed()
            ->collapsible();
    }

    private static function warranty(): Section
    {
        return Section::make(__('Warranty and support statements'))
            ->columnSpanFull()
            ->infoTip(__('The wording the product page shows under a product\'s warranty: who backs it, what the company does locally and how to make a claim. It is the same on every product that has warranty details.'))
            ->schema([
                ...BanglaCompanion::pair(
                    Textarea::make('warranty_manufacturer_text')
                        ->label(__('Who backs the warranty'))
                        ->rows(2)
                        ->maxLength(600)
                        ->columnSpanFull(),
                    'warranty_manufacturer_text',
                ),
                ...BanglaCompanion::pair(
                    Textarea::make('warranty_support_text')
                        ->label(__('What the company does locally'))
                        ->rows(3)
                        ->maxLength(800)
                        ->columnSpanFull(),
                    'warranty_support_text',
                ),
                ...BanglaCompanion::pair(
                    Textarea::make('warranty_claim_text')
                        ->label(__('How to make a claim'))
                        ->rows(3)
                        ->maxLength(800)
                        ->columnSpanFull(),
                    'warranty_claim_text',
                ),
            ])
            ->collapsed()
            ->collapsible();
    }
}
