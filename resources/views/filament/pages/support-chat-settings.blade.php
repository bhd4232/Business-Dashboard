<x-filament-panels::page>
    @if (! $this->company())
        <x-filament::empty-state
            heading="{{ __('Select a company first') }}"
            description="{{ __('Choose a company first: support chat settings belong to one company.') }}"
            icon="heroicon-o-building-office-2"
        />
    @else
    @php($surfaces = $this->surfaces())

    <div class="zz-support-tabs" role="tablist" aria-label="{{ __('Support surfaces') }}">
        @foreach ($surfaces as $key => $label)
            <x-filament::button size="sm" :color="$tab === $key ? 'primary' : 'gray'" :outlined="$tab !== $key" wire:click="$set('tab', '{{ $key }}')">
                {{ $label }}
            </x-filament::button>
        @endforeach
    </div>

    <div class="zz-support">
        @foreach ($surfaces as $key => $label)
            @continue($tab !== $key)
            @php($manage = $this->canManage($key))
            <x-filament::section
                class="zz-support-settings-card"
                icon="heroicon-o-lifebuoy"
                :heading="\App\Support\InfoTip::heading(__('Support chat: :surface', ['surface' => $label]), __('The bot answers only from this place’s own guide and saved answers. Its chats and numbers are never shared with another dashboard.'))"
                compact
            >
                <label class="zz-support-check">
                    <input type="checkbox" wire:model="data.{{ $key }}.enabled" @disabled(! $manage)>
                    <span>{{ __('Show the support chat button here') }}</span>
                </label>

                <div class="zz-support-fields">
                    <div class="zz-support-field">
                        <div class="zz-support-label">
                            <label>{{ __('Phone number to give when someone asks for a person') }}</label>
                            <x-info-tip :text="__('Left empty, the company hotline and WhatsApp from Company Settings are used.')" />
                        </div>
                        <x-filament::input.wrapper>
                            <x-filament::input type="text" wire:model="data.{{ $key }}.phone" :disabled="! $manage" placeholder="{{ __('01XXXXXXXXX') }}" />
                        </x-filament::input.wrapper>
                    </div>
                    <div class="zz-support-field">
                        <div class="zz-support-label">
                            <label>{{ __('WhatsApp number to give') }}</label>
                            <x-info-tip :text="__('Left empty, the company hotline and WhatsApp from Company Settings are used.')" />
                        </div>
                        <x-filament::input.wrapper>
                            <x-filament::input type="text" wire:model="data.{{ $key }}.whatsapp" :disabled="! $manage" placeholder="{{ __('01XXXXXXXXX') }}" />
                        </x-filament::input.wrapper>
                    </div>
                    <div class="zz-support-field">
                        <label>{{ __('Opening hours shown with the number') }}</label>
                        <x-filament::input.wrapper>
                            <x-filament::input type="text" wire:model="data.{{ $key }}.hours" :disabled="! $manage" />
                        </x-filament::input.wrapper>
                    </div>
                    <div class="zz-support-field">
                        <label>{{ __('First message') }}</label>
                        <x-filament::input.wrapper>
                            <x-filament::input type="text" wire:model="data.{{ $key }}.greeting" :disabled="! $manage" />
                        </x-filament::input.wrapper>
                    </div>
                </div>

                <div class="zz-support-checks">
                    <label class="zz-support-check">
                        <input type="checkbox" wire:model="data.{{ $key }}.ai_enabled" @disabled(! $manage)>
                        <span>{{ __('Let the company AI answer (only while the AI is on and live; otherwise saved answers and the guide)') }}</span>
                    </label>
                    <label class="zz-support-check">
                        <input type="checkbox" wire:model="data.{{ $key }}.alert_staff" @disabled(! $manage)>
                        <span>{{ __('Alert staff when someone asks for a person') }}</span>
                    </label>
                </div>

                <div class="zz-support-answers">
                    <div class="zz-support-answers-head">
                        <strong>{{ __('Saved answers for this place') }}</strong>
                        <x-info-tip :text="__('When a message contains one of the keywords (comma separated), this answer is sent as it is.')" />
                    </div>
                    <div class="zz-support-answer-list">
                        @foreach ($data[$key]['answers'] as $index => $row)
                            <div class="zz-support-answer" wire:key="answer-{{ $key }}-{{ $index }}">
                                <x-filament::input.wrapper>
                                    <x-filament::input type="text" wire:model="data.{{ $key }}.answers.{{ $index }}.keywords" :disabled="! $manage" :placeholder="__('Keywords')" />
                                </x-filament::input.wrapper>
                                <x-filament::input.wrapper>
                                    <x-filament::input type="text" wire:model="data.{{ $key }}.answers.{{ $index }}.answer" :disabled="! $manage" :placeholder="__('Answer')" />
                                </x-filament::input.wrapper>
                            </div>
                        @endforeach
                    </div>
                </div>

                @if ($manage)
                    <x-slot name="footer">
                        <div class="zz-support-save">
                            <x-filament::button wire:click="save('{{ $key }}')">{{ __('Save') }}</x-filament::button>
                        </div>
                    </x-slot>
                @endif
            </x-filament::section>
        @endforeach

        <x-filament::section
            class="zz-support-recent-card"
            icon="heroicon-o-chat-bubble-left-right"
            :heading="\App\Support\InfoTip::heading(__('Recent chats'), __('Only the places you are allowed to see are listed.'))"
            compact
        >
            <label class="zz-support-check zz-support-filter">
                <input type="checkbox" wire:model.live="onlyPerson">
                <span>{{ __('Only chats that asked for a person') }}</span>
            </label>

            <div class="zz-support-threads">
                @forelse ($this->threads() as $thread)
                    <article class="zz-support-thread" wire:key="support-thread-{{ $thread->id }}">
                        <button type="button" class="zz-support-thread-head" wire:click="toggleThread({{ $thread->id }})" aria-expanded="{{ $openThread === $thread->id ? 'true' : 'false' }}">
                            <span class="zz-support-thread-surface">{{ $surfaces[$thread->surface] ?? $thread->surface }}</span>
                            <span class="zz-support-thread-name">{{ $thread->contact_name ?: __('Visitor') }}</span>
                            @if ($thread->asked_person_at)
                                <x-filament::badge color="warning" size="sm">{{ __('Asked for a person') }}</x-filament::badge>
                            @endif
                            <time>{{ $thread->last_message_at?->diffForHumans() }}</time>
                        </button>
                        @if ($openThread === $thread->id)
                            <div class="zz-support-messages">
                                @foreach ($this->messagesOf($thread->id) as $message)
                                    <div @class(['zz-support-message', 'is-user' => $message->role === 'user'])>{{ $message->body }}</div>
                                @endforeach
                            </div>
                        @endif
                    </article>
                @empty
                    <x-filament::empty-state compact icon="heroicon-o-chat-bubble-left-right" :heading="__('No chats yet.')" />
                @endforelse
            </div>
        </x-filament::section>
    </div>
    @endif
</x-filament-panels::page>
