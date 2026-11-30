<?php

namespace App\Services\NoorImport\Importers;

use App\Models\Customer;
use App\Services\CustomerAccountService;
use App\Services\NoorImport\ImportContext;
use App\Services\NoorImport\Importer;
use App\Services\NoorImport\ImportReport;
use App\Support\StorefrontApi\Phone;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * The website's customer accounts become ERP customers who can sign in with their old password (the export carries the
 * password hashes only when it was made with --with-accounts).
 *
 * - The ERP's rule stays: a phone number is required. An account with only an e-mail address is NOT imported and is
 *   listed, so the owner can decide; the person registers again with a phone. Their old requests still come in.
 * - A phone that already belongs to a customer here (a CRM record, a past buyer, a customer in Trash) is NOT taken over:
 *   the old site never proved the phone, and adopting the record would show that customer's orders to whoever typed
 *   the number. That person signs in on the new site with a code sent to the phone.
 * - The old hashes are bcrypt written `$2a$` or `$2b$`; PHP and Laravel only accept `$2y$` for the same algorithm, so
 *   the prefix is rewritten (the hash itself is unchanged, so the old password still works). A hash that is not
 *   bcrypt is not imported.
 * - The website's `role` "admin" is never a customer and is skipped.
 */
class AccountImporter extends Importer
{
    /** The most names a note lists; the rest are only counted. */
    private const LIST_LIMIT = 40;

    public function entity(): string
    {
        return 'account';
    }

    public function run(ImportContext $context): void
    {
        if (! $context->export->hasTable('User')) {
            $context->report->note($this->entity(), __('The export holds no customer accounts (it was made without --with-accounts), so no one is moved: customers register again on the new site.'));

            return;
        }

        $accounts = app(CustomerAccountService::class);
        $without = ['phone' => [], 'password' => [], 'phone_taken' => [], 'email_taken' => []];

        foreach ($context->export->rows('User') as $row) {
            $id = (string) ($row['id'] ?? '');
            $email = trim((string) ($row['email'] ?? ''));

            if ($id === '' || $email === '') {
                continue;
            }

            if (($row['role'] ?? 'user') === 'admin') {
                $context->report->count($this->entity(), ImportReport::SKIPPED);

                continue;
            }

            if ($context->known($this->entity(), $id) !== null) {
                $context->report->count($this->entity(), ImportReport::EXISTING);

                continue;
            }

            $name = trim((string) ($row['name'] ?? '')) ?: $email;
            $who = $name.' <'.$email.'>';
            $phone = Phone::normalize((string) ($row['phone'] ?? ''));
            $hash = self::laravelHash((string) ($row['passwordHash'] ?? ''));

            if ($phone === '') {
                $without['phone'][] = $who;
            } elseif ($hash === null) {
                $without['password'][] = $who;
            } elseif ($accounts->findByPhone($phone) !== null || Customer::query()->withTrashed()->where('phone', $phone)->exists()) {
                $without['phone_taken'][] = $name.' ('.$phone.')';
            } elseif (Customer::query()->withTrashed()->whereRaw('LOWER(email) = ?', [mb_strtolower($email)])->exists()) {
                $without['email_taken'][] = $who;
            } else {
                $this->create($context, $id, fn (): Customer => $this->make($accounts, $row, $name, $email, $phone, $hash));

                continue;
            }

            $context->report->count($this->entity(), ImportReport::SKIPPED);
        }

        $this->listed($context, $without['phone'], __('Accounts with only an e-mail address are not imported (the ERP needs a phone number): the person registers again with a phone.'));
        $this->listed($context, $without['password'], __('Accounts whose password is not a bcrypt hash are not imported: the person registers again.'));
        $this->listed($context, $without['phone_taken'], __('Accounts whose phone already belongs to a customer here are not imported (the old site never proved the phone): the person signs in with a code sent to the phone.'));
        $this->listed($context, $without['email_taken'], __('Accounts whose e-mail address already belongs to a customer here are not imported.'));
    }

    /**
     * The old bcrypt hash in the spelling Laravel accepts, or null when it is not a bcrypt hash.
     *
     * @return string|null `$2y$<cost>$<salt and hash>`
     */
    public static function laravelHash(string $hash): ?string
    {
        if (preg_match('/^\$2[aby]\$(0[4-9]|[12][0-9]|3[01])\$([A-Za-z0-9.\/]{53})$/', trim($hash), $parts) !== 1) {
            return null;
        }

        return '$2y$'.$parts[1].'$'.$parts[2];
    }

    /** @param array<string, mixed> $row */
    private function make(CustomerAccountService $accounts, array $row, string $name, string $email, string $phone, string $hash): Customer
    {
        $customer = $accounts->register([
            'name' => Str::limit($name, 255, ''),
            'phone' => $phone,
            'email' => $email,
            // The old account knew the district only; it is what the ERP's one address field can hold.
            'address' => $this->text($row['district'] ?? null, 1000),
            'password_hash' => $hash,
        ]);

        $company = $this->text($row['companyName'] ?? null, 255);

        if ($company !== null) {
            $customer->business_name = $company;
        }

        // A customer keeps the day the account was opened.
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
