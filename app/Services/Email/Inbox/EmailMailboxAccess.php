<?php

namespace App\Services\Email\Inbox;

use App\Models\EmailMailbox;
use App\Models\User;
use App\Services\CompanyContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Which mailboxes of a company one staff member may open (owner request 2026-11-19: a sales admin sees the sales mailbox
 * only). Per person and per company the scope is 'all' (the default) or 'selected'; 'selected' means only the rows of
 * email_mailbox_user. 'selected' with no row means no mailbox at all, so deleting a mailbox never widens what anyone sees.
 * A Super Admin always sees every mailbox. This is the one place that decides; the inbox page, the file download and the
 * email alerts all ask it.
 */
class EmailMailboxAccess
{
    public const ALL = 'all';

    public const SELECTED = 'selected';

    /**
     * The mailbox ids the person may open in one company, or null when every mailbox is open to them.
     *
     * @return array<int, int>|null
     */
    public function allowedIds(User $user, ?int $companyId): ?array
    {
        if ($user->isSuperAdmin()) {
            return null;
        }

        if ($companyId === null) {
            return [];
        }

        $scope = DB::table('company_user')->where('user_id', $user->getKey())->where('company_id', $companyId)->value('email_mailbox_scope');

        // Only 'selected' limits anyone. Whether the person belongs to the company at all is decided elsewhere
        // (canAccessCompany, the company switcher); a missing membership row therefore changes nothing here.
        if ($scope !== self::SELECTED) {
            return null;
        }

        return DB::table('email_mailbox_user')
            ->where('user_id', $user->getKey())
            ->whereIn('mailbox_id', DB::table('email_mailboxes')->where('company_id', $companyId)->select('id'))
            ->pluck('mailbox_id')
            ->map(fn ($id): int => (int) $id)
            ->all();
    }

    public function canOpen(User $user, EmailMailbox|int $mailbox): bool
    {
        $box = $mailbox instanceof EmailMailbox ? $mailbox : EmailMailbox::withoutGlobalScopes()->find($mailbox);

        if ($box === null) {
            return false;
        }

        $allowed = $this->allowedIds($user, (int) $box->company_id);

        return $allowed === null || in_array((int) $box->getKey(), $allowed, true);
    }

    /** Whether the person is limited to some of the mailboxes of the current company. */
    public function isLimited(User $user, ?int $companyId): bool
    {
        return $this->allowedIds($user, $companyId) !== null;
    }

    /**
     * Narrows a mailbox query (already inside the current company) to the ones the person may open.
     *
     * @param  Builder<EmailMailbox>  $query
     * @return Builder<EmailMailbox>
     */
    public function restrict(Builder $query, User $user): Builder
    {
        $allowed = $this->allowedIds($user, app(CompanyContext::class)->id());

        return $allowed === null ? $query : $query->whereIn($query->getModel()->getQualifiedKeyName(), $allowed);
    }

    /**
     * The mailboxes a person is limited to, by company (only companies where the scope is 'selected'), for the user form.
     *
     * @return array<int, int>
     */
    public function selectedIds(User $user): array
    {
        $limited = DB::table('company_user')->where('user_id', $user->getKey())->where('email_mailbox_scope', self::SELECTED)->pluck('company_id');

        return DB::table('email_mailbox_user')
            ->join('email_mailboxes', 'email_mailboxes.id', '=', 'email_mailbox_user.mailbox_id')
            ->where('email_mailbox_user.user_id', $user->getKey())
            ->whereIn('email_mailboxes.company_id', $limited)
            ->pluck('email_mailbox_user.mailbox_id')
            ->map(fn ($id): int => (int) $id)
            ->all();
    }

    /**
     * Saves the choice of the user form. In every company of the person that the editor may hand out, choosing at least
     * one mailbox of that company limits the person to the chosen ones; choosing none leaves the whole company open.
     * A mailbox of any other company is ignored. Companies the editor cannot hand out keep what they had.
     *
     * @param  array<int, int|string>  $mailboxIds
     * @param  array<int, int>  $editableCompanyIds
     */
    public function sync(User $user, array $mailboxIds, array $editableCompanyIds): void
    {
        $mailboxIds = array_values(array_unique(array_filter(array_map('intval', $mailboxIds))));

        $memberOf = DB::table('company_user')->where('user_id', $user->getKey())->pluck('company_id')->map(fn ($id): int => (int) $id)->all();

        foreach (array_values(array_intersect($memberOf, $editableCompanyIds)) as $companyId) {
            $inCompany = DB::table('email_mailboxes')->where('company_id', $companyId)->pluck('id')->map(fn ($id): int => (int) $id)->all();
            $chosen = array_values(array_intersect($mailboxIds, $inCompany));

            DB::table('email_mailbox_user')->where('user_id', $user->getKey())->whereIn('mailbox_id', $inCompany)->delete();

            if ($chosen !== []) {
                DB::table('email_mailbox_user')->insert(array_map(fn (int $id): array => [
                    'user_id' => $user->getKey(),
                    'mailbox_id' => $id,
                    'created_at' => now(),
                    'updated_at' => now(),
                ], $chosen));
            }

            DB::table('company_user')->where('user_id', $user->getKey())->where('company_id', $companyId)
                ->update(['email_mailbox_scope' => $chosen === [] ? self::ALL : self::SELECTED]);
        }
    }
}
