<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\Customer;
use App\Services\CompanyContext;
use App\Services\SupportChat\SupportChatService;
use App\Services\SupportChat\SupportChatSettingsService;
use App\Services\SupportChat\SupportSurface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;

/**
 * The JSON side of the support chat (19_SUPPORT_CHAT_PLAN.md): the Blade
 * storefront widget, the Next.js storefront API and the four dashboards all
 * end up here. The surface comes from the route's default value, which the
 * browser cannot change; on a dashboard the owner is the signed-in account of
 * that panel's guard, on the website the hashed visitor token. The company is
 * the one CompanyContext was set to by the host / panel / API key middleware.
 */
class SupportChatController extends Controller
{
    public const WEBSITE_MESSAGES_PER_HOUR_PER_ADDRESS = 60;

    public const VISITOR_TOKEN = '/^[A-Za-z0-9_-]{16,80}$/';

    public function __construct(
        protected CompanyContext $context,
        protected SupportChatService $chat,
        protected SupportChatSettingsService $settings,
    ) {}

    /** Routes for one surface; each provider (or route file) calls this inside its own group. */
    public static function routes(string $surface, string $name = 'support-chat.'): void
    {
        Route::prefix('support-chat')->name($name)->group(function () use ($surface): void {
            Route::get('/', [self::class, 'open'])->defaults('surface', $surface)->name('open');
            Route::post('send', [self::class, 'send'])->defaults('surface', $surface)->name('send');
            Route::post('reset', [self::class, 'reset'])->defaults('surface', $surface)->name('reset');
        });
    }

    public function open(Request $request): JsonResponse
    {
        [$company, $surface, $ownerKey, $profile] = $this->resolve($request);
        $thread = $this->chat->openThread($company, $surface, $ownerKey, $profile);

        return response()->json(['data' => [
            'enabled' => true,
            'messages' => $this->chat->messages($thread),
            'contact' => $this->settings->contact($company, $surface),
        ]]);
    }

    public function send(Request $request): JsonResponse
    {
        [$company, $surface, $ownerKey, $profile] = $this->resolve($request);
        $data = $request->validate(['text' => ['required', 'string', 'max:'.SupportChatService::MAX_TEXT]]);

        $limit = $surface === SupportSurface::WEBSITE ? 15 : 30;
        $throttle = "support-chat:{$company->getKey()}:{$surface}:".sha1($ownerKey);
        if (RateLimiter::tooManyAttempts($throttle, $limit)) {
            return response()->json(['message' => __('You are sending messages too fast. Please wait a moment.')], 429);
        }
        RateLimiter::hit($throttle, 60);

        // A website visitor picks their own token, so a fresh token per request
        // would slip past the limit above. The visitor's address is counted as
        // well. On the Blade storefront that is the connection's own address;
        // the Next.js site calls the API from its own server, so it forwards the
        // visitor's address as `client_ip` (the same trust the sign-in limiter
        // already places in the API key holder). A call that forwards none is
        // still held by the per-company daily cap below.
        if ($surface === SupportSurface::WEBSITE) {
            $address = $request->is('api/*') ? $this->forwardedAddress($request) : (string) $request->ip();

            if ($address !== null) {
                $perAddress = "support-chat-ip:{$company->getKey()}:".sha1($address);
                if (RateLimiter::tooManyAttempts($perAddress, self::WEBSITE_MESSAGES_PER_HOUR_PER_ADDRESS)) {
                    return response()->json(['message' => __('You are sending messages too fast. Please wait a moment.')], 429);
                }
                RateLimiter::hit($perAddress, 60 * 60);
            }

            // One company's website chat cannot run up the AI bill without end,
            // however many tokens or addresses the messages come from.
            $perDay = max(1, (int) config('security.support_chat_website_messages_per_day_per_company'));
            $perCompany = "support-chat-day:{$company->getKey()}:".now()->toDateString();
            if (RateLimiter::tooManyAttempts($perCompany, $perDay)) {
                return response()->json(['message' => __('You are sending messages too fast. Please wait a moment.')], 429);
            }
            RateLimiter::hit($perCompany, 60 * 60 * 24);
        }

        $thread = $this->chat->openThread($company, $surface, $ownerKey, $profile);

        return response()->json(['data' => ['messages' => $this->chat->send($thread, $data['text'])]]);
    }

    public function reset(Request $request): JsonResponse
    {
        [$company, $surface, $ownerKey, $profile] = $this->resolve($request);
        $this->chat->closeThread($company, $surface, $ownerKey);
        $thread = $this->chat->openThread($company, $surface, $ownerKey, $profile);

        return response()->json(['data' => ['messages' => $this->chat->messages($thread)]]);
    }

    /** @return array{0:Company,1:string,2:string,3:array} */
    protected function resolve(Request $request): array
    {
        $surface = (string) $request->route('surface');
        abort_unless(SupportSurface::isValid($surface), 404);

        $company = $this->context->company();
        abort_unless($company && $this->settings->enabled($company, $surface), 404);

        [$ownerKey, $profile] = $this->owner($request, $surface);

        return [$company, $surface, $ownerKey, $profile];
    }

    /** @return array{0:string,1:array} */
    protected function owner(Request $request, string $surface): array
    {
        if ($surface === SupportSurface::WEBSITE) {
            $token = (string) ($request->header('X-Support-Visitor') ?: $request->input('visitor_token'));
            abort_unless(preg_match(self::VISITOR_TOKEN, $token) === 1, 422, 'A visitor token is needed.');

            return [SupportChatService::visitorKey($token), ['name' => $request->input('name'), 'phone' => $request->input('phone')]];
        }

        $guard = match ($surface) {
            SupportSurface::RESELLER => 'customer',
            SupportSurface::INVESTOR => 'investor',
            default => 'web',
        };
        // The StorX panel signs in with a token (AuthenticateResellerPortal), not a session: the same login, so
        // the same thread as in the portal.
        $login = $surface === SupportSurface::RESELLER ? $request->attributes->get('reseller_login') : null;
        $user = $login instanceof Customer ? $login : Auth::guard($guard)->user();
        abort_unless($user, 401);
        // A turned-down applicant may sign in only to read why and apply again.
        abort_if($surface === SupportSurface::RESELLER && $user->reseller_status === 'rejected', 403);

        return [SupportChatService::accountKey($guard, $user->getAuthIdentifier()), [
            'name' => $user->name ?? null,
            'phone' => $user->phone ?? null,
        ]];
    }

    /** The visitor's address as the Next.js server forwarded it, or null when it sent none (or garbage). */
    protected function forwardedAddress(Request $request): ?string
    {
        $ip = $request->input('client_ip');

        return is_string($ip) && filter_var($ip, FILTER_VALIDATE_IP) !== false ? $ip : null;
    }
}
