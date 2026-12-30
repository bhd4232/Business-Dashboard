<?php

namespace App\Services\Investment;

use App\Ims\Sheets\GoogleSheetsClient;
use App\Models\Investment;
use App\Models\Investor;
use App\Models\InvestorBankAccount;
use App\Models\InvestorGroup;
use App\Models\InvestorGroupMember;
use App\Models\InvestorSheetRow;
use App\Models\InvestorSheetSync;
use App\Models\User;
use App\Services\AuditLogService;
use App\Services\InvestorBankAccountService;
use App\Support\InvestorIdentity;
use Closure;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Google Sheet sync for investors (owner decisions 2026-12-30). The
 * company's investor sheet is the place where investors are written down:
 *
 * - a new row makes the investor at once (no review step), with the bank
 *   account as an approved payment account and, when the row names a group
 *   and an amount, the group deposit (voucher and all, through the same
 *   InvestorGroupService::addMember the group page uses);
 * - a corrected row corrects the investor in the ERP (name, phone, NID,
 *   address, nominee, bank account …). A row is applied again only when it
 *   changed in the sheet, so a correction made in the ERP is not overwritten
 *   by an unchanged row. An empty cell never clears what the ERP has;
 * - money that is already booked is never changed from the sheet: a deposit
 *   whose amount differs from the ERP's, or new money for a group that is
 *   already running, is listed as "needs attention" for a person to fix in
 *   the ERP (vouchers, settled profit and payouts depend on it).
 *
 * The ERP never writes to the sheet and never deletes an investor because a
 * row is gone.
 */
class InvestorSheetSyncService
{
    /** Investor fields the sheet may set or correct. */
    private const INVESTOR_FIELDS = ['name', 'display_name', 'guardian_name', 'date_of_birth', 'phone', 'email', 'address', 'nid_number', 'stamp_number', 'cheque_number', 'nominee_name', 'nominee_nid_or_passport', 'nominee_phone', 'nominee_relation', 'nominee_address'];

    /** @var (Closure(string): GoogleSheetsClient)|null */
    private ?Closure $clientFactory = null;

    public function __construct(
        private InvestorImportService $importer,
        private InvestorGroupService $groups,
        private InvestorBankAccountService $banks,
        private AuditLogService $audit,
    ) {}

    /** Tests swap the Google client; production makes one from the saved key. */
    public function useClient(Closure $factory): void
    {
        $this->clientFactory = $factory;
    }

    public function client(InvestorSheetSync $sync): GoogleSheetsClient
    {
        return $this->clientFactory
            ? ($this->clientFactory)((string) $sync->service_account_json)
            : new GoogleSheetsClient((string) $sync->service_account_json);
    }

    /** @return list<string> the tabs of the sheet, to check the connection */
    public function testConnection(InvestorSheetSync $sync): array
    {
        if (! $sync->isReady()) {
            throw ValidationException::withMessages(['spreadsheet' => __('Add the sheet link and the service account key first.')]);
        }

        return $this->client($sync)->tabs((string) $sync->spreadsheet_id);
    }

    /**
     * Reads the sheet and applies it.
     *
     * @return array{created: int, updated: int, deposits: int, unchanged: int, issues: int, rows: int}
     */
    public function run(InvestorSheetSync $sync, ?User $by = null): array
    {
        // The person who set the sync up, while they can still work (not in Trash, not switched off).
        $by ??= $sync->runAs?->is_active ? $sync->runAs : null;
        $previousUser = Auth::user();

        if ($by !== null) {
            Auth::setUser($by);
        }

        try {
            $summary = $this->read($sync, $by);
            $sync->forceFill([
                'last_synced_at' => now(),
                'last_status' => $summary['issues'] > 0 ? InvestorSheetSync::STATUS_ISSUES : InvestorSheetSync::STATUS_OK,
                'last_summary' => $summary,
                'last_error' => null,
            ])->save();

            return $summary;
        } catch (Throwable $exception) {
            $sync->forceFill([
                'last_synced_at' => now(),
                'last_status' => InvestorSheetSync::STATUS_FAILED,
                'last_error' => Str::limit($exception instanceof ValidationException ? (string) Arr::first(Arr::flatten($exception->errors())) : $exception->getMessage(), 1000),
            ])->save();

            throw $exception;
        } finally {
            if ($previousUser !== null) {
                Auth::setUser($previousUser);
            } elseif ($by !== null) {
                Auth::forgetUser();
            }
        }
    }

    /** @return array{created: int, updated: int, deposits: int, unchanged: int, issues: int, rows: int} */
    private function read(InvestorSheetSync $sync, ?User $by): array
    {
        if (! $sync->isReady()) {
            throw ValidationException::withMessages(['spreadsheet' => __('Add the sheet link and the service account key first.')]);
        }

        $client = $this->client($sync);
        $configured = collect((array) $sync->tabs)->filter(fn ($tab): bool => filled($tab['tab'] ?? null))->values();
        $tabNames = $configured->isNotEmpty() ? $configured->pluck('tab')->map(fn ($tab): string => trim((string) $tab))->all() : $client->tabs((string) $sync->spreadsheet_id);
        $tabGroups = $configured->mapWithKeys(fn (array $tab): array => [trim((string) $tab['tab']) => filled($tab['group_id'] ?? null) ? (int) $tab['group_id'] : null])->all();
        $sheet = $client->rows((string) $sync->spreadsheet_id, $tabNames);
        $summary = ['created' => 0, 'updated' => 0, 'deposits' => 0, 'unchanged' => 0, 'issues' => 0, 'rows' => 0];
        $seen = [];
        $startedAt = now();

        foreach ($tabNames as $tab) {
            $table = $this->importer->sheetRecords($sheet[$tab] ?? [], (int) $sync->company_id);

            if ($table === null) {
                // A named tab without a header is a mistake; in "every tab" mode other tabs (notes, totals) are skipped.
                if ($configured->isNotEmpty()) {
                    $summary['issues']++;
                    $this->remember($sync, $tab, 'tab:'.$tab, null, '', null, [['message' => 'No name or phone column was found on this tab.', 'params' => []]], $startedAt);
                    $seen[] = $tab.'|tab:'.$tab;
                }

                continue;
            }

            foreach ($table['records'] as $record) {
                $summary['rows']++;
                $result = $this->row($sync, $tab, $record, $tabGroups[$tab] ?? null, $by, $startedAt);
                $seen[] = $tab.'|'.$result['key'];

                foreach (['created', 'updated', 'deposits', 'unchanged'] as $count) {
                    $summary[$count] += $result[$count] ?? 0;
                }

                if ($result['issue']) {
                    $summary['issues']++;
                }
            }
        }

        // What is no longer in the sheet is forgotten here (never in the ERP).
        $sync->rows()->where('seen_at', '<', $startedAt)->delete();

        return $summary;
    }

    /**
     * @param  array{row: int, values: array<string, mixed>, attributes: array<string, mixed>}  $record
     * @return array{key: string, issue: bool, created?: int, updated?: int, deposits?: int, unchanged?: int}
     */
    private function row(InvestorSheetSync $sync, string $tab, array $record, ?int $tabGroupId, ?User $by, Carbon $now): array
    {
        $attributes = $record['attributes'];
        $groupRef = trim((string) ($record['values']['group'] ?? ''));
        $nidHash = InvestorIdentity::hash($attributes['nid_number'] ?? null);
        $who = $nidHash ?? ('phone:'.($attributes['phone'] ?? 'row-'.$record['row']));
        $key = Str::limit($who.'|'.($groupRef !== '' ? Str::lower($groupRef) : ($tabGroupId ? 'g'.$tabGroupId : '-')), 128, '');
        $hash = hash('sha256', json_encode([array_map(fn ($value): string => trim((string) $value), $record['values']), $tabGroupId, $sync->payment_method]));
        $stored = InvestorSheetRow::query()->where('sheet_sync_id', $sync->getKey())->where('tab', $tab)->where('row_key', $key)->first();

        if ($stored && $stored->row_hash === $hash && $stored->status === InvestorSheetRow::STATUS_OK && $stored->investor_id) {
            $stored->forceFill(['seen_at' => $now, 'row_number' => $record['row']])->save();

            return ['key' => $key, 'issue' => false, 'unchanged' => 1];
        }

        $messages = array_values(array_filter((array) ($attributes['import_notes'] ?? [])));
        $result = ['key' => $key, 'issue' => false];
        $blocking = false;
        $investor = null;

        try {
            [$investor, $change] = $this->investor($attributes, (int) $sync->company_id, $messages);
            $result[$change] = 1;

            if ($investor) {
                $this->bankAccount($investor, $attributes, $by, $messages);
                $deposit = $this->deposit($sync, $investor, $attributes, $record['values'], $groupRef, $tabGroupId, $by, $messages);
                $result['deposits'] = $deposit === 'added' ? 1 : 0;
                $blocking = $deposit === 'issue';
            } else {
                $blocking = true;
            }
        } catch (ValidationException $exception) {
            $blocking = true;
            $messages[] = ['message' => (string) Arr::first(Arr::flatten($exception->errors())), 'params' => []];
        } catch (Throwable $exception) {
            report($exception);
            $blocking = true;
            $messages[] = ['message' => 'This row could not be applied. The error was sent to the Super Admins.', 'params' => []];
        }

        $result['issue'] = $blocking;
        $this->remember($sync, $tab, $key, $record['row'], $hash, $investor?->getKey(), $messages, $now, $blocking);

        return $result;
    }

    /**
     * Finds the row's investor (by NID, else by phone — a corrected NID still finds them) and
     * makes or corrects them.
     *
     * @param  list<array{message: string, params: array}>  $messages
     * @return array{0: ?Investor, 1: string} the investor and created / updated / unchanged
     */
    private function investor(array $attributes, int $companyId, array &$messages): array
    {
        $nid = trim((string) ($attributes['nid_number'] ?? ''));
        $phone = trim((string) ($attributes['phone'] ?? ''));
        $query = fn () => Investor::query()->where('company_id', $companyId);
        $investor = $nid !== '' ? $query()->where('nid_hash', InvestorIdentity::hash($nid) ?? '-')->first() : null;
        $investor ??= $phone !== '' ? $query()->where('phone', $phone)->first() : null;
        $values = Arr::only($attributes, self::INVESTOR_FIELDS);

        if ($investor === null) {
            foreach (['name' => 'Name is missing.', 'nid_number' => 'NID / passport number is missing. It is the investor ID, so it is required.', 'phone' => 'Phone is missing.'] as $field => $missing) {
                if (blank($values[$field] ?? null)) {
                    $messages[] = ['message' => $missing, 'params' => []];

                    return [null, 'unchanged'];
                }
            }

            $investor = DB::transaction(fn (): Investor => Investor::query()->create([
                ...$values,
                'company_id' => $companyId,
                'channel_partner_id' => $attributes['channel_partner_id'] ?? null,
            ]));
            $this->audit->record('investor_sheet.created', $investor, null, ['source' => 'google_sheet']);

            return [$investor, 'created'];
        }

        $changes = [];

        foreach ($values as $field => $value) {
            $current = $field === 'date_of_birth' ? $investor->date_of_birth?->toDateString() : $investor->getAttribute($field);

            if (filled($value) && (string) $value !== (string) $current) {
                $changes[$field] = $value;
            }
        }

        // A partner already assigned is changed only in the ERP (it needs a reason and a Super Admin).
        if (filled($attributes['channel_partner_id'] ?? null) && (int) $attributes['channel_partner_id'] !== (int) $investor->channel_partner_id) {
            if ($investor->channel_partner_id === null) {
                $changes['channel_partner_id'] = (int) $attributes['channel_partner_id'];
            } else {
                $messages[] = ['message' => 'The sheet names a different channel partner. An assigned channel partner is changed on the investor page, with a reason.', 'params' => []];
            }
        }

        if ($changes === []) {
            return [$investor, 'unchanged'];
        }

        $old = Arr::only($investor->getAttributes(), array_diff(array_keys($changes), ['nid_number', 'nominee_nid_or_passport']));
        DB::transaction(fn () => $investor->fill($changes)->save());
        $this->audit->record('investor_sheet.corrected', $investor, $old, [...Arr::except($changes, ['nid_number', 'nominee_nid_or_passport']), 'source' => 'google_sheet', 'fields' => array_keys($changes)]);
        $messages[] = ['message' => 'Corrected from the sheet: :fields.', 'params' => ['fields' => implode(', ', array_keys($changes))]];

        return [$investor->refresh(), 'updated'];
    }

    /**
     * The sheet's bank account becomes the investor's approved payment account (the sheet is
     * where it is written down). Without a person to record it under, it waits for approval.
     */
    private function bankAccount(Investor $investor, array $attributes, ?User $by, array &$messages): void
    {
        $fields = ['bank_account_name', 'bank_name', 'bank_branch', 'bank_account_number', 'bank_routing_number'];
        $filled = array_filter(Arr::only($attributes, $fields), 'filled');

        if ($filled === []) {
            return;
        }

        if (count($filled) < count($fields)) {
            $messages[] = ['message' => 'The bank account is not complete (name, bank, branch, account number and routing number are all needed), so it was not saved.', 'params' => []];

            return;
        }

        $number = (string) $attributes['bank_account_number'];
        $digits = fn (mixed $value): string => (string) preg_replace('/\D+/', '', (string) $value);
        $default = $this->banks->defaultAccount($investor);

        if ($default !== null && $digits($default->account_number) === $digits($number)) {
            return;
        }

        $saved = $investor->bankAccounts()
            ->whereIn('status', [InvestorBankAccount::STATUS_PENDING, InvestorBankAccount::STATUS_APPROVED])
            ->get()
            ->first(fn (InvestorBankAccount $account): bool => $digits($account->account_number) === $digits($number));

        if ($saved !== null) {
            // Already saved (waiting, or approved but not the one paid to): the sheet makes it the payment account.
            if ($by !== null) {
                $this->banks->approve($saved, $by, makeDefault: true);
                $messages[] = ['message' => 'Payments now go to the bank account in the sheet.', 'params' => []];
            }

            return;
        }

        $account = $this->banks->add($investor, [
            'type' => InvestorBankAccount::TYPE_BANK,
            'account_name' => (string) $attributes['bank_account_name'],
            'bank_name' => (string) $attributes['bank_name'],
            'branch_name' => (string) $attributes['bank_branch'],
            'account_number' => $number,
            'routing_number' => (string) $attributes['bank_routing_number'],
        ], 'import');

        if ($by === null) {
            $messages[] = ['message' => 'The bank account from the sheet waits for approval on the investor\'s Payment accounts tab.', 'params' => []];

            return;
        }

        $this->banks->approve($account, $by, makeDefault: true);

        if ($default !== null) {
            $messages[] = ['message' => 'Payments now go to the bank account in the sheet.', 'params' => []];
        }
    }

    /**
     * The row's group money. New money joins an open group as a member; money already in the
     * ERP is never changed from the sheet.
     *
     * @return string none / added / same / issue
     */
    private function deposit(InvestorSheetSync $sync, Investor $investor, array $attributes, array $values, string $groupRef, ?int $tabGroupId, ?User $by, array &$messages): string
    {
        $amount = isset($attributes['investment_amount']) ? round((float) $attributes['investment_amount'], 2) : null;

        if ($groupRef === '' && $tabGroupId === null) {
            if ($amount !== null) {
                $messages[] = ['message' => 'The row has an amount but no group, so no money was recorded. Write the group in the Group column.', 'params' => []];

                return 'issue';
            }

            return 'none';
        }

        $group = $tabGroupId !== null && $groupRef === '' ? InvestorGroup::query()->find($tabGroupId) : $this->findGroup($groupRef);

        if ($group === null) {
            $messages[] = ['message' => 'Group ":group" was not found. Write the group code (for example G1) as it is in the ERP.', 'params' => ['group' => Str::limit($groupRef, 40)]];

            return 'issue';
        }

        if ($amount === null || $amount <= 0) {
            $messages[] = ['message' => 'The amount for group :group is missing, so no money was recorded.', 'params' => ['group' => $group->group_code]];

            return 'issue';
        }

        $member = InvestorGroupMember::query()->where('group_id', $group->getKey())->where('investor_id', $investor->getKey())->orderByDesc('id')->first();

        if ($member !== null) {
            if (abs((float) $member->amount - $amount) < 0.005) {
                return 'same';
            }

            $messages[] = ['message' => 'The amount in the sheet (:sheet) differs from the deposit in the ERP (:erp) for group :group. Money already booked is not changed from the sheet; correct it on the group page.', 'params' => ['sheet' => number_format($amount, 2), 'erp' => number_format((float) $member->amount, 2), 'group' => $group->group_code]];

            return 'issue';
        }

        if (! $group->isOpen()) {
            $messages[] = ['message' => 'Group :group is already running, so new money cannot join it from the sheet. Add it on the group page.', 'params' => ['group' => $group->group_code]];

            return 'issue';
        }

        $method = array_key_exists((string) $sync->payment_method, Investment::PAYMENT_METHODS) ? (string) $sync->payment_method : 'other';
        $date = $this->depositDate($values['invested_at'] ?? null);

        $this->groups->addMember($group, $investor, [
            'amount' => $amount,
            'payment_method' => $method,
            'invested_at' => $date,
            'notes' => __('From the Google Sheet'),
            'paperwork' => array_filter([
                'stamp_serial_numbers' => filled($attributes['stamp_number'] ?? null) ? array_values(array_filter(array_map('trim', explode(',', (string) $attributes['stamp_number'])))) : null,
                'cheque_number' => $attributes['cheque_number'] ?? null,
            ]),
        ], $by);
        $messages[] = ['message' => 'Deposit of :amount added to group :group.', 'params' => ['amount' => number_format($amount, 2), 'group' => $group->group_code]];

        return 'added';
    }

    private function findGroup(string $ref): ?InvestorGroup
    {
        $ref = trim($ref);
        $lower = Str::lower($ref);

        return InvestorGroup::query()->whereRaw('LOWER(group_code) = ?', [$lower])->first()
            ?? InvestorGroup::query()->whereRaw('LOWER(name) = ?', [$lower])->first()
            ?? (preg_match('/^\d+$/', $ref) ? InvestorGroup::query()->whereRaw('LOWER(group_code) = ?', ['g'.$ref])->first() : null);
    }

    private function depositDate(mixed $value): string
    {
        $text = trim(strtr((string) $value, ['০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4', '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9']));

        foreach (['d/m/Y', 'd-m-Y', 'd.m.Y', 'Y-m-d', 'd/m/y', 'j M Y', 'd M Y'] as $format) {
            try {
                $date = Carbon::createFromFormat('!'.$format, $text);
            } catch (Throwable) {
                continue;
            }

            if ($date !== false && $date->lte(now()) && $date->year >= 2000) {
                return $date->toDateString();
            }
        }

        return now()->toDateString();
    }

    /** @param  list<array{message: string, params: array}>  $messages */
    private function remember(InvestorSheetSync $sync, string $tab, string $key, ?int $row, string $hash, ?int $investorId, array $messages, Carbon $now, bool $issue = true): void
    {
        InvestorSheetRow::query()->updateOrCreate(
            ['sheet_sync_id' => $sync->getKey(), 'tab' => $tab, 'row_key' => $key],
            [
                'company_id' => $sync->company_id,
                'row_number' => $row,
                // An issue row keeps no hash, so it is tried again on the next run.
                'row_hash' => $issue ? '' : $hash,
                'investor_id' => $investorId,
                'status' => $issue ? InvestorSheetRow::STATUS_ISSUE : InvestorSheetRow::STATUS_OK,
                'messages' => $messages ?: null,
                'seen_at' => $now,
            ],
        );
    }
}
