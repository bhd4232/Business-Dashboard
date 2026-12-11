<?php

namespace App\Services\TasneemImport\Importers;

use App\Models\StorefrontSetting;
use App\Services\NoorImport\ImportContext;
use App\Services\NoorImport\ImportReport;
use App\Services\TasneemImport\FillsEmptySettings;
use App\Services\TasneemImport\TasneemImporter;

/**
 * The company facts the website kept in its code (`companyInfo`, COMPANY_INFO of lib/constants.ts) go to the company
 * sections of the Next.js site row: registered name, tagline, address, the three offices, registration numbers and
 * memberships, phones and WhatsApp, hours, e-mails, social links and the map. **Only empty fields are filled**; a list
 * (offices, registrations, phone lines, more e-mails) is filled only when it is empty here, as a whole.
 *
 * Not imported, listed: the company name (the ERP company keeps its own), the owner (the management team has the
 * founder), the Trustpilot link (no such platform: owner question 5), the registered address and the other facts the
 * ERP has no field for, and the developer credit.
 */
class CompanyImporter extends TasneemImporter
{
    use FillsEmptySettings;

    /** Registration entries: key => [label, number key, validity key, certificate key]. */
    private const REGISTRATIONS = [
        'bin' => ['BIN', 'bin', null, 'binCertificateUrl'],
        'etin' => ['e-TIN', 'etin', null, null],
        'trade_licence' => ['Trade licence', 'tradeLicense', 'validity', 'tradeLicenseUrl'],
        'irc' => ['Import registration (IRC)', 'ircNumber', 'ircValidity', 'ircCertificateUrl'],
        'dcci' => ['DCCI membership', 'dcciMembership', null, 'dcciCertificateUrl'],
        'bkoa' => ['BKOA membership', 'bkoaMembership', 'bkoaValidity', 'bkoaCertificateUrl'],
    ];

    /** Keys of companyInfo that are read here (or are spellings of what is read). */
    private const READ = [
        'name', 'legalName', 'tagline', 'headOffice', 'chinaOffice', 'showroomOffice', 'address', 'addressShort', 'addressBn',
        'headOfficeAddress', 'headOfficeAddressBn', 'headOfficeCompany', 'chinaAddress', 'chinaAddressBn', 'chinaCompany',
        'hotline', 'phone', 'phoneIntl', 'hotlineIntl', 'directContact', 'phoneAlt', 'whatsapp', 'whatsappFormatted',
        'email', 'mainEmail', 'businessEmail', 'facebook', 'facebookUrl', 'facebookHandle', 'linkedin', 'linkedinUrl',
        'linkedinHandle', 'domain', 'businessHours', 'maps', 'registration', 'bin', 'binCertificateUrl', 'etin',
        'tradeLicense', 'tradeLicenseValidity', 'dcciMembership', 'dcciCertificateUrl', 'tradeLicenseUrl', 'ircNumber',
        'ircCertificateUrl', 'bkoaMembership', 'bkoaReg', 'bkoaCertificateUrl',
    ];

    public function entity(): string
    {
        return 'company';
    }

    public function run(ImportContext $context): void
    {
        $info = $this->export($context)->section('companyInfo');

        if ($info === [] || ($setting = $this->setting($context)) === null) {
            return;
        }

        $maps = is_array($info['maps'] ?? null) ? $info['maps'] : [];

        $this->fill($context, $setting, 'legal_name', $info['legalName'] ?? null, 191);
        $this->fill($context, $setting, 'tagline', $info['tagline'] ?? null, 191);
        $this->fill($context, $setting, 'contact_address', $info['address'] ?? null);
        $this->fillBangla($context, $setting, 'contact_address', $info['addressBn'] ?? null);
        $this->fill($context, $setting, 'contact_hours', $info['businessHours'] ?? null, 255);
        $this->fill($context, $setting, 'phone_number', $info['hotline'] ?? $info['phone'] ?? null, 255);
        $this->fill($context, $setting, 'whatsapp_number', $info['whatsapp'] ?? null, 255);
        $this->fill($context, $setting, 'contact_email', $info['email'] ?? $info['mainEmail'] ?? null, 255);
        $this->fill($context, $setting, 'contact_lines', $this->phoneLines($info));
        $this->fill($context, $setting, 'contact_emails', $this->emails($info));
        $this->fill($context, $setting, 'offices', $this->offices($info, $maps));
        $this->fill($context, $setting, 'registration_details', $this->registrations($info));
        $this->fill($context, $setting, 'google_maps_url', $maps['shortUrl'] ?? $maps['placeUrl'] ?? null, 500);
        $this->fill($context, $setting, 'google_maps_embed_url', $maps['embedUrl'] ?? null, 1000);
        $this->fill($context, $setting, 'geo_latitude', is_numeric($maps['lat'] ?? null) ? (float) $maps['lat'] : null);
        $this->fill($context, $setting, 'geo_longitude', is_numeric($maps['lng'] ?? null) ? (float) $maps['lng'] : null);
        $this->socials($context, $setting, $info);
        $this->saveSetting($context, $setting);
        $this->notes($context, $info);
    }

    /**
     * @param  array<string, mixed>  $info
     * @return list<array<string, mixed>>
     */
    private function phoneLines(array $info): array
    {
        $lines = [];
        $hotline = trim((string) ($info['hotline'] ?? $info['phone'] ?? ''));
        $direct = trim((string) ($info['directContact'] ?? $info['phoneAlt'] ?? ''));

        if ($hotline !== '') {
            $lines[] = ['label' => null, 'phone' => $hotline, 'whatsapp' => null];
        }

        if ($direct !== '' && preg_replace('/\D/', '', $direct) !== preg_replace('/\D/', '', $hotline)) {
            $lines[] = ['label' => null, 'phone' => $direct, 'whatsapp' => $this->text($info['whatsapp'] ?? null, 40)];
        }

        return $lines;
    }

    /**
     * @param  array<string, mixed>  $info
     * @return list<array<string, mixed>>
     */
    private function emails(array $info): array
    {
        $main = mb_strtolower(trim((string) ($info['email'] ?? $info['mainEmail'] ?? '')));
        $other = trim((string) ($info['businessEmail'] ?? ''));

        return $other !== '' && mb_strtolower($other) !== $main && filter_var($other, FILTER_VALIDATE_EMAIL)
            ? [['label' => null, 'email' => $other]]
            : [];
    }

    /**
     * The three offices in the website's order (head office, China sourcing office, showroom), each text with its
     * Bangla version inside the item.
     *
     * @param  array<string, mixed>  $info
     * @param  array<string, mixed>  $maps
     * @return list<array<string, mixed>>
     */
    private function offices(array $info, array $maps): array
    {
        $offices = [];
        $sources = [
            'head_office' => [$info['headOffice'] ?? null, 'title', 'titleBn', null],
            'china_office' => [$info['chinaOffice'] ?? null, 'company', 'companyBn', null],
            'showroom' => [$info['showroomOffice'] ?? null, null, null, $maps['shortUrl'] ?? $maps['placeUrl'] ?? null],
        ];

        foreach ($sources as $key => [$office, $title, $titleBn, $map]) {
            $name = is_array($office) ? $this->text($office['name'] ?? null, 120) : null;

            if ($name === null) {
                continue;
            }

            $item = [
                'key' => $key,
                'name' => $name,
                'title' => $title !== null ? $this->text($office[$title] ?? null, 191) : null,
                'address' => $this->text($office['address'] ?? null, 500),
                'short_address' => $this->text($office['addressShort'] ?? null, 191),
                'map_url' => is_string($map) && preg_match('#^https?://#i', $map) === 1 ? $map : null,
            ];

            $translations = $this->bangla([
                'name' => $office['nameBn'] ?? null,
                'title' => $titleBn !== null ? ($office[$titleBn] ?? null) : null,
                'address' => $office['addressBn'] ?? null,
                'short_address' => $office['addressShortBn'] ?? null,
            ]);

            if ($translations !== null) {
                $item['translations'] = $translations;
            }

            $offices[] = $item;
        }

        return $offices;
    }

    /**
     * @param  array<string, mixed>  $info
     * @return list<array<string, mixed>>
     */
    private function registrations(array $info): array
    {
        $registration = is_array($info['registration'] ?? null) ? $info['registration'] : $info;
        $items = [];

        foreach (self::REGISTRATIONS as $key => [$label, $number, $validity, $document]) {
            $value = $this->text($registration[$number] ?? $info[$number] ?? null, 191);

            if ($value === null) {
                continue;
            }

            $items[] = [
                'key' => $key,
                'label' => $label,
                'value' => $value,
                'valid_until' => $validity !== null ? $this->text($registration[$validity] ?? null, 120) : null,
                'document_url' => $document !== null ? $this->text($registration[$document] ?? $info[$document] ?? null, 500) : null,
            ];
        }

        return $items;
    }

    /** Facebook and LinkedIn, each only when that platform has no link here yet. @param array<string, mixed> $info */
    private function socials(ImportContext $context, StorefrontSetting $setting, array $info): void
    {
        $links = is_array($setting->social_links) ? $setting->social_links : [];

        foreach (['facebook' => $info['facebookUrl'] ?? $info['facebook'] ?? null, 'linkedin' => $info['linkedinUrl'] ?? $info['linkedin'] ?? null] as $platform => $url) {
            $url = is_string($url) ? trim($url) : '';

            if ($url === '' || ! filter_var($url, FILTER_VALIDATE_URL) || mb_strlen($url) > 500) {
                continue;
            }

            $has = collect($links)->contains(fn ($link): bool => is_array($link) && ($link['platform'] ?? null) === $platform && filled($link['url'] ?? null));

            if ($this->wants($context, 'social_links.'.$platform, ! $has)) {
                $links[] = ['platform' => $platform, 'url' => $url];
                $this->parts[] = 'social_links.'.$platform;
            }
        }

        if ($links !== ($setting->social_links ?? [])) {
            $setting->social_links = array_values($links);
        }
    }

    /** @param array<string, mixed> $info */
    private function notes(ImportContext $context, array $info): void
    {
        if (filled($info['trustpilotUrl'] ?? $info['trustpilot'] ?? null)) {
            $context->report->note($this->entity(), __('The Trustpilot link has no social platform in the ERP (owner question 5), so it was not imported: :url', ['url' => (string) ($info['trustpilotUrl'] ?? $info['trustpilot'])]));
        }

        $left = array_values(array_diff(array_keys($info), self::READ, ['trustpilot', 'trustpilotUrl']));
        $registration = is_array($info['registration'] ?? null) ? $info['registration'] : [];
        $used = array_merge(...array_map(fn (array $entry): array => array_filter(array_slice($entry, 1)), array_values(self::REGISTRATIONS)));
        $leftRegistration = array_values(array_diff(array_keys($registration), $used));

        if ($left !== [] || $leftRegistration !== []) {
            $context->report->note($this->entity(), __('Company facts the ERP has no field for (not imported): :keys', ['keys' => implode(', ', array_merge($left, array_map(fn (string $key): string => 'registration.'.$key, $leftRegistration)))]));
        }

        $context->report->note($this->entity(), __('The company name and the owner are not copied: the ERP company keeps its own name, and the founder is in the management team.'));
    }
}
