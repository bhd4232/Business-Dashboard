<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\Order;
use App\Models\ResellerTeamApplication;
use App\Models\StorefrontSetting;
use App\Models\User;
use App\Support\MoneyFormatter;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * How a reseller becomes a team leader (21_RESELLER_TEAM_REFERRAL_PLAN.md §5): enough delivered orders of their own,
 * the rules read and accepted, then staff's yes. Turned down, they may ask again after the days the company set.
 */
class ResellerTeamLeaderService
{
    /** Where a reseller stands, for the portal's "Referral team" page. */
    public const STAGE_CLOSED = 'closed';

    public const STAGE_COUNTING = 'counting';

    public const STAGE_READY = 'ready';

    public const STAGE_PENDING = 'pending';

    public const STAGE_WAITING = 'waiting';

    public const STAGE_LEADER = 'leader';

    public const STAGE_BLOCKED = 'blocked';

    public function stage(Customer $reseller): string
    {
        return match (true) {
            $reseller->team_leader_status === Customer::LEADER_APPROVED => self::STAGE_LEADER,
            $reseller->isBlockedLeader() => self::STAGE_BLOCKED,
            ! ResellerTeamService::enabledFor($reseller) || ! $reseller->isApprovedReseller() => self::STAGE_CLOSED,
            $this->latest($reseller)?->status === ResellerTeamApplication::STATUS_PENDING => self::STAGE_PENDING,
            $this->reapplyFrom($reseller)?->isFuture() === true => self::STAGE_WAITING,
            $this->delivered($reseller) < $this->required($reseller) => self::STAGE_COUNTING,
            default => self::STAGE_READY,
        };
    }

    /** The reseller's own orders that reached the buyer (their team's are not counted; a returned one is taken off). */
    public function delivered(Customer $reseller): int
    {
        return Order::query()
            ->where('company_id', $reseller->company_id)
            ->where('reseller_customer_id', $reseller->getKey())
            ->delivered()
            ->count();
    }

    public function required(Customer $reseller): int
    {
        return max(0, (int) (ResellerTeamService::setting($reseller)?->reseller_team_min_delivered_orders ?? 50));
    }

    public function latest(Customer $reseller): ?ResellerTeamApplication
    {
        return ResellerTeamApplication::query()
            ->where('company_id', $reseller->company_id)
            ->where('customer_id', $reseller->getKey())
            ->latest('id')
            ->first();
    }

    /** After a turned-down application: when the reseller may ask again (null: now, or never turned down). */
    public function reapplyFrom(Customer $reseller): ?CarbonInterface
    {
        $latest = $this->latest($reseller);

        return $latest?->status === ResellerTeamApplication::STATUS_REJECTED && $latest->decided_at
            ? $latest->decided_at->copy()->addDays(max(0, (int) (ResellerTeamService::setting($reseller)?->reseller_team_reapply_days ?? 30)))
            : null;
    }

    /**
     * What a leader accepts: the company's own text, or the built-in one with the company's rate in it.
     *
     * @return array{version: int, text: string}
     */
    public function rules(?StorefrontSetting $setting): array
    {
        return [
            'version' => max(1, (int) ($setting?->reseller_team_rules_version ?? 1)),
            'text' => trim((string) $setting?->reseller_team_rules) ?: self::suggestedRules((float) ($setting?->reseller_team_rate ?? 10)),
        ];
    }

    public static function suggestedRules(float $rate): string
    {
        return implode("\n", [
            '1. '.__('You bring new resellers in with your own link or code. Whoever applies with it joins your team, and this cannot be changed later.'),
            '2. '.__('The resellers in your team buy at the team price, which is :rate% above the company\'s price. That difference is your share.', ['rate' => MoneyFormatter::number($rate)]),
            '3. '.__('You get your share only from your team members\' orders that are really delivered. A cancelled or returned order gives nothing.'),
            '4. '.__('There is one level only: you get nothing from resellers that your members bring in.'),
            '5. '.__('This is not a scam, an MLM or a pyramid scheme. Joining is free, nobody has to buy anything, and nothing is paid for bringing a person in.'),
            '6. '.__('If you break the rules, the company can stop your leader role and hold your team share until it decides. Your own selling and your own profit go on as before.'),
        ]);
    }

    /**
     * The reseller asks to become a leader. $version is the version of the rules they had on the screen, so nobody
     * accepts a text they did not see.
     */
    public function apply(Customer $reseller, bool $accepted, int $version, ?Request $request = null): ResellerTeamApplication
    {
        return Cache::lock('reseller-team-apply:'.$reseller->getKey(), 10)->block(5, function () use ($reseller, $accepted, $version, $request): ResellerTeamApplication {
            $reseller = Customer::query()->findOrFail($reseller->getKey());
            $rules = $this->rules(ResellerTeamService::setting($reseller));

            $problem = match (true) {
                $this->stage($reseller) !== self::STAGE_READY => __('You cannot apply to become a team leader now.'),
                ! $accepted => __('Read the rules and accept them to apply.'),
                $version !== $rules['version'] => __('The rules have just changed. Close this window, read them again and apply.'),
                default => null,
            };

            if ($problem !== null) {
                throw ValidationException::withMessages(['accepted' => $problem]);
            }

            $application = ResellerTeamApplication::query()->create([
                'company_id' => $reseller->company_id,
                'customer_id' => $reseller->getKey(),
                'delivered_orders' => $this->delivered($reseller),
                'rules_version' => $rules['version'],
                'rules_text' => $rules['text'],
                'ip_hash' => $request ? ResellerReferralService::addressHash($request, $reseller) : null,
                'status' => ResellerTeamApplication::STATUS_PENDING,
            ]);

            app(ResellerStaffAlertService::class)->leaderApplied($reseller);

            return $application;
        });
    }

    /**
     * Why staff cannot say yes now, or null. A member of another leader's team waits until the company has set what a
     * leader pays on their own purchases (Reseller Settings → Team): that number is the owner's to choose.
     */
    public function approvalProblem(ResellerTeamApplication $application): ?string
    {
        $reseller = $application->reseller;

        return match (true) {
            $application->status !== ResellerTeamApplication::STATUS_PENDING => __('This application was already decided.'),
            ! $reseller || $reseller->trashed() || ! $reseller->isApprovedReseller() => __('This person is not an approved reseller any more.'),
            $reseller->referred_by_customer_id !== null && ResellerTeamService::setting($reseller)?->reseller_team_leader_own_premium === null => __('This reseller is in another leader\'s team. First set "What a leader pays on their own purchases" in Reseller Settings → Team.'),
            default => null,
        };
    }

    public function approve(ResellerTeamApplication $application, ?User $by): void
    {
        DB::transaction(function () use ($application, $by): void {
            $application = ResellerTeamApplication::query()->lockForUpdate()->findOrFail($application->getKey());

            if ($problem = $this->approvalProblem($application)) {
                throw ValidationException::withMessages(['application' => $problem]);
            }

            $reseller = $application->reseller;
            $application->update(['status' => ResellerTeamApplication::STATUS_APPROVED, 'reason' => null, 'decided_by' => $by?->getKey(), 'decided_at' => now()]);
            $reseller->forceFill([
                'team_leader_status' => Customer::LEADER_APPROVED,
                'team_leader_approved_at' => now(),
                'referral_code' => $reseller->referral_code ?: $this->newCode($reseller),
            ])->save();

            app(AuditLogService::class)->record('reseller_team_leader_approved', $reseller, null, ['referral_code' => $reseller->referral_code, 'delivered_orders' => $application->delivered_orders]);
            app(ResellerNotificationService::class)->notify(ResellerNotificationService::EVENT_LEADER_APPROVED, $reseller, (int) $application->getKey(), 'leader-'.$application->getKey());
        });

        $application->refresh();
    }

    public function reject(ResellerTeamApplication $application, string $reason, ?User $by): void
    {
        DB::transaction(function () use ($application, $reason, $by): void {
            $application = ResellerTeamApplication::query()->lockForUpdate()->findOrFail($application->getKey());

            if ($application->status !== ResellerTeamApplication::STATUS_PENDING) {
                throw ValidationException::withMessages(['application' => __('This application was already decided.')]);
            }

            $application->update(['status' => ResellerTeamApplication::STATUS_REJECTED, 'reason' => trim($reason), 'decided_by' => $by?->getKey(), 'decided_at' => now()]);

            if ($application->reseller) {
                app(ResellerNotificationService::class)->notify(ResellerNotificationService::EVENT_LEADER_REJECTED, $application->reseller, (int) $application->getKey(), 'leader-'.$application->getKey());
            }
        });

        $application->refresh();
    }

    /** The leader's code: from their store's address, unique in the company, and never changed once given. */
    protected function newCode(Customer $reseller): string
    {
        $base = Str::limit(Str::slug((string) $reseller->reseller_slug) ?: Str::slug(ResellerReferralService::storeName($reseller)), 50, '');
        $base = trim($base, '-') ?: 'team-'.$reseller->getKey();
        $code = $base;

        for ($number = 2; Customer::withTrashed()->where('company_id', $reseller->company_id)->where('referral_code', $code)->exists(); $number++) {
            $code = $base.'-'.$number;
        }

        return $code;
    }
}
