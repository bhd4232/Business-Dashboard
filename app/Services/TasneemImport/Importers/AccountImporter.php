<?php

namespace App\Services\TasneemImport\Importers;

use App\Models\Customer;
use App\Services\CustomerAccountService;
use App\Services\NoorImport\ImportContext;
use App\Services\NoorImport\Importers\AccountImporter as NoorAccountImporter;
use App\Services\NoorImport\ImportReport;
use App\Services\TasneemImport\TasneemImporter;
use App\Support\StorefrontApi\Phone;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * The website's customer accounts become ERP storefront customers who sign in with their old password — only when the
 * command is run with --with-accounts AND the export was made with --with-accounts (it then carries the hashes).
 *
 * The website's accounts are e-mail accounts that staff approve; the ERP's are tied to the phone and have no approval
 * step. Which way the new site works is an open owner question (tasneem-mapping.md, question 1), so nothing that
 * depends on the answer is imported:
 *
 * - only an account the website had **approved and whose e-mail was verified** (it could sign in there) is imported;
 *   pending, rejected and unverified accounts are listed, not imported;
 * - the ERP's rule stays: a phone number is required. An account with only an e-mail address is listed, not imported;
 * - as in the Noor Solar import, a phone or e-mail that already belongs to a customer here is not taken over, and a
 *   password that is not a bcrypt hash is not imported.
 */
class AccountImporter extends TasneemImporter
{
    private const LIST_LIMIT = 40;

    /** Set by the import service when the command was given --with-accounts. */
    public bool $enabled = false;

    public function entity(): string
    {
        return 'account';
    }

    public function run(ImportContext $context): void
    {
        $rows = $context->export->rows('Customer');

        if ($rows === []) {
            return;
        }

        if (! $this->enabled) {
            $context->report->count($this->entity(), ImportReport::SKIPPED, count($rows));
            $context->report->note($this->entity(), __('Customer accounts are moved only with --with-accounts; :count accounts were left out.', ['count' => count($rows)]));

            return;
        }

        if (! $context->export->withAccounts()) {
            $context->report->count($this->entity(), ImportReport::SKIPPED, count($rows));
            $context->report->note($this->entity(), __('The export holds no customer accounts (it was made without --with-accounts), so no one is moved: customers register again on the new site.'));

            return;
        }

        $accounts = app(CustomerAccountService::class);
        $without = ['approval' => [], 'phone' => [], 'password' => [], 'phone_taken' => [], 'email_taken' => []];
        $notes = 0;

        foreach ($rows as $row) {
            $id = (string) ($row['id'] ?? '');
            $email = trim((string) ($row['email'] ?? ''));

            if ($id === '' || $email === '') {
                continue;
            }

            if ($context->known($this->entity(), $id) !== null) {
                $context->report->count($this->entity(), ImportReport::EXISTING);

                continue;
            }

            $name = trim((string) ($row['name'] ?? '')) ?: $email;
            $who = $name.' <'.$email.'>';
            $phone = Phone::normalize((string) ($row['phone'] ?? ''));
            $hash = NoorAccountImporter::laravelHash((string) ($row['passwordHash'] ?? ''));
            $approved = ($row['status'] ?? '') === 'approved' && ($row['isApproved'] ?? false) === true && ($row['email_verified'] ?? false) === true;

            if (! $approved) {
                $without['approval'][] = $who.' ('.($row['status'] ?? '?').(($row['email_verified'] ?? false) ? '' : ', e-mail not verified').')';
            } elseif ($phone === '') {
                $without['phone'][] = $who;
            } elseif ($hash === null) {
                $without['password'][] = $who;
            } elseif ($accounts->findByPhone($phone) !== null || Customer::query()->withTrashed()->where('phone', $phone)->exists()) {
                $without['phone_taken'][] = $name.' ('.$phone.')';
            } elseif (Customer::query()->withTrashed()->whereRaw('LOWER(email) = ?', [mb_strtolower($email)])->exists()) {
                $without['email_taken'][] = $who;
            } else {
                $notes += filled($row['notes'] ?? null) ? 1 : 0;
                $this->create($context, $id, fn (): Customer => $this->make($accounts, $row, $name, $email, $phone, $hash));

                continue;
            }

            $context->report->count($this->entity(), ImportReport::SKIPPED);
        }

        $this->listed($context, $without['approval'], __('Accounts the old site had not approved, or whose e-mail was not verified, are not imported until the owner decides how accounts work on the new site (owner question 1).'));
        $this->listed($context, $without['phone'], __('Accounts with only an e-mail address are not imported (the ERP needs a phone number): the person registers again with a phone.'));
        $this->listed($context, $without['password'], __('Accounts whose password is not a bcrypt hash are not imported: the person registers again.'));
        $this->listed($context, $without['phone_taken'], __('Accounts whose phone already belongs to a customer here are not imported (the old site never proved the phone): the person signs in with a code sent to the phone.'));
        $this->listed($context, $without['email_taken'], __('Accounts whose e-mail address already belongs to a customer here are not imported.'));

        if ($notes > 0) {
            $context->report->note($this->entity(), __(':count imported accounts had staff notes on the old site; the ERP customer has no such field, so they were not copied.', ['count' => $notes]));
        }
    }

    /** @param array<string, mixed> $row */
    private function make(CustomerAccountService $accounts, array $row, string $name, string $email, string $phone, string $hash): Customer
    {
        $address = implode(', ', array_filter([$this->text($row['address'] ?? null), $this->text($row['district'] ?? null)]));

        $customer = $accounts->register([
            'name' => Str::limit($name, 255, ''),
            'phone' => $phone,
            'email' => $email,
            'address' => $address === '' ? null : Str::limit($address, 1000, ''),
            'password_hash' => $hash,
        ]);

        if (($company = $this->text($row['company'] ?? null, 255)) !== null) {
            $customer->business_name = $company;
        }

        if (filled($row['createdAt'] ?? null)) {
            $customer->created_at = Carbon::parse((string) $row['createdAt']);
        }

        $customer->save();

        return $customer;
    }

    /** @param list<string> $names */
    private function listed(ImportContext $context, array $names, string $message): void
    {
        if ($names === []) {
            return;
        }

        $shown = array_slice($names, 0, self::LIST_LIMIT);
        $more = count($names) - count($shown);

        $context->report->note($this->entity(), $message.' ('.count($names).'): '.implode('; ', $shown).($more > 0 ? '; '.__('and :count more', ['count' => $more]) : ''));
    }
}
