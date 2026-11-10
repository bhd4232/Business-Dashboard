<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * A paired browser extension. The owner opens a short pairing code in the
 * admin panel; the extension exchanges it once for a long random token.
 * Only hashes are stored.
 */
class SupplierImportToken extends Model
{
    use BelongsToCompany;

    protected $fillable = [
        'company_id',
        'user_id',
        'label',
        'token_hash',
        'pairing_code_hash',
        'pairing_expires_at',
        'paired_at',
        'last_used_at',
    ];

    protected $casts = [
        'pairing_expires_at' => 'datetime',
        'paired_at' => 'datetime',
        'last_used_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return array{code: string, expires_at: Carbon} */
    public static function issuePairingCode(Company $company, ?User $user = null): array
    {
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $expires = now()->addMinutes(10);

        static::query()->create([
            'company_id' => $company->getKey(),
            'user_id' => $user?->getKey(),
            'pairing_code_hash' => self::codeHash($code),
            'pairing_expires_at' => $expires,
        ]);

        return ['code' => $code, 'expires_at' => $expires];
    }

    /** @return array{token: self, plain: string}|null */
    public static function exchangeCode(string $code, ?string $label = null): ?array
    {
        $token = static::withoutGlobalScopes()
            ->where('pairing_code_hash', self::codeHash($code))
            ->whereNull('paired_at')
            ->where('pairing_expires_at', '>', now())
            ->latest('id')
            ->first();

        if (! $token) {
            return null;
        }

        $plain = Str::random(64);

        $token->forceFill([
            'label' => $label,
            'token_hash' => hash('sha256', $plain),
            'pairing_code_hash' => null,
            'pairing_expires_at' => null,
            'paired_at' => now(),
        ])->save();

        return ['token' => $token, 'plain' => $plain];
    }

    public static function findByPlainToken(string $plain): ?self
    {
        if (strlen($plain) < 40) {
            return null;
        }

        return static::withoutGlobalScopes()
            ->where('token_hash', hash('sha256', $plain))
            ->whereNotNull('paired_at')
            ->first();
    }

    protected static function codeHash(string $code): string
    {
        return hash_hmac('sha256', trim($code), (string) config('app.key'));
    }
}
