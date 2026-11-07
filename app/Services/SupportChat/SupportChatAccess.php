<?php

namespace App\Services\SupportChat;

use App\Models\User;

/**
 * Which ERP staff may read the chats of, and change the settings for, each
 * surface (19_SUPPORT_CHAT_PLAN.md section 2.5). An investor's or a trade
 * shop's chat is never shown to someone who could not open that dashboard's
 * own data.
 */
class SupportChatAccess
{
    private const VIEW = [
        SupportSurface::WEBSITE => 'crm.view',
        SupportSurface::RESELLER => 'crm.view',
        SupportSurface::INVESTOR => 'investments.view',
        SupportSurface::IMS_OFFICE => 'ims.office.access',
        SupportSurface::TRADE => 'trade.access',
    ];

    private const MANAGE = [
        SupportSurface::WEBSITE => 'crm.manage',
        SupportSurface::RESELLER => 'crm.manage',
        SupportSurface::INVESTOR => 'investments.manage',
        SupportSurface::IMS_OFFICE => 'investments.manage',
        SupportSurface::TRADE => 'trade.profile.manage',
    ];

    public static function canView(?User $user, string $surface): bool
    {
        return $user !== null && isset(self::VIEW[$surface]) && $user->hasPermission(self::VIEW[$surface]);
    }

    public static function canManage(?User $user, string $surface): bool
    {
        return $user !== null && isset(self::MANAGE[$surface]) && $user->hasPermission(self::MANAGE[$surface]);
    }

    /** @return list<string> */
    public static function viewable(?User $user): array
    {
        return array_values(array_filter(SupportSurface::ALL, fn (string $surface): bool => self::canView($user, $surface)));
    }

    /** @return list<string> */
    public static function manageable(?User $user): array
    {
        return array_values(array_filter(SupportSurface::ALL, fn (string $surface): bool => self::canManage($user, $surface)));
    }
}
