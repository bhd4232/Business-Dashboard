<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Models\Customer;
use App\Services\CompanyContext;
use App\Support\LocalTime;
use App\Support\StorxShift;
use Illuminate\Console\Command;

/**
 * Moves the approved resellers of one company to StorX (owner 2026-12-30): each gets the StorX address made from the
 * address they share today, when it is valid and free. Shows what it would do unless --apply is given, and can be
 * run again: a reseller who already has a StorX address is never changed. --rollback clears the addresses this
 * command gave (and only those); the old portal and the old stores are not touched either way.
 */
class ShiftResellersToStorx extends Command
{
    protected $signature = 'storx:shift-resellers
        {--company= : Company id or domain (required)}
        {--apply : Write the changes; without it nothing is changed}
        {--rollback : Clear the StorX addresses this command gave}
        {--csv= : Also write every row to this CSV file, for the owner}';

    protected $description = 'Give the approved resellers of a company their StorX address from their old store address (dry run unless --apply).';

    private const LABELS = [
        StorxShift::CLEAN => 'moves',
        StorxShift::ALREADY => 'already on StorX',
        StorxShift::SWITCHED_OFF => 'login switched off',
        StorxShift::NO_ADDRESS => 'no old address',
        StorxShift::INVALID => 'old address not valid on StorX',
        StorxShift::RESERVED => 'old address reserved on StorX',
        StorxShift::TAKEN => 'address taken by another store',
        StorxShift::DUPLICATE => 'same address as another reseller',
    ];

    public function handle(CompanyContext $context): int
    {
        $company = $this->company();

        if (! $company) {
            $this->error('Give the company with --company=<id or domain>.');

            return self::FAILURE;
        }

        $context->set($company);

        try {
            return $this->option('rollback') ? $this->rollback($company) : $this->shift($company);
        } finally {
            $context->clear();
        }
    }

    private function shift(Company $company): int
    {
        $apply = (bool) $this->option('apply');
        $rows = StorxShift::plan($company);

        if ($apply) {
            foreach ($rows as $i => $row) {
                if ($row['status'] === StorxShift::CLEAN) {
                    $rows[$i]['status'] = StorxShift::give($row['reseller'], (string) $row['label']);
                }
            }
        }

        $this->line(sprintf('%s: %s (company %d)', $apply ? 'APPLIED' : 'DRY RUN, nothing changed', $company->name, $company->getKey()));

        $counts = array_count_values(array_column($rows, 'status'));
        $this->table(['Result', 'Resellers'], [
            ['approved resellers', count($rows)],
            ...array_map(fn (string $status, string $label): array => [$label, $counts[$status] ?? 0], array_keys(self::LABELS), self::LABELS),
        ]);

        $moving = array_values(array_filter($rows, fn (array $row): bool => $row['status'] === StorxShift::CLEAN));
        $this->signInTable($moving);

        $problems = array_values(array_filter($rows, fn (array $row): bool => ! in_array($row['status'], [StorxShift::CLEAN, StorxShift::ALREADY], true)));

        if ($problems !== []) {
            $this->warn(count($problems).' reseller(s) for the owner to decide; nothing was changed for them. Each can still choose an address on their first StorX sign-in:');
            $this->table(['Id', 'Store', 'Phone', 'Old address', 'Why not', 'Free suggestion'], array_map(fn (array $row): array => [
                $row['reseller']->getKey(),
                $row['reseller']->resellerStoreName(),
                $row['reseller']->phone,
                $row['label'] ? $row['label'].' ('.$row['source'].')' : '-',
                self::LABELS[$row['status']],
                $row['suggestion'] ?? '-',
            ], $problems));
        }

        $this->writeCsv($company, $rows);

        if (! $apply && $moving !== []) {
            $this->info('Run again with --apply to give '.count($moving).' reseller(s) their StorX address.');
        }

        return self::SUCCESS;
    }

    private function rollback(Company $company): int
    {
        $apply = (bool) $this->option('apply');
        $rows = StorxShift::shifted($company);
        $undone = 0;

        $this->table(['Id', 'Store', 'StorX address', 'Moved on'], array_map(fn (Customer $reseller): array => [
            $reseller->getKey(), $reseller->resellerStoreName(), $reseller->storx_label, LocalTime::dateTime($reseller->storx_shifted_at),
        ], $rows));

        if ($apply) {
            foreach ($rows as $reseller) {
                $undone += StorxShift::undo($reseller) ? 1 : 0;
            }

            $this->info($undone.' reseller(s) taken off StorX. Their old store and portal work as before.');
        } else {
            $this->line('DRY RUN, nothing changed: '.count($rows).' reseller(s) would be taken off StorX. Run again with --rollback --apply.');
        }

        return self::SUCCESS;
    }

    /**
     * Whether the moved resellers can sign in to StorX with their old password: StorX checks the same password, so
     * only a reseller without one (made by staff, never set) or without a phone needs help first.
     *
     * @param  list<array{reseller: Customer}>  $rows
     */
    private function signInTable(array $rows): void
    {
        $noPassword = array_filter($rows, fn (array $row): bool => blank($row['reseller']->getRawOriginal('password')));
        $noPhone = array_filter($rows, fn (array $row): bool => blank($row['reseller']->phone));

        $this->table(['Sign-in of the resellers who move', 'Resellers'], [
            ['sign in with their old password', count($rows) - count($noPassword)],
            ['no password yet: staff sets one (Resellers > Set a new password)', count($noPassword)],
            ['no phone: cannot get an SMS code', count($noPhone)],
        ]);
    }

    /** @param  list<array{reseller: Customer, status: string, label: ?string, source: ?string, suggestion: ?string}>  $rows */
    private function writeCsv(Company $company, array $rows): void
    {
        $path = $this->option('csv');

        if (blank($path)) {
            return;
        }

        $file = fopen((string) $path, 'w');

        if ($file === false) {
            $this->error('Cannot write '.$path);

            return;
        }

        fputcsv($file, ['id', 'store', 'phone', 'old_address', 'source', 'result', 'storx_address', 'suggestion', 'has_password']);

        foreach ($rows as $row) {
            $reseller = $row['reseller'];
            fputcsv($file, [
                $reseller->getKey(),
                $reseller->resellerStoreName(),
                $reseller->phone,
                $row['source'] ? $row['label'] : null,
                $row['source'],
                self::LABELS[$row['status']],
                in_array($row['status'], [StorxShift::CLEAN, StorxShift::ALREADY], true) ? $row['label'] : null,
                $row['suggestion'],
                filled($reseller->getRawOriginal('password')) ? 'yes' : 'no',
            ]);
        }

        fclose($file);
        $this->line('Written: '.$path);
    }

    private function company(): ?Company
    {
        $given = trim((string) $this->option('company'));

        if ($given === '') {
            return null;
        }

        return Company::withoutGlobalScopes()
            ->when(ctype_digit($given), fn ($query) => $query->whereKey((int) $given), fn ($query) => $query->where('domain', Company::normalizeDomain($given)))
            ->first();
    }
}
