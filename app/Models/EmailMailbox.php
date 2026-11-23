<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Services\Email\Inbox\EmailMailboxAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * One email address staff read and answer in the Email inbox (owner request 2026-11-02). Mail reaches it through
 * the address behind webhooks/email/{mailbox}/{token} (a Cloudflare Email Routing Worker, see docs/email-inbox-setup.md);
 * it is sent through the SMTP account of the site it belongs to (Integrations → Email Setup). Only a hash of the
 * token is kept, so a token cannot be read back, only replaced.
 */
class EmailMailbox extends Model
{
    use BelongsToCompany;

    public const RECEIVE_WEBHOOK = 'webhook';

    /** The address only sends: no inbox is filled. */
    public const RECEIVE_NONE = 'none';

    /** What a mailbox does until the owner changes it on its settings page. */
    public const DEFAULT_SETTINGS = [
        'undo_send_seconds' => 10,
        'reading_pane' => 'right',
        'match_customers' => true,
        'load_remote_images' => false,
        'notify' => true,
        'signature_on_replies' => true,
        // Days a conversation stays in Trash before it is deleted for good; 0 keeps it until someone empties the Trash.
        'trash_days' => 30,
        // Off: the "Suggest reply" button is not offered. On: staff may press it to get an AI draft (text of that conversation goes to the AI service).
        'ai_suggest_reply' => false,
        // The AI answering received mail by itself (step 13): 'off', 'practice' (the answer is only written in the log) or 'live' (it is sent).
        'ai_auto_reply' => 'off',
        // The owner's own words: what the AI may answer, what it must hand to staff, what to say. Sent to the AI with every automatic run.
        'ai_auto_instructions' => '',
        // Minutes to wait after a message arrives, so a customer's second message is answered once and staff can step in first.
        'ai_auto_delay_minutes' => 5,
        // Most automatic runs this mailbox may start in one hour.
        'ai_auto_hourly_limit' => 10,
        // The reply ends with a short line saying an AI assistant wrote it.
        'ai_auto_disclose' => true,
    ];

    protected $fillable = [
        'company_id', 'storefront_setting_id', 'name', 'address', 'receive_mode', 'token_hash', 'token_issued_at',
        'last_received_at', 'signature', 'settings', 'is_active',
    ];

    protected $hidden = ['token_hash'];

    protected function casts(): array
    {
        return [
            'settings' => 'array',
            'is_active' => 'boolean',
            'last_received_at' => 'datetime',
            'token_issued_at' => 'datetime',
        ];
    }

    /** Only the mailboxes this person may open (owner request 2026-11-19); everything for a Super Admin or an unlimited person. */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return app(EmailMailboxAccess::class)->restrict($query, $user);
    }

    public function storefrontSetting(): BelongsTo
    {
        return $this->belongsTo(StorefrontSetting::class)->withoutGlobalScopes();
    }

    public function threads(): HasMany
    {
        return $this->hasMany(EmailThread::class, 'mailbox_id');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(EmailMessage::class, 'mailbox_id');
    }

    /** One behaviour setting, with the default when the owner never changed it. */
    public function setting(string $key): mixed
    {
        return ((array) $this->settings)[$key] ?? self::DEFAULT_SETTINGS[$key] ?? null;
    }

    public function receivesMail(): bool
    {
        return $this->is_active && $this->receive_mode === self::RECEIVE_WEBHOOK;
    }

    /** Makes a new secret, keeps its hash (the old secret stops working at once) and returns it: the only time it can be read. */
    public function issueToken(): string
    {
        $token = Str::random(48);

        $this->forceFill(['token_hash' => hash('sha256', $token), 'token_issued_at' => now()])->save();

        return $token;
    }

    public function tokenMatches(string $token): bool
    {
        return $this->token_hash !== null && $token !== '' && hash_equals($this->token_hash, hash('sha256', $token));
    }

    public function webhookUrl(string $token): string
    {
        return route('webhooks.email', ['mailbox' => $this->getKey(), 'token' => $token]);
    }
}
