@php
    $spaced = fn (string $text, float $spacing): string => preg_match('/^[\x20-\x7E]+$/', $text) === 1 ? 'letter-spacing:'.$spacing.'pt;' : '';
    $noteTitle = mb_strtoupper((string) $card['labels']['note']);
    $lines = collect($card['totals'])->reject(fn (array $row): bool => $row['key'] === 'due')->values();
@endphp
{{-- Order note on the left (its rounded box is drawn behind), totals on the right. --}}
<table width="540pt" style="table-layout: fixed;">
    <tr>
        <td style="width: 28pt;"></td>
        <td style="width: {{ $noteWidthPt }}pt; padding: 12pt 13pt 5pt 13pt;">
            @if (filled($card['note'] ?? null))
                <table>
                    <tr>
                        <td style="width: 3pt; height: 13pt; background-color: #ff6a00;"></td>
                        <td style="width: 8pt;"></td>
                        <td class="card-title" style="{{ $spaced($noteTitle, 1) }}">{{ $noteTitle }}</td>
                    </tr>
                </table>
                <div style="height: 6pt; line-height: 6pt; font-size: 3pt;">&nbsp;</div>
                <div style="font-size: 12.5pt;">{{ $card['note'] }}</div>
            @endif
        </td>
        <td style="width: 14pt;"></td>
        <td style="width: {{ $totalsWidthPt }}pt;">
            <table width="100%">
                @foreach ($lines as $row)
                    @if ($row['key'] === 'total')
                        <tr>
                            <td colspan="2" style="border-top: 1pt solid #e2e8f0; height: 7pt; font-size: 3pt; line-height: 3pt;">&nbsp;</td>
                        </tr>
                        <tr>
                            <td style="padding: 0 0 7pt 4pt; font-size: 16pt; font-weight: bold; color: #0f2a43;">{{ $row['label'] }}</td>
                            <td style="padding: 0 4pt 7pt 0; text-align: right; font-size: 16pt; font-weight: bold; color: #0f2a43;">{{ $row['value'] }}</td>
                        </tr>
                    @else
                        <tr>
                            <td class="muted" style="padding: 0 0 5pt 4pt; font-size: 13pt;">{{ $row['label'] }}</td>
                            <td style="padding: 0 4pt 5pt 0; text-align: right; font-size: 13.5pt; font-weight: bold; {{ $row['key'] === 'paid' ? 'color: #16a34a;' : '' }}">{{ $row['value'] }}</td>
                        </tr>
                    @endif
                @endforeach
            </table>
        </td>
        <td style="width: 28pt;"></td>
    </tr>
</table>
