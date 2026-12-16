<?php

namespace App\Services\NoorImport\Importers;

use App\Models\StorefrontSetting;
use App\Services\NoorImport\ImportContext;
use App\Services\NoorImport\Importer;
use App\Services\NoorImport\ImportReport;
use App\Support\StorefrontApi\StorefrontWebsiteContent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * The website's own settings (its `site_config` row and a few other keys of the SiteSetting table) go into the company's
 * Next.js site row (Storefront Settings), following docs/noor-solar-website-settings-map.md §1 and §2.
 *
 * - **Only what is empty is filled; nothing the staff already set is overwritten.** English and Bangla count one by
 *   one (the English text is the base column, the Bangla text its `translations`), so a Bangla text can be added to a
 *   field whose English text staff wrote.
 * - Only values stored in the database are read. The website's built-in defaults and the phone lines that sit in its
 *   code (`CONTACT_LINES`) are not copied; the notes say where to enter the phone lines.
 * - A part that was imported once is remembered (`import_records`), so a field staff clear on purpose is not filled
 *   again by a re-run.
 * - Not moved, listed: the printed phone forms (made by the ERP), the FAQ inside `site_config` (the FAQ list is its
 *   own part), the old reply target `quote_sla_hours` (set under Integrations; it also drives chat hand-overs), the
 *   affiliate keys (dropped) and any key this importer does not know.
 */
class SiteSettingImporter extends Importer
{
    /** ERP field => [old key, old Bangla key, the column's length (null = text)]. The English text is the base column. */
    private const TEXT = [
        'tagline' => ['tagline', 'taglineBn', 191],
        'meta_description' => ['description', 'descriptionBn', null],
        'contact_address' => ['address', 'addressBn', null],
        'contact_hours' => ['hours', 'hoursBn', 255],
        'hero_heading' => ['heroHeadline', 'heroHeadlineBn', 255],
        'hero_subheading' => ['heroSubheadline', 'heroSubheadlineBn', null],
        'hero_cta_label' => ['heroPrimaryCta', 'heroPrimaryCtaBn', 255],
        'hero_secondary_cta_label' => ['heroSecondaryCta', 'heroSecondaryCtaBn', 60],
        'process_headline' => ['processHeadline', 'processHeadlineBn', 191],
        'process_subheadline' => ['processSubheadline', 'processSubheadlineBn', null],
        'closing_cta_headline' => ['closingCtaHeadline', 'closingCtaHeadlineBn', 191],
        'closing_cta_subheadline' => ['closingCtaSubheadline', 'closingCtaSubheadlineBn', null],
        'about_headline' => ['aboutHeadline', 'aboutHeadlineBn', 191],
        'about_body' => ['aboutBody', 'aboutBodyBn', null],
    ];

    /** ERP field => [old key, the column's length]. No Bangla version. */
    private const PLAIN = [
        'phone_number' => ['phone', 255],
        'whatsapp_number' => ['whatsapp', 255],
        'contact_email' => ['email', 255],
        'google_business_profile_url' => ['googleBusinessProfile', 500],
        'google_review_url' => ['googleReviewUrl', 500],
        'google_maps_url' => ['googleMapsUrl', 500],
        'google_place_id' => ['googlePlaceId', 191],
    ];

    /** Old photo key => the ERP slot (StorefrontSetting::BUSINESS_PHOTO_SLOTS). */
    private const PHOTOS = [
        'warehouse' => 'warehouse',
        'palletStock' => 'pallet_stock',
        'containerUnloading' => 'container_unloading',
        'delivery' => 'delivery',
        'inverterInventory' => 'inverter_inventory',
        'batteryRacks' => 'battery_racks',
        'productInspection' => 'product_inspection',
        'team' => 'team',
        'completedProjects' => 'completed_projects',
    ];

    /** Old social key => the ERP platform (StorefrontSetting::SOCIAL_PLATFORMS); the old "twitter" is X. */
    private const SOCIALS = ['facebook' => 'facebook', 'linkedin' => 'linkedin', 'youtube' => 'youtube', 'twitter' => 'x'];

    /** Keys of `site_config` that need no import or are handled elsewhere. */
    private const LEFT_OUT = ['companyName', 'phoneDisplay', 'whatsappDisplay', 'faq'];

    public function entity(): string
    {
        return 'setting';
    }

    public function run(ImportContext $context): void
    {
        $rows = collect($context->export->rows('SiteSetting'))->keyBy(fn (array $row): string => (string) ($row['key'] ?? ''));

        if ($rows->isEmpty()) {
            return;
        }

        $setting = StorefrontSetting::nextjsFor($context->company->getKey());

        if ($setting === null) {
            $context->report->note($this->entity(), __('The company has no Next.js site row yet (Storefront Settings): create it first, then run this part again.'));

            return;
        }

        $config = $this->config($context, (string) ($rows->get('site_config')['value'] ?? ''));
        $parts = [];
        $kept = [];

        $this->fillTexts($context, $setting, $config, $parts, $kept);
        $this->fillPlain($context, $setting, $config, $parts, $kept);
        $this->fillSteps($context, $setting, $config, $parts, $kept);
        $this->fillPhotos($context, $setting, $config, $parts, $kept);
        $this->fillSocials($context, $setting, $config, $parts, $kept);
        $this->fillReviews($context, $setting, (string) ($rows->get('reviews.publicEnabled')['value'] ?? ''), $parts);
        $this->fillSoldOut($context, $setting, $parts);
        $this->notes($context, $setting, $config, $rows->keys()->all());

        try {
            DB::transaction(function () use ($setting, $parts, $context): void {
                if ($setting->isDirty()) {
                    $setting->save();
                }

                // Remembered with the save, so a part is "imported" only when it really went in.
                foreach ($parts as $part) {
                    $context->remember($this->entity(), $part, $setting);
                }
            });
        } catch (Throwable $exception) {
            $context->report->count($this->entity(), ImportReport::FAILED);
            $context->report->note($this->entity(), __('The settings were not imported: :reason', ['reason' => Str::limit($exception->getMessage(), 200)]));

            return;
        }

        $context->report->count($this->entity(), ImportReport::CREATED, count($parts));

        if ($kept !== []) {
            $context->report->note($this->entity(), __('Already filled here, so kept as they are (:count): :list', ['count' => count($kept), 'list' => implode(', ', $kept)]));
        }
    }

    /** @return array<string, mixed> the stored `site_config` (empty when there is none or it cannot be read) */
    private function config(ImportContext $context, string $json): array
    {
        if (trim($json) === '') {
            return [];
        }

        $config = json_decode($json, true);

        if (! is_array($config)) {
            $context->report->note($this->entity(), __('The stored site_config could not be read (the old site used its defaults then), so nothing was taken from it.'));

            return [];
        }

        return $config;
    }

    /**
     * @param  array<string, mixed>  $config
     * @param  list<string>  $parts
     * @param  list<string>  $kept
     */
    private function fillTexts(ImportContext $context, StorefrontSetting $setting, array $config, array &$parts, array &$kept): void
    {
        foreach (self::TEXT as $field => [$english, $bangla, $limit]) {
            $base = $this->value($context, $config[$english] ?? null, $limit, $field);

            if ($base !== null && $this->wants($context, $field.'.en', trim((string) $setting->getAttribute($field)) === '', $kept)) {
                $setting->setAttribute($field, $base);
                $parts[] = $field.'.en';
            }

            $translation = $this->value($context, $config[$bangla] ?? null, $limit, $field.' (bn)');

            if ($translation !== null && $this->wants($context, $field.'.bn', $setting->translationFor($field, 'bn') === null, $kept)) {
                $setting->setTranslation($field, 'bn', $translation);
                $parts[] = $field.'.bn';
            }
        }
    }

    /**
     * @param  array<string, mixed>  $config
     * @param  list<string>  $parts
     * @param  list<string>  $kept
     */
    private function fillPlain(ImportContext $context, StorefrontSetting $setting, array $config, array &$parts, array &$kept): void
    {
        foreach (self::PLAIN as $field => [$old, $limit]) {
            $value = $this->value($context, $config[$old] ?? null, $limit, $field);

            if ($value !== null && $this->wants($context, $field, trim((string) $setting->getAttribute($field)) === '', $kept)) {
                $setting->setAttribute($field, $value);
                $parts[] = $field;
            }
        }
    }

    /**
     * The "how it works" steps, in one piece: only when the ERP has none yet.
     *
     * @param  array<string, mixed>  $config
     * @param  list<string>  $parts
     * @param  list<string>  $kept
     */
    private function fillSteps(ImportContext $context, StorefrontSetting $setting, array $config, array &$parts, array &$kept): void
    {
        $steps = [];
        $old = is_array($config['processSteps'] ?? null) ? $config['processSteps'] : [];
        $max = StorefrontWebsiteContent::MAX_PROCESS_STEPS;

        if (count($old) > $max) {
            $context->report->note($this->entity(), __('The website shows at most :max steps of "how it works"; the last :count of the old site\'s steps were left out.', ['max' => $max, 'count' => count($old) - $max]));
        }

        foreach (array_slice($old, 0, $max) as $step) {
            $title = is_array($step) ? $this->text120($step['title'] ?? null) : null;

            if ($title === null) {
                continue;
            }

            $item = ['title' => $title, 'description' => $this->text120($step['desc'] ?? null, 400)];
            $translations = $this->translations($step, ['title' => 'titleBn', 'description' => 'descBn']);

            if ($translations !== null) {
                $item['translations'] = $translations;
            }

            $steps[] = $item;
        }

        if ($steps !== [] && $this->wants($context, 'process_steps', $this->emptyList($setting->process_steps), $kept)) {
            $setting->process_steps = $steps;
            $parts[] = 'process_steps';
        }
    }

    /**
     * @param  array<string, mixed>  $config
     * @param  list<string>  $parts
     * @param  list<string>  $kept
     */
    private function fillPhotos(ImportContext $context, StorefrontSetting $setting, array $config, array &$parts, array &$kept): void
    {
        $stored = is_array($setting->business_photos) ? $setting->business_photos : [];
        $photos = is_array($config['businessPhotos'] ?? null) ? $config['businessPhotos'] : [];

        foreach (self::PHOTOS as $old => $slot) {
            $address = trim((string) ($photos[$old] ?? ''));

            if ($address === '' || ! $this->wants($context, 'business_photos.'.$slot, blank($stored[$slot] ?? null), $kept)) {
                continue;
            }

            $path = $context->copyPublicFile($address, 'storefront/design', $this->entity());

            if ($path !== null) {
                $stored[$slot] = $path;
                $parts[] = 'business_photos.'.$slot;
            }
        }

        if ($stored !== ($setting->business_photos ?? [])) {
            $setting->business_photos = $stored;
        }
    }

    /**
     * @param  array<string, mixed>  $config
     * @param  list<string>  $parts
     * @param  list<string>  $kept
     */
    private function fillSocials(ImportContext $context, StorefrontSetting $setting, array $config, array &$parts, array &$kept): void
    {
        $links = is_array($setting->social_links) ? $setting->social_links : [];
        $socials = is_array($config['socials'] ?? null) ? $config['socials'] : [];

        foreach (self::SOCIALS as $old => $platform) {
            $url = trim((string) ($socials[$old] ?? ''));

            if ($url === '') {
                continue;
            }

            if (! filter_var($url, FILTER_VALIDATE_URL) || mb_strlen($url) > 500) {
                $context->report->note($this->entity(), __('The :platform link ":url" is not a web address, so it was not imported.', ['platform' => $old, 'url' => Str::limit($url, 80)]));

                continue;
            }

            $has = collect($links)->contains(fn ($link): bool => is_array($link) && ($link['platform'] ?? null) === $platform && filled($link['url'] ?? null));

            if ($this->wants($context, 'social_links.'.$platform, ! $has, $kept)) {
                $links[] = ['platform' => $platform, 'url' => $url];
                $parts[] = 'social_links.'.$platform;
            }
        }

        if ($links !== ($setting->social_links ?? [])) {
            $setting->social_links = array_values($links);
        }
    }

    /**
     * The visitor review switch: only ever turned ON here (an old "false" changes nothing).
     *
     * @param  list<string>  $parts
     */
    private function fillReviews(ImportContext $context, StorefrontSetting $setting, string $value, array &$parts): void
    {
        if (strtolower(trim($value)) !== 'true') {
            return;
        }

        if ($setting->guest_reviews_enabled || $context->known($this->entity(), 'guest_reviews_enabled') !== null) {
            $context->report->count($this->entity(), ImportReport::EXISTING);

            return;
        }

        $setting->guest_reviews_enabled = true;
        $parts[] = 'guest_reviews_enabled';
    }

    /**
     * "Show sold-out products as On request": the old website kept a product that followed the stock listed as
     * "On request" when its stock ran out (src/lib/inventory.ts AUTO_EMPTY_STATUS, "B2B: still orderable"), so the
     * switch is turned on, once; staff who turn it off later are not overruled.
     *
     * @param  list<string>  $parts
     */
    private function fillSoldOut(ImportContext $context, StorefrontSetting $setting, array &$parts): void
    {
        if ($setting->stock_out_on_request || $context->known($this->entity(), 'stock_out_on_request') !== null) {
            $context->report->count($this->entity(), ImportReport::EXISTING);

            return;
        }

        $setting->stock_out_on_request = true;
        $parts[] = 'stock_out_on_request';
    }

    /**
     * What is not imported, said once.
     *
     * @param  array<string, mixed>  $config
     * @param  list<string>  $keys  the keys of the SiteSetting table
     */
    private function notes(ImportContext $context, StorefrontSetting $setting, array $config, array $keys): void
    {
        $known = array_merge(
            array_column(self::TEXT, 0), array_column(self::TEXT, 1), array_column(self::PLAIN, 0),
            ['processSteps', 'businessPhotos', 'socials'], self::LEFT_OUT,
        );
        $unknown = array_values(array_diff(array_keys($config), $known));

        if ($unknown !== []) {
            $context->report->note($this->entity(), __('Keys of the old site_config that the ERP has no field for (not imported): :keys', ['keys' => implode(', ', $unknown)]));
        }

        if ($this->emptyList($setting->contact_lines)) {
            $context->report->note($this->entity(), __('The phone lines (for example "Sales Desk" and "Owner") were in the old website\'s code, not in its database, so they are not imported: enter them under Website Content → Company details → Phone lines.'));
        }

        if (in_array('quote_sla_hours', $keys, true)) {
            $context->report->note($this->entity(), __('The old reply target for a quotation was :hours hours; the ERP\'s is the "Reply target" in the messaging AI settings (Integrations) and it also drives chat hand-overs, so it was not changed.', ['hours' => $this->hours($context)]));
        }

        $others = array_values(array_filter($keys, fn (string $key): bool => ! in_array($key, ['site_config', 'reviews.publicEnabled', 'quote_sla_hours'], true)));

        if ($others !== []) {
            $affiliate = array_values(array_filter($others, fn (string $key): bool => str_contains(strtolower($key), 'affiliate')));
            $rest = array_values(array_diff($others, $affiliate));

            if ($affiliate !== []) {
                $context->report->note($this->entity(), __('Affiliate keys are dropped with the affiliate feature (not imported): :keys', ['keys' => implode(', ', $affiliate)]));
            }

            if ($rest !== []) {
                $context->report->note($this->entity(), __('Other keys of the old settings table that the ERP has no field for (not imported): :keys', ['keys' => implode(', ', $rest)]));
            }
        }
    }

    private function hours(ImportContext $context): string
    {
        foreach ($context->export->rows('SiteSetting') as $row) {
            if (($row['key'] ?? null) === 'quote_sla_hours') {
                return trim((string) ($row['value'] ?? '?'));
            }
        }

        return '?';
    }

    /**
     * Whether this part is to be written. One imported before is never written again (staff may have cleared it on
     * purpose) and one the ERP already has is kept; both are counted as "already here". Nothing else is.
     *
     * @param  list<string>  $kept  the parts kept because the ERP already had them
     */
    private function wants(ImportContext $context, string $part, bool $empty, array &$kept): bool
    {
        if ($context->known($this->entity(), $part) !== null) {
            $context->report->count($this->entity(), ImportReport::EXISTING);

            return false;
        }

        if (! $empty) {
            $kept[] = $part;
            $context->report->count($this->entity(), ImportReport::EXISTING);

            return false;
        }

        return true;
    }

    /** The old text, trimmed, cut to the column and noted when it was too long. */
    private function value(ImportContext $context, mixed $value, ?int $limit, string $field): ?string
    {
        $text = $this->text($value);

        if ($text === null || $limit === null || mb_strlen($text) <= $limit) {
            return $text;
        }

        $context->report->note($this->entity(), __('The text of :field is longer than the field takes (:limit characters) and was cut.', ['field' => $field, 'limit' => $limit]));

        return mb_substr($text, 0, $limit);
    }

    private function text120(mixed $value, int $limit = 120): ?string
    {
        $text = $this->text($value);

        return $text === null ? null : Str::limit($text, $limit, '');
    }

    private function emptyList(mixed $list): bool
    {
        return ! is_array($list) || $list === [];
    }
}
