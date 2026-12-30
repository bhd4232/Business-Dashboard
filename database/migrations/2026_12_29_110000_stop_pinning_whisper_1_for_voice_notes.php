<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * OpenAI switches `whisper-1` off on 26 Feb 2027. Companies that use OpenAI's
 * own endpoint (no voice Base URL) had it saved only because it was the
 * default: blank now means "the current default for this endpoint". A custom
 * endpoint keeps the model its owner chose.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('companies')->select(['id', 'settings'])->orderBy('id')->each(function (object $company): void {
            $settings = json_decode((string) $company->settings, true);

            if (! is_array($settings)) {
                return;
            }

            $changed = false;
            $clear = function (array &$tool) use (&$changed): void {
                if (($tool['voice_model'] ?? null) === 'whisper-1' && blank($tool['voice_base_url'] ?? null)) {
                    $tool['voice_model'] = '';
                    $changed = true;
                }
            };

            if (is_array($settings['ai'] ?? null)) {
                $clear($settings['ai']);
            }

            foreach (is_array($settings['ai_tools'] ?? null) ? array_keys($settings['ai_tools']) : [] as $key) {
                if (is_array($settings['ai_tools'][$key])) {
                    $clear($settings['ai_tools'][$key]);
                }
            }

            if ($changed) {
                DB::table('companies')->where('id', $company->id)->update(['settings' => json_encode($settings)]);
            }
        });
    }

    public function down(): void
    {
        // Nothing to restore: blank and the old default behave the same on a custom endpoint.
    }
};
