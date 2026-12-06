<?php

namespace App\Filament\Resources\StorefrontSettings\Schemas;

use App\Filament\Forms\BanglaCompanion;
use App\Filament\Resources\StorefrontSettings\StorefrontSettingResource;
use App\Models\StorefrontSetting;
use App\Support\CompanyMedia;
use App\Support\StorefrontApi\StorefrontWebsiteContent;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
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
            self::process(),
            self::closingCallToAction(),
            self::about(),
            self::photos(),
            self::google(),
            self::warranty(),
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
