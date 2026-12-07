{{--
    Atlas pulse band for Supplier imports. The big figure follows the status
    picked in the legend, and picking another status moves the highlight and
    filters the table below; the review queue stays a shortcut to the pending
    captures. Reuses the dashboard's .zz-atlas-* surface.
--}}
@php
    use App\Models\SupplierImport;
    use App\Support\BanglaDigits;

    $number = fn (int $value): string => BanglaDigits::numberFormat($value);
    $active = in_array($active, ['pending', 'imported', 'discarded'], true) ? $active : 'all';

    $segments = [
        'pending' => ['label' => __('Waiting'), 'tone' => 'pending', 'count' => (int) ($counts['pending'] ?? 0)],
        'imported' => ['label' => __('Imported'), 'tone' => 'imported', 'count' => (int) ($counts['imported'] ?? 0)],
        'discarded' => ['label' => __('Discarded'), 'tone' => 'discarded', 'count' => (int) ($counts['discarded'] ?? 0)],
    ];

    $big = $active === 'all' ? (int) ($counts['all'] ?? 0) : (int) ($counts[$active] ?? 0);

    $siteLine = (int) $sites === 1
        ? __('from :count site', ['count' => $number((int) $sites)])
        : __('from :count sites', ['count' => $number((int) $sites)]);

    $caption = match ($active) {
        'pending' => e(__('waiting for review')),
        'imported' => e(__('imported to products')),
        'discarded' => e(__('Discarded')),
        default => e(__('captures')).'<br>'.e($siteLine),
    };
@endphp

<section class="zz-atlas-hero zz-si-hero" aria-labelledby="zz-si-pulse">
    <div class="zz-atlas-pulse">
        <div class="zz-atlas-hero-top">
            <span class="zz-atlas-eyebrow"><i></i>{{ __('Purchasing · Captures') }}</span>
            <h2 id="zz-si-pulse" class="sr-only">{{ __('Supplier import summary') }}</h2>
            <x-info-tip :text="__('Click a status to filter the captures.')" />
        </div>

        <div class="zz-atlas-figure">
            <button
                type="button"
                class="zz-atlas-total"
                wire:click="selectStatus(null)"
                title="{{ __('Show all captures') }}"
                aria-label="{{ __('Show all captures') }}: {{ $number((int) $counts['all']) }}"
            >
                <b>{{ $number($big) }}</b>
                <span>{!! $caption !!}</span>
            </button>
        </div>

        <div class="zz-atlas-pipe" aria-hidden="true">
            @foreach ($segments as $key => $segment)
                @continue($segment['count'] === 0)
                <i
                    class="is-{{ $segment['tone'] }} {{ $active === 'all' || $active === $key ? '' : 'is-dim' }}"
                    style="width: {{ round(($segment['count'] / max(1, (int) $counts['all'])) * 100, 3) }}%"
                ></i>
            @endforeach
        </div>

        <div class="zz-atlas-legend" role="group" aria-label="{{ __('Captures by status') }}">
            <button
                type="button"
                class="zz-atlas-leg is-all {{ $active === 'all' ? 'is-active' : '' }}"
                wire:click="selectStatus(null)"
                aria-pressed="{{ $active === 'all' ? 'true' : 'false' }}"
            >
                <i></i>
                <span>{{ __('All captures') }}</span>
                <b>{{ $number((int) $counts['all']) }}</b>
            </button>

            @foreach ($segments as $key => $segment)
                <button
                    type="button"
                    class="zz-atlas-leg is-{{ $segment['tone'] }} {{ $active === $key ? 'is-active' : '' }}"
                    wire:click="selectStatus('{{ $key }}')"
                    aria-pressed="{{ $active === $key ? 'true' : 'false' }}"
                >
                    <i></i>
                    <span>{{ $segment['label'] }}</span>
                    <b>{{ $number($segment['count']) }}</b>
                </button>
            @endforeach
        </div>
    </div>

    <div class="zz-atlas-money zz-si-queue">
        <span class="zz-atlas-money-eyebrow">{{ __('Review queue') }}</span>
        <b class="zz-atlas-money-amount">{{ $number((int) $counts['pending']) }}</b>
        <span class="zz-atlas-money-note">{{ __('captures waiting for review') }}</span>
        <div class="zz-atlas-money-foot">
            <div>
                <span>{{ __('Latest capture') }}</span>
                <b>{{ $latest?->localFormat('d M Y') ?? '—' }}</b>
            </div>
            @if ((int) $counts['pending'] > 0)
                <button type="button" class="zz-atlas-money-cta" wire:click="selectStatus('pending')">
                    {{ __('Review') }} <span aria-hidden="true">→</span>
                </button>
            @endif
        </div>
    </div>
</section>
