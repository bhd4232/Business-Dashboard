<?php

namespace App\Services;

use App\Models\Company;
use App\Models\Media;
use App\Support\CompanyMedia;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/**
 * The Trade Portal's "Business profile" (app/Filament/Trade/Pages/BusinessProfile.php)
 * outside the Filament page, so the web page and the app (Manager portal,
 * /api/v1/app/office/trade/profile) read, check and save it the same way:
 * the same company columns, the same field rules, the challan text in
 * companies.settings, the same audit entry, and the letterhead stored as the
 * web stores it (WebP through ImageOptimizerService, in the company's public
 * folder, recorded in the Media Hub).
 */
class TradeBusinessProfileService
{
    /** The company columns the page edits. */
    public const FIELDS = [
        'registered_address', 'factory_address', 'phone', 'email',
        'tin_number', 'bin_number', 'challan_bin_number', 'irc_number',
        'signatory_name', 'signatory_title', 'bank_accounts', 'letterhead_path',
    ];

    /** The fields of one bank account (the page's repeater). */
    public const BANK_FIELDS = ['bank_name', 'branch', 'account_name', 'account_number', 'routing_number', 'swift_code'];

    /** The phone check of Filament's TextInput::tel(), which the web field uses. */
    public const PHONE_REGEX = '/^[+]*[(]{0,1}[0-9]{1,4}[)]{0,1}[-\s\.\/0-9]*$/';

    /** The largest letterhead picture, in KB: the web upload's limit (config/livewire.php). */
    public const LETTERHEAD_MAX_KB = 12288;

    /** What the page shows when it opens (BusinessProfile::mount()). */
    public function values(Company $company): array
    {
        return [
            ...$company->only(self::FIELDS),
            'bank_accounts' => array_values((array) ($company->bank_accounts ?? [])),
            'challan_terms' => data_get($company->settings, DeliveryChallanService::CHALLAN_TERMS_SETTING),
        ];
    }

    /**
     * The checks of the web form's fields (the letterhead is its own upload).
     *
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        $text = ['nullable', 'string', 'max:255'];

        return [
            'registered_address' => ['nullable', 'string'],
            'factory_address' => ['nullable', 'string'],
            'phone' => [...$text, 'regex:'.self::PHONE_REGEX],
            'email' => ['nullable', 'email', 'max:255'],
            'tin_number' => $text,
            'irc_number' => $text,
            'bin_number' => $text,
            'challan_bin_number' => $text,
            'signatory_name' => $text,
            'signatory_title' => $text,
            'bank_accounts' => ['nullable', 'array'],
            'bank_accounts.*.bank_name' => ['required', 'string', 'max:255'],
            'bank_accounts.*.branch' => $text,
            'bank_accounts.*.account_name' => $text,
            'bank_accounts.*.account_number' => $text,
            'bank_accounts.*.routing_number' => $text,
            'bank_accounts.*.swift_code' => $text,
            'challan_terms' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /** The checks of the letterhead upload: an image, as the web's FileUpload::image(), within the web's size limit. */
    public function letterheadRules(): array
    {
        return ['letterhead' => ['required', 'file', 'max:'.self::LETTERHEAD_MAX_KB, 'mimetypes:image/*']];
    }

    /**
     * Saves the checked fields (BusinessProfile::save()). A field left out keeps
     * its value, so the app's form save leaves the letterhead as it is.
     *
     * @param  array<string, mixed>  $data
     */
    public function save(Company $company, array $data): Company
    {
        $before = $company->only(self::FIELDS);

        $settings = $company->settings ?? [];

        if (array_key_exists('challan_terms', $data)) {
            $settings[DeliveryChallanService::CHALLAN_TERMS_SETTING] = trim((string) ($data['challan_terms'] ?? ''));
        }

        $fields = array_intersect_key($data, array_flip(self::FIELDS));

        if (array_key_exists('bank_accounts', $data)) {
            $fields['bank_accounts'] = array_values($data['bank_accounts'] ?? []);
        }

        $company->forceFill([...$fields, 'settings' => $settings])->save();

        app(AuditLogService::class)->record('trade.profile_saved', $company, $before, $company->refresh()->only(self::FIELDS));

        return $company;
    }

    /** Stores a new letterhead picture as the web does and saves it on the profile. */
    public function storeLetterhead(Company $company, UploadedFile $file): Company
    {
        $disk = CompanyMedia::publicDiskName();
        $path = app(ImageOptimizerService::class)->optimizeAndStore($file, CompanyMedia::publicDirectory('company', $company), $disk);

        if ($path !== null) {
            rescue(fn () => Media::recordUpload($disk, $path, $company), report: false);
        }

        return $this->save($company, ['letterhead_path' => $path]);
    }

    /** Takes the letterhead off the profile (the web's ✕ on the picture, then Save). */
    public function removeLetterhead(Company $company): Company
    {
        return $this->save($company, ['letterhead_path' => null]);
    }

    /** True when a letterhead can be uploaded for this company (the web field is disabled otherwise). */
    public function canUploadLetterhead(Company $company): bool
    {
        return $company->exists && CompanyMedia::canResolve($company);
    }

    /** The stored letterhead picture, or null when there is none (or the file is gone). */
    public function letterheadResponse(Company $company): ?Response
    {
        $path = (string) ($company->letterhead_path ?? '');
        $disk = Storage::disk(CompanyMedia::publicDiskName());

        if ($path === '' || ! $disk->exists($path)) {
            return null;
        }

        return $disk->response($path, basename($path));
    }
}
