<?php

namespace Tests\Feature;

use App\Support\StorefrontErrorPages;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\TestCase;

class SecurityHardeningTest extends TestCase
{
    public function test_every_response_carries_the_baseline_security_headers(): void
    {
        Route::get('/_test/security-headers', fn () => 'ok')->middleware('web');

        $this->get('/_test/security-headers')
            ->assertOk()
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->assertHeader('Permissions-Policy', 'geolocation=(), microphone=(), camera=()');
    }

    public function test_the_admin_panel_does_not_forbid_the_camera_the_scan_pages_use(): void
    {
        // The panel has its own middleware list, without SecurityHeaders' camera=(). Adding it there would switch the
        // camera off for Scan parcels / Scan returns.
        $response = $this->get('/admin/login')->assertOk();

        $this->assertStringNotContainsString('camera=()', (string) $response->headers->get('Permissions-Policy'));
    }

    public function test_the_android_app_declares_the_camera_for_the_scan_pages(): void
    {
        $manifest = File::get(base_path('android/app/src/erp/AndroidManifest.xml'));

        $this->assertStringContainsString('android.permission.CAMERA', $manifest);
        $this->assertStringContainsString('android:name="android.hardware.camera" android:required="false"', $manifest);
    }

    public function test_responses_carry_a_script_safe_content_security_policy(): void
    {
        Route::get('/_test/csp', fn () => 'ok')->middleware('web');

        $this->get('/_test/csp')
            ->assertOk()
            ->assertHeader('Content-Security-Policy', "frame-ancestors 'self'; base-uri 'self'; object-src 'none'")
            ->assertHeader('Content-Security-Policy-Report-Only');
    }

    public function test_a_response_that_sets_its_own_content_security_policy_keeps_it(): void
    {
        Route::get('/_test/own-csp', fn () => response('ok')->header('Content-Security-Policy', "default-src 'none'; sandbox"))
            ->middleware('web');

        $this->get('/_test/own-csp')
            ->assertHeader('Content-Security-Policy', "default-src 'none'; sandbox");
    }

    public function test_hsts_is_sent_only_over_https(): void
    {
        Route::get('/_test/hsts', fn () => 'ok')->middleware('web');

        $this->get('https://localhost/_test/hsts')
            ->assertHeader('Strict-Transport-Security', 'max-age=31536000');

        $this->get('http://localhost/_test/hsts')
            ->assertHeaderMissing('Strict-Transport-Security');
    }

    public function test_hsts_covers_subdomains_only_when_the_owner_switches_it_on(): void
    {
        Route::get('/_test/hsts-sub', fn () => 'ok')->middleware('web');

        config(['security.hsts_include_subdomains' => true]);
        $this->get('https://localhost/_test/hsts-sub')
            ->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
    }

    public function test_sensitive_storefront_and_webhook_routes_are_throttled(): void
    {
        foreach ([
            'storefront.preview.account.login.store',
            'storefront.preview.account.register.store',
            'storefront.preview.account.forgot-password.store',
            'storefront.preview.account.reset-password.store',
            'storefront.preview.account.password.update',
            'storefront.account.password.update',
            'webhooks.meta.handle',
        ] as $name) {
            $middleware = Route::getRoutes()->getByName($name)?->gatherMiddleware() ?? [];

            $this->assertNotEmpty(
                array_filter($middleware, fn ($entry): bool => is_string($entry) && str_starts_with($entry, 'throttle:')),
                "Route [{$name}] has no throttle middleware.",
            );
        }
    }

    public function test_robots_txt_is_served_by_the_app_not_as_a_static_file(): void
    {
        // /robots.txt answers per domain (SeoFilesController): the app's own
        // domain keeps "Disallow: /admin" and "/livewire", a storefront domain
        // adds its sitemap (StorefrontSeoTest). A static public/robots.txt
        // must not come back -- the web server would serve it instead of the route.
        $this->assertFileDoesNotExist(public_path('robots.txt'));

        // Nor may nginx answer it: a "location = /robots.txt" block without a fallback
        // turns the missing file into a 404 that crawlers read as "no rules",
        // even though Laravel (via error_page 404 /index.php) produced the body.
        $this->assertStringNotContainsString('location = /robots.txt {', (string) file_get_contents(base_path('nginx.template.conf')));
    }

    public function test_an_unhandled_storefront_exception_in_production_shows_a_generic_page_not_a_stack_trace(): void
    {
        $this->app['env'] = 'production';
        config(['app.debug' => false]);

        Route::get('/_test/boom', function (): never {
            throw new \RuntimeException('Something exploded with a secret file path.');
        });

        $response = $this->get('/_test/boom');

        $response->assertStatus(500);
        $response->assertSeeText('Something went wrong');
        $response->assertDontSeeText('Something exploded with a secret file path.');
        $response->assertDontSeeText(__FILE__);
    }

    public function test_a_404_in_production_shows_the_generic_storefront_page(): void
    {
        $this->app['env'] = 'production';
        config(['app.debug' => false]);

        $response = $this->get('/this-route-does-not-exist-at-all');

        $response->assertStatus(404);
        $response->assertSeeText('Page not found');
    }

    /**
     * Everything the production exception handler must leave completely
     * alone (Filament's own error handling, Livewire's AJAX updates,
     * API/webhook JSON responses) — tested directly against the
     * classification logic rather than through a real thrown-exception HTTP
     * round trip, since Laravel's own default exception rendering behaves
     * differently under PHPUnit than in a real request and is not what this
     * is meant to verify.
     */
    public function test_storefront_error_page_does_not_apply_to_admin_livewire_api_or_webhook_requests(): void
    {
        $this->assertFalse(StorefrontErrorPages::appliesTo(Request::create('/admin')));
        $this->assertFalse(StorefrontErrorPages::appliesTo(Request::create('/admin/orders')));
        $this->assertFalse(StorefrontErrorPages::appliesTo(Request::create('/api/whatever')));
        $this->assertFalse(StorefrontErrorPages::appliesTo(Request::create('/webhooks/woocommerce/1')));

        $livewireRequest = Request::create('/livewire-abc123/update');
        $livewireRequest->headers->set('X-Livewire', '1');
        $this->assertFalse(StorefrontErrorPages::appliesTo($livewireRequest));

        $jsonRequest = Request::create('/some-storefront-route');
        $jsonRequest->headers->set('Accept', 'application/json');
        $this->assertFalse(StorefrontErrorPages::appliesTo($jsonRequest));
    }

    public function test_storefront_error_page_applies_to_a_plain_storefront_page_request(): void
    {
        $this->assertTrue(StorefrontErrorPages::appliesTo(Request::create('/some-company-storefront-page')));
        $this->assertTrue(StorefrontErrorPages::appliesTo(Request::create('/cart')));
    }

    public function test_storefront_error_page_status_falls_back_to_500_for_anything_not_in_the_covered_list(): void
    {
        $this->assertSame(404, StorefrontErrorPages::statusFor(new NotFoundHttpException));
        $this->assertSame(500, StorefrontErrorPages::statusFor(new \RuntimeException('whatever')));
    }

    /**
     * Regression test for a real production bug: a webhook route that threw
     * a 403 (e.g. WooCommerceWebhookController's signature check) rendered
     * this app's OWN branded "Access denied" storefront page instead of
     * Laravel's normal handling, even though StorefrontErrorPages::appliesTo()
     * correctly said not to intervene. Root cause: Laravel's exception
     * handler auto-discovers views at the exact conventional path
     * resources/views/errors/{status}.blade.php (the "errors::" view
     * namespace, registered by RegisterErrorViewPaths) for ANY
     * HTML-rendering exception app-wide — completely independent of
     * bootstrap/app.php's withExceptions() closure returning null. Simply
     * excluding a request in appliesTo() was not enough; the fix moved
     * these views to storefront.errors.* (a path Laravel never
     * auto-discovers) so they're only ever reachable through the explicit
     * render() call for genuinely-included (storefront) requests.
     */
    public function test_a_403_on_an_excluded_route_never_renders_the_branded_storefront_page(): void
    {
        $this->app['env'] = 'production';
        config(['app.debug' => false]);

        // CSRF exemption for real webhook routes is tested elsewhere
        // (bootstrap/app.php's validateCsrfTokens list) — irrelevant here.
        $this->withoutMiddleware(PreventRequestForgery::class);

        Route::post('/webhooks/_test-boom', function (): never {
            abort(403);
        })->middleware('web');

        $response = $this->post('/webhooks/_test-boom');

        $response->assertStatus(403);
        $response->assertDontSeeText('Access denied');
        $response->assertDontSeeText("You don't have permission to view this page.");
    }

    /**
     * SEC-01: nginx runs only the front controller as PHP. A ".php" file that
     * reaches public/storage through an upload must never be executed.
     */
    public function test_nginx_runs_only_the_front_controller_as_php(): void
    {
        foreach (['nginx.template.conf', 'docker/nginx.conf'] as $file) {
            $config = (string) file_get_contents(base_path($file));

            // PHP runs only from exact-match locations: the front controller
            // and the supplier-import media route, which pins SCRIPT_FILENAME
            // to index.php. No pattern location may hand a file to PHP.
            preg_match_all('/location ([^{]+)\{[^}]*fastcgi_pass/', $config, $handlers);
            foreach ($handlers[1] as $location) {
                $this->assertStringStartsWith('=', trim($location), "{$file}: PHP handler '{$location}' must be an exact-match location");
            }
            $this->assertSame(2, count($handlers[1]), "{$file}: the front controller and the media route only");
            $this->assertSame(1, substr_count($config, '$fastcgi_script_name'), "{$file}: only the front controller takes the file name from the address");
            $this->assertMatchesRegularExpression('/location = \/index\.php \{[^}]*fastcgi_pass/', $config, $file);
            $this->assertMatchesRegularExpression('/location = \/api\/v1\/purchase-import\/media \{(?:(?!\n        \}\n).)*?SCRIPT_FILENAME \$realpath_root\/index\.php;/s', $config, $file);
            $this->assertMatchesRegularExpression('/location ~ \\\.php\$ \{\s*return 404;\s*\}/', $config, $file);
        }
    }

    /**
     * SEC-05: an uploaded SVG can carry a script. Opened by its own address it
     * must be served with a policy that stops scripts, and Livewire must not
     * show a temporary SVG upload from this domain.
     */
    public function test_an_uploaded_svg_cannot_run_a_script_on_this_domain(): void
    {
        foreach (['nginx.template.conf', 'docker/nginx.conf'] as $file) {
            $config = (string) file_get_contents(base_path($file));

            $this->assertMatchesRegularExpression(
                '/location ~\* \^\/storage\/\.\*\\\.svgz\?\$ \{[^}]*Content-Security-Policy "[^"]*sandbox[^"]*" always;[^}]*nosniff/',
                $config,
                $file,
            );
        }

        $this->assertNotContains('svg', config('livewire.temporary_file_upload.preview_mimes'));
    }

    public function test_no_upload_field_promises_more_than_the_server_accepts(): void
    {
        // Livewire's temporary-upload rule (and nginx / PHP behind it) is the
        // real ceiling; a field with a higher maxSize() just fails to upload.
        preg_match('/max:(\d+)/', implode(',', (array) config('livewire.temporary_file_upload.rules')), $limit);
        $ceiling = (int) $limit[1];
        $this->assertGreaterThan(0, $ceiling);

        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(app_path('Filament'), \FilesystemIterator::SKIP_DOTS));

        foreach ($files as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }

            preg_match_all('/->maxSize\((\d+)\)/', (string) file_get_contents($file->getPathname()), $sizes);

            foreach ($sizes[1] as $size) {
                $this->assertLessThanOrEqual($ceiling, (int) $size, $file->getPathname().' allows '.$size.' KB.');
            }
        }
    }
}
