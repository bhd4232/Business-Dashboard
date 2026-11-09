<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * The Android app's WebView defaults to 90% zoom (the dense Filament layout
 * is cramped at 100% on a phone). A normal mobile browser must keep the
 * page's own 100% viewport.
 */
class AppWebViewZoomTest extends TestCase
{
    public function test_the_android_webview_gets_the_90_percent_default_zoom(): void
    {
        $this->get('/admin/login', [
            'User-Agent' => 'Mozilla/5.0 (Linux; Android 14; Pixel 8 Build/AP1A; wv) AppleWebKit/537.36 (KHTML, like Gecko) Version/4.0 Chrome/131.0.0.0 Mobile Safari/537.36',
        ])
            ->assertOk()
            ->assertSee('id="zz-app-webview-zoom"', false)
            ->assertSee('html { zoom: 0.9; width: 111.1111%; }', false);
    }

    public function test_a_normal_mobile_browser_keeps_its_own_zoom(): void
    {
        $this->get('/admin/login', [
            'User-Agent' => 'Mozilla/5.0 (Linux; Android 14; Pixel 8) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Mobile Safari/537.36',
        ])
            ->assertOk()
            ->assertDontSee('id="zz-app-webview-zoom"', false);
    }
}
