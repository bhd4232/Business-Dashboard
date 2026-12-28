<?php

namespace App\Filament\Widgets;

use App\Filament\Concerns\GuardsWidgetRendering;
use App\Models\ChatOrderLink;
use App\Models\CrmAiRun;
use App\Models\CrmSalesFollowUp;
use App\Models\Lead;
use App\Models\Order;
use App\Services\CompanyContext;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class CrmSalesMetrics extends StatsOverviewWidget
{
    use GuardsWidgetRendering;

    protected static bool $isDiscovered = false;

    protected ?string $heading = null;

    public function getHeading(): ?string
    {
        return __('Sales automation — last 30 days');
    }

    public static function canView(): bool
    {
        return auth()->user()?->hasPermission('crm.view') ?? false;
    }

    protected function getStats(): array
    {
        if (! app(CompanyContext::class)->hasCompany()) {
            return [Stat::make(__('Sales automation'), __('Select a company'))->description(__('Revenue is reported in that company’s currency'))];
        }
        $runs = CrmAiRun::query()->where('created_at', '>=', now()->subDays(30))->where('is_test', false);
        $links = ChatOrderLink::query()->where('created_at', '>=', now()->subDays(30));
        $orders = Order::query()->whereIn('source', [Order::SOURCE_CHAT, Order::SOURCE_CRM])->where('status', Order::STATUS_COMPLETED)->where('created_at', '>=', now()->subDays(30));
        $completed = (clone $orders)->count();
        $cost = (float) (clone $runs)->where('status', '!=', 'running')->sum('estimated_cost_usd');
        $costKnown = ! (clone $runs)->whereNull('estimated_cost_usd')->where('input_tokens', '>', 0)->exists();

        return [
            Stat::make(__('Qualified leads (current)'), Lead::query()->where('qualification_score', '>=', 30)->count()),
            Stat::make(__('Unassigned hot leads'), Lead::query()->where('temperature', 'hot')->whereNull('assigned_to')->whereNotIn('status', ['won', 'lost'])->count()),
            Stat::make(__('Checkout links opened / created'), \App\Support\BanglaDigits::number((clone $links)->whereNotNull('opened_at')->count()).' / '.\App\Support\BanglaDigits::number((clone $links)->count())),
            Stat::make(__('Checkout links converted'), (clone $links)->whereNotNull('converted_order_id')->count())->description(__('Draft orders included; revenue requires completed orders')),
            Stat::make(__('Completed CRM/chat orders'), $completed),
            Stat::make(__('Completed order revenue'), \App\Support\BanglaDigits::numberFormat((float) (clone $orders)->sum('total_amount'), 2))->description(__('Company currency; excludes draft orders')),
            Stat::make(__('AI estimated cost (USD)'), $costKnown ? \App\Support\BanglaDigits::numberFormat($cost, 4) : __('Rates incomplete')),
            Stat::make(__('AI cost / completed order (USD)'), $completed && $costKnown ? \App\Support\BanglaDigits::numberFormat($cost / $completed, 4) : '—')->description(__('Period ratio, not causal attribution')),
            Stat::make(__('AI processing latency'), \App\Support\BanglaDigits::numberFormat((float) (clone $runs)->where('input_tokens', '>', 0)->avg('duration_ms') / 1000, 1).' s'),
            Stat::make(__('Inbound to AI reply'), \App\Support\BanglaDigits::numberFormat((float) (clone $runs)->where('status', 'sent')->avg('response_seconds'), 1).' s'),
            Stat::make(__('Human handoffs'), (clone $runs)->where('status', 'handed_off')->count()),
            Stat::make(__('Handoffs answered by staff'), (clone $runs)->whereNotNull('resolved_at')->count()),
            Stat::make(__('Follow-ups sent'), CrmSalesFollowUp::query()->where('sent_at', '>=', now()->subDays(30))->count()),
            Stat::make(__('Follow-ups needing review'), CrmSalesFollowUp::query()->whereIn('status', ['review', 'unknown', 'sending'])->count()),
        ];
    }
}
