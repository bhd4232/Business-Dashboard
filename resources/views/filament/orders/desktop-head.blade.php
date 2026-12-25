{{--
    Order page on a wide screen (owner request 2026-11-04, design approved): the title line, the status chips and ONE action
    row. The buttons here are the page's own header actions (ViewOrder::mobileActions()), so every rule and pop-up stays
    the same; the actions that do not fit the row sit under the ⋯ menu. CSS: resources/css/filament/admin/theme.css (.zz-od-*).
--}}
@php
    use App\Filament\Resources\Orders\OrderResource;
    use App\Models\CourierBooking;
    use App\Models\Customer;
    use App\Models\Order;

    $livewire = $getLivewire();
    /** @var Order $order */
    $order = $livewire->getRecord();
    $order->loadMissing(['customer', 'reseller']);

    $actions = $livewire->mobileActions();
    $barNames = ['bookCourier', 'markHandedOver', 'completePayment', 'print', 'orderSummaryCard', 'edit'];
    $bar = array_filter(array_map(fn (string $name): ?array => $actions[$name] ?? null, $barNames));
    $primary = $actions['changeWorkflowStatus'] ?? null;
    $menu = array_diff_key($actions, array_flip([...$barNames, 'changeWorkflowStatus']));
    $statusTone = match ($order->status) {
        Order::STATUS_CONFIRMED, Order::STATUS_COMPLETED => 'ok',
        Order::STATUS_CANCELLED, Order::STATUS_RETURNED => 'bad',
        default => 'warn',
    };
    $previousUrl = $livewire->previousOrderUrl();
    $nextUrl = $livewire->nextOrderUrl();
    $codMismatch = \App\Filament\Resources\Orders\Schemas\OrderInfolist::codMismatchMessage($order);
@endphp

<div class="zz-od-top" x-data="{ more: false }" x-on:keydown.escape.window="more = false" x-on:click.outside="more = false">
    <div class="zz-od-crumbs">
        <a href="{{ OrderResource::getUrl('index') }}">{{ __('Orders') }}</a>
        <x-filament::icon icon="heroicon-m-chevron-right" class="zz-od-i zz-od-xs" />
        <span>{{ $order->order_number }}</span>
    </div>

    <div class="zz-od-head">
        <div class="zz-od-titleblock">
            <h2>{{ $order->order_number }}</h2>
            <div class="zz-od-sub">{{ \App\Support\LocalTime::date($order->order_date) }}</div>
            <div class="zz-od-chips">
                <span class="zz-od-chip zz-od-chip-{{ $statusTone }}">{{ __(Order::STATUSES[$order->status] ?? str($order->status)->headline()) }}</span>
                <span class="zz-od-chip">{{ __('Delivery') }}: {{ $order->deliveryStatusLabel() }}</span>
                @if (! $order->usesCourier())
                    <span class="zz-od-chip zz-od-chip-pri">{{ $order->deliveryMethodLabel() }}</span>
                @endif
                <span class="zz-od-chip zz-od-chip-pri">{{ Customer::typeLabel($order->customer?->customer_type) ?? __('Regular') }}</span>
                @if (filled($order->sales_channel))
                    <span class="zz-od-chip">{{ Order::salesChannelLabel($order->sales_channel) }}</span>
                @endif
                <span class="zz-od-chip">{{ __(Order::SOURCES[$order->source ?? Order::SOURCE_ADMIN] ?? str($order->source)->headline()) }}</span>
                @if ($order->reseller)
                    <span class="zz-od-chip zz-od-chip-pri">{{ __('Reseller') }}: {{ $order->reseller->business_name ?: $order->reseller->name }}</span>
                @endif
            </div>
        </div>

        <div class="zz-od-bar">
            @if ($previousUrl)
                <a href="{{ $previousUrl }}" class="zz-od-btn zz-od-ico" aria-label="{{ __('Previous order') }}" title="{{ __('Previous order') }}"><x-filament::icon icon="heroicon-o-chevron-left" class="zz-od-i" /></a>
            @endif
            @if ($nextUrl)
                <a href="{{ $nextUrl }}" class="zz-od-btn zz-od-ico" aria-label="{{ __('Next order') }}" title="{{ __('Next order') }}"><x-filament::icon icon="heroicon-o-chevron-right" class="zz-od-i" /></a>
            @endif

            @foreach ($bar as $action)
                @if ($action['url'])
                    <a href="{{ $action['url'] }}" @if ($action['newTab']) target="_blank" rel="noopener" @endif class="zz-od-btn">
                        <x-filament::icon :icon="$action['icon'] ?? 'heroicon-o-ellipsis-horizontal'" class="zz-od-i zz-od-sm" />{{ $action['label'] }}
                    </a>
                @else
                    <button type="button" wire:click="mountAction('{{ $action['name'] }}')" class="zz-od-btn">
                        <x-filament::icon :icon="$action['icon'] ?? 'heroicon-o-ellipsis-horizontal'" class="zz-od-i zz-od-sm" />{{ $action['label'] }}
                    </button>
                @endif
            @endforeach

            @if ($primary)
                <button type="button" wire:click="mountAction('{{ $primary['name'] }}')" class="zz-od-btn zz-od-pri">
                    <x-filament::icon :icon="$primary['icon'] ?? 'heroicon-o-arrow-path-rounded-square'" class="zz-od-i zz-od-sm" />{{ $primary['label'] }}
                </button>
            @endif

            @if ($menu !== [])
                <div class="zz-od-menuwrap">
                    <button type="button" class="zz-od-btn zz-od-ico" x-on:click="more = ! more" x-bind:aria-expanded="more" aria-haspopup="menu" aria-label="{{ __('More actions') }}" title="{{ __('More actions') }}">
                        <x-filament::icon icon="heroicon-o-ellipsis-horizontal" class="zz-od-i" />
                    </button>
                    <div class="zz-od-menu" role="menu" x-show="more" x-cloak x-transition.opacity.duration.100ms>
                        @foreach ($menu as $action)
                            @php($tone = in_array($action['color'], ['success', 'danger', 'warning', 'primary'], true) ? $action['color'] : 'gray')
                            @if ($action['url'])
                                <a href="{{ $action['url'] }}" @if ($action['newTab']) target="_blank" rel="noopener" @endif role="menuitem" class="zz-od-mi zz-od-tone-{{ $tone }}">
                                    <x-filament::icon :icon="$action['icon'] ?? 'heroicon-o-ellipsis-horizontal'" class="zz-od-i zz-od-sm" />{{ $action['label'] }}
                                </a>
                            @else
                                <button type="button" wire:click="mountAction('{{ $action['name'] }}')" x-on:click="more = false" role="menuitem" class="zz-od-mi zz-od-tone-{{ $tone }}">
                                    <x-filament::icon :icon="$action['icon'] ?? 'heroicon-o-ellipsis-horizontal'" class="zz-od-i zz-od-sm" />{{ $action['label'] }}
                                </button>
                            @endif
                        @endforeach
                    </div>
                </div>
            @endif
        </div>
    </div>

    @include('filament.orders.warnings', ['box' => 'zz-od-alert', 'icon' => 'zz-od-i'])

    @if ($codMismatch !== '')
        <div class="zz-od-alert">
            <x-filament::icon icon="heroicon-o-exclamation-triangle" class="zz-od-i" />
            <p><strong>{{ __('The courier has the old amount') }}</strong><br>{{ $codMismatch }}</p>
        </div>
    @endif
</div>
