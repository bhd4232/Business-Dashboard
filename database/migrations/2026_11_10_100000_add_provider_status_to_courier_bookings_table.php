<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Guarded: MySQL cannot roll back a column added by a run that stopped half way.
        if (! Schema::hasColumn('courier_bookings', 'provider_status')) {
            Schema::table('courier_bookings', function (Blueprint $table): void {
                // What the courier itself last said ("pending", "hold", "delivered_approval_pending", ...), before we fold it
                // into our shorter list. The 30-minute check writes a new activity line only when this or our status changes.
                $table->string('provider_status', 120)->nullable()->after('status');
            });
        }

        // Start every booking from the last thing its courier said, so the first check after this update does not
        // repeat a line the order's activity already has.
        DB::table('courier_status_logs')
            ->select(['courier_booking_id', 'note', 'id'])
            ->where('note', 'like', 'Synced from %: %')
            ->orderBy('id')
            ->each(function (object $log): void {
                $raw = trim((string) substr((string) $log->note, (int) strpos((string) $log->note, ': ') + 2));

                if ($raw !== '') {
                    DB::table('courier_bookings')->where('id', $log->courier_booking_id)->update(['provider_status' => mb_substr($raw, 0, 120)]);
                }
            });
    }

    public function down(): void
    {
        if (Schema::hasColumn('courier_bookings', 'provider_status')) {
            Schema::table('courier_bookings', function (Blueprint $table): void {
                $table->dropColumn('provider_status');
            });
        }
    }
};
