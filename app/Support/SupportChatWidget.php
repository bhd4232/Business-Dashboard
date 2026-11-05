<?php

namespace App\Support;

use App\Services\CompanyContext;
use App\Services\SupportChat\SupportChatSettingsService;
use App\Services\SupportChat\SupportSurface;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;

/**
 * Builds the support chat button for a page (19_SUPPORT_CHAT_PLAN.md). Returns
 * an empty string unless the current company has switched that surface on, so
 * pages can call it unconditionally. Dashboard buttons also need a signed-in
 * account of that panel's guard, so a sign-in page never shows one.
 */
class SupportChatWidget
{
    /** The guard whose signed-in account owns a dashboard surface's chat. */
    public const GUARDS = [
        SupportSurface::RESELLER => 'customer',
        SupportSurface::INVESTOR => 'investor',
        SupportSurface::IMS_OFFICE => 'web',
        SupportSurface::TRADE => 'web',
    ];

    /** Filament panel ids of the dashboard surfaces. */
    public const PANELS = [
        SupportSurface::RESELLER => 'reseller',
        SupportSurface::INVESTOR => 'investor',
        SupportSurface::IMS_OFFICE => 'office',
        SupportSurface::TRADE => 'trade',
    ];

    public static function forPanel(string $surface): View|string
    {
        $guard = self::GUARDS[$surface] ?? null;
        $panel = self::PANELS[$surface] ?? null;
        if ($guard === null || $panel === null || ! Auth::guard($guard)->check() || ! self::enabled($surface)) {
            return '';
        }

        return view('support-chat.widget', [
            'surface' => $surface,
            'visitor' => false,
            'endpoints' => [
                'open' => route("filament.{$panel}.support-chat.open"),
                'send' => route("filament.{$panel}.support-chat.send"),
                'reset' => route("filament.{$panel}.support-chat.reset"),
            ],
        ]);
    }

    public static function forWebsite(?string $accent = null, ?string $accentText = null): View|string
    {
        if (! self::enabled(SupportSurface::WEBSITE)) {
            return '';
        }

        return view('support-chat.widget', [
            'surface' => SupportSurface::WEBSITE,
            'visitor' => true,
            'accent' => $accent,
            'accentText' => $accentText,
            'endpoints' => [
                'open' => route('support-chat.open'),
                'send' => route('support-chat.send'),
                'reset' => route('support-chat.reset'),
            ],
        ]);
    }

    protected static function enabled(string $surface): bool
    {
        $company = app(CompanyContext::class)->company();

        return $company !== null && app(SupportChatSettingsService::class)->enabled($company, $surface);
    }
}
