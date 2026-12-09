<?php

namespace Tests\Feature;

use Tests\TestCase;

class AssetLinksTest extends TestCase
{
    private const FP = 'AA:BB:CC:DD:EE:FF:00:11:22:33:44:55:66:77:88:99:AA:BB:CC:DD:EE:FF:00:11:22:33:44:55:66:77:88:99';

    public function test_answers_404_until_a_fingerprint_is_set(): void
    {
        config(['ims.android_cert_sha256' => '']);

        $this->get('/.well-known/assetlinks.json')->assertNotFound();
    }

    public function test_ignores_a_malformed_fingerprint(): void
    {
        config(['ims.android_cert_sha256' => 'not-a-fingerprint']);

        $this->get('/.well-known/assetlinks.json')->assertNotFound();
    }

    public function test_serves_digital_asset_links_json(): void
    {
        config(['ims.android_cert_sha256' => strtolower(self::FP)]);

        $this->get('/.well-known/assetlinks.json')
            ->assertOk()
            ->assertJsonPath('0.relation.0', 'delegate_permission/common.handle_all_urls')
            ->assertJsonPath('0.target.namespace', 'android_app')
            ->assertJsonPath('0.target.package_name', 'com.zamzamint.invest')
            ->assertJsonPath('0.target.sha256_cert_fingerprints.0', self::FP);
    }
}
