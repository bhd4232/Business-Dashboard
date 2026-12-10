<?php

namespace Tests\Feature\Api;

use App\Http\Middleware\AuthenticateMobileApp;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class MobileAppRouteGuardTest extends TestCase
{
    /**
     * Routes under api/v1/app/* that are intentionally reachable without a Bearer token.
     * Adding any new unauthenticated mobile API route must be an explicit decision here.
     *
     * @var list<string>
     */
    private const ALLOWED_PUBLIC_ROUTES = [
        'api/v1/app/auth/login',
        'api/v1/app/auth/code-options',
        'api/v1/app/auth/code/send',
        'api/v1/app/auth/code/verify',
        'api/v1/app/auth/password/send',
        'api/v1/app/auth/password/reset',
        // C6: joining with an office invite link; the link's token is the proof, a code follows.
        'api/v1/app/join/info',
        'api/v1/app/join/code/send',
        'api/v1/app/join/code/verify',
        'api/v1/app/join/complete',
    ];

    public function test_office_and_investor_routes_enforce_side_specific_authentication(): void
    {
        $routes = $this->mobileAppRoutes();
        $this->assertNotEmpty($routes, 'Expected mobile app routes under api/v1/app/*');

        $officeMiddleware = AuthenticateMobileApp::class.':office';
        $investorMiddleware = AuthenticateMobileApp::class.':investor';

        $officeMissing = [];
        $investorMissing = [];

        foreach ($routes as $route) {
            $uri = $route->uri();
            $middleware = $route->gatherMiddleware();

            if (str_starts_with($uri, 'api/v1/app/office/') || $uri === 'api/v1/app/office') {
                if (! in_array($officeMiddleware, $middleware, true)) {
                    $officeMissing[] = $this->describeRoute($route);
                }
            }

            if (str_starts_with($uri, 'api/v1/app/investor/') || $uri === 'api/v1/app/investor') {
                if (! in_array($investorMiddleware, $middleware, true)) {
                    $investorMissing[] = $this->describeRoute($route);
                }
            }
        }

        $this->assertSame([], $officeMissing, 'Office routes missing AuthenticateMobileApp:office: '.implode(', ', $officeMissing));
        $this->assertSame([], $investorMissing, 'Investor routes missing AuthenticateMobileApp:investor: '.implode(', ', $investorMissing));
    }

    public function test_only_explicitly_listed_mobile_app_routes_are_public(): void
    {
        $unexpectedPublic = [];

        foreach ($this->mobileAppRoutes() as $route) {
            $middleware = $route->gatherMiddleware();
            $hasAuth = false;

            foreach ($middleware as $entry) {
                if (is_string($entry) && ($entry === AuthenticateMobileApp::class || str_starts_with($entry, AuthenticateMobileApp::class.':'))) {
                    $hasAuth = true;
                    break;
                }
            }

            if (! $hasAuth && ! in_array($route->uri(), self::ALLOWED_PUBLIC_ROUTES, true)) {
                $unexpectedPublic[] = $this->describeRoute($route);
            }
        }

        $this->assertSame([], $unexpectedPublic, 'Unexpected public mobile app routes without AuthenticateMobileApp: '.implode(', ', $unexpectedPublic));
    }

    public function test_every_mutating_mobile_app_route_has_throttle_middleware(): void
    {
        $mutatingMethods = ['POST', 'PUT', 'PATCH', 'DELETE'];
        $unthrottled = [];

        foreach ($this->mobileAppRoutes() as $route) {
            if (array_intersect($mutatingMethods, $route->methods()) === []) {
                continue;
            }

            $hasThrottle = false;

            foreach ($route->gatherMiddleware() as $entry) {
                if (is_string($entry) && (str_starts_with($entry, 'throttle:') || $entry === 'throttle' || str_starts_with($entry, ThrottleRequests::class))) {
                    $hasThrottle = true;
                    break;
                }
            }

            if (! $hasThrottle) {
                $unthrottled[] = $this->describeRoute($route);
            }
        }

        $this->assertSame([], $unthrottled, 'Mutating mobile app routes missing throttle middleware: '.implode(', ', $unthrottled));
    }

    /** @return list<RoutingRoute> */
    private function mobileAppRoutes(): array
    {
        $matched = [];

        foreach (Route::getRoutes()->getRoutes() as $route) {
            if (str_starts_with($route->uri(), 'api/v1/app/')) {
                $matched[] = $route;
            }
        }

        return $matched;
    }

    private function describeRoute(RoutingRoute $route): string
    {
        $methods = implode('|', array_values(array_diff($route->methods(), ['HEAD'])));

        return "{$methods} {$route->uri()}";
    }
}
