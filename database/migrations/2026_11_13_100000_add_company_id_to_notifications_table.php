<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Gives every notification an indexed company owner so the admin bell,
 * unread badge, mobile menu item and mark-all-read/clear can be filtered to
 * the active company. Global notifications keep a null company_id.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('notifications') || Schema::hasColumn('notifications', 'company_id')) {
            return;
        }

        Schema::table('notifications', function (Blueprint $table): void {
            $table->unsignedBigInteger('company_id')->nullable()->after('notifiable_id');
            $table->index('company_id', 'notifications_company_id_index');
        });

        // Existing rows predate the column. BusinessAlert already stored the
        // company under alert_data; Filament's sendToDatabase() callers store
        // it under viewData. Backfill both so switching companies is clean
        // immediately, without asking the owner to clear the bell.
        DB::table('notifications')
            ->select(['id', 'data'])
            ->chunkById(500, function ($rows): void {
                foreach ($rows as $row) {
                    $data = json_decode((string) $row->data, true);

                    if (! is_array($data)) {
                        continue;
                    }

                    $companyId = data_get($data, 'company_id')
                        ?? data_get($data, 'alert_data.company_id')
                        ?? data_get($data, 'viewData.company_id');

                    // Bell action URLs were stored absolute on whatever
                    // storefront/reseller host created the alert. Keep only
                    // the admin path so a click stays on the ERP (the
                    // Android app and the desktop bell both use it).
                    $dataChanged = false;

                    $actions = is_array($data['actions'] ?? null) ? $data['actions'] : [];

                    foreach ($actions as $index => $action) {
                        $url = is_array($action) ? ($action['url'] ?? null) : null;

                        if (! is_string($url) || $url === '' || str_starts_with($url, '/')) {
                            continue;
                        }

                        $parts = parse_url($url);
                        $path = is_array($parts) ? (string) ($parts['path'] ?? '') : '';

                        if (! str_starts_with($path, '/admin')) {
                            continue;
                        }

                        if (isset($parts['query']) && $parts['query'] !== '') {
                            $path .= '?'.$parts['query'];
                        }

                        if ($path !== $url) {
                            $data['actions'][$index]['url'] = $path;
                            $dataChanged = true;
                        }
                    }

                    $update = [];

                    if (is_numeric($companyId)) {
                        $update['company_id'] = (int) $companyId;
                    }

                    if ($dataChanged) {
                        $update['data'] = json_encode($data);
                    }

                    if ($update !== []) {
                        DB::table('notifications')
                            ->where('id', $row->id)
                            ->update($update);
                    }
                }
            });
    }

    public function down(): void
    {
        if (! Schema::hasTable('notifications') || ! Schema::hasColumn('notifications', 'company_id')) {
            return;
        }

        Schema::table('notifications', function (Blueprint $table): void {
            $table->dropIndex('notifications_company_id_index');
            $table->dropColumn('company_id');
        });
    }
};
