<?php

namespace Tests\Unit;

use App\Support\AiModelCatalog;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class AiModelCatalogTest extends TestCase
{
    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_it_knows_dated_snapshots_families_and_future_ends(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-29 10:00', 'Asia/Dhaka'));

        $this->assertTrue(AiModelCatalog::isRetired('claude-sonnet-4-5-20250929'));
        $this->assertTrue(AiModelCatalog::isRetired('imagen-4.0-generate-001'));
        $this->assertTrue(AiModelCatalog::isRetired('veo-3.0-generate-preview'));
        $this->assertTrue(AiModelCatalog::isRetired('models/dall-e-3'));
        $this->assertFalse(AiModelCatalog::isRetired('whisper-1'));
        $this->assertSame('gpt-transcribe', AiModelCatalog::notice('whisper-1')['replacement']);
        $this->assertNull(AiModelCatalog::notice('gemini-2.5-flash-image-unknown'));
        $this->assertNull(AiModelCatalog::notice('claude-haiku-4-5-20251001'));
        $this->assertNull(AiModelCatalog::notice(''));
        $this->assertStringContainsString('gpt-transcribe', (string) AiModelCatalog::message('whisper-1'));
    }

    public function test_an_end_far_in_the_future_is_not_mentioned_yet(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-09-01', 'Asia/Dhaka'));

        $this->assertNull(AiModelCatalog::notice('gemini-2.5-flash-image'));
        $this->assertTrue(AiModelCatalog::isRetired('claude-3-opus-20240229'));
    }
}
