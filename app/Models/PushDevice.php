<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PushDevice extends Model
{
    /** The full ERP app (and every device registered before ZamZam Mail existed). */
    public const APP_ERP = 'erp';

    /** ZamZam Mail, the staff email app (docs/mail-android-app-plan.md). */
    public const APP_MAIL = 'mail';

    /** The only alert kinds ZamZam Mail is sent. */
    public const MAIL_APP_ALERT_KINDS = ['email.received'];

    protected $fillable = [
        'user_id',
        'token',
        'token_hash',
        'device_id',
        'platform',
        'app',
        'app_version',
        'app_version_code',
        'is_active',
        'last_seen_at',
        'disabled_at',
        'last_error_code',
        'last_error_at',
    ];

    protected $hidden = [
        'token',
        'token_hash',
    ];

    protected function casts(): array
    {
        return [
            'token' => 'encrypted',
            'is_active' => 'boolean',
            'last_seen_at' => 'datetime',
            'disabled_at' => 'datetime',
            'last_error_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function appUpdateDeliveries(): HasMany
    {
        return $this->hasMany(AppUpdatePushDelivery::class);
    }
}
