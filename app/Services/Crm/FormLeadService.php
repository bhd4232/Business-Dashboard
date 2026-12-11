<?php

namespace App\Services\Crm;

use App\Filament\Resources\FormLeads\FormLeadResource;
use App\Models\Company;
use App\Models\Customer;
use App\Models\FormLead;
use App\Models\Lead;
use App\Models\LeadActivity;
use App\Models\Product;
use App\Models\User;
use App\Services\BusinessNotificationService;
use App\Support\StorefrontApi\Phone;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * The rules of unfinished website forms (Noor Solar move, step 1b), the same as the Noor Solar website's
 * `src/lib/form-leads.ts` and `/api/lead-capture`:
 *
 * - capture(): one row per browser tab and form, updated while it is still "captured" or "abandoned"; a row staff
 *   already handled, or one in Trash, is left alone. A capture that arrives after the visitor already sent a quotation
 *   request (same phone / e-mail, last 30 minutes) is stored as converted, so a late beacon is no fake lead.
 * - markConverted(): a quotation request or registration that arrives converts the rows of the same tab, and those
 *   with the same phone / e-mail touched in the last 7 days.
 * - processAbandoned(): a row untouched for 15 minutes becomes "abandoned"; the CRM staff are told, unless the phone /
 *   e-mail already belongs to a customer or a lead.
 * - purge(): rows never converted are removed after 90 days.
 * - convertToLead(): staff turn a row into a website lead, once.
 *
 * Every query runs in the company that is open (the API key's company, or the command's loop).
 */
class FormLeadService
{
    public const ABANDON_AFTER_MINUTES = 15;

    public const RETENTION_DAYS = 90;

    public const CONVERT_MATCH_DAYS = 7;

    /** A quotation request this recent with the same phone / e-mail means the visitor did send the form. */
    public const RECENT_REQUEST_MINUTES = 30;

    /** Rows moved to "abandoned" per company and run. */
    public const ABANDON_BATCH = 200;

    /**
     * Stores what the website sent. Nothing is stored without a phone or an e-mail.
     *
     * @param  array{capture_key: string, form_id: string, phone?: ?string, email?: ?string, name?: ?string, location?: ?string, product_slug?: ?string, product_name?: ?string, page_path?: ?string, locale?: ?string, utm_source?: ?string, utm_medium?: ?string, utm_campaign?: ?string, ip_hash?: ?string, user_agent?: ?string}  $input
     */
    public function capture(array $input): void
    {
        $phone = self::phone($input['phone'] ?? null);
        $email = self::email($input['email'] ?? null);

        if ($phone === null && $email === null) {
            return;
        }

        $product = filled($input['product_slug'] ?? null)
            ? Product::query()->where('slug', $input['product_slug'])->first()
            : null;

        $values = [
            'name' => $input['name'] ?? null,
            'location' => $input['location'] ?? null,
            'product_id' => $product?->getKey(),
            'product_name' => $input['product_name'] ?? $product?->name,
            'page_path' => $input['page_path'] ?? null,
            'locale' => $input['locale'] ?? null,
            'utm_source' => $input['utm_source'] ?? null,
            'utm_medium' => $input['utm_medium'] ?? null,
            'utm_campaign' => $input['utm_campaign'] ?? null,
            'user_agent' => $input['user_agent'] ?? null,
        ];

        // withTrashed: a row in Trash keeps its key; a late beacon of that tab must not bring it back.
        $existing = FormLead::query()->withTrashed()
            ->where('capture_key', $input['capture_key'])
            ->where('form_id', $input['form_id'])
            ->first();

        if ($existing) {
            // A row staff already handled, or one that was sent, is not reopened.
            if (! $existing->trashed() && in_array($existing->status, [FormLead::STATUS_CAPTURED, FormLead::STATUS_ABANDONED], true)) {
                $existing->fill(array_filter($values, fn ($value): bool => $value !== null));
                $existing->fill(array_filter(['phone' => $phone, 'email' => $email], fn ($value): bool => $value !== null));
                // Touched even when nothing changed: the 15 minutes start again while the visitor is still typing.
                $existing->updated_at = now();
                $existing->save();
            }

            return;
        }

        $recentRequest = $this->contactQuery(Lead::query(), $phone, $email)
            ->where('source', 'website')
            ->where('created_at', '>=', now()->subMinutes(self::RECENT_REQUEST_MINUTES))
            ->latest('id')
            ->first();

        try {
            FormLead::query()->create($values + [
                'capture_key' => $input['capture_key'],
                'form_id' => $input['form_id'],
                'phone' => $phone,
                'email' => $email,
                'ip_hash' => $input['ip_hash'] ?? null,
                'status' => $recentRequest ? FormLead::STATUS_CONVERTED : FormLead::STATUS_CAPTURED,
                'lead_id' => $recentRequest?->getKey(),
            ]);
        } catch (UniqueConstraintViolationException) {
            // Two beacons of the same tab at the same moment: the first one is kept.
        }
    }

    /**
     * The visitor sent a form after all: the rows of the same browser tab, and those with the same phone / e-mail
     * touched in the last 7 days, are converted. A failure here never loses what the visitor sent.
     */
    public function markConverted(?string $captureKey, ?string $phone, ?string $email, ?Lead $lead = null, ?Customer $customer = null): int
    {
        try {
            $captureKey = filled($captureKey) ? mb_substr(trim($captureKey), 0, 64) : null;
            $phone = self::phone($phone);
            $email = self::email($email);

            if ($captureKey === null && $phone === null && $email === null) {
                return 0;
            }

            $since = now()->subDays(self::CONVERT_MATCH_DAYS);

            return FormLead::query()
                ->whereIn('status', [FormLead::STATUS_CAPTURED, FormLead::STATUS_ABANDONED])
                ->where(function (Builder $query) use ($captureKey, $phone, $email, $since): void {
                    if ($captureKey !== null) {
                        $query->orWhere('capture_key', $captureKey);
                    }

                    if ($phone !== null) {
                        $query->orWhere(fn (Builder $match) => $match->where('phone', $phone)->where('updated_at', '>=', $since));
                    }

                    if ($email !== null) {
                        $query->orWhere(fn (Builder $match) => $match->where('email', $email)->where('updated_at', '>=', $since));
                    }
                })
                ->update(array_filter([
                    'status' => FormLead::STATUS_CONVERTED,
                    'lead_id' => $lead?->getKey(),
                    'customer_id' => $customer?->getKey(),
                ], fn ($value): bool => $value !== null));
        } catch (\Throwable $exception) {
            Log::warning('Unfinished website forms could not be marked converted.', ['error' => $exception->getMessage()]);

            return 0;
        }
    }

    /** Rows untouched for 15 minutes become "abandoned" in the open company; staff hear of each one that is new to them. */
    public function processAbandoned(Company $company): int
    {
        $rows = FormLead::query()
            ->where('status', FormLead::STATUS_CAPTURED)
            ->where('updated_at', '<', now()->subMinutes(self::ABANDON_AFTER_MINUTES))
            ->orderBy('created_at')
            ->orderBy('id')
            ->limit(self::ABANDON_BATCH)
            ->get();

        $abandoned = 0;

        foreach ($rows as $row) {
            $known = $this->isKnownContact($row->phone, $row->email);

            // Only the run that moves the row tells staff, so two runs never announce it twice.
            $updated = FormLead::query()
                ->whereKey($row->getKey())
                ->where('status', FormLead::STATUS_CAPTURED)
                ->update([
                    'status' => FormLead::STATUS_ABANDONED,
                    'known_customer' => $known,
                    'notified_at' => $known ? null : now(),
                ]);

            if ($updated === 0) {
                continue;
            }

            $abandoned++;

            if (! $known) {
                $this->tellStaff($company, $row);
            }
        }

        return $abandoned;
    }

    /** Rows of the open company that were never converted and are older than 90 days are removed for good (Trash too). */
    public function purge(): int
    {
        return (int) FormLead::query()
            ->withTrashed()
            ->where('created_at', '<', now()->subDays(self::RETENTION_DAYS))
            ->where('status', '!=', FormLead::STATUS_CONVERTED)
            ->forceDelete();
    }

    /**
     * Turns a row into a website lead, the way a quotation request from the website arrives (source "website", its own
     * "Q-" reference, the page and campaign copied, the product as one line "As discussed"). Staff already spoke to the
     * visitor, so the lead starts as "contacted". A row that already has its lead gives that lead back.
     *
     * @return array{0: Lead, 1: bool} The lead, and whether it was made now.
     */
    public function convertToLead(FormLead $formLead, ?User $actor = null): array
    {
        return DB::transaction(function () use ($formLead, $actor): array {
            /** @var FormLead $row */
            $row = FormLead::query()->withTrashed()->whereKey($formLead->getKey())->lockForUpdate()->firstOrFail();

            if ($row->lead_id !== null && ($existing = Lead::query()->withTrashed()->find($row->lead_id)) !== null) {
                return [$existing, false];
            }

            $form = FormLead::FORMS[$row->form_id] ?? $row->form_id;

            $lead = Lead::query()->create([
                'company_id' => $row->company_id,
                'name' => $row->name ?: 'Website visitor',
                'phone' => (string) $row->phone,
                'email' => $row->email,
                'location' => $row->location,
                'source' => 'website',
                'status' => 'contacted',
                'interest' => $row->product_name,
                'source_page' => $row->page_path,
                'utm_source' => $row->utm_source,
                'utm_medium' => $row->utm_medium,
                'utm_campaign' => $row->utm_campaign,
                'note' => filled($row->note) ? 'Staff note: '.$row->note : 'Created by staff from an unfinished '.$form.'.',
                'created_by' => $actor?->getKey(),
            ]);

            if (filled($row->product_name)) {
                $lead->items()->create([
                    'company_id' => $row->company_id,
                    'product_id' => $row->product_id,
                    'name' => mb_substr((string) $row->product_name, 0, 190),
                    'quantity' => 'As discussed',
                    'sort_order' => 0,
                ]);
            }

            LeadActivity::query()->create([
                'lead_id' => $lead->getKey(),
                'user_id' => $actor?->getKey(),
                'type' => 'note',
                'note' => 'Created from an unfinished '.$form.' (form capture).',
            ]);

            $row->forceFill(['status' => FormLead::STATUS_CONVERTED, 'lead_id' => $lead->getKey()])->save();

            return [$lead, true];
        });
    }

    /** Whether the phone or e-mail already belongs to a customer or a lead of the open company. */
    public function isKnownContact(?string $phone, ?string $email): bool
    {
        $phone = self::phone($phone);
        $email = self::email($email);

        if ($phone === null && $email === null) {
            return false;
        }

        return $this->contactQuery(Customer::query(), $phone, $email)->exists()
            || $this->contactQuery(Lead::query(), $phone, $email)->exists();
    }

    /** One spelling per phone number (01XXXXXXXXX for Bangladeshi mobiles); null when empty. */
    public static function phone(mixed $value): ?string
    {
        $value = is_string($value) ? trim($value) : '';

        return $value === '' ? null : mb_substr(Phone::normalize($value), 0, 30);
    }

    /** E-mail in lower case; null when it is empty or not an address. */
    public static function email(mixed $value): ?string
    {
        $value = is_string($value) ? mb_strtolower(trim($value)) : '';

        return $value !== '' && filter_var($value, FILTER_VALIDATE_EMAIL) ? mb_substr($value, 0, 190) : null;
    }

    /** Rows of $query whose phone is $phone or whose e-mail is $email (any letter case). */
    protected function contactQuery(Builder $query, ?string $phone, ?string $email): Builder
    {
        return $query->where(function (Builder $match) use ($phone, $email): void {
            if ($phone !== null) {
                $match->orWhere('phone', $phone);
            }

            if ($email !== null) {
                $match->orWhereRaw('LOWER(email) = ?', [$email]);
            }
        });
    }

    protected function tellStaff(Company $company, FormLead $row): void
    {
        try {
            app(BusinessNotificationService::class)->notifyCompany(
                $company,
                'form_lead.abandoned',
                'crm.manage',
                __('Unfinished form: :who', ['who' => $row->displayName()]),
                collect([$row->formLabel(), $row->product_name])->filter()->implode(' · '),
                ['form_lead_id' => (string) $row->getKey()],
                FormLeadResource::getUrl('index', panel: 'admin'),
                __('Open unfinished forms'),
            );
        } catch (\Throwable $exception) {
            Log::warning('An unfinished website form could not be announced to staff.', ['form_lead_id' => $row->getKey(), 'error' => $exception->getMessage()]);
        }
    }
}
