<?php

namespace App\Support\StorefrontApi;

use App\Models\Company;
use App\Models\StorefrontSetting;
use App\Support\Locale\TranslatedText;

/**
 * The company-wide text, photos and links of the Next.js site (admin: Storefront Settings → Website Content), shaped
 * for `GET /site` → `content` and `contact`. Every text is picked in the visitor's language; a list item that has
 * no usable text or number is dropped, a photo slot with no picture is left out, and nothing is invented, so a
 * setting nobody filled in comes back empty and the website falls back to its own default.
 */
final class StorefrontWebsiteContent
{
    public const MAX_CONTACT_LINES = 8;

    public const MAX_PROCESS_STEPS = 8;

    public function __construct(private readonly StorefrontSetting $setting, private readonly Company $company) {}

    /** @return array<string, mixed> */
    public function content(): array
    {
        $setting = $this->setting;

        return [
            'tagline' => $this->text($setting->translated('tagline')),
            'about' => [
                'headline' => $this->text($setting->translated('about_headline')),
                'body' => $this->text($setting->translated('about_body')),
            ],
            'process' => [
                'headline' => $this->text($setting->translated('process_headline')),
                'subheadline' => $this->text($setting->translated('process_subheadline')),
                'steps' => $this->processSteps(),
            ],
            'closing_cta' => [
                'headline' => $this->text($setting->translated('closing_cta_headline')),
                'subheadline' => $this->text($setting->translated('closing_cta_subheadline')),
            ],
            'photos' => $this->photos(),
            'google' => [
                'business_profile_url' => $this->text($setting->google_business_profile_url),
                'review_url' => $this->text($setting->google_review_url),
                'maps_url' => $this->text($setting->google_maps_url),
                'place_id' => $this->text($setting->google_place_id),
            ],
            // What the product page says about the warranty and who supports it (the same wording on every product).
            'warranty' => [
                'manufacturer' => $this->text($setting->translated('warranty_manufacturer_text')),
                'support' => $this->text($setting->translated('warranty_support_text')),
                'claim' => $this->text($setting->translated('warranty_claim_text')),
            ],
        ];
    }

    /**
     * The extra contact details: the address, the phone numbers as the site prints them and the labelled lines
     * (for example "Sales desk", "Owner"), each usable for a call and for WhatsApp.
     *
     * @return array<string, mixed>
     */
    public function contact(): array
    {
        return [
            'address' => $this->text($this->setting->translated('contact_address')),
            'phone_display' => PhoneDisplay::format($this->setting->phone_number),
            'whatsapp_display' => PhoneDisplay::format($this->setting->whatsapp_number),
            'lines' => $this->contactLines(),
        ];
    }

    /** @return list<array{label: ?string, phone: string, whatsapp: string, display: string}> */
    public function contactLines(): array
    {
        return collect($this->setting->contact_lines ?? [])
            ->filter(fn ($item): bool => is_array($item))
            ->map(function (array $item): ?array {
                $phone = PhoneDisplay::tel($item['phone'] ?? null);

                if ($phone === null) {
                    return null;
                }

                return [
                    'label' => TranslatedText::of($item, 'label'),
                    'phone' => $phone,
                    // WhatsApp falls back to the call number, as the old site's lines did.
                    'whatsapp' => PhoneDisplay::digits($item['whatsapp'] ?? null) ?? PhoneDisplay::digits($phone),
                    'display' => PhoneDisplay::format($phone),
                ];
            })
            ->filter()
            ->take(self::MAX_CONTACT_LINES)
            ->values()
            ->all();
    }

    /** @return list<array{title: string, description: ?string}> */
    public function processSteps(): array
    {
        return collect($this->setting->process_steps ?? [])
            ->filter(fn ($item): bool => is_array($item))
            ->map(fn (array $item): ?array => ($title = TranslatedText::of($item, 'title')) === null ? null : [
                'title' => $title,
                'description' => TranslatedText::of($item, 'description'),
            ])
            ->filter()
            ->take(self::MAX_PROCESS_STEPS)
            ->values()
            ->all();
    }

    /**
     * The business photos that have a picture, as absolute links. Only the slots in
     * StorefrontSetting::BUSINESS_PHOTO_SLOTS are read, and a path becomes a link only when it belongs to this company.
     *
     * @return array<string, string>
     */
    public function photos(): array
    {
        $stored = is_array($this->setting->business_photos) ? $this->setting->business_photos : [];
        $photos = [];

        foreach (array_keys(StorefrontSetting::BUSINESS_PHOTO_SLOTS) as $slot) {
            $path = $stored[$slot] ?? null;
            $url = is_string($path) ? Media::url($path, $this->company) : null;

            if ($url !== null) {
                $photos[$slot] = $url;
            }
        }

        return $photos;
    }

    private function text(?string $value): ?string
    {
        $value = is_string($value) ? trim($value) : '';

        return $value === '' ? null : $value;
    }
}
