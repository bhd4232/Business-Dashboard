<x-filament-panels::page class="zz-setup-page">
    @php
        $steps = $this->steps();
        $done = collect($steps)->where('done', true)->count();
        $total = count($steps);
        $percent = $total > 0 ? (int) round($done / $total * 100) : 0;
    @endphp

    <div class="zz-setup">
        <x-filament::section
            class="zz-setup-progress-card"
            icon="heroicon-o-clipboard-document-check"
            :heading="__('Setup progress')"
            compact
        >
            <div class="zz-setup-progress">
                <div>
                    <b>{{ __(':done of :total steps done', ['done' => \App\Support\BanglaDigits::number($done), 'total' => \App\Support\BanglaDigits::number($total)]) }}</b>
                </div>
                <strong>{{ \App\Support\BanglaDigits::number($percent) }}%</strong>
            </div>
            <div class="zz-setup-bar" role="progressbar" aria-valuenow="{{ $percent }}" aria-valuemin="0" aria-valuemax="100">
                <span style="width: {{ $percent }}%"></span>
            </div>
            @if ($total > 0 && $done === $total)
                {{-- info-tip:keep (status) --}}
                <p class="zz-setup-ready">{{ __('Everything is ready. The AI can talk to real customers.') }}</p>
            @endif
        </x-filament::section>

        <x-filament::section
            class="zz-setup-steps-card"
            icon="heroicon-o-list-bullet"
            :heading="__('Steps')"
            compact
        >
            <div class="zz-setup-steps">
                @foreach ($steps as $step)
                    <div @class(['zz-setup-step', 'is-done' => $step['done']]) wire:key="setup-step-{{ $step['key'] }}">
                        <span class="zz-setup-check" aria-hidden="true">
                            @if ($step['done'])
                                <x-filament::icon icon="heroicon-m-check-circle" class="h-6 w-6" />
                            @else
                                <x-filament::icon icon="heroicon-o-minus-circle" class="h-6 w-6" />
                            @endif
                        </span>

                        <div class="zz-setup-step-main">
                            <div class="zz-setup-step-title">
                                <b>{{ $step['title'] }}</b>
                                <x-info-tip :text="$step['hint']" />
                            </div>
                            @if ($step['detail'])
                                <p class="zz-setup-step-detail">{{ $step['detail'] }}</p>
                            @endif
                        </div>

                        @if ($step['url'])
                            <div class="zz-setup-step-action">
                                <x-filament::button tag="a" :href="$step['url']" size="sm" :color="$step['done'] ? 'gray' : 'primary'" :outlined="$step['done']">
                                    {{ $step['done'] ? __('Open action') : __('Set up') }}
                                </x-filament::button>
                            </div>
                        @endif
                    </div>
                @endforeach
            </div>
        </x-filament::section>
    </div>
</x-filament-panels::page>
