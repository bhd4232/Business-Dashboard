<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One run of "Import mail from another mailbox (IMAP)" in Email inbox settings: which mail account, how far it got, what it
 * counted. The password is encrypted, kept only while the run lasts, and emptied when it ends. Company-owned.
 */
class EmailImport extends Model
{
    use BelongsToCompany;

    public const QUEUED = 'queued';

    public const RUNNING = 'running';

    public const DONE = 'done';

    public const FAILED = 'failed';

    protected $fillable = [
        'company_id', 'mailbox_id', 'user_id', 'host', 'port', 'username', 'password', 'status', 'plan', 'position', 'last_uid',
        'total', 'imported', 'skipped', 'failed', 'error', 'started_at', 'finished_at',
    ];

    protected $hidden = ['password'];

    protected function casts(): array
    {
        return [
            'password' => 'encrypted',
            'plan' => 'array',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    public function mailbox(): BelongsTo
    {
        return $this->belongsTo(EmailMailbox::class, 'mailbox_id');
    }

    public function isActive(): bool
    {
        return in_array($this->status, [self::QUEUED, self::RUNNING], true);
    }

    /** How many of the messages found are done (imported, already held, or unreadable). */
    public function processed(): int
    {
        return $this->imported + $this->skipped + $this->failed;
    }
}
