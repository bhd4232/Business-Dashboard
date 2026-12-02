<?php

namespace App\Services\NoorImport\Importers;

use App\Models\Lead;
use App\Models\LeadActivity;
use App\Services\NoorImport\ImportContext;
use App\Services\NoorImport\Importer;
use App\Services\NoorImport\ImportReport;
use Illuminate\Support\Str;

/**
 * The website staff app's contact log: every time staff e-mailed, called or opened WhatsApp for a person (Noor Solar
 * move, website main of 2026-12-01). A line about a quotation request becomes a line in that lead's history, with its
 * own date, the channel, who was written to and who did it.
 *
 *  - an e-mail that was SENT is not copied: the request's own history already has its "e-mail sent" line (the old site
 *    wrote both) and a second one would count it twice;
 *  - a line about something the ERP has no history for (a customer account, an affiliate, an e-mail thread) is counted
 *    and listed, not imported; a line about an unfinished form follows the form (see FormCaptureImporter);
 *  - a request that was not imported (so it has no lead here) takes its lines with it.
 */
class ContactLogImporter extends Importer
{
    /** Old channel => the ERP activity type. */
    private const TYPES = [
        'CALL' => 'call',
        'WHATSAPP' => 'message',
        'SMS' => 'message',
        'EMAIL' => 'message',
    ];

    public function entity(): string
    {
        return 'contact_log';
    }

    public function run(ImportContext $context): void
    {
        $others = 0;

        foreach ($context->export->rows('ContactLog') as $row) {
            $id = (string) ($row['id'] ?? '');

            if ($id === '') {
                continue;
            }

            if ($context->known($this->entity(), $id) !== null) {
                $context->report->count($this->entity(), ImportReport::EXISTING);

                continue;
            }

            $target = strtoupper(trim((string) ($row['targetType'] ?? '')));
            $channel = strtoupper(trim((string) ($row['channel'] ?? '')));
            $status = strtoupper(trim((string) ($row['status'] ?? '')));

            if ($target !== 'QUOTE') {
                $others++;
                $context->report->count($this->entity(), ImportReport::SKIPPED);

                continue;
            }

            if ($channel === 'EMAIL' && $status === 'SENT') {
                $context->report->count($this->entity(), ImportReport::SKIPPED);

                continue;
            }

            $lead = $this->lead($context, (string) ($row['targetId'] ?? ''));

            if ($lead === null) {
                $context->report->count($this->entity(), ImportReport::SKIPPED);

                continue;
            }

            $this->create($context, $id, function () use ($lead, $row, $channel, $status): LeadActivity {
                $at = $this->dateOf($row['createdAt'] ?? null) ?? now();
                $activity = new LeadActivity([
                    'lead_id' => $lead->getKey(),
                    'type' => self::TYPES[$channel] ?? 'message',
                    'note' => $this->note($row, $channel, $status),
                ]);
                $activity->created_at = $at;
                $activity->save();

                return $activity;
            });
        }

        if ($others > 0) {
            $context->report->note($this->entity(), __(':count contact log lines were not imported: they are about customer accounts, affiliates, e-mail threads or unfinished forms, which have no history here.', ['count' => $others]));
        }
    }

    private function lead(ImportContext $context, string $quoteId): ?Lead
    {
        $known = $quoteId !== '' ? $context->known('quote_request', $quoteId) : null;

        return $known !== null ? Lead::query()->withTrashed()->find($known->record_id) : null;
    }

    /** @param array<string, mixed> $row */
    private function note(array $row, string $channel, string $status): string
    {
        $label = ['CALL' => 'Call', 'WHATSAPP' => 'WhatsApp', 'SMS' => 'SMS', 'EMAIL' => 'E-mail'][$channel] ?? Str::title(strtolower($channel));
        $to = $this->text($row['to'] ?? null, 190);
        $subject = $this->text($row['subject'] ?? null, 190);
        $actor = $this->text($row['actor'] ?? null, 120);
        $state = match ($status) {
            'OPENED_APP' => 'opened on the staff app',
            'FAILED' => 'failed'.($this->text($row['error'] ?? null, 200) !== null ? ': '.$this->text($row['error'], 200) : ''),
            default => strtolower(str_replace('_', ' ', $status)),
        };

        return trim($label.($to !== null ? ' to '.$to : '').($subject !== null ? ' — '.$subject : '').($state !== '' ? ' ('.$state.')' : '').($actor !== null ? ' ['.$actor.']' : ''));
    }
}
