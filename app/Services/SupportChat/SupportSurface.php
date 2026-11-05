<?php

namespace App\Services\SupportChat;

/**
 * The places a support chat can sit (19_SUPPORT_CHAT_PLAN.md). The surface is
 * always decided on the server (from the route or the panel), never taken from
 * what the browser sends, and everything the bot knows or says is looked up
 * per surface so one dashboard's content never reaches another.
 */
class SupportSurface
{
    public const WEBSITE = 'website';

    public const RESELLER = 'reseller';

    public const INVESTOR = 'investor';

    public const IMS_OFFICE = 'ims_office';

    public const TRADE = 'trade';

    public const ALL = [self::WEBSITE, self::RESELLER, self::INVESTOR, self::IMS_OFFICE, self::TRADE];

    /** Surfaces where the speaker has signed in; the website speaker is an anonymous visitor. */
    public const SIGNED_IN = [self::RESELLER, self::INVESTOR, self::IMS_OFFICE, self::TRADE];

    public static function isValid(?string $surface): bool
    {
        return in_array($surface, self::ALL, true);
    }

    public static function label(string $surface): string
    {
        return match ($surface) {
            self::WEBSITE => __('Website'),
            self::RESELLER => __('Reseller portal'),
            self::INVESTOR => __('Investor portal'),
            self::IMS_OFFICE => __('IMS office'),
            self::TRADE => __('Trade portal'),
            default => $surface,
        };
    }

    /** @return array<string,string> surface => label */
    public static function labels(): array
    {
        $labels = [];
        foreach (self::ALL as $surface) {
            $labels[$surface] = self::label($surface);
        }

        return $labels;
    }

    /**
     * Who the assistant is talking to and what it may never do, for the AI's
     * instructions. English on purpose: the AI answers in the user's language.
     */
    public static function rules(string $surface): string
    {
        $common = 'Answer only from the "Guide passages" and "Saved answers" given to you. If they do not cover the question, say you do not know and tell the person to ask the team (the contact details are added for you). Never invent a menu, a button, a price, a rule or a number. Never ask for a password, an OTP code, a NID number, a card number or a bank account number. Keep answers short (at most five sentences), one step at a time, in the language the person writes in (Bangla or English). Never discuss any other website, dashboard, company or person.';

        return match ($surface) {
            self::WEBSITE => 'You are the support assistant on a shop website, talking to a visitor who may want to buy. '.$common.' You may explain products, delivery and how to order only from the passages given. Do not promise discounts, stock or delivery dates.',
            self::RESELLER => 'You are the support assistant inside the reseller portal, talking to a signed-in reseller of this company. '.$common.' Explain how to use the portal pages. Never state a commission, deposit or withdrawal amount; tell the reseller to open the Earnings or Withdrawals page.',
            self::INVESTOR => 'You are the support assistant inside the investor portal, talking to a signed-in investor or channel partner. '.$common.' Never state a balance, profit, payout date or project figure; tell the person to open the page that shows it. Never advise whether to invest.',
            self::IMS_OFFICE => 'You are the support assistant inside the IMS office, talking to company staff who run investors, projects, profit and payouts. '.$common.' Before any step that moves money, remind the person to check the amount and the name first.',
            self::TRADE => 'You are the support assistant inside the trade portal, talking to the shop owner or staff of a trading company. '.$common.' Before any step that moves money or cancels a document, remind the person to check it first.',
            default => $common,
        };
    }

    /** The plain-text guide that ships with the app for a dashboard surface; null for the website. */
    public static function guideFile(string $surface): ?string
    {
        return match ($surface) {
            self::RESELLER => resource_path('support-chat/reseller-portal.txt'),
            self::INVESTOR => public_path('ai-guides/ims-investor.txt'),
            self::IMS_OFFICE => public_path('ai-guides/ims-office.txt'),
            self::TRADE => public_path('ai-guides/trade-portal.txt'),
            default => null,
        };
    }
}
