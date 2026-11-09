{{-- A rounded mark for a payout method (bKash, Nagad, Rocket, bank), in the boards' brand colours. --}}
@php
    $marks = [
        'bkash' => [__('bK'), '#e2136e'],
        'nagad' => [__('Ng'), '#f6921e'],
        'rocket' => [__('Rk'), '#7c3aed'],
        'bank' => [__('Bk'), '#1f7a3c'],
    ];
    [$text, $tone] = $marks[$method] ?? [\Illuminate\Support\Str::of((string) $method)->substr(0, 2)->title(), '#6b7280'];
@endphp
<span class="rp-method-mark" style="background-color: {{ $tone }}" aria-hidden="true">{{ $text }}</span>
