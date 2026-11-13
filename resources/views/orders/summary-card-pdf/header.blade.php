@php
    // Letter-spacing is only for Latin capitals: spacing Bangla letters apart breaks its joined shapes.
    $spaced = fn (string $text, float $spacing): string => preg_match('/^[\x20-\x7E]+$/', $text) === 1 ? 'letter-spacing:'.$spacing.'pt;' : '';
    $contact = array_slice((array) ($card['contact'] ?? []), 0, 3);
    $address = trim((string) ($card['address'] ?? ''));
    $title = mb_strtoupper((string) $card['title']);
@endphp
{{-- Header: logo (or the company name) left, contact details right. --}}
<table width="100%">
    <tr>
        <td style="padding: 22pt 0 7pt 28pt; vertical-align: middle;">
            @if ($logo)
                <img src="{{ $logo['src'] }}" width="{{ $logo['w'] }}" height="{{ $logo['h'] }}">
            @else
                <span style="font-size: 23pt; font-weight: bold; color: #0f2a43;">{{ $card['company'] }}</span>
            @endif
        </td>
        <td style="padding: 22pt 28pt 7pt 0; text-align: right; vertical-align: middle; width: 215pt;">
            @foreach ($contact as $line)
                <div class="muted" style="font-size: 12.5pt; line-height: 15pt;">{{ $line }}</div>
            @endforeach
            @if ($address !== '')
                <div class="muted" style="font-size: 11.5pt; line-height: 14pt;">{{ $address }}</div>
            @endif
        </td>
    </tr>
</table>
{{-- Title band with the invoice number. --}}
<table width="100%" style="background-color: #0f2a43; border-bottom: 3pt solid #ff6a00;">
    <tr>
        <td style="padding: 0 0 0 28pt; height: 38pt; vertical-align: middle; color: #ffffff; font-size: 14pt; font-weight: bold; {{ $spaced($title, 1.5) }}">{{ $title }}</td>
        <td style="padding: 0 28pt 0 0; height: 38pt; vertical-align: middle; text-align: right; color: #ffffff; font-size: 14pt; font-weight: bold;">{{ $card['labels']['invoice'] }}&nbsp; {{ $card['invoice'] }}</td>
    </tr>
</table>
