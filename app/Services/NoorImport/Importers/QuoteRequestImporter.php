<?php

namespace App\Services\NoorImport\Importers;

use App\Models\AttentionItem;
use App\Models\Lead;
use App\Models\LeadActivity;
use App\Models\LeadAttachment;
use App\Models\LeadItem;
use App\Services\Crm\AttentionQueueService;
use App\Services\NoorImport\ImportContext;
use App\Services\NoorImport\Importer;
use App\Services\NoorImport\ImportReport;
use App\Support\StorefrontApi\Phone;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * The website's quotation requests become CRM leads (source "website") with the products the buyer listed, the history
 * and the files, under the same `Q-2026-000123` number the buyer was given (so new numbers carry on after the highest
 * imported one).
 *
 * Owner decisions (2026-11-22): `CLOSED` becomes **lost**; `SPAM` goes to **Trash** (restorable, as lost). The other
 * statuses keep their name. A request still `NEW` is put on Needs attention with its real age, so a late one shows as
 * late; one that was answered keeps when staff first answered (the old `firstRespondedAt`) so the lead page can show it.
 *
 * - A number that is already taken here (a test request, one in Trash) is NOT renumbered: the row fails and says so,
 *   because a customer holds the old number in an e-mail.
 * - Staff are not in the export, so who a request was assigned to is not carried; the history lines name the staff by
 *   their e-mail. The lines of the old ERP sync (ERP_SYNC, ERP_TRACKING) and the sync fields are not imported (the sync
 *   is gone); requests that carried a tracking number are listed.
 * - The old priced lines (`unitPriceBdt`) have no field on a request item, so they are written once into the history.
 * - The files are copied to the company's private storage, like a file sent through the new site.
 */
class QuoteRequestImporter extends Importer
{
    /** Old status => the ERP lead status. */
    private const STATUSES = [
        'NEW' => 'new',
        'CONTACTED' => 'contacted',
        'QUOTED' => 'quoted',
        'WON' => 'won',
        'LOST' => 'lost',
        'CLOSED' => 'lost',
        'SPAM' => 'lost',
    ];

    /** Old history type => the ERP activity type. ERP_SYNC and ERP_TRACKING are left out. */
    private const ACTIVITY_TYPES = [
        'STATUS_CHANGED' => 'status_change',
        'NOTE_ADDED' => 'note',
        'EMAIL_SENT' => 'message',
        'QUOTATION_SENT' => 'message',
        'FILE_ATTACHED' => 'note',
        'ASSIGNED' => 'note',
        'CUSTOMER_ACCEPTED' => 'note',
    ];

    private const NOT_IMPORTED_ACTIVITIES = ['SUBMITTED', 'ERP_SYNC', 'ERP_TRACKING'];

    /** The staff app's outreach channel => the ERP activity type. */
    private const CHANNEL_TYPES = [
        'call' => 'call',
        'whatsapp' => 'message',
        'email' => 'message',
        'visit' => 'meeting',
    ];

    private const LIST_LIMIT = 40;

    public function entity(): string
    {
        return 'quote_request';
    }

    public function run(ImportContext $context): void
    {
        $items = $this->grouped($context->export->rows('QuoteItem'), 'quoteId', 'sortOrder');
        $activities = $this->grouped($context->export->rows('QuoteActivity'), 'quoteId', 'createdAt');
        $attachments = $this->grouped($context->export->rows('QuoteAttachment'), 'quoteId', 'createdAt');
        $products = collect($context->export->rows('Product'))->keyBy(fn (array $row): string => (string) ($row['id'] ?? ''));
        $target = app(AttentionQueueService::class)->responseTargetMinutes($context->company);
        $tracked = [];
        $assigned = 0;
        $waiting = 0;

        foreach ($context->export->rows('QuoteRequest') as $row) {
            $id = (string) ($row['id'] ?? '');
            $name = trim((string) ($row['name'] ?? ''));

            if ($id === '' || $name === '') {
                continue;
            }

            if ($context->known($this->entity(), $id) !== null) {
                $context->report->count($this->entity(), ImportReport::EXISTING);

                continue;
            }

            $reference = $this->text($row['reference'] ?? null, 40);

            if ($reference !== null && Lead::query()->withTrashed()->where('reference', $reference)->exists()) {
                $context->report->count($this->entity(), ImportReport::FAILED);
                $context->report->note($this->entity(), __('Request :reference was not imported: that number is already used by another request here (a test request, or one in Trash). It is not renumbered, because the customer holds this number.', ['reference' => $reference]));

                continue;
            }

            $made = ['item' => 0, 'activity' => 0, 'attachment' => 0, 'skipped' => 0, 'waiting' => 0];

            // By reference: what was made inside is counted only once the row really went in.
            $lead = $this->create($context, $id, function () use ($context, $row, $name, $reference, $items, $activities, $attachments, $products, $target, $id, &$made): Lead {
                return $this->make(
                    $context, $row, $name, $reference,
                    $items[$id] ?? [], $activities[$id] ?? [], $attachments[$id] ?? [], $products->all(), $target, $made,
                );
            });

            if ($lead === null) {
                continue;
            }

            $context->report->count('quote_item', ImportReport::CREATED, $made['item']);
            $context->report->count('quote_activity', ImportReport::CREATED, $made['activity']);
            $context->report->count('quote_activity', ImportReport::SKIPPED, $made['skipped']);
            $context->report->count('quote_attachment', ImportReport::CREATED, $made['attachment']);
            $waiting += $made['waiting'];

            if (filled($row['assignedToId'] ?? null)) {
                $assigned++;
            }

            if (filled($row['trackingNumber'] ?? null) || filled($row['erpTrackingStatus'] ?? null)) {
                $tracked[] = ($reference ?? $name).' ('.trim(($row['erpTrackingStatus'] ?? '').' '.($row['trackingNumber'] ?? '')).')';
            }
        }

        if ($waiting > 0) {
            $context->report->note($this->entity(), __(':count requests are still "new" on the old site: they are on Needs attention now, with their real age.', ['count' => $waiting]));
        }

        if ($assigned > 0) {
            $context->report->note($this->entity(), __(':count requests were assigned to a staff member on the old site; the staff are not in the export, so no one is assigned here (the history lines name them).', ['count' => $assigned]));
        }

        if ($tracked !== []) {
            $shown = array_slice($tracked, 0, self::LIST_LIMIT);
            $context->report->note($this->entity(), __('Requests that carried an ERP tracking status or number on the old site (the ERP sync fields are not imported) (:count): :list', ['count' => count($tracked), 'list' => implode('; ', $shown)]));
        }
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  list<array<string, mixed>>  $items
     * @param  list<array<string, mixed>>  $activities
     * @param  list<array<string, mixed>>  $attachments
     * @param  array<string, array<string, mixed>>  $products
     * @param  array<string, int>  $made
     */
    private function make(ImportContext $context, array $row, string $name, ?string $reference, array $items, array $activities, array $attachments, array $products, int $target, array &$made): Lead
    {
        $status = strtoupper(trim((string) ($row['status'] ?? 'NEW')));
        $spam = $status === 'SPAM';
        $lines = $this->lines($context, $row, $items, $products);
        $createdAt = $this->date($row['createdAt'] ?? null) ?? now();
        $customer = filled($row['userId'] ?? null) ? $context->known('account', (string) $row['userId']) : null;

        if (! isset(self::STATUSES[$status])) {
            $context->report->note($this->entity(), __('Request :reference has the status ":status", which is not known: imported as "new".', ['reference' => $reference ?? $name, 'status' => $status]));
        }

        $lead = new Lead([
            'name' => Str::limit($name, 255, ''),
            'phone' => Str::limit(Phone::normalize((string) ($row['phone'] ?? '')), 40, ''),
            'email' => $this->text($row['email'] ?? null, 255),
            'company_name' => $this->text($row['company'] ?? null, 255),
            'location' => $this->text($row['location'] ?? null, 255),
            'quantity_note' => $this->text($row['quantity'] ?? null, 255),
            'source' => 'website',
            'reference' => $reference,
            'status' => self::STATUSES[$status] ?? 'new',
            'interest' => $this->summary($lines),
            'note' => $this->text($row['message'] ?? null),
            'source_page' => $this->text($row['sourcePage'] ?? null, 300),
            'utm_source' => $this->text($row['utmSource'] ?? null, 120),
            'utm_medium' => $this->text($row['utmMedium'] ?? null, 120),
            'utm_campaign' => $this->text($row['utmCampaign'] ?? null, 120),
            'submitted_by_customer_id' => $customer?->record_id,
            // The staff app's outreach tracking: the follow-up reminder and the last contact.
            'next_follow_up_at' => $this->date($row['followUpAt'] ?? null),
            'last_contacted_at' => $this->date($row['lastContactAt'] ?? null),
            'last_contacted_by' => $this->text($row['lastContactBy'] ?? null, 191),
            'contact_attempts' => max(0, min(65535, (int) ($row['contactAttempts'] ?? 0))),
        ]);
        // The reminder already went out on the old site: it is not sent again here.
        if (($row['followUpNotified'] ?? false) === true && $lead->next_follow_up_at !== null) {
            $lead->follow_up_reminded_at = $lead->next_follow_up_at;
        }

        $lead->created_at = $createdAt;
        $lead->save();

        foreach ($lines as $index => $line) {
            LeadItem::query()->create($line + ['lead_id' => $lead->getKey(), 'sort_order' => $index]);
            $made['item']++;
        }

        $this->history($lead, $row, $items, $activities, $createdAt, $made);

        foreach ($attachments as $attachment) {
            $path = $context->copyPrivateFile($attachment['url'] ?? null, 'lead-attachments', $this->entity());

            if ($path === null) {
                continue;
            }

            LeadAttachment::query()->create([
                'lead_id' => $lead->getKey(),
                'filename' => Str::limit(trim((string) ($attachment['fileName'] ?? '')) ?: basename((string) $attachment['url']), 255, ''),
                'mime' => Str::limit(trim((string) ($attachment['mimeType'] ?? '')) ?: 'application/octet-stream', 120, ''),
                'size' => max(0, (int) ($attachment['sizeBytes'] ?? 0)),
                'path' => $path,
            ]);
            $made['attachment']++;
        }

        $this->attention($lead, $status, $row, $createdAt, $target, $made);

        if ($spam) {
            // Spam goes to Trash, where staff can still look at it and restore it.
            $lead->delete();
        }

        return $lead;
    }

    /**
     * What the buyer asked for, as lead items: the old item rows, or (a request from before items existed) the one
     * product it pointed to.
     *
     * @param  array<string, mixed>  $row
     * @param  list<array<string, mixed>>  $items
     * @param  array<string, array<string, mixed>>  $products
     * @return list<array{product_id: int|null, name: string, model: string|null, quantity: string|null, unit_note: string|null}>
     */
    private function lines(ImportContext $context, array $row, array $items, array $products): array
    {
        $lines = [];

        foreach ($items as $item) {
            $name = $this->text($item['nameSnapshot'] ?? null, 255);

            if ($name === null) {
                continue;
            }

            $lines[] = [
                'product_id' => $this->productId($context, $item['productId'] ?? null),
                'name' => $name,
                'model' => $this->text($item['modelSnapshot'] ?? null, 255),
                'quantity' => $this->text($item['quantity'] ?? null, 60),
                'unit_note' => $this->text($item['unitNote'] ?? null, 60),
            ];
        }

        $productId = (string) ($row['productId'] ?? '');

        if ($lines === [] && $productId !== '' && isset($products[$productId])) {
            $lines[] = [
                'product_id' => $this->productId($context, $productId),
                'name' => Str::limit((string) ($products[$productId]['name'] ?? ''), 255, ''),
                'model' => $this->text($products[$productId]['model'] ?? null, 255),
                'quantity' => $this->text($row['quantity'] ?? null, 60),
                'unit_note' => null,
            ];
        }

        return array_values(array_filter($lines, fn (array $line): bool => $line['name'] !== ''));
    }

    /** The ERP product an old product became (an earlier run or this one), or null. */
    private function productId(ImportContext $context, mixed $oldId): ?int
    {
        $known = filled($oldId) ? $context->known('product', (string) $oldId) : null;

        return $known?->record_id !== null ? (int) $known->record_id : null;
    }

    /**
     * The history: the internal note, the priced lines, and each old line of the timeline.
     *
     * @param  array<string, mixed>  $row
     * @param  list<array<string, mixed>>  $items
     * @param  list<array<string, mixed>>  $activities
     * @param  array<string, int>  $made
     */
    private function history(Lead $lead, array $row, array $items, array $activities, Carbon $createdAt, array &$made): void
    {
        $add = function (string $type, string $note, Carbon $at) use ($lead, &$made): void {
            $activity = new LeadActivity(['lead_id' => $lead->getKey(), 'type' => $type, 'note' => $note]);
            $activity->created_at = $at;
            $activity->save();
            $made['activity']++;
        };

        $internal = $this->text($row['note'] ?? null);

        if ($internal !== null) {
            $add('note', 'Internal note from the old website: '.$internal, $createdAt);
        }

        $priced = [];

        foreach ($items as $item) {
            if (filled($item['unitPriceBdt'] ?? null)) {
                $priced[] = trim(($item['nameSnapshot'] ?? '').' × '.($item['quantity'] ?? '?').' @ BDT '.number_format((int) $item['unitPriceBdt']));
            }
        }

        if ($priced !== []) {
            $add('note', 'Priced lines on the old website: '.implode('; ', $priced), $createdAt);
        }

        foreach ($activities as $activity) {
            $type = strtoupper(trim((string) ($activity['type'] ?? '')));

            if (in_array($type, self::NOT_IMPORTED_ACTIVITIES, true)) {
                $made['skipped']++;

                continue;
            }

            $message = $this->text($activity['message'] ?? null);
            $actor = $this->text($activity['actor'] ?? null);

            // The staff app's own history lines: a contact attempt (the channel is in `toValue`) and the follow-up date.
            if (in_array($type, ['CONTACT_REACHED', 'CONTACT_NO_ANSWER'], true)) {
                $channel = strtolower(trim((string) ($activity['toValue'] ?? ''))) ?: 'call';
                $add(
                    self::CHANNEL_TYPES[$channel] ?? 'call',
                    ($type === 'CONTACT_REACHED' ? 'Reached' : 'No answer').' ('.$channel.')'.($message !== null ? ': '.$message : '').($actor !== null ? ' ['.$actor.']' : ''),
                    $this->date($activity['createdAt'] ?? null) ?? $createdAt,
                );

                continue;
            }

            if (in_array($type, ['FOLLOW_UP_SET', 'FOLLOW_UP_CLEARED'], true)) {
                $add(
                    'note',
                    ($type === 'FOLLOW_UP_SET' ? 'Follow-up set for '.($this->date($activity['toValue'] ?? null)?->format('Y-m-d H:i') ?? '?') : 'Follow-up cleared').($actor !== null ? ' ['.$actor.']' : ''),
                    $this->date($activity['createdAt'] ?? null) ?? $createdAt,
                );

                continue;
            }

            $text = $type === 'STATUS_CHANGED'
                ? 'Status changed from '.($activity['fromValue'] ?: '?').' to '.($activity['toValue'] ?: '?').($message !== null ? ': '.$message : '')
                : ($message ?? Str::title(strtolower(str_replace('_', ' ', $type))));

            $add(
                self::ACTIVITY_TYPES[$type] ?? 'note',
                $text.($actor !== null ? ' ['.$actor.']' : ''),
                $this->date($activity['createdAt'] ?? null) ?? $createdAt,
            );
        }
    }

    /**
     * Needs attention, as a website request has it: a request still "new" is waiting (its due time counted from when it
     * really came in); one that was answered keeps when staff first answered, so the lead page can show it.
     *
     * @param  array<string, mixed>  $row
     * @param  array<string, int>  $made
     */
    private function attention(Lead $lead, string $status, array $row, Carbon $createdAt, int $target, array &$made): void
    {
        if ($status === 'SPAM') {
            return;
        }

        $answeredAt = $this->date($row['firstRespondedAt'] ?? null);
        $waiting = $lead->status === 'new';

        if (! $waiting && $answeredAt === null) {
            return;
        }

        AttentionItem::query()->create([
            'kind' => 'website_lead',
            'lead_id' => $lead->getKey(),
            'reason' => 'website_lead',
            'note' => Str::limit(trim(($lead->interest ?: $lead->note) ?? ''), 250, '') ?: null,
            'opened_at' => $createdAt,
            'due_at' => $target > 0 ? $createdAt->copy()->addMinutes($target) : null,
            'first_response_at' => $answeredAt === null ? null : ($answeredAt->lessThan($createdAt) ? $createdAt : $answeredAt),
            'resolved_at' => $waiting ? null : ($answeredAt ?? $createdAt),
            'outcome' => $waiting ? null : 'answered',
        ]);

        $made['waiting'] += $waiting ? 1 : 0;
    }

    /** "Name × quantity" per line, as the website's own requests have it. @param list<array<string, mixed>> $lines */
    private function summary(array $lines): ?string
    {
        if ($lines === []) {
            return null;
        }

        return collect($lines)
            ->map(fn (array $line): string => $line['quantity'] !== null ? $line['name'].' × '.$line['quantity'] : $line['name'])
            ->implode(', ');
    }

    private function date(mixed $value): ?Carbon
    {
        return filled($value) ? Carbon::parse((string) $value) : null;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array<string, list<array<string, mixed>>>
     */
    private function grouped(array $rows, string $key, string $order): array
    {
        // Numbers compare as numbers (sort order), everything else as text (ISO dates).
        usort($rows, function (array $a, array $b) use ($order): int {
            $left = $a[$order] ?? '';
            $right = $b[$order] ?? '';

            return is_numeric($left) && is_numeric($right) ? $left <=> $right : strcmp((string) $left, (string) $right);
        });

        $grouped = [];

        foreach ($rows as $row) {
            $grouped[(string) ($row[$key] ?? '')][] = $row;
        }

        return $grouped;
    }
}
