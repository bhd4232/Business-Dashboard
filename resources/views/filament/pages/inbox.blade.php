@php
    $channels = $this->channels;
    $conversations = $this->conversations;
    $conversation = $this->selectedConversation;
    $selectedChannel = $channelId ? $channels->firstWhere('id', $channelId) : null;
    $providerIcons = [
        'whatsapp' => 'heroicon-o-device-phone-mobile',
        'messenger' => 'heroicon-o-chat-bubble-oval-left-ellipsis',
        'manual' => 'heroicon-o-pencil-square',
        'phone' => 'heroicon-o-phone',
    ];
    $statusColors = ['open' => 'success', 'pending' => 'warning', 'closed' => 'gray'];
    $statusLabels = ['open' => __('Open chat'), 'pending' => __('Pending chat'), 'closed' => __('Closed chat')];
    $statusLabel = fn (?string $status): string => $statusLabels[$status] ?? __(ucfirst((string) $status));
    $deliveryLabels = [
        'pending' => 'Pending',
        'sending' => 'Sending',
        'sent' => 'Sent',
        'delivered' => 'Delivered',
        'read' => 'Read',
        'played' => 'Played',
        'failed' => 'Failed',
        'internal' => 'Internal note',
    ];
    $displayName = $conversation
        ? $conversation->inboxDisplayName()
        : null;
    $canManage = $this->canManageConversations;
    $isSuperAdmin = auth()->user()?->isSuperAdmin() ?? false;
    $canCreateManualConversation = $canManage && app(\App\Services\CompanyContext::class)->company() !== null;
    $conversationCompany = $conversation?->company ?? $conversation?->channel?->company;
    $conversationTimezone = \App\Support\LocalTime::zone();
    $showCompany = app(\App\Services\CompanyContext::class)->company() === null;
    // Labels and "unread" are the chips above the list, so the funnel counts only what is inside it.
    $activeFilters = (int) ($statusFilter !== 'open') + (int) ($assignedFilter !== 'all');
    $labelChips = $this->labelChips;
    $labelChoices = $this->labelChoices;
    $unreadChats = $this->unreadChatsCount;
    $conversationCurrency = $conversationCompany?->currency ?: 'BDT';
    $isExternalConversation = $conversation && in_array($conversation->provider, ['whatsapp', 'messenger'], true);
    // A QR-linked number decides for itself whether a reply may go out, and says why not.
    $webChannel = $conversation?->channel?->isWeb() ? $conversation->channel : null;
    $webReplyProblem = $webChannel ? app(\App\Services\WhatsAppWeb\WhatsAppWebSendPolicy::class)->problem($conversation) : null;
    $replyWindowOpen = ! $isExternalConversation || ($webChannel ? $webReplyProblem === null : $conversation->withinReplyWindow());
    $providerLine = $conversation
        ? ($conversation->channel?->display_name ?: (\App\Support\Lang::map(\App\Models\Conversation::PROVIDERS)[$conversation->provider] ?? ucfirst($conversation->provider))).($conversation->contact_phone ? ' · '.$conversation->contact_phone : '')
        : '';
    // A QR-linked number that cannot be answered here: offer the phone's WhatsApp, but never for a customer who asked
    // to stop or never wrote (docs/whatsapp-web-rules.md).
    $phoneAppUrl = $webReplyProblem && $conversation->provider === 'whatsapp' && $conversation->opted_out_at === null
        && ! (filled($conversation->contact_phone) && app(\App\Services\Crm\ContactSuppressionService::class)->suppressed((int) $conversation->company_id, (string) $conversation->contact_phone))
        && $conversation->messages()->where('direction', 'incoming')->exists()
            ? \App\Support\PhoneLinks::whatsappUrl($conversation->contact_phone)
            : null;
    $channelStatus = $conversation?->channel?->diagnosticStatus();
    $channelStatusLabel = $channelStatus ? __($channelStatus) : null;
    $healthColor = match ($channelStatus) {
        'Inbound confirmed', 'Connected' => 'success',
        'Needs attention' => 'danger',
        'Configured', 'Verify callback', 'Subscribe app', 'Callback verified' => 'warning',
        default => 'gray',
    };

    // Modern chat-bubble skin (owner-approved design pass): a stable per-contact
    // avatar color and initials, and a delivery-status -> tick-icon mapping.
    // Purely presentational — no Livewire behavior below depends on these.
    $avatarPalette = ['#C1682F', '#3E7C6B', '#7A5C7E', '#4C6B8A'];
    $avatarColor = fn (int|string|null $seed): string => $avatarPalette[crc32((string) $seed) % count($avatarPalette)];
    $initials = function (?string $name): string {
        $name = trim((string) $name);
        if ($name === '') {
            return '?';
        }
        if (preg_match('/^\+?[\d\s-]+$/', $name)) {
            return '#'; // a phone number has no initials
        }
        $parts = preg_split('/\s+/', $name) ?: [];
        $letters = mb_substr($parts[0], 0, 1).(isset($parts[1]) ? mb_substr($parts[1], 0, 1) : '');

        return mb_strtoupper($letters !== '' ? $letters : '?');
    };
    $deliveryTick = fn (?string $status): array => match ($status) {
        'sent' => ['mark' => 'single', 'tone' => 'muted'],
        'delivered' => ['mark' => 'double', 'tone' => 'muted'],
        'read', 'played' => ['mark' => 'double', 'tone' => 'ok'],
        'failed' => ['mark' => 'alert', 'tone' => 'danger'],
        'sending' => ['mark' => 'clock', 'tone' => 'muted'],
        default => ['mark' => null, 'tone' => 'muted'],
    };
@endphp

<x-filament-panels::page class="zz-inbox-page">
    <div
        data-zz-no-reload
        wire:poll.visible.3s="checkForChanges"
        class="zz-inbox"
        x-data="{
            observer: null,
            scrollAnchor: null,
            stickToBottom: true,
            bottomSyncTimers: [],
            desktopMediaQuery: null,
            desktopMediaHandler: null,
            desktopLayout: window.matchMedia('(min-width: 1280px)').matches,
            conversationRailCollapsed: (() => {
                try {
                    return window.localStorage.getItem('zz-inbox-conversations-collapsed') === 'true';
                } catch (error) {
                    return false;
                }
            })(),
            reducedMotion: window.matchMedia('(prefers-reduced-motion: reduce)').matches,
            railCollapsed() {
                return this.desktopLayout && this.conversationRailCollapsed;
            },
            conversationGridStyle() {
                if (! this.desktopLayout) return null;

                return this.railCollapsed()
                    ? 'grid-template-columns: 4.75rem minmax(0, 9fr) minmax(17rem, 3fr)'
                    : 'grid-template-columns: minmax(18rem, 4fr) minmax(0, 5fr) minmax(17rem, 3fr)';
            },
            toggleConversationRail() {
                this.conversationRailCollapsed = ! this.conversationRailCollapsed;

                try {
                    window.localStorage.setItem(
                        'zz-inbox-conversations-collapsed',
                        this.conversationRailCollapsed ? 'true' : 'false',
                    );
                } catch (error) {}

                this.$nextTick(() => this.queueBottomSync());
            },
            nearBottom() {
                const element = this.$refs.messageLog;
                return element ? element.scrollHeight - element.scrollTop - element.clientHeight < 160 : false;
            },
            scrollBottom(smooth = false) {
                const element = this.$refs.messageLog;
                if (! element) return;
                this.stickToBottom = true;
                element.scrollTo({
                    top: element.scrollHeight,
                    behavior: smooth && ! this.reducedMotion ? 'smooth' : 'auto',
                });
            },
            queueBottomSync() {
                this.bottomSyncTimers.forEach((timer) => window.clearTimeout(timer));
                this.bottomSyncTimers = [0, 80, 240, 600].map((delay) => window.setTimeout(() => {
                    if (this.stickToBottom) this.scrollBottom(false);
                }, delay));
            },
            forceBottomSync() {
                this.stickToBottom = true;
                this.queueBottomSync();
            },
            observeMessages() {
                this.observer?.disconnect();
                const element = this.$refs.messageLog;
                if (! element) return;
                this.observer = new MutationObserver(() => {
                    if (this.stickToBottom) this.scrollBottom(true);
                });
                this.observer.observe(element, { childList: true, subtree: true });
            },
            rememberScrollPosition() {
                const element = this.$refs.messageLog;
                this.scrollAnchor = element
                    ? { height: element.scrollHeight, top: element.scrollTop }
                    : null;
            },
            preserveScrollPosition() {
                const element = this.$refs.messageLog;
                if (! element || ! this.scrollAnchor) return;
                element.scrollTop = this.scrollAnchor.top + (element.scrollHeight - this.scrollAnchor.height);
                this.scrollAnchor = null;
            },
            autogrowComposer(event) {
                const element = event.target;
                if (! element) return;
                element.style.height = 'auto';
                element.style.height = Math.min(element.scrollHeight, 192) + 'px';
            },
            resetComposerHeight() {
                const element = this.$refs.replyTextarea;
                if (! element) return;
                element.style.height = '';
            },
            init() {
                this.desktopMediaQuery = window.matchMedia('(min-width: 1280px)');
                this.desktopMediaHandler = (event) => {
                    this.desktopLayout = event.matches;
                    this.$nextTick(() => this.queueBottomSync());
                };
                this.desktopMediaQuery.addEventListener('change', this.desktopMediaHandler);

                this.$nextTick(() => {
                    this.observeMessages();
                    this.queueBottomSync();
                });
            },
            destroy() {
                this.observer?.disconnect();
                this.bottomSyncTimers.forEach((timer) => window.clearTimeout(timer));
                this.desktopMediaQuery?.removeEventListener('change', this.desktopMediaHandler);
            },
        }"
        x-on:load.window="forceBottomSync()"
        x-on:pageshow.window="forceBottomSync()"
        x-on:livewire:navigated.window="$nextTick(() => forceBottomSync())"
        x-on:inbox-scroll-bottom.window="$nextTick(() => { observeMessages(); resetComposerHeight(); stickToBottom = true; queueBottomSync(); })"
        x-on:inbox-conversation-selected.window="$nextTick(() => { observeMessages(); resetComposerHeight(); $refs.threadHeading?.focus(); stickToBottom = true; queueBottomSync(); })"
        x-on:inbox-list-focused.window="$nextTick(() => $refs.conversationSearch?.focus())"
        x-on:inbox-preserve-scroll.window="$nextTick(() => preserveScrollPosition())"
    >
        @if ($selectedChannel?->last_error)
            <x-filament::callout
                color="danger"
                icon="heroicon-o-exclamation-triangle"
                :heading="__('This channel needs attention')"
                :description="__($selectedChannel->last_error)"
            >
                @if ($isSuperAdmin)
                    <x-slot:footer>
                        <x-filament::link
                            :href="\App\Filament\Resources\ConversationChannels\ConversationChannelResource::getUrl('edit', ['record' => $selectedChannel])"
                            icon="heroicon-o-wrench-screwdriver"
                        >
                            {{ __('Open channel setup') }}
                        </x-filament::link>
                    </x-slot:footer>
                @endif
            </x-filament::callout>
        {{-- A QR-linked (web) channel has no Meta webhook, so the Cloud API setup help below never applies to it. --}}
        @elseif ($selectedChannel && $selectedChannel->provider === 'whatsapp' && ! $selectedChannel->isWeb() && $selectedChannel->diagnosticStatus() !== 'Inbound confirmed')
            <x-filament::callout
                color="warning"
                icon="heroicon-o-exclamation-circle"
                :heading="__('Inbound setup is not complete')"
                :description="__(':status. Verify the callback, enable the messages webhook field in Meta, and run Test & Subscribe.', ['status' => __($selectedChannel->diagnosticStatus())])"
            />
        @endif

        <div
            class="zz-inbox-grid grid h-[calc(100dvh-9rem)] min-h-0 grid-cols-1 gap-[5px] transition-[grid-template-columns] duration-200 motion-reduce:transition-none"
            x-bind:style="conversationGridStyle()"
        >
            <div
                @class([
                    'min-h-0 min-w-0',
                    'hidden xl:block' => $conversation,
                    'block' => ! $conversation,
                ])
            >
                {{-- info-tip:keep (a live value of the conversation) --}}
                <x-filament::section
                    x-cloak
                    x-bind:data-collapsed="railCollapsed().toString()"
                    class="flex h-full min-h-0 flex-col [&>.fi-section-content-ctn]:flex [&>.fi-section-content-ctn]:min-h-0 [&>.fi-section-content-ctn]:flex-1 [&>.fi-section-content-ctn>.fi-section-content]:flex [&>.fi-section-content-ctn>.fi-section-content]:min-h-0 [&>.fi-section-content-ctn>.fi-section-content]:min-w-0 [&>.fi-section-content-ctn>.fi-section-content]:flex-1 [&>.fi-section-content-ctn>.fi-section-content]:flex-col [&[data-collapsed=true]>.fi-section-header]:justify-center [&[data-collapsed=true]>.fi-section-header]:px-2 [&[data-collapsed=true]>.fi-section-header>.fi-icon]:hidden [&[data-collapsed=true]_.fi-section-header-text-ctn]:hidden [&[data-collapsed=true]_.fi-section-header-after-ctn]:ms-0 [&[data-collapsed=true]_.fi-section-content]:p-2"
                    icon="heroicon-o-chat-bubble-left-right"
                    :heading="__('Conversations')"
                    :description="__(':count matching conversations', ['count' => \App\Support\BanglaDigits::numberFormat($conversations->total())])"
                >
                    <x-slot:afterHeader>
                        <div class="flex items-center gap-1">
                            @if ($canCreateManualConversation)
                                <span x-show="! railCollapsed()">
                                    <x-filament::icon-button
                                        icon="heroicon-o-plus"
                                        wire:click="$toggle('showManualForm')"
                                        :label="__('Log a manual conversation')"
                                        color="gray"
                                        :aria-expanded="$showManualForm ? 'true' : 'false'"
                                        aria-controls="manual-conversation-form"
                                    />
                                </span>
                            @endif

                            <span class="hidden xl:inline-flex" x-show="! railCollapsed()">
                                <x-filament::icon-button
                                    icon="heroicon-o-chevron-left"
                                    color="gray"
                                    :label="__('Collapse conversations')"
                                    aria-controls="inbox-conversations-content"
                                    x-bind:aria-expanded="(! railCollapsed()).toString()"
                                    x-on:click="toggleConversationRail()"
                                />
                            </span>
                            <span class="hidden xl:inline-flex" x-show="railCollapsed()">
                                <x-filament::icon-button
                                    icon="heroicon-o-chevron-right"
                                    color="gray"
                                    :label="__('Expand conversations')"
                                    aria-controls="inbox-conversations-content"
                                    x-bind:aria-expanded="(! railCollapsed()).toString()"
                                    x-on:click="toggleConversationRail()"
                                />
                            </span>
                        </div>
                    </x-slot:afterHeader>

                    <div id="inbox-conversations-content" class="flex h-full min-h-0 min-w-0 flex-col gap-[5px]">
                        <div x-show="! railCollapsed()" class="space-y-[5px]" x-data="{ filtersOpen: false }">
                            <div class="flex items-center gap-2">
                                <div class="min-w-0 flex-1">
                                    <label for="inbox-search" class="sr-only">{{ __('Search conversations') }}</label>
                                    <x-filament::input.wrapper prefix-icon="heroicon-o-magnifying-glass">
                                        <x-filament::input
                                            id="inbox-search"
                                            x-ref="conversationSearch"
                                            type="search"
                                            name="conversation_search"
                                            wire:model.live.debounce.350ms="search"
                                            placeholder="{{ __('Search name, phone, or messages…') }}"
                                            autocomplete="off"
                                        />
                                    </x-filament::input.wrapper>
                                </div>
                                <x-filament::icon-button
                                    icon="heroicon-o-funnel"
                                    :color="$activeFilters > 0 ? 'primary' : 'gray'"
                                    :badge="$activeFilters ?: null"
                                    :label="__('Filters')"
                                    :tooltip="__('Filters')"
                                    aria-controls="inbox-filters"
                                    x-bind:aria-expanded="filtersOpen.toString()"
                                    x-on:click="filtersOpen = ! filtersOpen"
                                />
                            </div>

                            {{-- Like WhatsApp: every chat, the unread ones, or one label's chats. --}}
                            <div class="zz-inbox-chips" role="group" aria-label="{{ __('Filter chats') }}">
                                <x-filament::button size="sm" :color="! $unreadOnly && $labelFilter === '' ? 'primary' : 'gray'" :outlined="$unreadOnly || $labelFilter !== ''" wire:click="showChats('')" :aria-pressed="! $unreadOnly && $labelFilter === '' ? 'true' : 'false'">
                                    {{ __('All') }}
                                </x-filament::button>
                                <x-filament::button size="sm" :color="$unreadOnly ? 'primary' : 'gray'" :outlined="! $unreadOnly" wire:click="showChats('unread')" :aria-pressed="$unreadOnly ? 'true' : 'false'">
                                    {{ __('Unread') }}@if ($unreadChats > 0) {{ \App\Support\BanglaDigits::numberFormat($unreadChats) }}@endif
                                </x-filament::button>
                                @foreach ($labelChoices as $choice)
                                    <x-filament::button
                                        size="sm"
                                        wire:key="chip-{{ $choice['key'] }}"
                                        :color="$labelFilter === $choice['key'] ? 'primary' : 'gray'"
                                        :outlined="$labelFilter !== $choice['key']"
                                        :icon="$choice['auto'] ? 'heroicon-m-sparkles' : null"
                                        wire:click="showChats('{{ $choice['key'] }}')"
                                        :aria-pressed="$labelFilter === $choice['key'] ? 'true' : 'false'"
                                    >
                                        @unless ($choice['auto'])
                                            <span class="zz-chip-dot" style="background-color: {{ \App\Models\ChatLabel::palette($choice['color'])[500] }}" aria-hidden="true"></span>
                                        @endunless
                                        {{ $choice['name'] }}
                                    </x-filament::button>
                                @endforeach
                                @if (\App\Filament\Resources\ChatLabels\ChatLabelResource::canCreate())
                                    <x-filament::icon-button
                                        tag="a"
                                        :href="\App\Filament\Resources\ChatLabels\ChatLabelResource::getUrl()"
                                        icon="heroicon-o-plus"
                                        color="gray"
                                        :label="__('Manage labels')"
                                        :tooltip="__('Manage labels')"
                                    />
                                @endif
                            </div>

                            <div id="inbox-filters" x-cloak x-show="filtersOpen" class="space-y-[5px]">
                                <div class="grid grid-cols-2 gap-[5px]">
                                    <div>
                                        <label for="inbox-status" class="mb-1 block text-sm font-medium">{{ __('Status') }}</label>
                                        <x-filament::input.wrapper>
                                            <x-filament::input.select
                                                id="inbox-status"
                                                name="conversation_status"
                                                wire:change="setStatusFilter($event.target.value)"
                                            >
                                                <option value="open" @selected($statusFilter === 'open')>{{ __('Open chat') }}</option>
                                                <option value="pending" @selected($statusFilter === 'pending')>{{ __('Pending chat') }}</option>
                                                <option value="closed" @selected($statusFilter === 'closed')>{{ __('Closed chat') }}</option>
                                                <option value="all" @selected($statusFilter === 'all')>{{ __('All statuses') }}</option>
                                            </x-filament::input.select>
                                        </x-filament::input.wrapper>
                                    </div>

                                    <div>
                                        <label for="inbox-assignment" class="mb-1 block text-sm font-medium">{{ __('Assigned to') }}</label>
                                        <x-filament::input.wrapper>
                                            <x-filament::input.select id="inbox-assignment" name="conversation_assignment" wire:model.live="assignedFilter">
                                                <option value="all">{{ __('Anyone') }}</option>
                                                <option value="mine">{{ __('Me') }}</option>
                                                <option value="unassigned">{{ __('Unassigned') }}</option>
                                            </x-filament::input.select>
                                        </x-filament::input.wrapper>
                                    </div>
                                </div>

                            </div>

                            @if ($showManualForm && $canCreateManualConversation)
                                <form id="manual-conversation-form" wire:submit="createManualConversation">
                                    <x-filament::fieldset :label="__('Log an offline conversation')" class="space-y-3">
                                        <div>
                                            <label for="manual-name" class="mb-1 block text-sm font-medium">{{ __('Contact name') }}</label>
                                            <x-filament::input.wrapper :valid="! $errors->has('manualName')">
                                                <x-filament::input
                                                    id="manual-name"
                                                    type="text"
                                                    name="manual_name"
                                                    wire:model="manualName"
                                                    maxlength="120"
                                                    autocomplete="name"
                                                    :aria-describedby="$errors->has('manualName') ? 'manual-name-error' : null"
                                                    :aria-invalid="$errors->has('manualName') ? 'true' : 'false'"
                                                    required
                                                />
                                            </x-filament::input.wrapper>
                                            @error('manualName')
                                                <p id="manual-name-error" class="mt-1 text-sm text-danger-600" role="alert">{{ $message }}</p>
                                            @enderror
                                        </div>

                                        <div>
                                            <label for="manual-phone" class="mb-1 block text-sm font-medium">{{ __('Phone number') }}</label>
                                            <x-filament::input.wrapper :valid="! $errors->has('manualPhone')">
                                                <x-filament::input
                                                    id="manual-phone"
                                                    type="tel"
                                                    name="manual_phone"
                                                    wire:model="manualPhone"
                                                    maxlength="40"
                                                    autocomplete="tel"
                                                    :aria-describedby="$errors->has('manualPhone') ? 'manual-phone-error' : null"
                                                    :aria-invalid="$errors->has('manualPhone') ? 'true' : 'false'"
                                                    required
                                                />
                                            </x-filament::input.wrapper>
                                            @error('manualPhone')
                                                <p id="manual-phone-error" class="mt-1 text-sm text-danger-600" role="alert">{{ $message }}</p>
                                            @enderror
                                        </div>

                                        <div class="flex justify-end gap-2">
                                            <x-filament::button
                                                type="button"
                                                color="gray"
                                                wire:click="$set('showManualForm', false)"
                                            >
                                                {{ __('Cancel') }}
                                            </x-filament::button>
                                            <x-filament::button type="submit" icon="heroicon-o-pencil-square">
                                                {{ __('Create') }}
                                            </x-filament::button>
                                        </div>
                                    </x-filament::fieldset>
                                </form>
                            @endif
                        </div>

                        <div class="min-h-0 flex-1 overflow-y-auto pe-1" wire:loading.class="opacity-60" wire:target="search,setStatusFilter,assignedFilter,labelFilter,unreadOnly,setChannelFilter">
                            <ul class="space-y-[5px]" aria-label="{{ __('Conversation list') }}">
                                @forelse ($conversations as $item)
                                    @php
                                        $itemName = $item->inboxDisplayName();
                                        $preview = $item->latestMessage
                                            ? \Illuminate\Support\Str::limit((string) ($item->latestMessage->body ?: ucfirst($item->latestMessage->type)), 72)
                                            : __('No messages yet');
                                        $isSelected = $selectedConversationId === $item->getKey();
                                        $itemCompany = $item->company ?? $item->channel?->company;
                                        $itemLastMessageAt = $item->last_message_at?->copy()->timezone(\App\Support\LocalTime::zone());
                                    @endphp
                                    <li wire:key="conversation-{{ $item->getKey() }}">
                                        <div x-show="! railCollapsed()">
                                            <x-filament::button
                                                @class([
                                                    'zz-inbox-conversation-card w-full justify-start text-left',
                                                    'is-selected' => $isSelected,
                                                ])
                                                color="gray"
                                                outlined
                                                data-selected="{{ $isSelected ? 'true' : 'false' }}"
                                                wire:click="selectConversation({{ $item->getKey() }})"
                                                :aria-current="$isSelected ? 'true' : 'false'"
                                            >
                                                <span class="flex w-full min-w-0 items-start gap-[5px]">
                                                    <span
                                                        class="zz-avatar flex h-9 w-9 shrink-0 items-center justify-center rounded-full text-xs font-bold text-white"
                                                        style="background-color: {{ $avatarColor($item->getKey()) }}"
                                                        aria-hidden="true"
                                                    >{{ $initials($itemName) }}</span>
                                                    <span class="min-w-0 flex-1">
                                                        <span class="flex items-start justify-between gap-2">
                                                            <span class="truncate font-semibold">{{ $itemName }}</span>
                                                            @if ($itemLastMessageAt)
                                                                <time
                                                                    class="shrink-0 text-xs opacity-70"
                                                                    datetime="{{ $itemLastMessageAt->toIso8601String() }}"
                                                                    title="{{ \App\Support\LocalTime::dateTime($itemLastMessageAt) }}"
                                                                >
                                                                    {{ \App\Support\BanglaDigits::localize($itemLastMessageAt->diffForHumans(short: true)) }}
                                                                </time>
                                                            @endif
                                                        </span>
                                                        <span class="mt-1 flex items-center justify-between gap-2">
                                                            <span class="truncate text-xs opacity-75">
                                                                @if ($item->latestMessage?->direction === 'outgoing'){{ __('You:') }} @endif{{ $preview }}
                                                            </span>
                                                            @if ($item->unread_count > 0)
                                                                <x-filament::badge color="danger" size="sm">
                                                                    <span class="sr-only">{{ __('Unread messages:') }}</span>{{ $item->unread_count }}
                                                                </x-filament::badge>
                                                            @endif
                                                        </span>
                                                        <span class="mt-2 flex flex-wrap items-center gap-1">
                                                            <x-filament::badge color="gray" size="sm">
                                                                {{ $item->channel?->display_name ?: (\App\Support\Lang::map(\App\Models\Conversation::PROVIDERS)[$item->provider] ?? ucfirst($item->provider)) }}
                                                            </x-filament::badge>
                                                            @if ($statusFilter === 'all')
                                                                <x-filament::badge :color="$statusColors[$item->status] ?? 'gray'" size="sm">
                                                                    {{ $statusLabel($item->status) }}
                                                                </x-filament::badge>
                                                            @endif
                                                            @if ($showCompany && $channelId === null && $itemCompany)
                                                                <x-filament::badge color="info" size="sm">
                                                                    {{ $itemCompany->name }}
                                                                </x-filament::badge>
                                                            @endif
                                                            @if ($item->assignedUser)
                                                                <span class="truncate text-xs opacity-70">{{ $item->assignedUser->name }}</span>
                                                            @endif
                                                        </span>
                                                        <x-chat-label-chips :chips="$labelChips[$item->getKey()] ?? []" :limit="3" class="mt-1" />
                                                    </span>
                                                </span>
                                            </x-filament::button>
                                        </div>

                                        <div x-cloak x-show="railCollapsed()" class="flex justify-center py-1">
                                            <x-filament::icon-button
                                                data-conversation-avatar
                                                icon="heroicon-o-user-circle"
                                                size="lg"
                                                :color="$isSelected ? 'primary' : 'gray'"
                                                :badge="$item->unread_count ?: null"
                                                badge-color="danger"
                                                :label="__('Open conversation with :name', ['name' => $itemName])"
                                                :tooltip="$itemName"
                                                wire:click="selectConversation({{ $item->getKey() }})"
                                                :aria-current="$isSelected ? 'true' : 'false'"
                                            />
                                        </div>
                                    </li>
                                @empty
                                    <li>
                                        <div x-show="! railCollapsed()">
                                            <x-filament::empty-state
                                                compact
                                                icon="heroicon-o-chat-bubble-left-ellipsis"
                                                :heading="__('No conversations found')"
                                                :description="__('Try another channel, status, assignment, or search.')"
                                            />
                                        </div>
                                        <div x-cloak x-show="railCollapsed()" class="flex justify-center py-2">
                                            <x-filament::icon
                                                icon="heroicon-o-user-circle"
                                                class="h-7 w-7 text-gray-400 dark:text-gray-500"
                                                aria-label="{{ __('No conversations found') }}"
                                            />
                                        </div>
                                    </li>
                                @endforelse
                            </ul>
                        </div>

                        @if ($conversations->hasMorePages())
                            <div x-show="! railCollapsed()">
                                <x-filament::button
                                    color="gray"
                                    outlined
                                    icon="heroicon-o-arrow-down"
                                    wire:click="loadMoreConversations"
                                    wire:target="loadMoreConversations"
                                    wire:loading.attr="disabled"
                                >
                                    {{ __('Load more conversations') }}
                                </x-filament::button>
                            </div>
                        @endif
                    </div>
                </x-filament::section>
            </div>

            <div
                @class([
                    'min-h-0 min-w-0',
                    'zz-inbox-thread-pane block' => $conversation,
                    'hidden xl:block' => ! $conversation,
                ])
            >
                @if ($conversation)
                    {{-- info-tip:keep (a live value of the conversation) --}}
                    <x-filament::section
                        class="zz-inbox-thread-panel flex h-full min-h-0 flex-col [&>.fi-section-content-ctn]:flex [&>.fi-section-content-ctn]:min-h-0 [&>.fi-section-content-ctn]:flex-1 [&>.fi-section-content-ctn>.fi-section-content]:flex [&>.fi-section-content-ctn>.fi-section-content]:min-h-0 [&>.fi-section-content-ctn>.fi-section-content]:min-w-0 [&>.fi-section-content-ctn>.fi-section-content]:flex-1 [&>.fi-section-content-ctn>.fi-section-content]:flex-col"
                        :icon="$providerIcons[$conversation->provider] ?? 'heroicon-o-user-circle'"
                        :heading="$displayName"
                        :description="$providerLine"
                    >
                        <x-slot:afterHeader>
                            <div class="flex flex-wrap items-center justify-end gap-2">
                                <x-filament::badge :color="$statusColors[$conversation->status] ?? 'gray'">
                                    {{ $statusLabel($conversation->status) }}
                                </x-filament::badge>
                                @if ($isExternalConversation)
                                    <x-filament::badge :color="$replyWindowOpen ? 'success' : 'danger'">
                                        {{ $replyWindowOpen ? __(':hours h reply window', ['hours' => \App\Support\BanglaDigits::numberFormat($conversation->replyWindowHoursLeft())]) : ($webChannel ? __('Reply from the phone') : __('Reply window closed')) }}
                                    </x-filament::badge>
                                @endif
                            </div>
                        </x-slot:afterHeader>

                        <h2 x-ref="threadHeading" tabindex="-1" class="sr-only">{{ __('Conversation with :name', ['name' => $displayName]) }}</h2>

                        {{-- Phones and tablets show one chat at a time: one line for who it is, everything else behind ⋮. --}}
                        <div class="zz-chat-head xl:hidden">
                            <x-filament::icon-button icon="heroicon-o-arrow-left" wire:click="deselectConversation" :label="__('Back to conversations')" color="gray" />
                            <span class="zz-avatar flex h-9 w-9 shrink-0 items-center justify-center rounded-full text-xs font-bold text-white" style="background-color: {{ $avatarColor($conversation->getKey()) }}" aria-hidden="true">{{ $initials($displayName) }}</span>
                            <button type="button" class="min-w-0 flex-1 text-start" x-on:click="$dispatch('open-modal', { id: 'inbox-chat-tools' })">
                                <span class="block truncate font-semibold">{{ $displayName }}</span>
                                <span class="flex min-w-0 items-center gap-1.5 text-xs text-gray-500 dark:text-gray-400">
                                    <span class="zz-status-dot" data-status="{{ $conversation->status }}" title="{{ $statusLabel($conversation->status) }}"></span>
                                    <span class="sr-only">{{ $statusLabel($conversation->status) }}</span>
                                    <span class="truncate">{{ $providerLine }}</span>
                                </span>
                            </button>
                            <x-filament::icon-button icon="heroicon-o-ellipsis-vertical" size="lg" color="gray" :label="__('Conversation Tools')" x-on:click="$dispatch('open-modal', { id: 'inbox-chat-tools' })" />
                        </div>

                        @if ($conversation->channel?->last_error)
                            <div class="zz-chat-alert xl:hidden">
                                <x-filament::icon icon="heroicon-m-exclamation-triangle" class="h-4 w-4 shrink-0" />
                                <span class="truncate">{{ __('This channel needs attention') }}</span>
                                <x-info-tip :text="__($conversation->channel->last_error)" />
                            </div>
                        @endif

                        @if ($canManage || ($labelChips[$conversation->getKey()] ?? []) !== [])
                            {{-- On a phone the labels stay on one line, swiped sideways, and only when the chat has some; they are
                                 changed from ⋮. --}}
                            <div @class(['zz-inbox-labels mb-2 flex items-center gap-2 sm:flex-wrap', 'max-xl:hidden' => ($labelChips[$conversation->getKey()] ?? []) === []]) wire:key="labels-{{ $conversation->getKey() }}">
                                <x-chat-label-chips :chips="$labelChips[$conversation->getKey()] ?? []" class="min-w-0 py-0.5 max-sm:flex-1 max-sm:flex-nowrap max-sm:overflow-x-auto max-sm:*:shrink-0" />
                                <span class="flex-none max-xl:hidden">{{ $this->editLabelsAction }}</span>
                            </div>
                        @endif

                        <div
                            x-ref="messageLog"
                            role="log"
                            aria-live="polite"
                            aria-relevant="additions text"
                            aria-label="{{ __('Messages with :name', ['name' => $displayName]) }}"
                            x-on:scroll.passive="stickToBottom = nearBottom()"
                            class="min-h-0 min-w-0 flex-1 overflow-x-hidden overflow-y-auto pe-1"
                        >
                            <div
                                @class([
                                    'flex min-h-full min-w-0 flex-col gap-[5px]',
                                    'justify-center' => $conversation->messages->isEmpty(),
                                    'justify-end' => $conversation->messages->isNotEmpty(),
                                ])
                            >
                            @if ($conversation->hasOlderMessages && $messageLimit < 500)
                                <div class="flex justify-center">
                                    <x-filament::button
                                        color="gray"
                                        outlined
                                        size="sm"
                                        icon="heroicon-o-arrow-up"
                                        wire:click="loadOlderMessages"
                                        x-on:click="rememberScrollPosition()"
                                    >
                                        {{ __('Load older messages') }}
                                    </x-filament::button>
                                </div>
                            @elseif ($conversation->hasOlderMessages)
                                <x-filament::callout
                                    color="gray"
                                    icon="heroicon-o-information-circle"
                                    :heading="__('Showing the latest 500 messages')"
                                    :description="__('Use the permanent conversation archive for older history.')"
                                />
                            @endif

                            @forelse ($conversation->messages as $message)
                                @php
                                    $previous = $loop->first ? null : $conversation->messages[$loop->index - 1];
                                    $next = $loop->last ? null : $conversation->messages[$loop->index + 1];
                                    $messageAt = $message->sent_at->copy()->timezone($conversationTimezone);
                                    $previousAt = $previous?->sent_at?->copy()->timezone($conversationTimezone);
                                    $nextAt = $next?->sent_at?->copy()->timezone($conversationTimezone);
                                    $showDay = ! $previousAt || ! $messageAt->isSameDay($previousAt);
                                    $dayEndsAfterThis = ! $nextAt || ! $messageAt->isSameDay($nextAt);
                                    $messageDayLabel = $messageAt->isToday() ? __('Today') : ($messageAt->isYesterday() ? __('Yesterday') : \App\Support\LocalTime::date($messageAt));
                                    $isNote = $message->type === 'note';
                                    $groupedWithPrevious = ! $showDay && $previous && ! $isNote && $previous->type !== 'note' && $previous->direction === $message->direction;
                                    $groupedWithNext = ! $dayEndsAfterThis && $next && ! $isNote && $next->type !== 'note' && $next->direction === $message->direction;
                                @endphp

                                @if ($showDay)
                                    <div
                                        class="flex items-center justify-center"
                                        role="separator"
                                        aria-label="{{ __('Messages from :date', ['date' => $messageAt->format('d F Y')]) }}"
                                    >
                                        <x-filament::badge color="gray">
                                            {{ $messageDayLabel }}
                                        </x-filament::badge>
                                    </div>
                                @endif

                                <article
                                    wire:key="message-{{ $message->getKey() }}"
                                    @class([
                                        'zz-msg-row flex w-full min-w-0 [content-visibility:auto] [contain-intrinsic-size:auto_8rem]',
                                        'justify-end' => $message->direction === 'outgoing',
                                        'justify-start' => $message->direction !== 'outgoing',
                                        'zz-msg-tight' => $groupedWithPrevious,
                                        'zz-msg-start' => ! $groupedWithPrevious,
                                    ])
                                    aria-label="{{ $message->direction === 'outgoing' ? __('Outgoing :type message', ['type' => __(\App\Models\ConversationMessage::TYPES[$message->type] ?? $message->type)]) : __('Incoming :type message', ['type' => __(\App\Models\ConversationMessage::TYPES[$message->type] ?? $message->type)]) }}"
                                >
                                    <div
                                        @class([
                                            'zz-bubble w-fit min-w-0 max-w-[88%] overflow-hidden sm:max-w-[82%] px-3 py-2',
                                            'zz-bubble-note' => $isNote,
                                            'zz-bubble-out' => ! $isNote && $message->direction === 'outgoing',
                                            'zz-bubble-in' => ! $isNote && $message->direction !== 'outgoing',
                                            'zz-bubble-tail-out' => ! $isNote && $message->direction === 'outgoing' && ! $groupedWithNext,
                                            'zz-bubble-tail-in' => ! $isNote && $message->direction !== 'outgoing' && ! $groupedWithNext,
                                        ])
                                    >
                                        @if ($isNote)
                                            <p class="zz-bubble-note-label">
                                                <x-filament::icon icon="heroicon-o-document-text" class="h-3.5 w-3.5" />
                                                {{ __('Internal note') }}
                                            </p>
                                        @endif

                                        <div
                                            class="min-w-0 space-y-2 overflow-hidden"
                                            @if (filled($message->media_path))
                                                x-data="{ failure: null }"
                                                x-on:error.capture="
                                                    if (! failure && $event.target.matches('img, audio, video')) {
                                                        const media = $event.target;
                                                        fetch(media.currentSrc || media.src, { credentials: 'same-origin', headers: { Range: 'bytes=0-0' } })
                                                            .then(async (response) => {
                                                                const reason = response.ok ? '' : ((await response.json().catch(() => ({}))).message || '');
                                                                failure = @js(__('The browser could not show this file. Server answer: :status (:type). :reason'))
                                                                    .replace(':status', response.status)
                                                                    .replace(':type', response.headers.get('content-type') || '-')
                                                                    .replace(':reason', reason)
                                                                    .trim();
                                                            })
                                                            .catch(() => failure = @js(__('The browser could not show this file, and the server did not answer.')));
                                                    }
                                                "
                                            @endif
                                        >
                                            @if (filled($message->media_path))
                                                <p x-show="failure" x-cloak x-text="failure" class="text-xs italic text-danger-600 dark:text-danger-400"></p>
                                            @endif

                                            @if ($imageUrl = $message->mediaImageUrl())
                                                <a
                                                    href="{{ $imageUrl }}"
                                                    target="_blank"
                                                    rel="noopener noreferrer"
                                                    @class([
                                                        'block max-w-full overflow-hidden rounded-lg',
                                                        'w-48' => $message->type === 'order_form',
                                                        'w-fit' => $message->type !== 'order_form',
                                                    ])
                                                >
                                                    <img
                                                        src="{{ $imageUrl }}"
                                                        alt="{{ $message->type === 'order_form' ? __('Product image') : __('Image attached to this message') }}"
                                                        width="{{ $message->type === 'order_form' ? 192 : 480 }}"
                                                        height="{{ $message->type === 'order_form' ? 128 : 320 }}"
                                                        loading="lazy"
                                                        x-on:load="if (stickToBottom) $nextTick(() => scrollBottom())"
                                                        @if ($message->type === 'order_form') data-product-thumbnail @endif
                                                        @class([
                                                            'max-w-full rounded-lg',
                                                            'h-32 w-48 object-cover' => $message->type === 'order_form',
                                                            'h-auto max-h-72 w-auto object-contain' => $message->type !== 'order_form',
                                                        ])
                                                    >
                                                </a>
                                            @elseif ($mediaUrl = $message->mediaDownloadUrl())
                                                @if ($message->type === 'video' || str_starts_with((string) $message->media_mime, 'video/'))
                                                    <video
                                                        controls
                                                        playsinline
                                                        preload="metadata"
                                                        src="{{ $mediaUrl }}"
                                                        class="h-auto max-h-72 w-full max-w-full rounded-lg"
                                                        aria-label="{{ __('Video attached to this message') }}"
                                                    ></video>
                                                @elseif ($message->type === 'audio' || str_starts_with((string) $message->media_mime, 'audio/'))
                                                    <audio
                                                        controls
                                                        preload="none"
                                                        src="{{ $mediaUrl }}"
                                                        class="w-64 max-w-full"
                                                        aria-label="{{ __('Audio attached to this message') }}"
                                                    ></audio>
                                                @else
                                                    <x-filament::link
                                                        :href="$mediaUrl"
                                                        target="_blank"
                                                        rel="noopener noreferrer"
                                                        icon="heroicon-o-paper-clip"
                                                    >
                                                        {{ __('Open attachment') }}
                                                    </x-filament::link>
                                                @endif
                                            @elseif (in_array($message->type, ['image', 'video', 'audio', 'document', 'sticker'], true) && data_get($message->raw_payload, 'source') === 'whatsapp_web')
                                                <p class="text-xs italic opacity-70">{{ __('The file is not saved (yet). WhatsApp may no longer share very old media.') }}</p>
                                            @endif

                                            @if (filled($message->body))
                                                <p data-message-body data-message-wrap="anywhere" class="min-w-0 whitespace-pre-wrap break-words text-sm [overflow-wrap:anywhere] [&_a]:break-all">{!! $message->bodyHtml() !!}</p>
                                            @endif

                                            <div class="flex flex-wrap items-center justify-end gap-2 text-xs opacity-80">
                                                @if ($message->revoked_at)
                                                    <span class="inline-flex items-center gap-1" title="{{ __('Deleted for everyone on WhatsApp - the ERP keeps the original copy') }}">
                                                        <x-filament::icon icon="heroicon-o-trash" class="h-3 w-3" />
                                                        {{ __('Deleted on WhatsApp') }}
                                                    </span>
                                                @endif
                                                @if ($message->generated_by === 'ai')
                                                    <span>{{ __('AI assistant') }}</span>
                                                @elseif ($message->generated_by === 'page')
                                                    {{ __('Page / Business Suite') }}
                                                @elseif ($message->generated_by === 'phone_app')
                                                    <span class="inline-flex items-center gap-1" title="Sent from the WhatsApp Business App on the phone, synced in via Coexistence">
                                                        <x-filament::icon icon="heroicon-o-device-phone-mobile" class="h-3 w-3" />
                                                        {{ __('Phone app') }}
                                                    </span>
                                                @elseif ($message->sender)
                                                    <span>{{ $message->sender->name }}</span>
                                                @endif
                                                <time
                                                    datetime="{{ $messageAt->toIso8601String() }}"
                                                    aria-label="{{ \App\Support\LocalTime::dateTime($messageAt) }}"
                                                    title="{{ \App\Support\LocalTime::dateTime($messageAt) }}"
                                                >
                                                    {{ \App\Support\LocalTime::time($messageAt) }}
                                                </time>
                                                @if ($message->direction === 'outgoing')
                                                    @php $tick = $deliveryTick($message->delivery_status); @endphp
                                                    <span class="sr-only">{{ __($deliveryLabels[$message->delivery_status] ?? ucfirst($message->delivery_status ?: 'pending')) }}</span>
                                                    @if ($tick['mark'])
                                                        <span class="zz-tick zz-tick-{{ $tick['tone'] }}" aria-hidden="true">
                                                            @if ($tick['mark'] === 'single')
                                                                <svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"><path d="M2 9l4 4L14 3"/></svg>
                                                            @elseif ($tick['mark'] === 'clock')
                                                                <svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="8" cy="8" r="6.5"/><path d="M8 4.5V8l2.5 1.5"/></svg>
                                                            @elseif ($tick['mark'] === 'double')
                                                                <svg viewBox="0 0 28 16" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"><path d="M1 8l4 4L14 2"/><path d="M8 8l4 4L27 2"/></svg>
                                                            @else
                                                                <svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"><circle cx="8" cy="8" r="6.5"/><path d="M8 5v4M8 11h.01"/></svg>
                                                            @endif
                                                        </span>
                                                    @endif
                                                    @if ($message->delivery_channel === 'sms')
                                                        <span class="zz-fallback-badge">
                                                            <x-filament::icon icon="heroicon-o-device-phone-mobile" class="h-3 w-3" />
                                                            {{ __('via SMS') }}
                                                        </span>
                                                    @endif
                                                @endif
                                            </div>

                                            @if ($message->delivery_status === 'failed')
                                                <div class="flex flex-wrap items-center justify-end gap-2">
                                                    @if ($errorMessage = data_get($message->raw_payload, 'error.message'))
                                                        <span class="text-xs" role="alert">{{ $errorMessage }}</span>
                                                    @endif
                                                    @if ($canManage)
                                                        <x-filament::button
                                                            color="danger"
                                                            outlined
                                                            size="sm"
                                                            icon="heroicon-o-arrow-path"
                                                            wire:click="retryMessage({{ $message->getKey() }})"
                                                        >
                                                            {{ __('Retry') }}
                                                        </x-filament::button>
                                                    @endif
                                                </div>
                                            @endif
                                        </div>
                                    </div>
                                </article>
                            @empty
                                <x-filament::empty-state
                                    icon="heroicon-o-chat-bubble-left-ellipsis"
                                    :heading="__('No messages yet')"
                                    :description="__('Incoming messages and replies will appear here.')"
                                />
                            @endforelse
                            </div>
                        </div>

                        @if ($canManage)
                            <div class="zz-composer-area mt-[5px] space-y-[5px] border-t border-gray-200 pt-[5px] dark:border-white/10">
                            {{-- Phones and tablets: one slim line instead of the big boxes; the full reason is in the ⓘ. --}}
                            @if ($isExternalConversation && ! $replyWindowOpen)
                                <div class="zz-reply-blocked xl:hidden">
                                    <div class="zz-reply-blocked-note">
                                        <x-filament::icon :icon="$webReplyProblem ? 'heroicon-o-lock-closed' : 'heroicon-o-clock'" class="h-4 w-4 shrink-0" />
                                        <span class="min-w-0 leading-tight">{{ $conversation->opted_out_at ? __('Customer asked to stop') : ($webReplyProblem ? __('Reply from the phone') : __('Reply window closed')) }}</span>
                                        <x-info-tip :text="$webReplyProblem ?? __('WhatsApp only accepts an approved template now. You can still add an internal note to this conversation.')" />
                                    </div>
                                    <x-filament::icon-button
                                        icon="heroicon-o-document-text"
                                        size="lg"
                                        :color="$composerMode === 'note' ? 'primary' : 'gray'"
                                        :label="__('Internal note')"
                                        wire:click="$set('composerMode', '{{ $composerMode === 'note' ? 'reply' : 'note' }}')"
                                        :aria-pressed="$composerMode === 'note' ? 'true' : 'false'"
                                    />
                                    @if ($phoneAppUrl)
                                        <x-filament::button tag="a" :href="$phoneAppUrl" target="_blank" rel="noopener noreferrer" color="success" size="sm" icon="heroicon-o-arrow-top-right-on-square">
                                            {{ __('WhatsApp') }}
                                        </x-filament::button>
                                    @endif
                                </div>
                            @endif

                            @if ($webReplyProblem)
                                <x-filament::callout class="max-xl:hidden" color="warning" icon="heroicon-o-lock-closed" :heading="__('Replies from the ERP are not possible in this chat')" :description="$webReplyProblem" />
                                @if ($conversation->opted_out_at)
                                    <x-filament::button size="sm" color="gray" wire:click="allowMessagesAgain" wire:confirm="{{ __('Allow messages to this customer again? Do this only if they asked you to.') }}">{{ __('Allow messages again') }}</x-filament::button>
                                @endif
                            @elseif ($isExternalConversation && ! $replyWindowOpen)
                                <x-filament::callout
                                    class="max-xl:hidden"
                                    color="warning"
                                    icon="heroicon-o-clock"
                                    :heading="__('The free-form reply window is closed')"
                                    :description="__('WhatsApp only accepts an approved template now. You can still add an internal note to this conversation.')"
                                />
                            @endif

                            @if ($isExternalConversation)
                                <x-filament::tabs class="max-xl:hidden" contained :label="__('Composer mode')">
                                    <x-filament::tabs.item
                                        :active="$composerMode === 'reply'"
                                        icon="heroicon-o-paper-airplane"
                                        wire:click="$set('composerMode', 'reply')"
                                    >
                                        {{ __('Reply') }}
                                    </x-filament::tabs.item>
                                    <x-filament::tabs.item
                                        :active="$composerMode === 'note'"
                                        icon="heroicon-o-document-text"
                                        wire:click="$set('composerMode', 'note')"
                                    >
                                        {{ __('Internal note') }}
                                    </x-filament::tabs.item>
                                </x-filament::tabs>
                            @else
                                <x-filament::badge class="max-xl:hidden" color="gray" icon="heroicon-o-document-text">{{ __('Internal activity') }}</x-filament::badge>
                            @endif

                            @if ($isExternalConversation && $composerMode === 'note' && $replyWindowOpen)
                                <div class="flex xl:hidden">
                                    <x-filament::badge color="warning" icon="heroicon-m-document-text">
                                        {{ __('Internal note') }}
                                        <x-slot name="deleteButton" :label="__('Back to reply')" wire:click="$set('composerMode', 'reply')"></x-slot>
                                    </x-filament::badge>
                                </div>
                            @endif

                            <div class="zz-composer-panels space-y-[5px]">
                            @if ($showCatalogPanel && $composerMode === 'reply')
                                <x-filament::fieldset id="inbox-catalog-panel" :label="__('Send a catalog order link')" class="space-y-3">
                                    <div>
                                        <label for="product-search" class="mb-1 block text-sm font-medium">{{ __('Find a product') }}</label>
                                        <x-filament::input.wrapper prefix-icon="heroicon-o-magnifying-glass">
                                            <x-filament::input
                                                id="product-search"
                                                type="search"
                                                name="product_search"
                                                wire:model.live.debounce.300ms="productSearch"
                                                placeholder="{{ __('Product name or SKU…') }}"
                                                autocomplete="off"
                                            />
                                        </x-filament::input.wrapper>
                                    </div>

                                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-4">
                                        <div class="sm:col-span-3">
                                            <label for="order-product" class="mb-1 block text-sm font-medium">{{ __('Product') }}</label>
                                            <x-filament::input.wrapper :valid="! $errors->has('orderFormProductId')">
                                                <x-filament::input.select
                                                    id="order-product"
                                                    name="order_product"
                                                    wire:model.live="orderFormProductId"
                                                    :aria-describedby="$errors->has('orderFormProductId') ? 'order-product-error' : null"
                                                    :aria-invalid="$errors->has('orderFormProductId') ? 'true' : 'false'"
                                                >
                                                    <option value="">{{ __('Select a product…') }}</option>
                                                    @foreach ($this->products as $product)
                                                        <option value="{{ $product->getKey() }}">
                                                            {{ $product->name }} — {{ \App\Support\MoneyFormatter::screenCurrency((float) $product->sale_price, $conversationCurrency) }}
                                                        </option>
                                                    @endforeach
                                                </x-filament::input.select>
                                            </x-filament::input.wrapper>
                                            @error('orderFormProductId')
                                                <p id="order-product-error" class="mt-1 text-sm text-danger-600" role="alert">{{ $message }}</p>
                                            @enderror
                                        </div>
                                        <div>
                                            <label for="order-quantity" class="mb-1 block text-sm font-medium">{{ __('Quantity') }}</label>
                                            <x-filament::input.wrapper :valid="! $errors->has('orderFormQuantity')">
                                                <x-filament::input
                                                    id="order-quantity"
                                                    type="number"
                                                    name="order_quantity"
                                                    min="1"
                                                    max="999"
                                                    inputmode="numeric"
                                                    wire:model="orderFormQuantity"
                                                    :aria-describedby="$errors->has('orderFormQuantity') ? 'order-quantity-error' : null"
                                                    :aria-invalid="$errors->has('orderFormQuantity') ? 'true' : 'false'"
                                                />
                                            </x-filament::input.wrapper>
                                            @error('orderFormQuantity')
                                                <p id="order-quantity-error" class="mt-1 text-sm text-danger-600" role="alert">{{ $message }}</p>
                                            @enderror
                                        </div>
                                    </div>

                                    @if ($selectedProduct = $this->selectedProduct)
                                        <x-filament::callout
                                            color="info"
                                            icon="heroicon-o-shopping-bag"
                                            :heading="$selectedProduct->name"
                                            :description="__(':price · A secure order link will be added to the thread.', ['price' => \App\Support\MoneyFormatter::screenCurrency((float) $selectedProduct->sale_price, $conversationCurrency)])"
                                        />
                                    @endif

                                    <div class="flex justify-end gap-2">
                                        <x-filament::button
                                            type="button"
                                            color="gray"
                                            wire:click="$set('showCatalogPanel', false)"
                                        >
                                            {{ __('Cancel') }}
                                        </x-filament::button>
                                        <x-filament::button
                                            type="button"
                                            color="success"
                                            icon="heroicon-o-link"
                                            wire:click="sendOrderForm"
                                            :disabled="! $replyWindowOpen"
                                        >
                                            {{ $isExternalConversation ? __('Send Order Link') : __('Add Order Link') }}
                                        </x-filament::button>
                                    </div>
                                </x-filament::fieldset>
                            @endif

                            @if ($showQuickReplyPanel && $composerMode === 'reply')
                                <x-filament::fieldset id="inbox-quick-reply-panel" :label="__('Insert a quick reply')" class="space-y-2">
                                    @forelse ($this->quickReplies as $quickReply)
                                        <button
                                            type="button"
                                            wire:click="insertQuickReply({{ $quickReply->getKey() }})"
                                            class="block w-full rounded-lg border border-gray-200 p-[5px] text-left text-sm hover:bg-gray-50 dark:border-white/10 dark:hover:bg-white/5"
                                        >
                                            <span class="block font-medium">{{ $quickReply->shortcut }}</span>
                                            <span class="block truncate text-xs text-gray-500 dark:text-gray-400">{{ $quickReply->body }}</span>
                                        </button>
                                    @empty
                                        {{-- info-tip:keep (empty state) --}}
                                        <p class="text-sm text-gray-500 dark:text-gray-400">
                                            {{ __('No quick replies saved yet. Add some from Settings → Chat & AI → Quick Replies.') }}
                                        </p>
                                    @endforelse
                                </x-filament::fieldset>
                            @endif

                            </div>

                            @if ($this->hasAiSuggestion)
                                {{-- On a phone the page header (and its AI button) is behind the chat. --}}
                                <div class="flex lg:hidden">
                                    <x-filament::button size="sm" color="info" outlined icon="heroicon-o-sparkles" wire:click="applyAiSuggestion">
                                        {{ __('Use AI suggestion') }}
                                    </x-filament::button>
                                </div>
                            @endif

                            <form wire:submit="sendReply" @class(['zz-inbox-composer space-y-[5px]', 'max-xl:hidden' => $composerMode === 'reply' && ! $replyWindowOpen])>
                                <label for="reply-body" class="sr-only">
                                    {{ $composerMode === 'note' || ! $isExternalConversation ? __('Internal note') : __('Message reply') }}
                                </label>
                                <div class="zz-composer-row flex items-end gap-1.5">
                                    @if ($composerMode === 'reply' && $replyWindowOpen)
                                        <div class="xl:hidden">
                                            <x-filament::dropdown placement="top-start">
                                                <x-slot name="trigger">
                                                    <x-filament::icon-button icon="heroicon-o-plus" size="lg" color="gray" :label="__('More reply tools')" />
                                                </x-slot>
                                                <x-filament::dropdown.list>
                                                    <x-filament::dropdown.list.item icon="heroicon-o-shopping-bag" wire:click="$toggle('showCatalogPanel')" x-on:click="close">
                                                        {{ $isExternalConversation ? __('Product order link') : __('Add an internal order link') }}
                                                    </x-filament::dropdown.list.item>
                                                    <x-filament::dropdown.list.item icon="heroicon-o-bookmark" wire:click="$toggle('showQuickReplyPanel')" x-on:click="close">
                                                        {{ __('Insert a quick reply') }}
                                                    </x-filament::dropdown.list.item>
                                                    @if ($isExternalConversation)
                                                        <x-filament::dropdown.list.item icon="heroicon-o-document-text" wire:click="$set('composerMode', 'note')" x-on:click="close">
                                                            {{ __('Internal note') }}
                                                        </x-filament::dropdown.list.item>
                                                    @endif
                                                </x-filament::dropdown.list>
                                            </x-filament::dropdown>
                                        </div>
                                    @endif
                                    <div class="min-w-0 flex-1">
                                    <x-filament::input.wrapper
                                        :valid="! $errors->has('replyBody')"
                                        :prefix-icon="$composerMode === 'note' || ! $isExternalConversation ? 'heroicon-o-document-text' : 'heroicon-o-chat-bubble-left-ellipsis'"
                                    >
                                        <textarea
                                            id="reply-body"
                                            name="message"
                                            wire:model="replyBody"
                                            rows="1"
                                            maxlength="4096"
                                            autocomplete="off"
                                            aria-describedby="reply-help @error('replyBody') reply-error @enderror"
                                            aria-invalid="{{ $errors->has('replyBody') ? 'true' : 'false' }}"
                                            placeholder="{{ $composerMode === 'note' || ! $isExternalConversation ? __('Add a private note for your team…') : __('Write a reply…') }}"
                                            @disabled($composerMode === 'reply' && ! $replyWindowOpen)
                                            x-ref="replyTextarea"
                                            x-on:input="autogrowComposer($event)"
                                            x-on:keydown.enter="if (! $event.shiftKey && ! $event.isComposing) { $event.preventDefault(); $el.form.requestSubmit(); }"
                                            class="block max-h-48 min-h-[40px] w-full resize-none overflow-y-auto border-0 bg-transparent px-[5px] py-[9px] text-sm leading-5 disabled:cursor-not-allowed disabled:opacity-60"
                                        ></textarea>
                                    </x-filament::input.wrapper>
                                    </div>
                                    <div class="xl:hidden">
                                        @if ($composerMode === 'note' || ! $isExternalConversation)
                                            <x-filament::icon-button type="submit" class="zz-composer-send" icon="heroicon-o-document-plus" size="lg" color="primary" :label="__('Add note')" wire:target="sendReply" />
                                        @else
                                            <x-filament::icon-button type="submit" class="zz-composer-send" icon="heroicon-o-paper-airplane" size="lg" color="primary" :label="__('Send')" :disabled="! $replyWindowOpen" wire:target="sendReply" />
                                        @endif
                                    </div>
                                </div>
                                <div class="hidden flex-wrap items-center justify-between gap-2 xl:flex">
                                    <span class="hidden sm:inline-flex">
                                        <x-info-tip :text="__('Enter to send · Shift+Enter for a new line')" />
                                        <span id="reply-help" class="sr-only">{{ __('Enter to send · Shift+Enter for a new line') }}</span>
                                    </span>
                                    <div class="ms-auto flex items-center gap-2">
                                        @if ($composerMode === 'reply' && $replyWindowOpen)
                                            <x-filament::icon-button
                                                icon="heroicon-o-shopping-bag"
                                                wire:click="$toggle('showCatalogPanel')"
                                                :label="$isExternalConversation ? __('Open product catalog') : __('Add an internal order link')"
                                                color="gray"
                                                :aria-expanded="$showCatalogPanel ? 'true' : 'false'"
                                                aria-controls="inbox-catalog-panel"
                                            />
                                            <x-filament::icon-button
                                                icon="heroicon-o-bookmark"
                                                wire:click="$toggle('showQuickReplyPanel')"
                                                :label="__('Insert a quick reply')"
                                                color="gray"
                                                :aria-expanded="$showQuickReplyPanel ? 'true' : 'false'"
                                                aria-controls="inbox-quick-reply-panel"
                                            />
                                        @endif
                                        @if ($composerMode === 'note' || ! $isExternalConversation)
                                            <x-filament::icon-button
                                                type="submit"
                                                icon="heroicon-o-document-plus"
                                                color="primary"
                                                :label="__('Add note')"
                                                wire:target="sendReply"
                                            />
                                        @else
                                            <x-filament::button
                                                type="submit"
                                                icon="heroicon-o-paper-airplane"
                                                color="primary"
                                                :disabled="! $replyWindowOpen"
                                                wire:target="sendReply"
                                            >
                                                {{ __('Send') }}
                                            </x-filament::button>
                                        @endif
                                    </div>
                                </div>
                                @error('replyBody')
                                    <p id="reply-error" class="text-sm text-danger-600" role="alert">{{ $message }}</p>
                                @enderror
                            </form>
                            </div>
                        @else
                            <x-filament::callout
                                class="mt-4"
                                color="gray"
                                icon="heroicon-o-eye"
                                :heading="__('Read-only inbox access')"
                                :description="__('You can review this conversation, but your role cannot reply or change its workflow state.')"
                            />
                        @endif
                    </x-filament::section>
                @else
                    <x-filament::section class="h-full">
                        <x-filament::empty-state
                            icon="heroicon-o-cursor-arrow-rays"
                            :heading="__('Select a conversation')"
                            :description="__('Choose a chat from the list to read messages, reply, assign an owner, or add a note.')"
                        />
                    </x-filament::section>
                @endif
            </div>

            <aside class="hidden min-h-0 min-w-0 xl:block" aria-label="{{ __('Conversation details') }}">
                @if ($conversation)
                    <div class="h-full space-y-[5px] overflow-y-auto pe-1">
                        {{-- info-tip:keep (a live value of the conversation) --}}
                        <x-filament::section
                            compact
                            icon="heroicon-o-user-circle"
                            :heading="__('Contact')"
                            :description="$displayName"
                        >
                            <dl class="space-y-3 text-sm">
                                @if ($conversation->contact_phone)
                                    <div>
                                        <dt class="text-gray-500 dark:text-gray-400">{{ __('Phone') }}</dt>
                                        <dd class="font-medium">{{ $conversation->contact_phone }}</dd>
                                    </div>
                                @endif
                                @if ($showCompany && $conversationCompany)
                                    <div>
                                        <dt class="text-gray-500 dark:text-gray-400">{{ __('Company') }}</dt>
                                        <dd class="font-medium">{{ $conversationCompany->name }}</dd>
                                    </div>
                                @endif
                                @if ($conversation->customer)
                                    <div>
                                        <dt class="text-gray-500 dark:text-gray-400">{{ __('Customer') }}</dt>
                                        <dd class="font-medium">{{ $conversation->customer->name }}</dd>
                                    </div>
                                @elseif ($conversation->lead)
                                    <div>
                                        <dt class="text-gray-500 dark:text-gray-400">{{ __('Lead') }}</dt>
                                        <dd class="font-medium">{{ preg_match('/^Chat contact \d+$/i', $conversation->lead->name) ? $conversation->profileDisplayName() : $conversation->lead->name }}</dd>
                                    </div>
                                @endif
                                <div>
                                    <dt class="text-gray-500 dark:text-gray-400">{{ __('Owner') }}</dt>
                                    <dd class="font-medium">{{ $conversation->assignedUser?->name ?: __('Unassigned') }}</dd>
                                </div>
                            </dl>

                            @if ($canManage)
                                <div class="mt-3 space-y-2 border-t border-gray-200 pt-3 dark:border-white/10">
                                    <div class="flex flex-wrap gap-2">
                                        @if ($conversation->assigned_to === auth()->id())
                                            <x-filament::button size="sm" color="gray" outlined wire:click="unassignConversation">
                                                {{ __('Unassign') }}
                                            </x-filament::button>
                                        @else
                                            <x-filament::button size="sm" icon="heroicon-o-user-plus" wire:click="assignToMe">
                                                {{ __('Assign to me') }}
                                            </x-filament::button>
                                        @endif
                                        <x-filament::button size="sm" color="gray" outlined wire:click="markConversationUnread">
                                            {{ __('Mark unread') }}
                                        </x-filament::button>
                                    </div>
                                    <h3 class="text-sm font-semibold">{{ __('Conversation state') }}</h3>
                                    <div class="flex flex-wrap gap-2">
                                        @foreach (\App\Models\Conversation::STATUSES as $key => $label)
                                            <x-filament::button
                                                size="sm"
                                                :color="$conversation->status === $key ? ($statusColors[$key] ?? 'primary') : 'gray'"
                                                :outlined="$conversation->status !== $key"
                                                wire:click="setConversationStatus('{{ $key }}')"
                                            >
                                                {{ $statusLabel($key) }}
                                            </x-filament::button>
                                        @endforeach
                                    </div>
                                </div>
                            @endif
                        </x-filament::section>

                        @if ($canManage)
                            <x-filament::section
                                compact
                                icon="heroicon-o-sparkles"
                                :heading="\App\Support\InfoTip::heading(__('AI or team'), __('Take the chat when a person should answer. It goes back to the AI when the time is up.'))"
                            >
                                @include('filament.pages.partials.inbox-ai-mode', ['conversation' => $conversation, 'keyPrefix' => 'desktop'])
                            </x-filament::section>
                        @endif

                        @if ($conversation->channel)
                            {{-- info-tip:keep (a live value of the conversation) --}}
                            <x-filament::section
                                compact
                                icon="heroicon-o-signal"
                                :heading="__('Channel health')"
                                :description="$channelStatusLabel"
                                collapsible
                                :collapsed="$healthColor === 'success'"
                                :collapse-id="'conversation-channel-health-'.$conversation->getKey()"
                            >
                                <div class="space-y-3">
                                    @if ($conversation->channel->last_error)
                                        <p class="text-sm text-danger-600" role="alert">{{ __($conversation->channel->last_error) }}</p>
                                    @elseif ($conversation->channel->last_inbound_at)
                                        @php
                                            $lastInboundAt = $conversation->channel->last_inbound_at->copy()->timezone($conversationTimezone);
                                        @endphp
                                        <p class="text-sm text-gray-600 dark:text-gray-300">
                                            {{ __('Last inbound') }}
                                            <time
                                                datetime="{{ $lastInboundAt->toIso8601String() }}"
                                                aria-label="{{ \App\Support\LocalTime::dateTime($lastInboundAt) }}"
                                                title="{{ \App\Support\LocalTime::dateTime($lastInboundAt) }}"
                                            >
                                                {{ \App\Support\BanglaDigits::localize($lastInboundAt->diffForHumans()) }}
                                            </time>
                                        </p>
                                    @endif
                                    @if ($isSuperAdmin)
                                        <x-filament::link
                                            :href="\App\Filament\Resources\ConversationChannels\ConversationChannelResource::getUrl('edit', ['record' => $conversation->channel])"
                                            icon="heroicon-o-cog-6-tooth"
                                        >
                                            {{ __('Channel settings') }}
                                        </x-filament::link>
                                    @endif
                                </div>
                            </x-filament::section>
                        @endif
                    </div>
                @else
                    <x-filament::section compact icon="heroicon-o-information-circle" :heading="__('Conversation details')">
                        {{-- info-tip:keep (empty state) --}}
                        <p class="text-sm text-gray-600 dark:text-gray-300">{{ __('Contact, assignment, AI, and channel health appear here.') }}</p>
                    </x-filament::section>
                @endif
            </aside>
        </div>

        {{-- Everything about the open chat, behind the ⋮ of a phone or tablet. It stays on the page with no chat open, so
             that closing a chat also closes it. --}}
        <x-filament::modal id="inbox-chat-tools" class="zz-chat-tools" width="md" :heading="__('Conversation Tools')">
            @if ($conversation)
                <div class="zz-inbox-tools-panel space-y-4" wire:key="tools-{{ $conversation->getKey() }}">
                    <div class="space-y-2">
                        <p class="break-words font-semibold">{{ $displayName }}</p>
                        <p class="break-words text-sm text-gray-500 dark:text-gray-400">{{ $providerLine }}</p>
                        <div class="flex flex-wrap items-center gap-2">
                            <x-filament::badge :color="$statusColors[$conversation->status] ?? 'gray'">{{ $statusLabel($conversation->status) }}</x-filament::badge>
                            @if ($isExternalConversation)
                                <x-filament::badge :color="$replyWindowOpen ? 'success' : 'danger'">
                                    {{ $replyWindowOpen ? __(':hours h reply window', ['hours' => \App\Support\BanglaDigits::numberFormat($conversation->replyWindowHoursLeft())]) : ($webChannel ? __('Reply from the phone') : __('Reply window closed')) }}
                                </x-filament::badge>
                            @endif
                        </div>
                    </div>

                    @if ($canManage)
                        <div class="space-y-2 border-t border-gray-200 pt-3 dark:border-white/10">
                            <h3 class="text-sm font-semibold">{{ __('Conversation state') }}</h3>
                            <div class="flex flex-wrap gap-2">
                                @foreach (\App\Models\Conversation::STATUSES as $key => $label)
                                    <x-filament::button
                                        size="sm"
                                        :color="$conversation->status === $key ? ($statusColors[$key] ?? 'primary') : 'gray'"
                                        :outlined="$conversation->status !== $key"
                                        wire:click="setConversationStatus('{{ $key }}')"
                                    >
                                        {{ $statusLabel($key) }}
                                    </x-filament::button>
                                @endforeach
                            </div>
                        </div>
                    @endif

                    <div class="space-y-2 border-t border-gray-200 pt-3 dark:border-white/10">
                        <div class="flex items-center justify-between gap-2 text-sm">
                            <h3 class="font-semibold">{{ __('Assignment & read state') }}</h3>
                            <span class="truncate text-gray-500 dark:text-gray-400">{{ $conversation->assignedUser?->name ? __('Owned by :name', ['name' => $conversation->assignedUser->name]) : __('Unassigned') }}</span>
                        </div>
                        @if ($canManage)
                            <div class="flex flex-wrap gap-2">
                                @if ($conversation->assigned_to === auth()->id())
                                    <x-filament::button size="sm" color="gray" outlined wire:click="unassignConversation">
                                        {{ __('Unassign') }}
                                    </x-filament::button>
                                @else
                                    <x-filament::button size="sm" icon="heroicon-o-user-plus" wire:click="assignToMe">
                                        {{ __('Assign to me') }}
                                    </x-filament::button>
                                @endif
                                <x-filament::button size="sm" color="gray" outlined wire:click="markConversationUnread">
                                    {{ __('Mark unread') }}
                                </x-filament::button>
                            </div>
                        @endif
                    </div>

                    @if ($canManage)
                        <div class="space-y-2 border-t border-gray-200 pt-3 dark:border-white/10">
                            <h3 class="text-sm font-semibold">
                                {{ __('AI or team') }}
                                <x-info-tip :text="__('Take the chat when a person should answer. It goes back to the AI when the time is up.')" />
                            </h3>
                            @include('filament.pages.partials.inbox-ai-mode', ['conversation' => $conversation, 'keyPrefix' => 'mobile'])
                        </div>
                    @endif

                    @if ($canManage || ($labelChips[$conversation->getKey()] ?? []) !== [])
                        <div class="space-y-2 border-t border-gray-200 pt-3 dark:border-white/10">
                            <h3 class="text-sm font-semibold">{{ __('Labels') }}</h3>
                            <div class="flex flex-wrap items-center gap-2">
                                <x-chat-label-chips :chips="$labelChips[$conversation->getKey()] ?? []" />
                                {{ $this->editLabelsAction }}
                            </div>
                        </div>
                    @endif

                    <dl class="grid grid-cols-2 gap-3 border-t border-gray-200 pt-3 text-sm dark:border-white/10">
                        @if ($conversation->contact_phone)
                            <div class="min-w-0">
                                <dt class="text-gray-500 dark:text-gray-400">{{ __('Phone') }}</dt>
                                <dd class="truncate font-medium">{{ $conversation->contact_phone }}</dd>
                            </div>
                        @endif
                        @if ($conversation->customer)
                            <div class="min-w-0">
                                <dt class="text-gray-500 dark:text-gray-400">{{ __('Customer') }}</dt>
                                <dd class="truncate font-medium">{{ $conversation->customer->name }}</dd>
                            </div>
                        @elseif ($conversation->lead)
                            <div class="min-w-0">
                                <dt class="text-gray-500 dark:text-gray-400">{{ __('Lead') }}</dt>
                                <dd class="truncate font-medium">{{ preg_match('/^Chat contact \d+$/i', $conversation->lead->name) ? $conversation->profileDisplayName() : $conversation->lead->name }}</dd>
                            </div>
                        @endif
                        @if ($showCompany && $conversationCompany)
                            <div class="min-w-0">
                                <dt class="text-gray-500 dark:text-gray-400">{{ __('Company') }}</dt>
                                <dd class="truncate font-medium">{{ $conversationCompany->name }}</dd>
                            </div>
                        @endif
                    </dl>

                    @if ($this->canMarkTestChat)
                        <div class="flex items-center gap-2 border-t border-gray-200 pt-3 dark:border-white/10">
                            <x-filament::button size="sm" color="gray" outlined icon="heroicon-o-beaker" wire:click="toggleTestChat">
                                {{ $conversation->is_staff_test ? __('Remove test mark') : __('Use as test chat') }}
                            </x-filament::button>
                            <x-info-tip :text="__('Practice mode: the AI answers only test chats until you go live. Mark the chat you use to try the AI.')" />
                        </div>
                    @endif

                    @if ($conversation->channel)
                        <div class="space-y-2 border-t border-gray-200 pt-3 dark:border-white/10">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <h3 class="text-sm font-semibold">{{ __('Channel health') }}</h3>
                                <x-filament::badge :color="$healthColor">{{ $channelStatusLabel }}</x-filament::badge>
                            </div>
                            @if ($conversation->channel->last_error)
                                <p class="break-words text-sm text-danger-600">{{ __($conversation->channel->last_error) }}</p>
                            @elseif ($conversation->channel->last_inbound_at)
                                @php
                                    $mobileLastInboundAt = $conversation->channel->last_inbound_at->copy()->timezone($conversationTimezone);
                                @endphp
                                <p class="text-sm text-gray-600 dark:text-gray-300">
                                    {{ __('Last inbound') }}
                                    <time
                                        datetime="{{ $mobileLastInboundAt->toIso8601String() }}"
                                        aria-label="{{ \App\Support\LocalTime::dateTime($mobileLastInboundAt) }}"
                                        title="{{ \App\Support\LocalTime::dateTime($mobileLastInboundAt) }}"
                                    >
                                        {{ \App\Support\BanglaDigits::localize($mobileLastInboundAt->diffForHumans()) }}
                                    </time>
                                </p>
                            @endif
                            @if ($isSuperAdmin)
                                <x-filament::link
                                    :href="\App\Filament\Resources\ConversationChannels\ConversationChannelResource::getUrl('edit', ['record' => $conversation->channel])"
                                    icon="heroicon-o-cog-6-tooth"
                                >
                                    {{ __('Channel settings') }}
                                </x-filament::link>
                            @endif
                        </div>
                    @endif
                </div>
            @endif
        </x-filament::modal>
    </div>
</x-filament-panels::page>
