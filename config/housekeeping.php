<?php

return [
    // The daily clean-up (storage:tidy), at this time of day. After the backups (02:00) and
    // before the email trash purge, so a backup never competes with it for the disk.
    'schedule_time' => env('HOUSEKEEPING_TIME', '04:20'),

    // Compiled Blade views are rebuilt from the templates on the next request, so anything
    // older than this is safe to drop.
    'views_hours' => (int) env('HOUSEKEEPING_VIEWS_HOURS', 24),

    // Files a browser uploaded but the form never saved (Livewire's temporary uploads).
    'livewire_tmp_hours' => (int) env('HOUSEKEEPING_LIVEWIRE_HOURS', 24),

    // File sessions are removed this long after the session lifetime (SESSION_LIFETIME).
    'sessions_extra_hours' => (int) env('HOUSEKEEPING_SESSIONS_EXTRA_HOURS', 24),

    // Where the log files are (a setting so a test can point it at a scratch folder).
    'logs_path' => storage_path('logs'),

    // Daily log files older than this are deleted (the same number as the "daily" log channel).
    'log_keep_days' => (int) env('LOG_DAILY_DAYS', 14),

    // A single laravel.log (LOG_STACK=single) grows for ever: above this size it is renamed to
    // laravel-{date}.log, so the rule above keeps it from filling the disk. 0 = never.
    'log_rotate_mb' => (int) env('HOUSEKEEPING_LOG_ROTATE_MB', 100),

    // Free-space alert (storage:check, every hour). Either limit being crossed alerts the
    // Super Admins: once, then a reminder every remind_hours while it stays low.
    'disk' => [
        'warn_free_percent' => (int) env('DISK_WARN_FREE_PERCENT', 15),
        'warn_free_mb' => (int) env('DISK_WARN_FREE_MB', 2048),
        'remind_hours' => 12,
    ],
];
