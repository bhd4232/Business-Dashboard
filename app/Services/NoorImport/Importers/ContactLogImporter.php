<?php

namespace App\Services\NoorImport\Importers;

use App\Models\FormLead;
use App\Models\LeadActivity;
use App\Services\NoorImport\Concerns\ReadsOldRows;
use App\Services\NoorImport\ImportContext;
use App\Services\NoorImport\Importer;
use App\Services\NoorImport\ImportReport;
use App\Services\NoorImport\StaffMap;
use Illuminate\Support\Str;

/**
 * The staff app's contact log (`ContactLog`: each call, WhatsApp, SMS or e-mail staff started) (step 1b import). Runs
 * after `quote_request` and `form_lead`.
 *
 * - On a quotation request: a line in the lead's activities, of the channel's type, with its old date and staff member.
 * - On an unfinished form: a line added to the form's note (the form has no history of its own).
 * - On an e-mail conversation, a customer account or an affiliate: left out and counted. The e-mails themselves come in
 *   with `email_thread`; affiliates stay on the website (owner question open).
 */
class ContactLogImporter extends Importer
{
    use ReadsOldRows;

    private const CHANNELS = [
        'CALL' => 'call',
        'WHATSAPP' => 'whatsapp',
        'EMAIL' => 'email',
        'SMS' => 'message',
    ];

    public function entity(): string
    {
        return 'contact_log';
    }

    public function run(ImportContext $context): void
    {
        $staff = new StaffMap($context);
        $other = 0;

        foreach ($context->export->rows('ContactLog') as $row) {
            $id = (string) ($row['id'] ?? '');
            $target = strtoupper(trim((string) ($row['targetType'] ?? '')));

            if ($id === '') {
                continue;
            }

            if ($context->known($this->entity(), $id) !== null) {
                $context->report->count($this->entity(), ImportReport::EXISTING);

                continue;
            }

            $leadId = $target === 'QUOTE' ? $this->knownId($context, 'quote_request', $row['targetId'] ?? null) : null;
            $formLeadId = $target === 'FORM_LEAD' ? $this->knownId($context, 'form_lead', $row['targetId'] ?? null) : null;

            if ($leadId === null && $formLeadId === null) {
                $context->report->count($this->entity(), ImportReport::SKIPPED);
                $other++;

                continue;
            }

            $this->create($context, $id, function () use ($row, $staff, $leadId, $formLeadId) {
                $channel = strtoupper(trim((string) ($row['channel'] ?? '')));
                $userId = $staff->userId($row['actor'] ?? null);
                $at = $this->date($row['createdAt'] ?? null) ?? now();
                $text = $this->line($row, $channel, $userId === null ? $staff->label($row['actor'] ?? null) : null);

                if ($leadId !== null) {
                    $activity = new LeadActivity([
                        'lead_id' => $leadId,
                        'user_id' => $userId,
                        'type' => self::CHANNELS[$channel] ?? 'note',
                        'note' => $text,
                    ]);
                    $activity->created_at = $at;
                    $activity->updated_at = $at;
                    $activity->save();

                    return $activity;
                }

                $formLead = FormLead::query()->withTrashed()->findOrFail($formLeadId);
                $line = $at->format('Y-m-d H:i').' '.$text;
                $formLead->forceFill(['note' => trim(($formLead->note ?? '')."\n".$line)])->saveQuietly();

                return $formLead;
            });
        }

        if ($other > 0) {
            $context->report->note($this->entity(), __(':count contact log lines were about an e-mail conversation, a customer account, an affiliate or a request that is not here, and were left out.', ['count' => $other]));
        }

        $staff->noteMissing($this->entity());
    }

    /** "Call to 017…: subject (failed: reason) [staff]" @param array<string, mixed> $row */
    private function line(array $row, string $channel, ?string $actor): string
    {
        $status = strtoupper(trim((string) ($row['status'] ?? '')));
        $text = Str::title(strtolower($channel ?: 'contact')).' to '.trim((string) ($row['to'] ?? '?'));
        $subject = $this->text($row['subject'] ?? null, 200);

        if ($subject !== null) {
            $text .= ': '.$subject;
        }

        if ($status === 'FAILED') {
            $text .= ' (failed'.(filled($row['error'] ?? null) ? ': '.Str::limit(trim((string) $row['error']), 200) : '').')';
        } elseif ($status === 'OPENED_APP') {
            $text .= ' (opened in the app)';
        }

        return 'Old website: '.$text.($actor !== null ? ' ['.$actor.']' : '');
    }
}
