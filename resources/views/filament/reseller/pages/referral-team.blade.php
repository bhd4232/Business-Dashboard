@php
    use App\Services\ResellerTeamLeaderService as Leader;
    use App\Support\BanglaDigits;
    use App\Support\ClipboardCopy;
    use App\Support\InfoTip;
    use App\Support\LocalTime;
    use App\Support\MoneyFormatter;

    $currency = $this->currency();
    $money = fn ($amount): string => MoneyFormatter::screenCurrency($amount, $currency);
    $stage = $this->stage();
    $memberOf = $this->memberOf();
@endphp

<x-filament-panels::page>
    @if ($memberOf)
        <x-filament::section>
            <p class="flex items-center gap-1.5 text-sm" data-member-of>
                <x-filament::icon icon="heroicon-o-user-group" class="h-5 w-5 shrink-0 text-primary-600 dark:text-primary-400" />
                <span class="min-w-0 break-words">{{ __('You are in the team of :store.', ['store' => $memberOf]) }}</span>
                <x-info-tip :text="__('In a team you buy products at the price set for that team, which may be higher than the company\'s direct price. Once you join, the team leader cannot be changed.')" />
            </p>
        </x-filament::section>
    @endif

    @if ($this->leads())
        @php
            $figures = $this->figures();
            $funnel = $this->funnel();
            $url = $this->joinUrl();
            $members = $this->members();
        @endphp

        @if ($stage === Leader::STAGE_BLOCKED)
            <aside class="flex items-start gap-3 rounded-xl bg-danger-50 p-4 text-sm text-danger-800 ring-1 ring-danger-600/20 dark:bg-danger-400/10 dark:text-danger-200 dark:ring-danger-400/20" role="status" data-team-blocked>
                <x-filament::icon icon="heroicon-o-no-symbol" class="mt-0.5 h-5 w-5 shrink-0" />
                <div class="min-w-0 flex-1 space-y-1">
                    <p class="font-semibold">{{ __('Your team leader role is stopped') }}</p>
                    <p class="break-words">{{ __('Your team share is on hold until the store decides. Contact the store to appeal. Your own orders and profit go on as before.') }}</p>
                    @if ($this->reseller()->team_leader_block_reason)
                        <p class="break-words">{{ __('Reason') }}: {{ $this->reseller()->team_leader_block_reason }}</p>
                    @endif
                </div>
            </aside>
        @endif

        @include('filament.reseller.partials.stat-grid', ['stats' => array_values(array_filter([
            ['label' => __('My share, ready'), 'value' => $money($figures['earned']), 'note' => __('Part of your balance'), 'color' => 'success'],
            ['label' => __('My share, waiting'), 'value' => $money($figures['pending']), 'note' => __('Orders not delivered yet')],
            $figures['held'] > 0 ? ['label' => __('On hold'), 'value' => $money($figures['held']), 'note' => __('Until the store decides')] : null,
            ['label' => __('Team purchases this month'), 'value' => $money($figures['purchases_month']), 'note' => __('Delivered orders, at the team price')],
            ['label' => __('Members'), 'value' => BanglaDigits::number($figures['members']), 'note' => __(':count sold in the last 30 days', ['count' => BanglaDigits::number($figures['active'])])],
        ]))])

        @if ($url)
            <x-filament::section :heading="InfoTip::heading(__('My referral link'), __('Whoever applies through this link, or types your code in the application form, can join your team.'))" data-team-link>
                <div class="flex flex-col gap-5 md:flex-row md:items-start md:justify-between">
                    <div class="min-w-0 flex-1 space-y-4">
                        <div class="flex items-center gap-2 rounded-xl bg-gray-50 p-2 pl-3 ring-1 ring-gray-950/5 dark:bg-white/5 dark:ring-white/10">
                            <span class="min-w-0 flex-1 truncate text-sm">{{ $url }}</span>
                            <x-filament::button size="xs" color="gray" icon="heroicon-m-clipboard-document" x-on:click="{{ ClipboardCopy::alpineHandler($url, __('Copied to clipboard')) }}">{{ __('Copy link') }}</x-filament::button>
                        </div>
                        <p class="text-sm">{{ __('Referral code') }}: <b class="font-semibold" data-referral-code>{{ $this->reseller()->referral_code }}</b></p>
                        <div class="flex flex-wrap gap-2">
                            <x-filament::button tag="a" size="sm" color="success" icon="heroicon-m-chat-bubble-left-ellipsis" href="https://wa.me/?text={{ urlencode($url) }}" target="_blank" rel="noopener">{{ __('Share on WhatsApp') }}</x-filament::button>
                            <x-filament::button tag="a" size="sm" color="info" icon="heroicon-m-user-group" href="https://www.facebook.com/sharer/sharer.php?u={{ urlencode($url) }}" target="_blank" rel="noopener">{{ __('Share on Facebook') }}</x-filament::button>
                        </div>
                    </div>
                    @if ($qr = $this->joinQrCode())
                        <img src="{{ $qr }}" alt="{{ __('QR code of your referral link') }}" class="h-28 w-28 shrink-0 rounded-2xl bg-white p-2 ring-1 ring-gray-950/10" width="112" height="112">
                    @endif
                </div>
            </x-filament::section>
        @endif

        <x-filament::section :heading="InfoTip::heading(__('From click to member'), __('A click is counted once a day per visitor. A member counts as selling once one of their orders is delivered.'))">
            <ol class="grid grid-cols-2 gap-3 text-center sm:grid-cols-4" data-team-funnel>
                @foreach ([[__('Link clicks'), $funnel['clicks']], [__('Applied'), $funnel['applied']], [__('Approved'), $funnel['approved']], [__('Selling'), $funnel['selling']]] as [$label, $count])
                    <li class="rounded-xl bg-gray-50 p-3 ring-1 ring-gray-950/5 dark:bg-white/5 dark:ring-white/10">
                        <div class="text-lg font-semibold tabular-nums">{{ BanglaDigits::number($count) }}</div>
                        <div class="text-xs text-gray-500 dark:text-gray-400">{{ $label }}</div>
                    </li>
                @endforeach
            </ol>
        </x-filament::section>

        <x-filament::section :heading="__('Members of my team')" data-team-members>
            @forelse ($members->take($this->membersShown) as $member)
                <div class="flex flex-col gap-2 border-b border-gray-100 py-3 first:pt-0 last:border-0 last:pb-0 dark:border-white/10 md:flex-row md:items-center" wire:key="member-{{ $member['id'] }}" data-team-member>
                    <div class="min-w-0 flex-1">
                        <div class="flex items-center gap-2">
                            <span class="truncate font-semibold">{{ $member['name'] }}</span>
                            @if ($member['status'] === 'pending')
                                <x-filament::badge color="warning" size="sm">{{ __('Application pending') }}</x-filament::badge>
                            @endif
                        </div>
                        <div class="truncate text-xs text-gray-500 dark:text-gray-400">{{ $member['store'] ?: '—' }} · {{ __('Joined :date', ['date' => LocalTime::date($member['joined_at'], '—')]) }}</div>
                    </div>
                    <dl class="grid grid-cols-3 gap-3 text-sm md:w-96">
                        <div>
                            <dt class="text-xs text-gray-500 dark:text-gray-400">{{ __('Delivered orders') }}</dt>
                            <dd class="font-semibold tabular-nums">{{ BanglaDigits::number($member['orders']) }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs text-gray-500 dark:text-gray-400">{{ __('Team purchase') }}</dt>
                            <dd class="font-semibold tabular-nums">{{ $money($member['purchases']) }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs text-gray-500 dark:text-gray-400">{{ __('My share') }}</dt>
                            <dd class="font-semibold tabular-nums text-success-700 dark:text-success-400">{{ $money($member['share']) }}</dd>
                        </div>
                    </dl>
                </div>
            @empty
                {{-- info-tip:keep (empty state) --}}
                <p class="py-6 text-center text-sm text-gray-500 dark:text-gray-400">{{ __('Nobody has joined your team yet.') }}</p>
            @endforelse

            @if ($members->count() > $this->membersShown)
                <div class="pt-4 text-center">
                    <x-filament::button color="gray" size="sm" wire:click="showMoreMembers">{{ __('Show more') }}</x-filament::button>
                </div>
            @endif
        </x-filament::section>

        <h2 class="text-base font-semibold">{{ __('My share, order by order') }}</h2>

        {{ $this->table }}

        @include('filament.reseller.partials.load-more')
    @else
        @php
            $progress = $this->progress();
            $application = $this->application();
        @endphp

        <x-filament::section :heading="InfoTip::heading(__('Become a team leader'), __('A team leader brings new resellers in and gets a share when their orders are delivered. You need enough delivered orders of your own, then you read the rules and apply; the store decides.'))" data-team-apply="{{ $stage }}">
            <div class="space-y-4">
                <div class="space-y-2">
                    <div class="flex items-center justify-between gap-3 text-sm">
                        <span>{{ __('Your delivered orders') }}</span>
                        <b class="tabular-nums" data-team-progress>{{ BanglaDigits::number($progress['delivered']) }} / {{ BanglaDigits::number($progress['required']) }}</b>
                    </div>
                    <div class="h-2 overflow-hidden rounded-full bg-gray-100 dark:bg-white/10" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $progress['percent'] }}" aria-label="{{ __('Your delivered orders') }}">
                        <div class="h-full rounded-full bg-primary-500" style="width: {{ $progress['percent'] }}%"></div>
                    </div>
                </div>

                @if ($stage === Leader::STAGE_PENDING)
                    <p class="text-sm font-medium" role="status">{{ __('Your application is being reviewed. The store will let you know.') }}</p>
                @elseif ($stage === Leader::STAGE_WAITING)
                    <div class="space-y-1 text-sm" role="status">
                        <p class="font-medium">{{ __('Your application was not approved. You can apply again from :date.', ['date' => LocalTime::date($this->reapplyFrom())]) }}</p>
                        @if ($application?->reason)
                            <p class="break-words">{{ __('Reason') }}: {{ $application->reason }}</p>
                        @endif
                    </div>
                @elseif ($stage === Leader::STAGE_READY)
                    {{ $this->applyAction }}
                @else
                    <p class="text-sm" role="status">{{ __(':count more delivered orders and you can apply.', ['count' => BanglaDigits::number(max(0, $progress['required'] - $progress['delivered']))]) }}</p>
                @endif
            </div>
        </x-filament::section>
    @endif
</x-filament-panels::page>
