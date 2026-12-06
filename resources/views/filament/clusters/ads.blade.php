<x-filament-panels::page>
    @php
        $canCreate = \Illuminate\Support\Facades\Auth::user()?->hasPermission('marketing.create') ?? false;

        $cards = [];

        if (\App\Filament\Pages\MetaAdsDashboard::canAccess()) {
            $cards[] = [
                'url' => \App\Filament\Pages\MetaAdsDashboard::getUrl(),
                'icon' => 'heroicon-o-chart-bar',
                'title' => __('Meta Ads Dashboard'),
                'description' => __('Campaign, ad set and ad performance from your last sync.'),
                'primary' => true,
            ];
        }

        if (\App\Filament\Resources\MetaAdAccounts\MetaAdAccountResource::canViewAny()) {
            $cards[] = [
                'url' => \App\Filament\Resources\MetaAdAccounts\MetaAdAccountResource::getUrl(),
                'icon' => 'heroicon-o-key',
                'title' => __('Ad Accounts'),
                'description' => __('Manage Meta credentials, default account and access.'),
            ];
        }

        if (\App\Filament\Pages\MetaAdsAiAssistant::canAccess()) {
            $cards[] = [
                'url' => \App\Filament\Pages\MetaAdsAiAssistant::getUrl(),
                'icon' => 'heroicon-o-sparkles',
                'title' => __('AI Assistant'),
                'description' => __('Review AI-drafted campaigns and launch one when ready.'),
            ];
        }

        if (\App\Filament\Pages\MetaEventsManager::canAccess()) {
            $cards[] = [
                'url' => \App\Filament\Pages\MetaEventsManager::getUrl(),
                'icon' => 'heroicon-o-signal',
                'title' => __('Events Manager'),
                'description' => __('Pixel health and custom audiences for the selected account.'),
            ];
        }

        if ($canCreate && \App\Filament\Pages\CreateMetaAdCampaign::canAccess()) {
            $cards[] = [
                'url' => \App\Filament\Pages\CreateMetaAdCampaign::getUrl(),
                'icon' => 'heroicon-o-plus-circle',
                'title' => __('New Campaign'),
                'description' => __('Create one paused campaign from a product.'),
            ];
        }
    @endphp

    <div class="zz-ads-landing">
        @if ($cards === [])
            <x-filament::section icon="heroicon-o-lock-closed" icon-color="gray">
                <p class="text-sm">{{ __('You do not have access to any Ads tools yet.') }}</p>
            </x-filament::section>
        @else
            <div class="zz-ads-landing-grid">
                @foreach ($cards as $card)
                    <a
                        href="{{ $card['url'] }}"
                        @class([
                            'zz-ads-landing-card',
                            'zz-ads-landing-card-primary' => $card['primary'] ?? false,
                        ])
                    >
                        <span class="zz-ads-landing-icon">
                            <x-filament::icon :icon="$card['icon']" />
                        </span>
                        <span class="zz-ads-landing-copy">
                            <b>{{ $card['title'] }}</b>
                            <span>{{ $card['description'] }}</span>
                        </span>
                        <x-filament::icon icon="heroicon-o-chevron-right" class="zz-ads-landing-chevron" />
                    </a>
                @endforeach
            </div>
        @endif
    </div>
</x-filament-panels::page>
