<?php

namespace App\Services\Email\Inbox;

use App\Models\Customer;
use App\Models\FormLead;
use App\Models\Lead;

/**
 * Finds the customer, the lead and the unfinished website form a mail belongs to, in the company's own records.
 * Nothing is created: an unknown sender is just an address. Records in Trash are never matched.
 *
 * The lead (Noor Solar move, step 1b part 2, the website's matching order): first the quotation reference in the subject
 * ("Re: Your quotation Q-2026-000123"), then the newest lead with the sender's address. An unfinished form is only
 * matched when no lead was: the newest one with the sender's address. The customer is the newest with the address.
 */
class EmailContactMatcher
{
    public const REFERENCE_PATTERN = '/\bQ-\d{4}-\d{6}\b/';

    /** @return array{customer_id: ?int, lead_id: ?int, form_lead_id: ?int} */
    public function match(int $companyId, string $email, ?string $subject = null): array
    {
        $email = mb_strtolower(trim($email));
        $lead = $this->leadByReference($companyId, (string) $subject);

        if ($email === '') {
            return ['customer_id' => null, 'lead_id' => $lead, 'form_lead_id' => null];
        }

        $customer = Customer::withoutGlobalScopes()
            ->withoutTrashed()
            ->where('company_id', $companyId)
            ->whereRaw('lower(email) = ?', [$email])
            ->orderByDesc('id')
            ->value('id');

        $lead ??= Lead::withoutGlobalScopes()
            ->withoutTrashed()
            ->where('company_id', $companyId)
            ->whereRaw('lower(email) = ?', [$email])
            ->orderByDesc('id')
            ->value('id');

        $formLead = $lead !== null ? null : FormLead::withoutGlobalScopes()
            ->withoutTrashed()
            ->where('company_id', $companyId)
            ->whereRaw('lower(email) = ?', [$email])
            ->orderByDesc('id')
            ->value('id');

        return [
            'customer_id' => $customer === null ? null : (int) $customer,
            'lead_id' => $lead === null ? null : (int) $lead,
            'form_lead_id' => $formLead === null ? null : (int) $formLead,
        ];
    }

    /** The lead whose "Q-YYYY-NNNNNN" reference is in the subject, or null. */
    public function leadByReference(int $companyId, string $subject): ?int
    {
        if (! preg_match(self::REFERENCE_PATTERN, $subject, $found)) {
            return null;
        }

        $id = Lead::withoutGlobalScopes()
            ->withoutTrashed()
            ->where('company_id', $companyId)
            ->where('reference', $found[0])
            ->value('id');

        return $id === null ? null : (int) $id;
    }
}
