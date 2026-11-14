@php
    $spaced = fn (string $text, float $spacing): string => preg_match('/^[\x20-\x7E]+$/', $text) === 1 ? 'letter-spacing:'.$spacing.'pt;' : '';
    $payment = match ($card['payment']['key'] ?? '') {
        'paid' => ['#dcfce7', '#15803d'],
        'partial' => ['#fef3c7', '#b45309'],
        'unpaid' => ['#fee2e2', '#b91c1c'],
        default => ['#e2e8f0', '#0f172a'],
    };
    $orderTitle = mb_strtoupper((string) $card['labels']['order_details']);
    $customerTitle = mb_strtoupper((string) $card['labels']['customer_details']);
@endphp
{{-- Order details and customer details, side by side and the same height (their rounded boxes are drawn behind). --}}
<table width="540pt" style="table-layout: fixed;">
    <tr>
        <td style="width: 28pt;"></td>
        <td style="width: {{ $columnPt }}pt; padding: 12pt {{ $paddingPt / 2 }}pt 5pt {{ $paddingPt / 2 }}pt;">
            <table>
                <tr>
                    <td style="width: 3pt; height: 13pt; background-color: #ff6a00;"></td>
                    <td style="width: 8pt;"></td>
                    <td class="card-title" style="{{ $spaced($orderTitle, 1) }}">{{ $orderTitle }}</td>
                </tr>
            </table>
            <div style="height: 10pt; line-height: 10pt; font-size: 3pt;">&nbsp;</div>
            @foreach ($card['order_rows'] as $row)
                @if ($row['key'] === 'track_button')
                    {{-- The button is drawn behind; its words are the link (the service widens it to the whole button). --}}
                    <table width="100%" style="margin-bottom: 7pt;">
                        <tr>
                            <td style="height: {{ $buttonPt }}pt; vertical-align: middle; text-align: center;"><a href="{{ $trackHref }}" style="color: #ffffff; text-decoration: none; font-weight: bold; font-size: 14pt;">{{ $row['label'] }}</a></td>
                        </tr>
                    </table>
                @else
                    <table width="100%" style="margin-bottom: 7pt;">
                        <tr>
                            <td class="label" style="width: 78pt; padding-top: 2pt;">{{ $row['label'] }}</td>
                            <td style="font-size: 13.5pt;">{{ $row['value'] }}</td>
                        </tr>
                    </table>
                @endif
            @endforeach
            <table width="100%" style="margin-bottom: 7pt;">
                <tr>
                    <td class="label" style="width: 78pt; padding-top: 4pt;">{{ $card['labels']['payment'] }}</td>
                    <td>
                        <table>
                            <tr>
                                <td style="background-color: {{ $payment[0] }}; color: {{ $payment[1] }}; font-size: 11pt; font-weight: bold; padding: 3pt 11pt 1pt 11pt; height: 21pt; vertical-align: middle;">{{ $card['payment']['label'] }}</td>
                            </tr>
                        </table>
                    </td>
                </tr>
            </table>
        </td>
        <td style="width: 14pt;"></td>
        <td style="width: {{ $columnPt }}pt; padding: 12pt {{ $paddingPt / 2 }}pt 5pt {{ $paddingPt / 2 }}pt;">
            <table>
                <tr>
                    <td style="width: 3pt; height: 13pt; background-color: #ff6a00;"></td>
                    <td style="width: 8pt;"></td>
                    <td class="card-title" style="{{ $spaced($customerTitle, 1) }}">{{ $customerTitle }}</td>
                </tr>
            </table>
            <div style="height: 10pt; line-height: 10pt; font-size: 3pt;">&nbsp;</div>
            @foreach ($card['customer_rows'] as $row)
                @if ($row['key'] === 'address')
                    <div class="label">{{ $row['label'] }}</div>
                    <div style="font-size: 13.5pt; margin-bottom: 7pt;">{{ $row['value'] }}</div>
                @else
                    <table width="100%" style="margin-bottom: 7pt;">
                        <tr>
                            <td class="label" style="width: 78pt; padding-top: 2pt;">{{ $row['label'] }}</td>
                            <td style="font-size: {{ $row['key'] === 'customer' ? '15' : '13.5' }}pt; {{ $row['key'] === 'customer' ? 'font-weight: bold;' : '' }}">{{ $row['value'] }}</td>
                        </tr>
                    </table>
                @endif
            @endforeach
        </td>
        <td style="width: 28pt;"></td>
    </tr>
</table>
