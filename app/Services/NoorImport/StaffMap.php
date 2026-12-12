<?php

namespace App\Services\NoorImport;

use App\Models\User;

/**
 * Finds the ERP user behind a staff name of the old website (step 1b import). The website wrote its staff as an
 * `AdminUser` id (sheet owners) or as their e-mail (`actor`, `contactedBy`, `sentBy`, `createdBy`). The export carries
 * the staff accounts WITHOUT passwords, so a staff member is found here only through an ERP user of this company with
 * the same e-mail. No user is ever created: someone without an ERP account stays a name in the text, and the importers
 * list them once.
 */
final class StaffMap
{
    /** @var array<string, string> AdminUser id => e-mail (lower case) */
    private array $emails = [];

    /** @var array<string, int|null> e-mail => ERP user id */
    private array $users = [];

    /** @var array<string, true> */
    private array $missing = [];

    public function __construct(private readonly ImportContext $context)
    {
        foreach ($context->export->rows('AdminUser') as $row) {
            $id = trim((string) ($row['id'] ?? ''));
            $email = mb_strtolower(trim((string) ($row['email'] ?? '')));

            if ($id !== '' && $email !== '') {
                $this->emails[$id] = $email;
            }
        }
    }

    /** The ERP user id for an AdminUser id or an e-mail, or null. */
    public function userId(mixed $staff): ?int
    {
        $key = trim((string) $staff);

        if ($key === '') {
            return null;
        }

        $email = $this->emails[$key] ?? mb_strtolower($key);

        if (! str_contains($email, '@')) {
            return null;
        }

        if (! array_key_exists($email, $this->users)) {
            $this->users[$email] = User::query()
                ->whereRaw('LOWER(email) = ?', [$email])
                ->whereHas('companies', fn ($query) => $query->whereKey($this->context->company->getKey()))
                ->value('id');
        }

        if ($this->users[$email] === null) {
            $this->missing[$email] = true;
        }

        return $this->users[$email];
    }

    /** The staff e-mail an AdminUser id or e-mail stands for (to keep it in a text when no user is found). */
    public function label(mixed $staff): ?string
    {
        $key = trim((string) $staff);

        return $key === '' ? null : ($this->emails[$key] ?? $key);
    }

    /** The e-mails asked for that have no ERP user in this company. @return list<string> */
    public function missing(): array
    {
        return array_keys($this->missing);
    }

    /** One note listing the staff that have no ERP account, if any. */
    public function noteMissing(string $entity): void
    {
        if ($this->missing() !== []) {
            $this->context->report->note($entity, __('These staff of the old website have no ERP user in this company, so their name is kept in the text instead: :list', ['list' => implode(', ', $this->missing())]));
        }
    }
}
