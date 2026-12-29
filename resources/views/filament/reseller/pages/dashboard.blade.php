@php
    use App\Filament\Reseller\Pages\CreateOrder;
    use App\Filament\Reseller\Pages\MyStore;
    use App\Filament\Reseller\Pages\Orders;
    use App\Filament\Reseller\Pages\Products;
    use App\Models\Order;
    use App\Support\ClipboardCopy;
    use App\Support\MoneyFormatter;
@endphp

<x-filament-panels::page>
    @php
        $reseller = $this->reseller();
    @endphp

    @if ($reseller->reseller_status === 'pending')
        @php
            $support = $this->supportLinks();
        @endphp
        <x-filament::section>
            <div class="flex flex-col items-center gap-3 py-8 text-center">
                <x-filament::icon icon="heroicon-o-clock" class="h-10 w-10 text-warning-500" />
                <h2 class="text-lg font-semibold">{{ __('Your application is being reviewed') }}</h2>
                {{-- info-tip:keep (status message of the pending-application screen) --}}
                <p class="max-w-md text-sm text-gray-500 dark:text-gray-400">
                    {{ __('We will let you know once it is approved. This usually does not take long.') }}
                </p>
                @if ($support['guide_url'] || $support['whatsapp_url'] || $support['tel_url'])
                    <div class="mt-2 flex flex-wrap justify-center gap-2" data-pending-support-links>
                        @if ($support['guide_url'])
                            <x-filament::button tag="a" size="sm" color="gray" icon="heroicon-m-book-open" :href="$support['guide_url']" target="_blank" rel="noopener">
                                {{ __('Read the rules') }}
                            </x-filament::button>
                        @endif
                        @if ($support['whatsapp_url'])
                            <x-filament::button tag="a" size="sm" color="success" icon="heroicon-m-chat-bubble-left-ellipsis" :href="$support['whatsapp_url']" target="_blank" rel="noopener">
                                {{ __('WhatsApp') }}
                            </x-filament::button>
                        @endif
                        @if ($support['tel_url'])
                            <x-filament::button tag="a" size="sm" color="gray" icon="heroicon-m-phone" :href="$support['tel_url']">
                                {{ __('Call support') }}
                            </x-filament::button>
                        @endif
                    </div>
                @endif
            </div>
        </x-filament::section>
    @elseif ($reseller->reseller_status === 'rejected')
        @php
            $support = $this->supportLinks();
        @endphp
        <x-filament::section>
            <div class="flex flex-col items-center gap-3 py-8 text-center">
                <x-filament::icon icon="heroicon-o-x-circle" class="h-10 w-10 text-danger-500" />
                <h2 class="text-lg font-semibold">{{ __('Your application was not approved') }}</h2>
                @if ($reseller->reseller_rejection_reason)
                    <div class="max-w-md text-sm" data-rejection-reason>
                        <p class="font-semibold">{{ __('Reason') }}</p>
                        <p class="whitespace-pre-line text-gray-500 dark:text-gray-400">{{ $reseller->reseller_rejection_reason }}</p>
                    </div>
                @endif
                <div class="mt-2 flex flex-wrap justify-center gap-2" data-rejected-support-links>
                    {{ $this->reapplyAction }}
                    @if ($support['whatsapp_url'])
                        <x-filament::button tag="a" size="sm" color="success" icon="heroicon-m-chat-bubble-left-ellipsis" :href="$support['whatsapp_url']" target="_blank" rel="noopener">
                            {{ __('WhatsApp') }}
                        </x-filament::button>
                    @endif
                    @if ($support['tel_url'])
                        <x-filament::button tag="a" size="sm" color="gray" icon="heroicon-m-phone" :href="$support['tel_url']">
                            {{ __('Call support') }}
                        </x-filament::button>
                    @endif
                </div>
            </div>
        </x-filament::section>
    @else
        @php
            $currency = $this->currency();
            $pipeline = $this->pipeline();
            $recentOrders = $this->recentOrders();
            $announcement = $this->announcement();
            $firstSteps = $this->firstSteps();
            $stepsDone = collect($firstSteps)->where('done', true)->count();
            $bestSellers = $this->bestSellers();
            $storeBestSellers = $this->storeBestSellers();
            $storeUrl = $this->storeUrl();
            $storeQr = $this->storeQrCode();
            $storeSetUp = $this->storeIsSetUp();
            // Whole class names, so Tailwind's scanner finds them.
            $tones = [
                'primary' => 'bg-primary-50 text-primary-600 dark:bg-primary-500/10 dark:text-primary-400',
                'success' => 'bg-success-50 text-success-600 dark:bg-success-500/10 dark:text-success-400',
                'info' => 'bg-info-50 text-info-600 dark:bg-info-500/10 dark:text-info-400',
                'warning' => 'bg-warning-50 text-warning-600 dark:bg-warning-500/10 dark:text-warning-400',
                'gray' => 'bg-gray-100 text-gray-600 dark:bg-white/10 dark:text-gray-300',
            ];
            $stageIcons = [
                Order::STAGE_CONFIRMED => ['heroicon-o-check-circle', 'gray'],
                Order::STAGE_PROCESSING => ['heroicon-o-cog-6-tooth', 'warning'],
                Order::STAGE_SHIPPING => ['heroicon-o-truck', 'info'],
                Order::STAGE_COMPLETED => ['heroicon-o-check-badge', 'success'],
            ];
        @endphp

        {{-- Laid out like the ERP dashboard (owner request 2026-11-05): the stat cards first, then the chart and
             lists, each in Filament's own section card. The shortcuts are the page's header buttons. --}}
        <div class="space-y-6">
            {{-- The company's notice for resellers (Reseller Settings → Portal announcement) --}}
            @if ($announcement)
                <aside class="flex items-start gap-3 rounded-xl bg-warning-50 p-4 text-warning-900 ring-1 ring-warning-600/20 dark:bg-warning-500/10 dark:text-warning-100 dark:ring-warning-400/20" role="status" data-reseller-announcement>
                    <x-filament::icon icon="heroicon-o-megaphone" class="mt-0.5 h-6 w-6 shrink-0 text-warning-600 dark:text-warning-400" />
                    <p class="min-w-0 flex-1 whitespace-pre-line break-words text-sm font-medium">{{ $announcement }}</p>
                </aside>
            @endif

            {{-- Who is signed in --}}
            <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                <p class="text-sm text-gray-500 dark:text-gray-400">{{ $this->greeting() }},</p>
                <p class="text-base font-semibold">{{ $reseller->name }}</p>
                @if ($reseller->resellerLevel)
                    <span data-reseller-level class="inline-flex items-center gap-1.5 rounded-full bg-primary-50 px-2.5 py-0.5 text-xs font-semibold text-primary-700 ring-1 ring-primary-600/20 dark:bg-primary-500/10 dark:text-primary-400 dark:ring-primary-400/20">
                        <x-filament::icon icon="heroicon-m-trophy" class="h-3.5 w-3.5" />
                        {{ $reseller->resellerLevel->name }}
                    </span>
                @endif
            </div>

            {{-- Store header / footer / look reminder: comes back every day until all three are done --}}
            @if ($this->storeSetupReminderDue())
                <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl bg-danger-50 p-4 text-sm text-danger-700 ring-1 ring-danger-600/20 dark:bg-danger-400/10 dark:text-danger-300 dark:ring-danger-400/20" data-reseller-setup-reminder>
                    <span class="font-medium">{{ __('Your store is not ready yet. Set up its header, footer and look so customers trust it.') }}</span>
                    <span class="flex items-center gap-3">
                        <a href="{{ \App\Filament\Reseller\Pages\MyStore::getUrl() }}" class="font-semibold underline">{{ __('Set up now') }}</a>
                        <button type="button" wire:click="snoozeStoreSetup" class="text-xs font-medium opacity-80 hover:opacity-100">{{ __('Remind me later') }}</button>
                    </span>
                </div>
            @endif

            {{-- Products in their store that ran out: buyers cannot order them now --}}
            @php
                $soldOut = $this->soldOutInStore();
            @endphp
            @if ($soldOut !== [])
                <aside class="flex items-start gap-3 rounded-xl bg-warning-50 p-4 text-sm text-warning-900 ring-1 ring-warning-600/20 dark:bg-warning-500/10 dark:text-warning-100 dark:ring-warning-400/20" data-reseller-sold-out>
                    <x-filament::icon icon="heroicon-o-archive-box-x-mark" class="mt-0.5 h-5 w-5 shrink-0 text-warning-600 dark:text-warning-400" />
                    <div class="min-w-0 flex-1">
                        <p class="flex items-center gap-1.5 font-semibold">{{ __('Out of stock in your store') }} <x-info-tip :text="__('Buyers cannot order these now. They come back by themselves when stock arrives.')" /></p>
                        <p class="break-words">{{ implode(', ', array_slice($soldOut, 0, 5)) }}@if (count($soldOut) > 5), {{ __(':count more', ['count' => \App\Support\BanglaDigits::number(count($soldOut) - 5)]) }}@endif</p>
                    </div>
                </aside>
            @endif

            {{-- The first things to set up, until all are done --}}
            @if ($stepsDone < count($firstSteps))
                <x-filament::section :heading="__('Get started')" :description="__(':done of :total steps done', ['done' => \App\Support\BanglaDigits::number($stepsDone), 'total' => \App\Support\BanglaDigits::number(count($firstSteps))])" data-reseller-first-steps>
                    <div class="mb-4 h-2 overflow-hidden rounded-full bg-gray-100 dark:bg-white/10" role="progressbar" aria-valuemin="0" aria-valuemax="{{ count($firstSteps) }}" aria-valuenow="{{ $stepsDone }}">
                        <div class="h-full rounded-full bg-primary-500" style="width: {{ round($stepsDone / count($firstSteps) * 100) }}%"></div>
                    </div>
                    <ol class="grid gap-3 sm:grid-cols-2">
                        @foreach ($firstSteps as $step)
                            <li>
                                <a href="{{ $step['url'] }}" data-first-step="{{ $step['key'] }}" data-done="{{ $step['done'] ? '1' : '0' }}" data-state="{{ $step['state'] }}" class="flex items-start gap-3 rounded-xl p-3 ring-1 ring-gray-950/5 transition hover:ring-primary-500/50 dark:ring-white/10">
                                    @if ($step['state'] === 'done')
                                        <x-filament::icon icon="heroicon-m-check-circle" class="mt-0.5 h-6 w-6 shrink-0 text-success-500" />
                                    @elseif ($step['state'] === 'partial')
                                        {{-- Started, not finished: yellow --}}
                                        <x-filament::icon icon="heroicon-m-clock" class="mt-0.5 h-6 w-6 shrink-0 text-warning-500" />
                                    @else
                                        {{-- Not touched yet: red, so it stands out --}}
                                        <x-filament::icon icon="heroicon-m-exclamation-circle" class="mt-0.5 h-6 w-6 shrink-0 text-danger-500" />
                                    @endif
                                    <span class="min-w-0">
                                        <span @class(['block text-sm font-semibold', 'text-gray-400 line-through dark:text-gray-500' => $step['done']])>{{ $step['label'] }}</span>
                                        <span class="block text-xs text-gray-500 dark:text-gray-400">{{ $step['hint'] }}</span>
                                    </span>
                                </a>
                            </li>
                        @endforeach
                    </ol>
                </x-filament::section>
            @endif

            {{-- Balances, then this month at a glance (Filament's stats widget, as the ERP's Business Overview) --}}
            @livewire(\App\Filament\Reseller\Widgets\ResellerOverview::class, [
                'balances' => $this->balances(),
                'kpis' => $this->kpis(),
                'waiting' => $this->waitingForDeliveryCount(),
                'pendingOrders' => $this->pendingOrdersCount(),
                'currency' => $currency,
            ])

            {{-- The latest five orders --}}
            <x-filament::section :heading="\App\Support\InfoTip::heading(__('Recent orders'), __('Your latest five orders'))">
                @if ($recentOrders->isNotEmpty())
                    <x-slot name="afterHeader">
                        <a href="{{ Orders::getUrl() }}" class="text-xs font-semibold text-primary-600 hover:underline dark:text-primary-400">{{ __('View all') }}</a>
                    </x-slot>
                @endif

                @if ($recentOrders->isEmpty())
                    <div class="flex flex-col items-center gap-3 py-8 text-center">
                        <span class="flex h-12 w-12 items-center justify-center rounded-2xl {{ $tones['primary'] }}">
                            <x-filament::icon icon="heroicon-o-shopping-bag" class="h-6 w-6" />
                        </span>
                        <p class="text-sm text-gray-500 dark:text-gray-400">{{ __('No orders yet.') }}</p>
                        <x-filament::button tag="a" size="sm" :href="CreateOrder::getUrl()">{{ __('Create order') }}</x-filament::button>
                    </div>
                @else
                    <ul class="divide-y divide-gray-100 dark:divide-white/10">
                        @foreach ($recentOrders as $order)
                            @php
                                $summary = $this->orderSummary($order);
                                $stage = $order->workflowStage();
                                $stageColor = match ($stage) {
                                    Order::STAGE_DELIVERED, Order::STAGE_COMPLETED => 'success',
                                    Order::STAGE_SHIPPING => 'info',
                                    Order::STAGE_PROCESSING => 'warning',
                                    Order::STAGE_CANCELLED, Order::STAGE_RETURNED, Order::STAGE_REFUNDED => 'danger',
                                    default => 'gray',
                                };
                            @endphp
                            <li class="py-1 first:pt-0 last:pb-0">
                                <a href="{{ Orders::getUrl(['search' => $order->order_number]) }}" class="flex items-center gap-3 rounded-xl px-2 py-2 -mx-2 transition hover:bg-gray-50 dark:hover:bg-white/5" data-recent-order="{{ $order->order_number }}">
                                    @if ($summary['image'])
                                        <img src="{{ $summary['image'] }}" alt="" class="h-12 w-12 shrink-0 rounded-xl object-cover ring-1 ring-gray-950/10 dark:ring-white/10" loading="lazy">
                                    @else
                                        <span class="flex h-12 w-12 shrink-0 items-center justify-center rounded-xl {{ $tones['gray'] }}">
                                            <x-filament::icon icon="heroicon-o-photo" class="h-5 w-5" />
                                        </span>
                                    @endif

                                    <div class="min-w-0 flex-1">
                                        <div class="truncate text-sm font-semibold">
                                            {{ $summary['name'] }}
                                            @if ($summary['more'] > 0)
                                                <span class="font-normal text-gray-500 dark:text-gray-400">+{{ \App\Support\BanglaDigits::number($summary['more']) }}</span>
                                            @endif
                                        </div>
                                        <div class="truncate text-xs text-gray-500 dark:text-gray-400">
                                            {{ $order->order_number }} · {{ $order->order_date?->localFormat('d M Y') }}
                                        </div>
                                    </div>

                                    <div class="flex shrink-0 flex-col items-end gap-1">
                                        <span class="text-sm font-semibold">{{ MoneyFormatter::screenCurrency($order->buyerTotal(), $currency) }}</span>
                                        <x-filament::badge :color="$stageColor" size="sm">
                                            {{ __(Order::WORKFLOW_STAGES[$stage] ?? Order::STATUSES[$order->status] ?? $order->status) }}
                                        </x-filament::badge>
                                    </div>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </x-filament::section>

            <div class="grid items-stretch gap-6 lg:grid-cols-2">
                {{-- Commission over the last six months --}}
                <div class="[&>div]:h-full [&_.fi-section]:h-full">
                    @livewire(\App\Filament\Reseller\Widgets\CommissionTrend::class)
                </div>

                {{-- Where the orders are --}}
                <x-filament::section :heading="\App\Support\InfoTip::heading(__('Order pipeline'), __('Where your orders are now'))">
                    <x-slot name="afterHeader">
                        <a href="{{ Orders::getUrl() }}" class="text-xs font-semibold text-primary-600 hover:underline dark:text-primary-400">{{ __('View all orders') }}</a>
                    </x-slot>

                    <ol class="grid grid-cols-2 gap-3">
                        @foreach ($pipeline['steps'] as $stage => $count)
                            <li>
                                <a href="{{ Orders::getUrl(['stage' => $stage]) }}" class="group block rounded-xl p-4 ring-1 ring-gray-950/5 transition hover:ring-primary-500/50 dark:ring-white/10">
                                    <div class="flex items-center justify-between gap-2">
                                        <span class="flex h-9 w-9 items-center justify-center rounded-lg {{ $tones[$stageIcons[$stage][1]] }}">
                                            <x-filament::icon :icon="$stageIcons[$stage][0]" class="h-5 w-5" />
                                        </span>
                                        <span class="text-2xl font-bold">{{ \App\Support\BanglaDigits::number($count) }}</span>
                                    </div>
                                    <div class="mt-2 text-xs font-medium text-gray-500 group-hover:text-primary-600 dark:text-gray-400 dark:group-hover:text-primary-400">{{ __(Order::WORKFLOW_STAGES[$stage]) }}</div>
                                </a>
                            </li>
                        @endforeach
                    </ol>

                    @if ($pipeline['closed'])
                        <div class="mt-3 flex flex-wrap gap-2 text-xs">
                            @foreach ($pipeline['closed'] as $stage => $count)
                                <a href="{{ Orders::getUrl(['stage' => $stage]) }}" class="inline-flex items-center gap-1.5 rounded-full bg-gray-100 px-2.5 py-1 font-medium text-gray-600 hover:bg-gray-200 dark:bg-white/10 dark:text-gray-300 dark:hover:bg-white/20">
                                    {{ __(Order::WORKFLOW_STAGES[$stage]) }}
                                    <span class="font-bold">{{ \App\Support\BanglaDigits::number($count) }}</span>
                                </a>
                            @endforeach
                        </div>
                    @endif
                </x-filament::section>
            </div>

            {{-- The team leader program: the leader's figures, or how far they are from applying --}}
            @if ($team = $this->teamCard())
                <x-filament::section :heading="$team['leads'] ? __('Referral team') : \App\Support\InfoTip::heading(__('Become a team leader'), __('A team leader brings new resellers in and gets a share when their orders are delivered. You need enough delivered orders of your own, then you read the rules and apply; the store decides.'))" data-reseller-team-card>
                    <x-slot name="afterHeader">
                        <a href="{{ \App\Filament\Reseller\Pages\ReferralTeam::getUrl() }}" class="text-xs font-semibold text-primary-600 hover:underline dark:text-primary-400">{{ __('View details') }}</a>
                    </x-slot>

                    @if ($team['leads'])
                        <dl class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                            @foreach (array_filter([
                                [__('Members'), \App\Support\BanglaDigits::number($team['members'])],
                                [__('My share, ready'), MoneyFormatter::screenCurrency($team['earned'], $currency)],
                                [__('My share, waiting'), MoneyFormatter::screenCurrency($team['pending'], $currency)],
                                $team['held'] > 0 ? [__('On hold'), MoneyFormatter::screenCurrency($team['held'], $currency)] : null,
                            ]) as [$label, $value])
                                <div class="rounded-xl p-3 ring-1 ring-gray-950/5 dark:ring-white/10">
                                    <dt class="text-xs text-gray-500 dark:text-gray-400">{{ $label }}</dt>
                                    <dd class="font-semibold tabular-nums">{{ $value }}</dd>
                                </div>
                            @endforeach
                        </dl>
                    @else
                        <div class="flex items-center justify-between gap-3 text-sm">
                            <span>{{ __('Your delivered orders') }}</span>
                            <b class="tabular-nums">{{ \App\Support\BanglaDigits::number($team['delivered']) }} / {{ \App\Support\BanglaDigits::number($team['required']) }}</b>
                        </div>
                    @endif
                </x-filament::section>
            @endif

            {{-- What sold the most in the last 30 days --}}
            @if ($bestSellers !== [])
                {{-- info-tip:keep (caption of the best-sellers list: states what the numbers are) --}}
                <x-filament::section :heading="__('Best-selling products')" :description="__('Pieces sold in the last 30 days.')" data-reseller-best-sellers>
                    <ol class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                        @foreach ($bestSellers as $index => $seller)
                            <li class="flex items-center gap-3 rounded-xl p-3 ring-1 ring-gray-950/5 dark:ring-white/10">
                                <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-primary-50 text-xs font-bold text-primary-700 dark:bg-primary-500/10 dark:text-primary-400">{{ $index + 1 }}</span>
                                @if ($seller['image'])
                                    <img src="{{ $seller['image'] }}" alt="" class="h-12 w-12 shrink-0 rounded-xl object-cover ring-1 ring-gray-950/10 dark:ring-white/10" loading="lazy">
                                @else
                                    <span class="flex h-12 w-12 shrink-0 items-center justify-center rounded-xl {{ $tones['gray'] }}">
                                        <x-filament::icon icon="heroicon-o-photo" class="h-5 w-5" />
                                    </span>
                                @endif
                                <div class="min-w-0 flex-1">
                                    <div class="truncate text-sm font-semibold">{{ $seller['name'] }}</div>
                                    <div class="text-xs text-gray-500 dark:text-gray-400">{{ $seller['pieces'] === 1 ? __(':count piece', ['count' => \App\Support\BanglaDigits::number(1)]) : __(':count pieces', ['count' => \App\Support\BanglaDigits::number($seller['pieces'])]) }}</div>
                                </div>
                            </li>
                        @endforeach
                    </ol>
                </x-filament::section>
            @endif

            {{-- What sells best across the store: ideas for the reseller's own --}}
            @if ($storeBestSellers !== [])
                <x-filament::section :heading="\App\Support\InfoTip::heading(__('Popular in the store'), __('What sold best across the store in the last 30 days. Only products you can sell are listed.'))" data-reseller-store-best-sellers>
                    <ol class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                        @foreach ($storeBestSellers as $index => $seller)
                            <li>
                                <a href="{{ $seller['url'] }}" class="flex items-center gap-3 rounded-xl p-3 ring-1 ring-gray-950/5 transition hover:bg-gray-50 dark:ring-white/10 dark:hover:bg-white/5">
                                    <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-primary-50 text-xs font-bold text-primary-700 dark:bg-primary-500/10 dark:text-primary-400">{{ $index + 1 }}</span>
                                    @if ($seller['image'])
                                        <img src="{{ $seller['image'] }}" alt="" class="h-12 w-12 shrink-0 rounded-xl object-cover ring-1 ring-gray-950/10 dark:ring-white/10" loading="lazy">
                                    @else
                                        <span class="flex h-12 w-12 shrink-0 items-center justify-center rounded-xl {{ $tones['gray'] }}">
                                            <x-filament::icon icon="heroicon-o-photo" class="h-5 w-5" />
                                        </span>
                                    @endif
                                    <span class="min-w-0 flex-1">
                                        <span class="block truncate text-sm font-semibold">{{ $seller['name'] }}</span>
                                        <span @class(['block text-xs', 'text-success-700 dark:text-success-400' => $seller['inStore'], 'text-primary-700 dark:text-primary-400' => ! $seller['inStore']])>{{ $seller['inStore'] ? __('In my store') : __('Add to my store') }}</span>
                                    </span>
                                </a>
                            </li>
                        @endforeach
                    </ol>
                </x-filament::section>
            @endif

            {{-- The store's training videos and guides for resellers (Reseller Settings → Training and tips) --}}
            @php
                $trainingLinks = $this->trainingLinks();
            @endphp
            @if ($trainingLinks !== [])
                <x-filament::section :heading="__('Training and tips')" data-reseller-training>
                    <ul class="grid gap-2 sm:grid-cols-2">
                        @foreach ($trainingLinks as $link)
                            <li>
                                <a href="{{ $link['url'] }}" target="_blank" rel="noopener noreferrer" class="flex min-h-[44px] items-center gap-3 rounded-xl px-3 py-2 text-sm font-medium ring-1 ring-gray-950/5 transition hover:bg-gray-50 dark:ring-white/10 dark:hover:bg-white/5">
                                    <x-filament::icon icon="heroicon-o-academic-cap" class="h-5 w-5 shrink-0 text-primary-600 dark:text-primary-400" />
                                    <span class="min-w-0 flex-1 break-words">{{ $link['title'] }}</span>
                                    <x-filament::icon icon="heroicon-m-arrow-top-right-on-square" class="h-4 w-4 shrink-0 text-gray-400" />
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </x-filament::section>
            @endif

            {{-- The reseller's own store --}}
            @if ($this->hasStoreSlug() && $storeUrl)
                <x-filament::section :heading="__('Your store')">
                    <x-slot name="afterHeader">
                        @if ($this->subdomainIsSettingUp())
                            <a href="{{ MyStore::getUrl() }}" class="inline-flex items-center gap-1.5 rounded-full bg-warning-50 px-2.5 py-0.5 text-xs font-semibold text-warning-700 dark:bg-warning-500/10 dark:text-warning-400">
                                <x-filament::loading-indicator class="h-3 w-3" />
                                {{ __('Setting up your store address') }}
                            </a>
                        @else
                            <span class="inline-flex items-center gap-1.5 rounded-full bg-success-50 px-2.5 py-0.5 text-xs font-semibold text-success-700 dark:bg-success-500/10 dark:text-success-400">
                                <span class="h-1.5 w-1.5 rounded-full bg-success-500"></span>
                                {{ __('Live') }}
                            </span>
                        @endif
                    </x-slot>

                    <div class="flex flex-col gap-5 md:flex-row md:items-center">
                        <div class="min-w-0 flex-1 space-y-4">
                            {{-- Reads like a browser address bar --}}
                            <div class="flex items-center gap-2 rounded-xl bg-gray-50 px-3 py-2.5 ring-1 ring-gray-950/5 dark:bg-white/5 dark:ring-white/10">
                                <x-filament::icon icon="heroicon-m-lock-closed" class="h-4 w-4 shrink-0 text-success-600 dark:text-success-400" />
                                <span class="min-w-0 flex-1 truncate text-sm font-medium" dir="ltr">{{ preg_replace('#^https?://#', '', $storeUrl) }}</span>
                                <button
                                    type="button"
                                    class="inline-flex shrink-0 items-center gap-1.5 rounded-lg bg-white px-2.5 py-1 text-xs font-semibold text-gray-700 shadow-sm ring-1 ring-gray-950/10 transition hover:bg-gray-50 dark:bg-white/10 dark:text-gray-200 dark:ring-white/10 dark:hover:bg-white/20"
                                    @if ($storeSetUp)
                                        x-on:click="{{ ClipboardCopy::alpineHandler($storeUrl, __('Copied to clipboard')) }}"
                                    @else
                                        wire:click="warnStoreNotSetUp"
                                        data-store-not-set-up
                                    @endif
                                >
                                    <x-filament::icon icon="heroicon-m-clipboard-document" class="h-4 w-4" />
                                    {{ __('Copy link') }}
                                </button>
                            </div>

                            <div class="flex flex-wrap gap-2">
                                @if ($storeSetUp)
                                    <x-filament::button tag="a" size="sm" icon="heroicon-m-arrow-top-right-on-square" :href="$storeUrl" target="_blank" rel="noopener">
                                        {{ __('Visit store') }}
                                    </x-filament::button>
                                    <x-filament::button tag="a" size="sm" color="success" icon="heroicon-m-chat-bubble-left-ellipsis" href="https://wa.me/?text={{ urlencode($storeUrl) }}" target="_blank" rel="noopener">
                                        {{ __('Share on WhatsApp') }}
                                    </x-filament::button>
                                    <x-filament::button tag="a" size="sm" color="info" icon="heroicon-m-user-group" href="https://www.facebook.com/sharer/sharer.php?u={{ urlencode($storeUrl) }}" target="_blank" rel="noopener">
                                        {{ __('Share on Facebook') }}
                                    </x-filament::button>
                                @else
                                    {{-- The minimum store setup is not done: every button only warns (owner request 2026-12-10). --}}
                                    <x-filament::button size="sm" icon="heroicon-m-arrow-top-right-on-square" wire:click="warnStoreNotSetUp" data-store-not-set-up>
                                        {{ __('Visit store') }}
                                    </x-filament::button>
                                    <x-filament::button size="sm" color="success" icon="heroicon-m-chat-bubble-left-ellipsis" wire:click="warnStoreNotSetUp" data-store-not-set-up>
                                        {{ __('Share on WhatsApp') }}
                                    </x-filament::button>
                                    <x-filament::button size="sm" color="info" icon="heroicon-m-user-group" wire:click="warnStoreNotSetUp" data-store-not-set-up>
                                        {{ __('Share on Facebook') }}
                                    </x-filament::button>
                                @endif
                            </div>
                        </div>

                        @if ($storeQr && $storeSetUp)
                            <div class="flex shrink-0 items-center gap-3 md:flex-col md:gap-2">
                                <img src="{{ $storeQr }}" alt="{{ __('QR code of your store link') }}" class="h-28 w-28 rounded-2xl bg-white p-2 ring-1 ring-gray-950/10" width="112" height="112">
                                <p class="max-w-28 text-center text-xs text-gray-500 dark:text-gray-400">{{ __('Scan to open your store') }}</p>
                            </div>
                        @endif
                    </div>
                </x-filament::section>
            @else
                <x-filament::section>
                    <div class="flex flex-col items-start gap-4 sm:flex-row sm:items-center sm:justify-between">
                        <div class="flex items-center gap-3">
                            <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl {{ $tones['warning'] }}">
                                <x-filament::icon icon="heroicon-o-exclamation-triangle" class="h-6 w-6" />
                            </span>
                            <p class="text-sm">{{ __('Your store link is not ready yet. Add products to your store to get one.') }}</p>
                        </div>
                        <x-filament::button tag="a" size="sm" :href="Products::getUrl()">{{ __('Add products') }}</x-filament::button>
                    </div>
                </x-filament::section>
            @endif
        </div>
    @endif
</x-filament-panels::page>
