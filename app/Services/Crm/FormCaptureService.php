<?php

namespace App\Services\Crm;

use App\Filament\Resources\WebsiteFormCaptures\WebsiteFormCaptureResource;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Lead;
use App\Models\LeadActivity;
use App\Models\Product;
use App\Models\User;
use App\Models\WebsiteFormCapture;
use App\Services\BusinessNotificationService;
use App\Support\StorefrontApi\Phone;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Unfinished website forms (Noor Solar move: the website staff app's "unsubmitted form capture"), kept the way the old
 * site kept them:
 *
 *  - the website sends what a visitor typed (phone or e-mail, name, place, the page, the campaign) while the form is
 *    still open; the same browser tab and form update one row, and a row staff handled or that was sent is never
 *    reopened;
 *  - a row nobody sent within {@see ABANDON_AFTER_MINUTES} becomes "needs follow-up", and staff are alerted unless the
 *    phone or e-mail already belongs to a lead or a customer;
 *  - a row that is not a lead is deleted after {@see RETENTION_DAYS} days (what a visitor typed and never sent is not kept
 *    for ever);
 *  - staff turn a row into a lead, or mark it contacted, dismissed or spam.
 */
class FormCaptureService
{
    public const ABANDON_AFTER_MINUTES = 15;

    public const RETENTION_DAYS = 90;

    /** A request sent this recently by the same phone or e-mail means a late beacon, not an unfinished form. */
    public const RECENT_LEAD_MINUTES = 30;

    /** A visitor who came back and sent the form within this many days is not chased for the older row. */
    public const CONVERT_MATCH_DAYS = 7;

    /**
     * Keeps what a visitor typed. Returns the row, or null when nothing was kept (a bot's filled trap field, a form
     * the website does not have, no phone and no e-mail, or a row that was already handled).
     *
     * @param  array<string, mixed>  $input
     */
    public function capture(array $input, ?string $userAgent = null, ?string $ip = null): ?WebsiteFormCapture
    {
        // The trap field: a real browser leaves it empty.
        if ($this->clip($input['website'] ?? null, 10) !== null) {
            return null;
        }

        $key = $this->clip($input['capture_key'] ?? null, 64);
        $form = $this->clip($input['form_id'] ?? null, 40);

        if ($key === null || ! preg_match('/^[a-z0-9-]{8,64}$/i', $key) || $form === null || ! array_key_exists($form, WebsiteFormCapture::FORMS)) {
            return null;
        }

        $phone = $this->phone($input['phone'] ?? null);
        $email = $this->email($input['email'] ?? null);

        if ($phone === null && $email === null) {
            return null;
        }

        $data = array_filter([
            'phone' => $phone,
            'email' => $email,
            'name' => $this->clip($input['name'] ?? null, 120),
            'location' => $this->clip($input['location'] ?? null, 150),
            'product_name' => $this->clip($input['product_name'] ?? null, 150),
            'page_path' => $this->clip($input['page_path'] ?? null, 190),
            'locale' => $this->clip($input['locale'] ?? null, 5),
            'utm_source' => $this->clip($input['utm_source'] ?? null, 120),
            'utm_medium' => $this->clip($input['utm_medium'] ?? null, 120),
            'utm_campaign' => $this->clip($input['utm_campaign'] ?? null, 120),
            'user_agent' => $this->clip($userAgent, 190),
        ], fn (mixed $value): bool => $value !== null);

        $slug = $this->clip($input['product_slug'] ?? null, 255);

        if ($slug !== null) {
            $productId = Product::query()->where('slug', $slug)->value('id');

            if ($productId !== null) {
                $data['product_id'] = $productId;
            }
        }

        $existing = WebsiteFormCapture::query()->where('capture_key', $key)->where('form_id', $form)->first();

        if ($existing !== null) {
            // What the visitor added is kept; what they cleared is not lost. A handled or sent row stays as it is.
            if (in_array($existing->status, WebsiteFormCapture::OPEN_STATUSES, true)) {
                $existing->fill($data)->save();
                $existing->touch();
            }

            return $existing;
        }

        // A late beacon after a successful send must not make a fake "unfinished" form.
        $recent = Lead::query()
            ->where('created_at', '>=', now()->subMinutes(self::RECENT_LEAD_MINUTES))
            ->where(fn (Builder $query) => $query
                ->when($phone !== null, fn (Builder $inner) => $inner->orWhere('phone', $phone))
                ->when($email !== null, fn (Builder $inner) => $inner->orWhere('email', $email)))
            ->first();

        try {
            return WebsiteFormCapture::query()->create($data + [
                'capture_key' => $key,
                'form_id' => $form,
                'status' => $recent ? WebsiteFormCapture::STATUS_CONVERTED : WebsiteFormCapture::STATUS_CAPTURED,
                'lead_id' => $recent?->getKey(),
                'ip_hash' => $ip !== null ? substr(hash_hmac('sha256', $ip, (string) config('app.key')), 0, 32) : null,
            ]);
        } catch (UniqueConstraintViolationException) {
            // Two beacons of the same tab at the same moment: the other one made the row.
            return WebsiteFormCapture::query()->where('capture_key', $key)->where('form_id', $form)->first();
        }
    }

    /**
     * The visitor really sent a form: the rows of that browser tab, and (for a week) of the same phone or e-mail, are
     * done, so they are not chased.
     */
    public function markConverted(Lead $lead, ?string $captureKey = null): int
    {
        $since = now()->subDays(self::CONVERT_MATCH_DAYS);
        $phone = filled($lead->phone) ? $lead->phone : null;
        $email = filled($lead->email) ? Str::lower(trim((string) $lead->email)) : null;

        return WebsiteFormCapture::query()
            ->whereIn('status', WebsiteFormCapture::OPEN_STATUSES)
            ->where(function (Builder $query) use ($captureKey, $phone, $email, $since): void {
                $query->when($captureKey !== null, fn (Builder $inner) => $inner->orWhere('capture_key', $captureKey))
                    ->when($phone !== null, fn (Builder $inner) => $inner->orWhere(fn (Builder $same) => $same->where('phone', $phone)->where('updated_at', '>=', $since)))
                    ->when($email !== null, fn (Builder $inner) => $inner->orWhere(fn (Builder $same) => $same->where('email', $email)->where('updated_at', '>=', $since)));
            })
            ->update(['status' => WebsiteFormCapture::STATUS_CONVERTED, 'lead_id' => $lead->getKey(), 'updated_at' => now()]);
    }

    /**
     * Rows nobody sent within a quarter of an hour become "needs follow-up" and staff are alerted about the new ones;
     * rows that are not leads and are older than the retention are deleted. Safe to run again at any time.
     *
     * @return array{abandoned: int, alerted: int, purged: int}
     */
    public function process(Company $company): array
    {
        $abandoned = 0;
        $alerted = 0;

        WebsiteFormCapture::query()
            ->where('status', WebsiteFormCapture::STATUS_CAPTURED)
            ->where('updated_at', '<', now()->subMinutes(self::ABANDON_AFTER_MINUTES))
            ->orderBy('id')
            ->limit(200)
            ->get()
            ->each(function (WebsiteFormCapture $capture) use ($company, &$abandoned, &$alerted): void {
                $known = $this->isKnown($capture);

                $changed = WebsiteFormCapture::query()
                    ->whereKey($capture->getKey())
                    ->where('status', WebsiteFormCapture::STATUS_CAPTURED)
                    ->update([
                        'status' => WebsiteFormCapture::STATUS_ABANDONED,
                        'known_customer' => $known,
                        'notified_at' => $known ? null : now(),
                    ]);

                if ($changed === 0) {
                    return;
                }

                $abandoned++;

                if (! $known) {
                    $alerted++;
                    $this->alert($company, $capture);
                }
            });

        $purged = WebsiteFormCapture::query()
            ->where('created_at', '<', now()->subDays(self::RETENTION_DAYS))
            ->where('status', '!=', WebsiteFormCapture::STATUS_CONVERTED)
            ->delete();

        return ['abandoned' => $abandoned, 'alerted' => $alerted, 'purged' => $purged];
    }

    /** Turns the row into a normal lead, from the staff member's own decision. */
    public function convertToLead(WebsiteFormCapture $capture, ?User $by = null): Lead
    {
        if ($capture->lead_id !== null && $capture->lead !== null) {
            return $capture->lead;
        }

        return DB::transaction(function () use ($capture, $by): Lead {
            $form = __(WebsiteFormCapture::FORMS[$capture->form_id] ?? $capture->form_id);
            $lead = Lead::query()->create([
                'name' => $capture->name ?: 'Website visitor',
                'phone' => $capture->phone ?: '',
                'email' => $capture->email,
                'location' => $capture->location,
                'source' => 'website',
                'status' => 'contacted',
                'interest' => $capture->product_name,
                'source_page' => $capture->page_path,
                'utm_source' => $capture->utm_source,
                'utm_medium' => $capture->utm_medium,
                'utm_campaign' => $capture->utm_campaign,
                'note' => $capture->note ?: 'Created by staff from an unfinished '.strtolower($form).'.',
                'created_by' => $by?->getKey(),
            ]);

            if (filled($capture->product_name) || $capture->product_id !== null) {
                $lead->items()->create([
                    'product_id' => $capture->product_id,
                    'name' => Str::limit((string) ($capture->product_name ?: $capture->product?->name), 255, ''),
                    'quantity' => 'As discussed',
                    'sort_order' => 0,
                ]);
            }

            LeadActivity::query()->create([
                'lead_id' => $lead->getKey(),
                'user_id' => $by?->getKey(),
                'type' => 'note',
                'note' => 'Created from an unfinished '.strtolower($form).' (form capture)',
            ]);

            $capture->forceFill(['status' => WebsiteFormCapture::STATUS_CONVERTED, 'lead_id' => $lead->getKey()])->save();

            return $lead;
        });
    }

    /** Same phone or e-mail already belongs to a lead (other than this row's own) or a customer. */
    protected function isKnown(WebsiteFormCapture $capture): bool
    {
        $same = fn (Builder $query) => $query
            ->when($capture->phone !== null, fn (Builder $inner) => $inner->orWhere('phone', $capture->phone))
            ->when($capture->email !== null, fn (Builder $inner) => $inner->orWhere('email', $capture->email));

        return Lead::query()->where($same)->exists() || Customer::query()->where($same)->exists();
    }

    protected function alert(Company $company, WebsiteFormCapture $capture): void
    {
        try {
            $who = $capture->name ?: ($capture->phone ?: ($capture->email ?: ''));

            app(BusinessNotificationService::class)->notifyCompany(
                $company,
                'lead.form_abandoned',
                'crm.view',
                __('Unfinished form: :who', ['who' => $who]),
                trim($capture->formLabel().' · '.($capture->product_name ?? ''), ' ·'),
                ['capture_id' => (string) $capture->getKey()],
                WebsiteFormCaptureResource::getUrl('view', ['record' => $capture], panel: 'admin'),
                __('Open'),
            );
        } catch (\Throwable $exception) {
            // An alert that cannot be sent never loses the row.
            report($exception);
        }
    }

    protected function clip(mixed $value, int $max): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $value = trim($value);

        return $value === '' ? null : mb_substr($value, 0, $max);
    }

    protected function phone(mixed $value): ?string
    {
        $text = $this->clip($value, 30);

        return $text === null ? null : (Phone::normalize($text) ?: null);
    }

    protected function email(mixed $value): ?string
    {
        $text = $this->clip($value, 190);

        return $text !== null && filter_var($text, FILTER_VALIDATE_EMAIL) ? Str::lower($text) : null;
    }
}
