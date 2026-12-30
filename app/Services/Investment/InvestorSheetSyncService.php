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
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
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

        // One run at a time: "Sync now" and the schedule together could book the same deposit twice.
        $lock = Cache::lock('investor-sheet-sync:'.$sync->getKey(), 600);

        if (! $lock->get()) {
            throw new RuntimeException(__('This sheet is being synced right now. Try again in a minute.'));
        }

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
            $lock->release();

            if ($previousUser !== null) {
                Auth::setUser($previousUser);
            } elseif ($by !== null) {
                Auth::forgetUser();
            }
        }
    }

    /** @var list<array{nid: ?string, phone: string, name: string, group: ?int}> every row of the sheet in the current run */
    private array $listed = [];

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
        $startedAt = now();

        $tables = [];
        $this->listed = [];

        foreach ($tabNames as $tab) {
            $tables[$tab] = $this->importer->sheetRecords($sheet[$tab] ?? [], (int) $sync->company_id);

            foreach ($tables[$tab]['records'] ?? [] as $record) {
                $this->listed[] = [
                    'nid' => InvestorIdentity::hash($record['attributes']['nid_number'] ?? null),
                    'phone' => $this->phoneKey($record['attributes']['phone'] ?? null),
                    'name' => $this->nameKey($record['attributes']['name'] ?? null),
                    'group' => $this->groupOf(trim((string) ($record['values']['group'] ?? '')), $tabGroups[$tab] ?? null)?->getKey(),
                ];
            }
        }

        foreach ($tables as $tab => $table) {
            $tab = (string) $tab;

            if ($table === null) {
                // A named tab without a header is a mistake; in "every tab" mode other tabs (notes, totals) are skipped.
                if ($configured->isNotEmpty()) {
                    $summary['issues']++;
                    $this->remember($sync, $tab, 'tab:'.$tab, null, '', null, [['message' => 'No name or phone column was found on this tab.', 'params' => []]], $startedAt);
                }

                continue;
            }

            $used = [];

            foreach ($table['records'] as $record) {
                $summary['rows']++;
                $result = $this->row($sync, $tab, $record, $tabGroups[$tab] ?? null, $by, $startedAt, $used);
                $used[] = $result['key'];

                foreach (['created', 'updated', 'deposits', 'unchanged'] as $count) {
                    $summary[$count] += $result[$count] ?? 0;
                }

                if ($result['issue']) {
                    $summary['issues']++;
                }
            }
        }

        // Rows that left the sheet: their problems are forgotten (nothing in the ERP is touched). Who the
        // sheet has brought in stays remembered, so a changed row is not taken for a new person.
        $gone = fn () => $sync->rows()->where('seen_at', '<', $startedAt);
        $gone()->whereNull('investor_id')->delete();
        $gone()->update(['status' => InvestorSheetRow::STATUS_OK, 'messages' => null, 'row_hash' => '']);

        return $summary;
    }

    /**
     * @param  array{row: int, values: array<string, mixed>, attributes: array<string, mixed>}  $record
     * @return array{key: string, issue: bool, created?: int, updated?: int, deposits?: int, unchanged?: int}
     */
    private function row(InvestorSheetSync $sync, string $tab, array $record, ?int $tabGroupId, ?User $by, Carbon $now, array $used): array
    {
        $attributes = $record['attributes'];
        $groupRef = trim((string) ($record['values']['group'] ?? ''));
        $nidHash = InvestorIdentity::hash($attributes['nid_number'] ?? null);
        $who = $nidHash ?? ('phone:'.($attributes['phone'] ?? 'row-'.$record['row']));
        $key = Str::limit($who.'|'.($groupRef !== '' ? Str::lower($groupRef) : ($tabGroupId ? 'g'.$tabGroupId : '-')), 128, '');
        // The same person and group twice on one tab: each row is remembered on its own, and only the first is money.
        $duplicate = in_array($key, $used, true);

        for ($number = 2, $base = $key; in_array($key, $used, true); $number++) {
            $key = Str::limit($base, 120, '').'#'.$number;
        }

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
            [$investor, $change] = $this->investor($sync, $attributes, $messages);
            $result[$change] = 1;

            if ($investor) {
                $this->bankAccount($investor, $attributes, $by, $messages);
                $deposit = $this->deposit($sync, $investor, $attributes, $record['values'], $groupRef, $tabGroupId, $duplicate, $by, $messages);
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
    private function investor(InvestorSheetSync $sync, array $attributes, array &$messages): array
    {
        $companyId = (int) $sync->company_id;
        $nid = trim((string) ($attributes['nid_number'] ?? ''));
        $phone = trim((string) ($attributes['phone'] ?? ''));
        $query = fn () => Investor::query()->where('company_id', $companyId);
        $investor = $nid !== '' ? $query()->where('nid_hash', InvestorIdentity::hash($nid) ?? '-')->first() : null;

        if ($investor !== null) {
            // A mistyped NID must not turn another person's record into this row.
            if (! $this->sameName($investor, $attributes) && $this->phoneKey($investor->phone) !== $this->phoneKey($phone)) {
                $messages[] = ['message' => 'This NID belongs to investor :name, whose name and phone are both different. Check the NID in the sheet.', 'params' => ['name' => $investor->name]];

                return [null, 'unchanged'];
            }
        } elseif ($phone !== '' && ($investor = $query()->where('phone', $phone)->first()) !== null) {
            // The same person only when the name matches too, and their own NID is not in another row (a family may share a phone).
            if (! $this->sameName($investor, $attributes) || ($nid !== '' && $this->nidListed($investor->nid_hash))) {
                $messages[] = ['message' => 'This phone number belongs to investor :name, who has a different name or NID. Each investor needs their own phone number. Check the sheet.', 'params' => ['name' => $investor->name]];

                return [null, 'unchanged'];
            }
        }

        $values = Arr::only($attributes, self::INVESTOR_FIELDS);

        if ($investor === null) {
            foreach (['name' => 'Name is missing.', 'nid_number' => 'NID / passport number is missing. It is the investor ID, so it is required.', 'phone' => 'Phone is missing.'] as $field => $missing) {
                if (blank($values[$field] ?? null)) {
                    $messages[] = ['message' => $missing, 'params' => []];

                    return [null, 'unchanged'];
                }
            }

            // NID and phone both changed looks like a new person: never make a second record of someone the sheet brought in.
            $known = $query()
                ->whereIn('id', $sync->rows()->whereNotNull('investor_id')->select('investor_id'))
                ->get()
                ->first(fn (Investor $known): bool => $this->sameName($known, $values) && ! $this->isListed($known));

            if ($known !== null) {
                $messages[] = ['message' => 'This looks like investor :name, already brought in from the sheet, but both the NID and the phone are different now. Correct them on the investor page, or change only one of them at a time in the sheet.', 'params' => ['name' => $known->name]];

                return [null, 'unchanged'];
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

        if (isset($changes['phone']) && $query()->where('phone', $changes['phone'])->whereKeyNot($investor->getKey())->exists()) {
            $messages[] = ['message' => 'The new phone number already belongs to another investor, so nothing was corrected. Check the sheet.', 'params' => []];

            return [null, 'unchanged'];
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
    private function deposit(InvestorSheetSync $sync, Investor $investor, array $attributes, array $values, string $groupRef, ?int $tabGroupId, bool $duplicate, ?User $by, array &$messages): string
    {
        $amount = isset($attributes['investment_amount']) ? round((float) $attributes['investment_amount'], 2) : null;

        if ($groupRef === '' && $tabGroupId === null) {
            if ($amount !== null) {
                $messages[] = ['message' => 'The row has an amount but no group, so no money was recorded. Write the group in the Group column.', 'params' => []];

                return 'issue';
            }

            return 'none';
        }

        $group = $this->groupOf($groupRef, $tabGroupId);

        if ($group === null) {
            $messages[] = ['message' => 'Group ":group" was not found. Write the group code (for example G1) as it is in the ERP.', 'params' => ['group' => Str::limit($groupRef, 40)]];

            return 'issue';
        }

        if ($amount === null || $amount <= 0) {
            $messages[] = ['message' => 'The amount for group :group is missing, so no money was recorded.', 'params' => ['group' => $group->group_code]];

            return 'issue';
        }

        if ($duplicate) {
            $messages[] = ['message' => 'The sheet lists this investor twice for group :group. Only the first row is used; write one row for each person and group.', 'params' => ['group' => $group->group_code]];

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

        $money = ['amount' => number_format($amount, 2), 'group' => $group->group_code];

        // A deposit someone removed in the ERP does not come back by itself.
        if (InvestorGroupMember::onlyTrashed()->where('group_id', $group->getKey())->where('investor_id', $investor->getKey())->where('amount', $amount)->exists()) {
            $messages[] = ['message' => 'A deposit of :amount for this investor in group :group was removed in the ERP, so the sheet does not add it again.', 'params' => $money];

            return 'issue';
        }

        if (! $group->isOpen()) {
            $messages[] = ['message' => 'Group :group is already running, so new money cannot join it from the sheet. Add it on the group page.', 'params' => ['group' => $group->group_code]];

            return 'issue';
        }

        if ($this->hasMoneyNotInSheet($investor, $group)) {
            $messages[] = ['message' => 'The ERP already has money of this investor that the sheet does not show, so :amount was not added to group :group on its own (it may be the same money). Check it, and add it on the group page if it is new.', 'params' => $money];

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

    /**
     * Money of this investor in the ERP that no row of the sheet accounts for: a group written wrongly
     * and then corrected, or money entered in the ERP before. Then a person decides, not the sync.
     */
    private function hasMoneyNotInSheet(Investor $investor, InvestorGroup $target): bool
    {
        $groups = collect($this->listed)
            ->filter(fn (array $row): bool => $this->isAbout($row, $investor))
            ->pluck('group')->filter()->push($target->getKey())->unique()->values()->all();
        $id = $investor->getKey();

        return InvestorGroupMember::query()
            ->where(fn ($query) => $query
                ->where(fn ($own) => $own->where('investor_id', $id)->whereNotIn('group_id', $groups))
                ->orWhere('co_investor_id', $id))
            ->exists()
            || Investment::query()
                ->whereNull('group_member_id')
                ->where(fn ($query) => $query->where('investor_id', $id)->orWhere('co_investor_id', $id))
                ->exists();
    }

    /** Whether a sheet row is about this investor: the same NID, or the same phone and name. */
    private function isAbout(array $row, Investor $investor): bool
    {
        return ($row['nid'] !== null && $row['nid'] === $investor->nid_hash)
            || ($row['phone'] !== '' && $row['phone'] === $this->phoneKey($investor->phone) && $row['name'] === $this->nameKey($investor->name));
    }

    private function isListed(Investor $investor): bool
    {
        return collect($this->listed)->contains(fn (array $row): bool => $this->isAbout($row, $investor));
    }

    private function nidListed(?string $hash): bool
    {
        return $hash !== null && collect($this->listed)->contains('nid', $hash);
    }

    private function sameName(Investor $investor, array $attributes): bool
    {
        return $this->nameKey($investor->name) === $this->nameKey($attributes['name'] ?? null);
    }

    private function nameKey(mixed $name): string
    {
        return Str::of((string) $name)->lower()->replace(['.', ','], ' ')->squish()->toString();
    }

    /** The last ten digits, so +880… and 0… are the same number. */
    private function phoneKey(mixed $phone): string
    {
        return substr((string) preg_replace('/\D+/', '', (string) $phone), -10);
    }

    private function groupOf(string $ref, ?int $tabGroupId): ?InvestorGroup
    {
        if (trim($ref) !== '') {
            return $this->findGroup($ref);
        }

        return $tabGroupId !== null ? InvestorGroup::query()->find($tabGroupId) : null;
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
