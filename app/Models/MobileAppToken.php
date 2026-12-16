<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * A sign-in of the IMS Android app (docs/mobile-app/TRD.md §2). Only the
 * SHA-256 hash is stored; issue() returns the plain token exactly once.
 *
 * Not company-owned on purpose: an office user may open several companies
 * (ImsOfficeCompanies) and an investor may invest in several (InvestorPortfolio);
 * every figure is read company by company under that company's own context.
 * The middleware re-checks on every request that the owner may still sign in.
 */
class MobileAppToken extends Model
{
    public const SIDE_OFFICE = 'office';

    public const SIDE_INVESTOR = 'investor';

    /** A token not used for this long stops working; each use moves it forward. */
    public const IDLE_DAYS = 30;

    protected $fillable = [
        'side',
        'user_id',
        'investor_portal_account_id',
        'token_hash',
        'device_name',
        'push_token',
        'push_token_hash',
        'ip',
        'last_used_at',
        'expires_at',
    ];

    protected $casts = [
        'push_token' => 'encrypted',
        'last_used_at' => 'datetime',
        'expires_at' => 'datetime',
    ];

    protected $hidden = ['token_hash', 'push_token', 'push_token_hash'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function investorPortalAccount(): BelongsTo
    {
        return $this->belongsTo(InvestorPortalAccount::class);
    }

    /** @return array{0: self, 1: string} the stored row and the plain token (never retrievable again) */
    public static function issue(User|InvestorPortalAccount $owner, ?string $deviceName = null, ?string $ip = null): array
    {
        $plain = Str::random(64);
        $isUser = $owner instanceof User;

        $row = static::query()->create([
            'side' => $isUser ? self::SIDE_OFFICE : self::SIDE_INVESTOR,
            'user_id' => $isUser ? $owner->getKey() : null,
            'investor_portal_account_id' => $isUser ? null : $owner->getKey(),
            'token_hash' => hash('sha256', $plain),
            'device_name' => $deviceName !== null ? Str::limit(trim($deviceName), 120, '') : null,
            'ip' => $ip,
            'last_used_at' => now(),
            'expires_at' => now()->addDays(self::IDLE_DAYS),
        ]);

        return [$row, $plain];
    }

    /** The live row for $plain, or null. */
    public static function findLive(string $plain): ?self
    {
        if ($plain === '') {
            return null;
        }

        return static::query()
            ->where('token_hash', hash('sha256', $plain))
            ->where('expires_at', '>', now())
            ->first();
    }

    /** Records a use and keeps the token alive; writes at most once a minute. */
    public function touchUse(?string $ip): void
    {
        if ($this->last_used_at !== null && $this->last_used_at->gt(now()->subMinute())) {
            return;
        }

        $this->forceFill([
            'last_used_at' => now(),
            'expires_at' => now()->addDays(self::IDLE_DAYS),
            'ip' => $ip,
        ])->saveQuietly();
    }

    /** Signs every phone of this owner out (password changed, account disabled). */
    public static function revokeAllFor(User|InvestorPortalAccount $owner): void
    {
        static::query()
            ->where($owner instanceof User ? 'user_id' : 'investor_portal_account_id', $owner->getKey())
            ->delete();
    }
}
