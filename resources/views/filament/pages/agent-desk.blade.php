<x-filament-panels::page class="zz-agent-page">
    @php
        $canEdit = $this->canEdit();
        $labels = $this->blockLabels();
    @endphp

    @if (! $this->company())
        <x-filament::empty-state
            heading="{{ __('Select a company first') }}"
            description="{{ __('Choose a company first: the sales agent belongs to one company.') }}"
            icon="heroicon-o-building-office-2"
        />
    @else
    <div class="zz-agent-desk">
        <div @class(['zz-agent-grid', 'is-readonly' => ! $canEdit])>
            <div class="zz-agent-column">
                <x-filament::section
                    class="zz-agent-card"
                    icon="heroicon-o-sparkles"
                    :heading="\App\Support\InfoTip::heading(__('Instructions for the sales agent'), __('Write how the AI should talk and when to hand a chat to the team. Try the text in the test chat below, then publish it.'))"
                    compact
                >
                    <div class="zz-agent-fields">
                        @foreach ($labels as $key => $block)
                            <div @class(['zz-agent-field', 'is-wide' => $key === 'guidelines']) wire:key="agent-block-{{ $key }}">
                                <div class="zz-agent-label">
                                    <label for="agent-block-{{ $key }}">{{ $block['label'] }}</label>
                                    <x-info-tip :text="$block['hint']" />
                                </div>
                                <x-filament::input.wrapper :valid="! $errors->has('blocks.'.$key)">
                                    <textarea
                                        id="agent-block-{{ $key }}"
                                        wire:model="blocks.{{ $key }}"
                                        rows="{{ $block['rows'] }}"
                                        maxlength="{{ $block['max'] }}"
                                        @disabled(! $canEdit)
                                        class="zz-agent-textarea block w-full resize-y border-none bg-transparent px-3 py-2 text-sm outline-none focus:ring-0 dark:text-white"
                                    ></textarea>
                                </x-filament::input.wrapper>
                                @error('blocks.'.$key)
                                    <p class="mt-1 text-xs text-danger-600">{{ $message }}</p>
                                @enderror
                            </div>
                        @endforeach
                    </div>

                    <x-slot name="footer">
                        @if ($canEdit)
                            <div class="zz-agent-footer">
                                <x-filament::button wire:click="saveDraft" color="gray" icon="heroicon-m-check">
                                    {{ __('Save draft') }}
                                </x-filament::button>
                                @if ($hasDraft)
                                    <x-filament::button wire:click="discardDraft" wire:confirm="{{ __('Discard the draft and go back to the live text?') }}" color="danger" outlined>
                                        {{ __('Discard draft') }}
                                    </x-filament::button>
                                    {{-- info-tip:keep (state of the draft) --}}
                                    <span class="zz-agent-draft-state">{{ __('A draft is saved. It is not live until you publish.') }}</span>
                                @endif
                            </div>
                        @else
                            {{-- info-tip:keep (permission notice) --}}
                            <p class="zz-agent-permission">{{ __('Only people who can manage settings can change these instructions.') }}</p>
                        @endif
                    </x-slot>
                </x-filament::section>
            </div>

            @if ($canEdit)
                <aside class="zz-agent-column">
                    <x-filament::section
                        class="zz-agent-card zz-agent-test-chat"
                        icon="heroicon-o-chat-bubble-left-right"
                        :heading="\App\Support\InfoTip::heading(__('Test chat'), __('Write as a customer. Prices, stock and FAQ answers are read from your real catalog, but nothing is sent to anyone and no order, link or lead is created. Each test uses the AI provider you set on Integrations.'))"
                        compact
                    >
                        <div @class(['zz-agent-transcript', 'is-empty' => $transcript === []])>
                            @forelse ($transcript as $entry)
                                <div wire:key="test-entry-{{ $loop->index }}" @class([
                                    'zz-agent-entry',
                                    'is-customer' => $entry['kind'] === 'customer',
                                    'is-ai' => $entry['kind'] === 'ai',
                                    'is-warning' => in_array($entry['kind'], ['handover', 'note'], true),
                                ])>
                                    @if ($entry['kind'] === 'customer')
                                        <p class="zz-agent-entry-label">{{ __('Customer') }}</p>
                                        <p class="whitespace-pre-line">{{ $entry['text'] }}</p>
                                    @elseif ($entry['kind'] === 'ai')
                                        <p class="zz-agent-entry-label">{{ __('AI reply') }}@if (! empty($entry['source'])) — {{ $this->sourceLabel($entry['source']) }}@endif</p>
                                        <p class="whitespace-pre-line">{{ $entry['text'] }}</p>
                                    @elseif ($entry['kind'] === 'handover')
                                        <p class="zz-agent-entry-label is-warning">{{ __('The AI would hand this chat to the team') }}@if (! empty($entry['code'])) — {{ $this->handoverLabel($entry['code']) }}@endif</p>
                                        <p>{{ $entry['text'] }}@if (! empty($entry['source'])) <span class="text-xs text-gray-500 dark:text-gray-400">({{ $this->sourceLabel($entry['source']) }})</span>@endif</p>
                                    @else
                                        <p>{{ $entry['text'] }}</p>
                                    @endif

                                    @if (! empty($entry['tools']))
                                        <details class="zz-agent-tools">
                                            <summary>{{ __('What the AI looked up') }}</summary>
                                            <ul>
                                                @foreach ($entry['tools'] as $tool)
                                                    <li><span class="font-medium">{{ $tool['tool'] }}</span> {{ $tool['input'] }} → {{ $tool['summary'] }}</li>
                                                @endforeach
                                            </ul>
                                        </details>
                                    @endif
                                    @if (! empty($entry['tokens']))
                                        <p class="zz-agent-usage">
                                            {{ __(':count tokens', ['count' => \App\Support\BanglaDigits::numberFormat($entry['tokens'])]) }}@if (! empty($entry['cost'])) · ${{ \App\Support\BanglaDigits::numberFormat($entry['cost'], 4) }}@endif
                                        </p>
                                    @endif
                                </div>
                            @empty
                                <x-filament::empty-state
                                    compact
                                    icon="heroicon-o-chat-bubble-left-ellipsis"
                                    :heading="__('No test messages yet.')"
                                />
                            @endforelse
                        </div>

                        <form wire:submit.prevent="sendTest" class="zz-agent-test-form">
                            <x-filament::input.wrapper>
                                <x-filament::input type="text" wire:model="testMessage" maxlength="2000" placeholder="{{ __('Write as a customer, for example: What is the price of this lamp?') }}" />
                            </x-filament::input.wrapper>
                            <div class="zz-agent-test-controls">
                                <x-filament::button type="submit" icon="heroicon-m-paper-airplane" wire:loading.attr="disabled" wire:target="sendTest">
                                    <span wire:loading.remove wire:target="sendTest">{{ __('Send test message') }}</span>
                                    <span wire:loading wire:target="sendTest">{{ __('The AI is working…') }}</span>
                                </x-filament::button>
                                @if ($transcript !== [])
                                    <x-filament::button type="button" color="gray" wire:click="clearTest">{{ __('Clear test chat') }}</x-filament::button>
                                @endif
                                <label class="zz-agent-checkbox">
                                    <input type="checkbox" wire:model="useEditorText" class="rounded border-gray-300 text-primary-600 dark:border-white/20">
                                    {{ __('Use the text above, even if it is not published yet') }}
                                </label>
                            </div>
                        </form>
                    </x-filament::section>
                </aside>
            @endif
        </div>

        <x-filament::section
            class="zz-agent-card zz-agent-versions"
            icon="heroicon-o-clock"
            :heading="\App\Support\InfoTip::heading(__('Versions'), __('Every change to these instructions, including changes saved on Integrations. Make an earlier version live again at any time.'))"
            compact
        >
            @php($versions = $this->versions())
            <div class="zz-agent-version-list">
                @foreach ($versions as $version)
                    <div wire:key="version-{{ $version->id }}" class="zz-agent-version">
                        <div class="zz-agent-version-main">
                            <p class="zz-agent-version-title">
                                {{ __('Version :number', ['number' => $version->id]) }}
                                @if ($version->status === 'published')
                                    <x-filament::badge color="success" size="sm" class="ms-1 inline-flex">{{ __('Live') }}</x-filament::badge>
                                @endif
                            </p>
                            <p class="zz-agent-version-meta">
                                {{ $version->published_at?->localFormat('d M Y, H:i') }}
                                · {{ __(\App\Support\Lang::map(\App\Models\AiInstructionVersion::SOURCES)[$version->source] ?? $version->source) }}
                                @if ($version->publisher) · {{ $version->publisher->name }} @endif
                                @if ($version->change_note) · {{ $version->change_note }} @endif
                            </p>
                        </div>
                        @if ($canEdit)
                            <div class="zz-agent-version-actions">
                                <x-filament::button size="xs" color="gray" wire:click="loadVersion({{ $version->id }})">{{ __('Open in editor') }}</x-filament::button>
                                @if ($version->status !== 'published')
                                    <x-filament::button size="xs" color="warning" outlined icon="heroicon-m-arrow-path" wire:click="restoreVersion({{ $version->id }})" wire:confirm="{{ __('Make this version live again?') }}">{{ __('Make live again') }}</x-filament::button>
                                @endif
                            </div>
                        @endif
                    </div>
                @endforeach
            </div>
        </x-filament::section>
    </div>
    @endif
</x-filament-panels::page>
