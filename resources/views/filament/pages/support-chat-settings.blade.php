<x-filament-panels::page>
    @php($surfaces = $this->surfaces())

    <div style="display:flex; gap:.4rem; flex-wrap:wrap;">
        @foreach ($surfaces as $key => $label)
            <x-filament::button size="sm" :color="$tab === $key ? 'primary' : 'gray'" wire:click="$set('tab', '{{ $key }}')">
                {{ $label }}
            </x-filament::button>
        @endforeach
    </div>

    @foreach ($surfaces as $key => $label)
        @continue($tab !== $key)
        @php($manage = $this->canManage($key))
        <x-filament::section :heading="\App\Support\InfoTip::heading(__('Support chat: :surface', ['surface' => $label]), __('The bot answers only from this place’s own guide and saved answers. Its chats and numbers are never shared with another dashboard.'))">
            <div style="display:grid; gap:1rem; max-width:760px;">
                <label style="display:flex; align-items:center; gap:.6rem; font-weight:600;">
                    <input type="checkbox" wire:model="data.{{ $key }}.enabled" @disabled(! $manage) style="width:1.1rem; height:1.1rem;">
                    {{ __('Show the support chat button here') }}
                </label>

                <div style="display:grid; grid-template-columns:repeat(auto-fit,minmax(220px,1fr)); gap:1rem;">
                    <div>
                        <label style="font-size:.8rem; font-weight:600;">{{ __('Phone number to give when someone asks for a person') }}</label>
                        <x-filament::input.wrapper>
                            <x-filament::input type="text" wire:model="data.{{ $key }}.phone" :disabled="! $manage" placeholder="{{ __('01XXXXXXXXX') }}" />
                        </x-filament::input.wrapper>
                    </div>
                    <div>
                        <label style="font-size:.8rem; font-weight:600;">{{ __('WhatsApp number to give') }}</label>
                        <x-filament::input.wrapper>
                            <x-filament::input type="text" wire:model="data.{{ $key }}.whatsapp" :disabled="! $manage" placeholder="{{ __('01XXXXXXXXX') }}" />
                        </x-filament::input.wrapper>
                    </div>
                </div>
                <p style="font-size:.75rem; color:rgb(113 113 122); margin-top:-.5rem;">{{ __('Left empty, the company hotline and WhatsApp from Company Settings are used.') }}</p>

                <div style="display:grid; grid-template-columns:repeat(auto-fit,minmax(220px,1fr)); gap:1rem;">
                    <div>
                        <label style="font-size:.8rem; font-weight:600;">{{ __('Opening hours shown with the number') }}</label>
                        <x-filament::input.wrapper>
                            <x-filament::input type="text" wire:model="data.{{ $key }}.hours" :disabled="! $manage" />
                        </x-filament::input.wrapper>
                    </div>
                    <div>
                        <label style="font-size:.8rem; font-weight:600;">{{ __('First message') }}</label>
                        <x-filament::input.wrapper>
                            <x-filament::input type="text" wire:model="data.{{ $key }}.greeting" :disabled="! $manage" />
                        </x-filament::input.wrapper>
                    </div>
                </div>

                <label style="display:flex; align-items:center; gap:.6rem;">
                    <input type="checkbox" wire:model="data.{{ $key }}.ai_enabled" @disabled(! $manage) style="width:1.1rem; height:1.1rem;">
                    {{ __('Let the company AI answer (only while the AI is on and live; otherwise saved answers and the guide)') }}
                </label>
                <label style="display:flex; align-items:center; gap:.6rem;">
                    <input type="checkbox" wire:model="data.{{ $key }}.alert_staff" @disabled(! $manage) style="width:1.1rem; height:1.1rem;">
                    {{ __('Alert staff when someone asks for a person') }}
                </label>

                <div>
                    <strong style="font-size:.85rem;">{{ __('Saved answers for this place') }}</strong>
                    <p style="font-size:.75rem; color:rgb(113 113 122);">{{ __('When a message contains one of the keywords (comma separated), this answer is sent as it is.') }}</p>
                    @foreach ($data[$key]['answers'] as $index => $row)
                        <div style="display:grid; grid-template-columns:1fr 2fr; gap:.5rem; margin-top:.5rem;">
                            <x-filament::input.wrapper>
                                <x-filament::input type="text" wire:model="data.{{ $key }}.answers.{{ $index }}.keywords" :disabled="! $manage" :placeholder="__('Keywords')" />
                            </x-filament::input.wrapper>
                            <x-filament::input.wrapper>
                                <x-filament::input type="text" wire:model="data.{{ $key }}.answers.{{ $index }}.answer" :disabled="! $manage" :placeholder="__('Answer')" />
                            </x-filament::input.wrapper>
                        </div>
                    @endforeach
                </div>

                @if ($manage)
                    <div>
                        <x-filament::button wire:click="save('{{ $key }}')">{{ __('Save') }}</x-filament::button>
                    </div>
                @endif
            </div>
        </x-filament::section>
    @endforeach

    <x-filament::section :heading="\App\Support\InfoTip::heading(__('Recent chats'), __('Only the places you are allowed to see are listed.'))">
        <label style="display:flex; align-items:center; gap:.5rem; margin-bottom:.75rem;">
            <input type="checkbox" wire:model.live="onlyPerson" style="width:1.1rem; height:1.1rem;">
            {{ __('Only chats that asked for a person') }}
        </label>
        @forelse ($this->threads() as $thread)
            <div style="border-top:1px solid rgb(228 228 231); padding:.6rem 0;">
                <button type="button" wire:click="toggleThread({{ $thread->id }})" style="display:flex; gap:.75rem; flex-wrap:wrap; width:100%; text-align:left; align-items:center;">
                    <strong>{{ $surfaces[$thread->surface] ?? $thread->surface }}</strong>
                    <span>{{ $thread->contact_name ?: __('Visitor') }}</span>
                    @if ($thread->asked_person_at)
                        <x-filament::badge color="warning">{{ __('Asked for a person') }}</x-filament::badge>
                    @endif
                    <span style="margin-left:auto; font-size:.75rem; color:rgb(113 113 122);">{{ $thread->last_message_at?->diffForHumans() }}</span>
                </button>
                @if ($openThread === $thread->id)
                    <div style="margin-top:.5rem; display:grid; gap:.35rem; max-width:700px;">
                        @foreach ($this->messagesOf($thread->id) as $message)
                            <div style="padding:.4rem .7rem; border-radius:.6rem; white-space:pre-wrap; background:{{ $message->role === 'user' ? 'rgb(219 234 254)' : 'rgb(244 244 245)' }}; color:rgb(24 24 27);">{{ $message->body }}</div>
                        @endforeach
                    </div>
                @endif
            </div>
        @empty
            <p style="font-size:.85rem; color:rgb(113 113 122);">{{ __('No chats yet.') }}</p>
        @endforelse
    </x-filament::section>
</x-filament-panels::page>
