<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * A channel in Trash (owner request 2026-11-01, plan T4b) behaves exactly like a
 * deleted one did: it receives nothing and sends nothing, and the conversations
 * and messages it archived stay. Every webhook, job and service that looks a
 * channel up with `withoutGlobalScopes()` therefore adds `->withoutTrashed()`
 * (tests/Feature/CrmTrashTest guards this by scanning the code). The relations
 * from a conversation, a contact or a broadcast stay on the default scope, so
 * `$conversation->channel` is null while the channel is in Trash and the
 * existing "no active channel" guards apply; Restore brings it all back.
 */
class ConversationChannel extends Model
{
    use BelongsToCompany, SoftDeletes;

    public const PROVIDERS = [
        'whatsapp' => 'WhatsApp Cloud API',
        'messenger' => 'Facebook Messenger',
    ];

    // 'cloud_api' (manual credential-entry, today's default) | 'coexistence'
    // (connected via Meta Embedded Signup - phone app keeps working too).
    public const CONNECTION_TYPES = [
        'cloud_api' => 'Cloud API (manual)',
        'coexistence' => 'WhatsApp Business App (Coexistence)',
        'web' => 'WhatsApp Web (QR login archive)',
    ];

    /** Meta's one-time syncs for a Business App number, in the order Meta documents them. */
    public const BUSINESS_APP_SYNC_STEPS = ['smb_app_state_sync', 'history'];

    /** Meta allows this long after connecting to ask for them; after that the business starts again. */
    public const BUSINESS_APP_SYNC_HOURS = 24;

    /** Limits for replies on a QR-linked number: [lowest, highest, default]. The bridge holds them inside the same bounds. */
    public const WEB_SEND_LIMITS = [
        'gap_seconds' => [5, 120, 8],
        'per_hour' => [1, 120, 60],
        'per_day' => [1, 1000, 300],
    ];

    // Lifecycle reported by the whatsapp-bridge service for 'web' channels.
    public const WEB_STATUSES = [
        'pending' => 'Waiting for QR scan',
        'qr' => 'Scan the QR code',
        'qr_expired' => 'QR code expired',
        'connected' => 'Connected',
        'logged_out' => 'Logged out',
        'banned' => 'Banned by WhatsApp',
        'replaced' => 'Opened on another bridge',
        'error' => 'Bridge error',
    ];

    protected $fillable = [
        'company_id', 'provider', 'connection_type', 'business_app_sync',
        'web_status', 'web_phone', 'web_connected_at', 'web_disconnected_at', 'web_history_synced_at',
        'web_send_enabled', 'web_ai_enabled', 'web_send_accepted_at', 'web_send_accepted_by',
        'web_send_limits', 'web_send_paused_at', 'web_send_pause_reason',
        'external_id', 'waba_id', 'display_name',
        'access_token', 'app_secret', 'verify_token',
        'auto_create_leads', 'is_active',
        'webhook_verified_at', 'webhook_subscribed_at', 'last_webhook_at',
        'last_inbound_at', 'last_outbound_at', 'last_health_at',
        'last_error_source', 'last_error_at', 'last_error',
    ];

    protected $hidden = [
        'access_token',
        'app_secret',
        'verify_token',
    ];

    protected $casts = [
        'access_token' => 'encrypted',
        'app_secret' => 'encrypted',
        'auto_create_leads' => 'boolean',
        'is_active' => 'boolean',
        'webhook_verified_at' => 'datetime',
        'webhook_subscribed_at' => 'datetime',
        'last_webhook_at' => 'datetime',
        'last_inbound_at' => 'datetime',
        'last_outbound_at' => 'datetime',
        'last_health_at' => 'datetime',
        'last_error_at' => 'datetime',
        'web_connected_at' => 'datetime',
        'web_disconnected_at' => 'datetime',
        'web_history_synced_at' => 'datetime',
        'web_send_enabled' => 'boolean',
        'web_ai_enabled' => 'boolean',
        'web_send_accepted_at' => 'datetime',
        'web_send_limits' => 'array',
        'web_send_paused_at' => 'datetime',
        'business_app_sync' => 'array',
    ];

    protected static function booted(): void
    {
        static::updating(function (ConversationChannel $channel): void {
            if ($channel->isDirty(['provider', 'external_id', 'waba_id', 'access_token'])) {
                $channel->webhook_subscribed_at = null;
            }

            if ($channel->isDirty(['provider', 'app_secret', 'verify_token'])) {
                $channel->webhook_verified_at = null;
            }

            if ($channel->isDirty(['provider', 'external_id', 'waba_id'])) {
                $channel->last_webhook_at = null;
                $channel->last_inbound_at = null;
                $channel->last_outbound_at = null;
                $channel->last_health_at = null;
                $channel->last_error_source = null;
                $channel->last_error_at = null;
                $channel->last_error = null;
            }
        });
    }

    public function conversations(): HasMany
    {
        return $this->hasMany(Conversation::class, 'channel_id');
    }

    public function isCoexistence(): bool
    {
        return $this->connection_type === 'coexistence';
    }

    /** @return array<string, mixed> */
    public function businessAppSync(): array
    {
        return (array) ($this->business_app_sync ?? []);
    }

    /** @return array<int, string> Meta's one-time syncs that were never accepted for this number. */
    public function pendingBusinessAppSyncSteps(): array
    {
        $state = $this->businessAppSync();

        return array_values(array_filter(
            self::BUSINESS_APP_SYNC_STEPS,
            fn (string $step): bool => blank(data_get($state, $step.'.requested_at')),
        ));
    }

    /** Meta's 24 hours after connecting are over and something was never asked for. */
    public function businessAppSyncExpired(): bool
    {
        $connectedAt = $this->businessAppSync()['connected_at'] ?? null;

        return filled($connectedAt)
            && $this->pendingBusinessAppSyncSteps() !== []
            && Carbon::parse($connectedAt)->addHours(self::BUSINESS_APP_SYNC_HOURS)->isPast();
    }

    /**
     * Changes the sync state under a row lock: history chunks can be imported side by side.
     *
     * @param  Closure(array<string, mixed>): array<string, mixed>  $change
     */
    public function updateBusinessAppSync(Closure $change): void
    {
        DB::transaction(function () use ($change): void {
            $row = static::withoutGlobalScopes()->withoutTrashed()->lockForUpdate()->find($this->getKey());

            if ($row === null) {
                return;
            }

            $row->forceFill(['business_app_sync' => $change($row->businessAppSync())])->saveQuietly();
            $this->setAttribute('business_app_sync', $row->business_app_sync);
            $this->syncOriginalAttribute('business_app_sync');
        });
    }

    /**
     * Linked by WhatsApp Web QR login: an archive of the phone app's chats.
     * Read-only unless replies were turned on for the number (web_send_enabled).
     */
    public function isWeb(): bool
    {
        return $this->connection_type === 'web';
    }

    /** @return array{gap_seconds: int, per_hour: int, per_day: int} */
    public function webSendLimits(): array
    {
        $saved = (array) $this->web_send_limits;

        return collect(self::WEB_SEND_LIMITS)->map(function (array $bounds, string $key) use ($saved): int {
            [$lowest, $highest, $default] = $bounds;
            $value = (int) ($saved[$key] ?? 0);

            return $value > 0 ? max($lowest, min($highest, $value)) : $default;
        })->all();
    }

    public function verifySignature(string $payload, ?string $signatureHeader): bool
    {
        if (blank($this->app_secret) || blank($signatureHeader)) {
            return false;
        }

        if (preg_match('/\Asha256=([a-f0-9]{64})\z/D', (string) $signatureHeader, $matches) !== 1) {
            return false;
        }

        return hash_equals(hash_hmac('sha256', $payload, (string) $this->app_secret), $matches[1]);
    }

    public function markWebhookVerified(): void
    {
        $this->forceFill(['webhook_verified_at' => now()])->saveQuietly();
    }

    public function markWebhookSubscribed(): void
    {
        $this->forceFill(['webhook_subscribed_at' => now()])->saveQuietly();
    }

    public function markWebhookReceived(): void
    {
        $this->forceFill(['last_webhook_at' => now()])->saveQuietly();
    }

    public function markInboundReceived(): void
    {
        $this->forceFill(['last_inbound_at' => now()])->saveQuietly();
        $this->clearDiagnosticError('webhook');
    }

    public function markOutboundSent(): void
    {
        $this->forceFill(['last_outbound_at' => now()])->saveQuietly();
        $this->clearDiagnosticError('outbound');
    }

    public function markHealthChecked(): void
    {
        $this->forceFill(['last_health_at' => now()])->saveQuietly();
        $this->clearDiagnosticError('connection');
    }

    public function recordDiagnosticError(string $message, string $source = 'general'): void
    {
        $safe = trim(Str::limit(preg_replace([
            '/access[_ -]?token\s*[:=]\s*[^\s,;]+/iu',
            '/bearer\s+[a-z0-9._-]+/iu',
            '/EAA[A-Za-z0-9_-]{20,}/',
        ], ['access token [redacted]', 'Bearer [redacted]', '[redacted token]'], $message) ?? 'Meta request failed.', 2000, ''));

        $this->forceFill([
            'last_error_source' => Str::limit($source, 50, ''),
            'last_error_at' => now(),
            'last_error' => $safe !== '' ? $safe : 'Meta request failed. Check the channel setup.',
        ])->saveQuietly();
    }

    public function clearDiagnosticError(?string $source = null): void
    {
        $this->refresh();

        if ($source !== null && $this->last_error_source !== $source) {
            return;
        }

        $this->forceFill([
            'last_error_source' => null,
            'last_error_at' => null,
            'last_error' => null,
        ])->saveQuietly();
    }

    public function diagnosticStatus(): string
    {
        if (! $this->is_active) {
            return 'Inactive';
        }

        if ($this->isWeb()) {
            return self::WEB_STATUSES[$this->web_status ?? 'pending'] ?? 'Not tested';
        }

        if (filled($this->last_error)) {
            return 'Needs attention';
        }

        if ($this->provider === 'whatsapp') {
            if ($this->last_inbound_at) {
                return 'Inbound confirmed';
            }

            if ($this->webhook_verified_at && $this->webhook_subscribed_at) {
                return 'Configured';
            }

            if ($this->webhook_subscribed_at) {
                return 'Verify callback';
            }

            if ($this->webhook_verified_at) {
                return 'Subscribe app';
            }
        }

        if ($this->last_inbound_at) {
            return 'Inbound confirmed';
        }

        if ($this->last_health_at || $this->last_webhook_at || $this->last_outbound_at) {
            return 'Connected';
        }

        if ($this->webhook_verified_at) {
            return 'Callback verified';
        }

        return 'Not tested';
    }
}
