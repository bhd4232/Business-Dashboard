<?php

use App\Support\SecretScrubber;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * A failed Meta sync stored the raw network error, and that message held the request URL with the access token.
 * New errors are cleaned as they happen; this cleans the ones already stored. There is nothing to undo.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('meta_ad_accounts')
            ->whereNotNull('last_sync_error')
            ->orderBy('id')
            ->select(['id', 'last_sync_error'])
            ->each(function (object $account): void {
                $clean = SecretScrubber::scrub((string) $account->last_sync_error);

                if ($clean !== $account->last_sync_error) {
                    DB::table('meta_ad_accounts')->where('id', $account->id)->update(['last_sync_error' => $clean]);
                }
            });
    }

    public function down(): void {}
};
