<?php

namespace App\Support;

use App\Models\Company;
use App\Models\StorefrontSetting;

/** How a reseller, or someone thinking of becoming one, reaches the company: its own phone and WhatsApp numbers. */
class ResellerContact
{
    /** @return array{phone: ?string, tel_url: ?string, whatsapp_url: ?string} */
    public static function links(?Company $company): array
    {
        $phone = trim((string) ($company?->phone ?? '')) ?: null;
        $whatsapp = $company
            ? trim((string) ($company->storefrontSetting?->whatsapp_number ?: StorefrontSetting::primaryFor($company->getKey())?->whatsapp_number ?: ''))
            : '';

        return [
            'phone' => $phone,
            'tel_url' => PhoneLinks::telUrl($phone),
            'whatsapp_url' => PhoneLinks::whatsappUrl($whatsapp ?: null),
        ];
    }
}
