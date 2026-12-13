<?php

namespace Tests\Feature;

use Illuminate\Database\Migrations\Migration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Production, 2026-12-12: a deploy stopped half-way through 2026_12_11_200400 (memory limit), so the next run failed
 * with "Duplicate column portal_is_open" and the later migrations stayed pending. These migrations must finish when
 * what they add is already (partly) there.
 */
class StorefrontMigrationsRerunTest extends TestCase
{
    use RefreshDatabase;

    private const MIGRATIONS = [
        '2026_12_11_200350_free_row_space_on_storefront_settings',
        '2026_12_11_200400_create_storefront_portal_tables',
        '2026_12_11_200500_add_company_profile_and_team_to_storefront',
        '2026_12_11_200600_add_request_details_and_testimonial_rating',
    ];

    public function test_running_again_over_an_applied_schema_changes_nothing_and_does_not_fail(): void
    {
        foreach (self::MIGRATIONS as $name) {
            $this->migration($name)->up();
        }

        $this->assertSchemaComplete();
    }

    public function test_a_half_applied_run_is_completed(): void
    {
        // What production had: the first portal column added, the rest of the three migrations missing.
        foreach (array_reverse(array_slice(self::MIGRATIONS, 1)) as $name) {
            $this->migration($name)->down();
        }
        Schema::table('storefront_settings', fn ($table) => $table->boolean('portal_is_open')->default(false));
        Schema::table('leads', fn ($table) => $table->json('request_details')->nullable());

        foreach (self::MIGRATIONS as $name) {
            $this->migration($name)->up();
        }

        $this->assertSchemaComplete();
    }

    public function test_down_then_up_round_trips(): void
    {
        foreach (array_reverse(self::MIGRATIONS) as $name) {
            $this->migration($name)->down();
        }
        foreach (array_reverse(self::MIGRATIONS) as $name) {
            $this->migration($name)->down();
        }
        foreach (self::MIGRATIONS as $name) {
            $this->migration($name)->up();
        }

        $this->assertSchemaComplete();
    }

    private function assertSchemaComplete(): void
    {
        $this->assertTrue(Schema::hasColumns('storefront_settings', [
            'portal_is_open', 'portal_domain_rating', 'portal_dr_checked_at', 'portal_contact_phone',
            'portal_contact_whatsapp', 'portal_contact_email', 'portal_niches',
            'legal_name', 'offices', 'registration_details', 'contact_emails', 'google_maps_embed_url',
            'geo_latitude', 'geo_longitude',
        ]));
        $this->assertTrue(Schema::hasTable('storefront_portal_requests'));
        $this->assertTrue(Schema::hasIndex('storefront_portal_requests', 'sf_portal_requests_status_idx'));
        $this->assertTrue(Schema::hasTable('storefront_team_members'));
        $this->assertTrue(Schema::hasIndex('storefront_team_members', 'sf_team_members_listing_idx'));
        $this->assertTrue(Schema::hasColumn('leads', 'request_details'));
        $this->assertTrue(Schema::hasColumns('storefront_testimonials', ['rating', 'source']));
    }

    private function migration(string $name): Migration
    {
        return require database_path("migrations/{$name}.php");
    }
}
