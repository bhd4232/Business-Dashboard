<?php

namespace App\Models;

use App\Services\CompanyContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Notifications\DatabaseNotification as BaseDatabaseNotification;
use Illuminate\Support\Facades\Schema;

/**
 * Laravel's notifications row with an indexed company owner.
 *
 * The admin bell, its unread badge, the mobile notifications menu item and
 * "mark all as read"/"clear" all query User::notifications(), so scope that
 * one relation and every surface becomes company-aware at once. Global
 * notifications (app updates, release notes, deployment errors) keep a null
 * company_id and stay visible in every company.
 */
class DatabaseNotification extends BaseDatabaseNotification
{
    protected static bool $companyIdColumnExists = false;

    /**
     * During a rolling deploy the new code can answer before the migration
     * has run; until the column exists, behave like the old unscoped bell
     * instead of throwing "unknown column". Once it is found, the answer is
     * cached for the rest of the process.
     */
    protected static function hasCompanyIdColumn(): bool
    {
        if (self::$companyIdColumnExists) {
            return true;
        }

        return self::$companyIdColumnExists = Schema::hasColumn('notifications', 'company_id');
    }

    protected static function booted(): void
    {
        static::addGlobalScope('company', function (Builder $query): void {
            if (! self::hasCompanyIdColumn()) {
                return;
            }

            $context = app()->bound(CompanyContext::class)
                ? app(CompanyContext::class)
                : null;

            if (! $context) {
                return;
            }

            if ($context->deniesCompanyAccess()) {
                $query->whereNull('company_id');

                return;
            }

            if (! $context->hasCompany()) {
                // "All companies" (or a console/queue request with no
                // context): no filter.
                return;
            }

            $query->where(function (Builder $query) use ($context): void {
                $query
                    ->where('company_id', $context->id())
                    ->orWhereNull('company_id');
            });
        });

        static::creating(function (self $notification): void {
            if (! self::hasCompanyIdColumn() || $notification->company_id !== null) {
                return;
            }

            $data = $notification->data;

            $companyId = data_get($data, 'company_id')
                ?? data_get($data, 'alert_data.company_id')
                ?? data_get($data, 'viewData.company_id');

            if (is_numeric($companyId)) {
                $notification->forceFill(['company_id' => (int) $companyId]);
            }
        });
    }
}
