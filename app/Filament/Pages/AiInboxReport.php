<?php

namespace App\Filament\Pages;

use App\Filament\Clusters\Crm;
use App\Models\Conversation;
use App\Services\Crm\AiInboxReportService;
use App\Support\BanglaDigits;
use App\Support\InfoTip;
use App\Support\Lang;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;

/**
 * How much the AI handles and how fast the team answers what it hands over
 * (16_AI_INBOX_CONTROL_PLANE_PLAN.md §4.4, phase 3).
 */
class AiInboxReport extends Page
{
    protected static ?string $cluster = Crm::class;

    protected static ?int $navigationSort = 10;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBar;

    protected string $view = 'filament.pages.ai-inbox-report';

    public string $period = '7';

    public static function getNavigationLabel(): string
    {
        return __('AI Inbox Report');
    }

    public function getTitle(): string
    {
        return __('AI Inbox Report');
    }

    public function getHeading(): string|Htmlable
    {
        return InfoTip::heading(
            __('AI Inbox Report'),
            __('How much the AI handles, how often it hands chats to the team, and how quickly people answer. Response time starts at the handover.'),
        );
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->hasPermission('crm.view') ?? false;
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);
    }

    public function setPeriod(string $period): void
    {
        $this->period = array_key_exists($period, AiInboxReportService::PERIODS) ? $period : '7';
    }

    public function report(): array
    {
        return app(AiInboxReportService::class)->summary($this->period);
    }

    public function periods(): array
    {
        return collect(AiInboxReportService::PERIODS)->map(fn (string $label): string => __($label))->all();
    }

    public function reasonLabel(string $reason): string
    {
        return __(Lang::map(Conversation::HANDOVER_REASONS)[$reason] ?? $reason);
    }

    public function minutes(?int $minutes): string
    {
        if ($minutes === null) {
            return '—';
        }

        return $minutes >= 60
            ? __(':hours h :minutes min', ['hours' => BanglaDigits::numberFormat(intdiv($minutes, 60)), 'minutes' => BanglaDigits::numberFormat($minutes % 60)])
            : __(':minutes min', ['minutes' => BanglaDigits::numberFormat($minutes)]);
    }

    public function providerLabel(string $provider): string
    {
        return ['whatsapp' => 'WhatsApp', 'messenger' => 'Messenger'][$provider] ?? ucfirst($provider);
    }
}
