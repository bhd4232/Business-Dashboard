<?php

namespace App\Services;

use App\Models\Company;
use App\Models\Customer;
use App\Models\ResellerReferralVisit;
use App\Support\LocalTime;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;

/**
 * Bringing resellers in by a leader's link or code (21_RESELLER_TEAM_REFERRAL_PLAN.md §4). A link only remembers the
 * code in a cookie; who the leader is is decided once, when the application is sent, without asking the applicant
 * (owner decision 2026-12-23). Only a code of an approved, unblocked leader of the same company counts.
 */
class ResellerReferralService
{
    public const COOKIE = 'reseller_team_code';

    public const SOURCE_LINK = 'link';

    public const SOURCE_CODE = 'code';

    /** Programs that open a link without a person behind them (link previews, crawlers): not a click. */
    protected const ROBOTS = '/bot|crawl|spider|slurp|preview|facebookexternalhit|facebookcatalog|whatsapp|telegram|curl|wget|python|headless|monitor/i';

    /** The code in what somebody typed or pasted: the code itself, or the whole link. */
    public static function normalizeCode(?string $code): string
    {
        $code = trim((string) $code);

        if (preg_match('#/join/([^/?\#\s]+)#i', $code, $match)) {
            $code = rawurldecode($match[1]);
        }

        $code = Str::lower($code);

        return preg_match('/^[a-z0-9][a-z0-9-]{0,59}$/', $code) ? $code : '';
    }

    public function enabled(?Company $company): bool
    {
        return (bool) $company?->storefrontSetting?->reseller_team_enabled;
    }

    /** The leader behind a code, or null: unknown, blocked, no longer a reseller, another company's, or the program is off. */
    public function leaderFor(?Company $company, ?string $code): ?Customer
    {
        $code = self::normalizeCode($code);

        if ($code === '' || ! $company || ! $this->enabled($company)) {
            return null;
        }

        $leader = Customer::query()
            ->where('company_id', $company->getKey())
            ->where('referral_code', $code)
            ->first();

        return $leader?->isTeamLeader() ? $leader : null;
    }

    public function joinUrl(Customer $leader): ?string
    {
        $host = $leader->company?->resellerPortalHost();

        return $host && filled($leader->referral_code) ? 'https://'.$host.'/portal/join/'.$leader->referral_code : null;
    }

    /** The name the applicant knows the leader by: their store's. */
    public static function storeName(Customer $leader): string
    {
        return (string) ($leader->reseller_store_name ?: $leader->business_name ?: $leader->name);
    }

    /** A leader's link was opened: the last valid link wins, for as many days as the company set. */
    public function remember(Company $company, Customer $leader): void
    {
        $days = max(1, (int) ($company->storefrontSetting?->reseller_team_cookie_days ?? 30));

        Cookie::queue(Cookie::make(self::COOKIE, (string) $leader->referral_code, $days * 1440));
    }

    public function forget(): void
    {
        Cookie::queue(Cookie::forget(self::COOKIE));
    }

    public function remembered(Request $request): string
    {
        $code = $request->cookie(self::COOKIE);

        return self::normalizeCode(is_string($code) ? $code : null);
    }

    /** One click per visitor and day. The visitor's address is kept only as a keyed hash. */
    public function recordVisit(Request $request, Customer $leader): void
    {
        $agent = (string) $request->userAgent();

        if ($agent === '' || preg_match(self::ROBOTS, $agent)) {
            return;
        }

        ResellerReferralVisit::query()->insertOrIgnore([
            'company_id' => $leader->company_id,
            'leader_id' => $leader->getKey(),
            'ip_hash' => self::addressHash($request, $leader),
            'browser' => self::browser($agent),
            'visited_on' => LocalTime::today(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * Puts the applicant in the leader's team (not saved here; the caller saves the application). Refused for anyone
     * who already is a reseller or already has a leader, for the leader's own number, and when it would make a circle.
     */
    public function attach(Customer $applicant, Customer $leader, string $source, ?Request $request = null): bool
    {
        $status = $applicant->exists ? $applicant->getRawOriginal('reseller_status') : null;

        if (in_array($status, ['pending', 'approved'], true)
            || $applicant->referred_by_customer_id !== null
            || (int) $applicant->company_id !== (int) $leader->company_id
            || ! $leader->isTeamLeader()
            || $this->isAbove($applicant, $leader)) {
            return false;
        }

        $applicant->forceFill([
            'referred_by_customer_id' => $leader->getKey(),
            'referred_at' => now(),
            'referral_source' => $source,
            'referral_ip_hash' => $request ? self::addressHash($request, $leader) : null,
        ]);

        return true;
    }

    /** Whether the applicant is the leader, or anywhere above them. */
    protected function isAbove(Customer $applicant, Customer $leader): bool
    {
        $seen = [];
        $current = $leader;

        while ($current && ! isset($seen[$current->getKey()])) {
            if ($applicant->exists && (int) $current->getKey() === (int) $applicant->getKey()) {
                return true;
            }

            $seen[$current->getKey()] = true;
            $current = $current->referred_by_customer_id ? $current->referrer()->first() : null;
        }

        return false;
    }

    /** The visitor's internet address as a keyed hash: the same address gives the same mark inside one company only. */
    public static function addressHash(Request $request, Customer $reseller): string
    {
        return hash_hmac('sha256', $reseller->company_id.'|'.$request->ip(), (string) config('app.key'));
    }

    /** "Chrome on Android": enough to tell visitors apart, nothing more is kept. */
    protected static function browser(string $agent): string
    {
        $browser = match (true) {
            str_contains($agent, 'FBAN'), str_contains($agent, 'FBAV') => 'Facebook',
            str_contains($agent, 'Instagram') => 'Instagram',
            str_contains($agent, 'Edg') => 'Edge',
            str_contains($agent, 'OPR'), str_contains($agent, 'Opera') => 'Opera',
            str_contains($agent, 'Firefox'), str_contains($agent, 'FxiOS') => 'Firefox',
            str_contains($agent, 'Chrome'), str_contains($agent, 'CriOS') => 'Chrome',
            str_contains($agent, 'Safari') => 'Safari',
            default => 'Other',
        };
        $system = match (true) {
            str_contains($agent, 'Android') => 'Android',
            str_contains($agent, 'iPhone'), str_contains($agent, 'iPad') => 'iOS',
            str_contains($agent, 'Windows') => 'Windows',
            str_contains($agent, 'Mac OS') => 'macOS',
            str_contains($agent, 'Linux') => 'Linux',
            default => 'Other',
        };

        return $browser.' / '.$system;
    }
}
