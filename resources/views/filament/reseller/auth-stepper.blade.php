{{-- Step indicator of the two-step password reset: $steps is a list of labels, $current the 1-based step now shown. --}}
<ol class="flex items-center gap-1.5" data-auth-stepper aria-label="{{ __('Steps') }}">
    @foreach ($steps as $index => $label)
        @php
            $number = $index + 1;
            $done = $number < $current;
            $on = $number === $current;
        @endphp
        <li @class([
            'flex items-center gap-2 text-xs font-semibold',
            'text-primary-700 dark:text-primary-300' => $on,
            'text-gray-500 dark:text-gray-400' => ! $on,
        ]) @if ($on) aria-current="step" @endif>
            <span @class([
                'flex h-6 w-6 items-center justify-center rounded-full text-xs',
                'bg-primary-500 text-white' => $on,
                'bg-success-600 text-white' => $done,
                'bg-gray-200 text-gray-700 dark:bg-white/10 dark:text-gray-200' => ! $on && ! $done,
            ])>{{ $done ? '✓' : $number }}</span>
            {{ $label }}
        </li>
        @unless ($loop->last)
            <li class="h-0.5 min-w-3 flex-1 rounded bg-gray-200 dark:bg-white/10" aria-hidden="true"></li>
        @endunless
    @endforeach
</ol>
