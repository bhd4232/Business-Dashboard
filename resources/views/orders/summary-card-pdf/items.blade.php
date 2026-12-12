@php
    $spaced = fn (string $text, float $spacing): string => preg_match('/^[\x20-\x7E]+$/', $text) === 1 ? 'letter-spacing:'.$spacing.'pt;' : '';
    $hasThumbs = (bool) array_filter($card['items'], fn (array $item): bool => filled($item['image'] ?? null));
    $head = fn (string $key): string => mb_strtoupper((string) $card['labels'][$key]);
@endphp
{{-- Items: a picture of every product when there are pictures. The navy header is drawn behind its row. --}}
<table width="540pt" style="table-layout: fixed;">
    <tr>
        <td style="width: 28pt;"></td>
        <td style="width: 484pt;">
            <table width="100%" style="table-layout: fixed;">
                <tr>
                    <td style="padding-left: 12pt; height: {{ $headPt }}pt; vertical-align: middle; color: #ffffff; font-weight: bold; font-size: 10.5pt; {{ $spaced($head('item'), 0.8) }}">{{ $head('item') }}</td>
                    <td style="width: 82pt; text-align: right; vertical-align: middle; color: #ffffff; font-weight: bold; font-size: 10.5pt; {{ $spaced($head('price'), 0.8) }}">{{ $head('price') }}</td>
                    <td style="width: 52pt; text-align: center; vertical-align: middle; color: #ffffff; font-weight: bold; font-size: 10.5pt; {{ $spaced($head('quantity'), 0.8) }}">{{ $head('quantity') }}</td>
                    <td style="width: 92pt; text-align: right; padding-right: 12pt; vertical-align: middle; color: #ffffff; font-weight: bold; font-size: 10.5pt; {{ $spaced($head('amount'), 0.8) }}">{{ $head('amount') }}</td>
                </tr>
                @foreach ($card['items'] as $i => $item)
                    @php($kind = $item['kind'] ?? 'item')
                    @php($rowStyle = ($i % 2 === 1 ? 'background-color: #f8fafc; ' : '').'border-bottom: 1pt solid #e2e8f0; padding-top: '.($kind === 'variation' ? '5' : '8').'pt; padding-bottom: '.($kind === 'variation' ? '5' : '8').'pt; vertical-align: middle;')
                    <tr>
                        <td style="{{ $rowStyle }} padding-left: {{ $kind === 'variation' ? ($hasThumbs ? 70 : 30) : 12 }}pt;">
                            @if ($hasThumbs && $kind !== 'variation')
                                <table>
                                    <tr>
                                        <td style="width: 58pt; vertical-align: middle;">
                                            @if (filled($item['image'] ?? null))
                                                <img src="{{ $item['image'] }}" width="48" height="48" style="border: 0.5pt solid #e2e8f0;">
                                            @endif
                                        </td>
                                        <td class="item-name" style="vertical-align: middle;">{{ $item['name'] }}</td>
                                    </tr>
                                </table>
                            @elseif ($kind === 'variation')
                                <span style="font-size: 13pt;">{{ $item['name'] }}</span>
                            @else
                                <span class="item-name">{{ $item['name'] }}</span>
                            @endif
                        </td>
                        @if ($kind === 'group')
                            <td colspan="3" style="{{ $rowStyle }}"></td>
                        @else
                            <td class="muted" style="{{ $rowStyle }} text-align: right; font-size: 13pt;">{{ $item['price'] }}</td>
                            <td style="{{ $rowStyle }} text-align: center; font-weight: bold; font-size: 14pt;">{{ $item['quantity'] }}</td>
                            <td style="{{ $rowStyle }} text-align: right; padding-right: 12pt; font-weight: bold; font-size: 14pt;">{{ $item['amount'] }}</td>
                        @endif
                    </tr>
                @endforeach
            </table>
        </td>
        <td style="width: 28pt;"></td>
    </tr>
</table>
