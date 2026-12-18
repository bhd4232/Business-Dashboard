{{--
    Market Hub cart / checkout / success / track page head: breadcrumb, title, optional lead line and the
    "Cart -> Checkout -> Done" step row.

    Variables:
      $crumbs   list of ['label' => string, 'url' => ?string]; the last one is the current page.
      $title    string, the page's <h1>.
      $lead     ?string, optional line under the title.
      $step     ?int, optional: 1 = cart, 2 = checkout, 3 = done. Null hides the step row.
--}}
@php
    $currentStep = $step ?? null;
    $stepLabels = [1 => __('Cart'), 2 => __('Checkout'), 3 => __('Done')];
@endphp

<nav class="mh-co-crumbs" aria-label="{{ __('Breadcrumb') }}">
    <ol>
        @foreach ($crumbs as $crumb)
            <li>
                @if (! $loop->last && filled($crumb['url'] ?? null))
                    <a href="{{ $crumb['url'] }}">{{ $crumb['label'] }}</a>
                @else
                    <span aria-current="page">{{ $crumb['label'] }}</span>
                @endif
            </li>
        @endforeach
    </ol>
</nav>

<div class="mh-co-head">
    <div class="min-w-0">
        <h1 class="mh-co-title">{{ $title }}</h1>
        @if (filled($lead ?? null))
            <p class="mh-co-lead">{{ $lead }}</p>
        @endif
    </div>

    @if ($currentStep)
        <ol class="mh-co-steps" aria-label="{{ __('Order steps') }}" data-mh-co-steps>
            @foreach ($stepLabels as $number => $label)
                @php $state = $number < $currentStep || $currentStep === 3 ? 'is-done' : ($number === $currentStep ? 'is-current' : ''); @endphp
                <li class="{{ $state }}" @if ($number === $currentStep) aria-current="step" @endif>
                    <span class="mh-co-steps-dot" aria-hidden="true">
                        @if ($state === 'is-done')
                            <svg class="h-3.5 w-3.5" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><path stroke-linecap="round" stroke-linejoin="round" d="m4.5 12.75 6 6 9-13.5"/></svg>
                        @else
                            {{ $number }}
                        @endif
                    </span>
                    <span class="{{ $number === $currentStep ? '' : 'hidden sm:inline' }}">{{ $label }}</span>
                </li>
            @endforeach
        </ol>
    @endif
</div>
