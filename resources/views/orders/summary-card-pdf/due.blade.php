{{-- The amount due, on a box drawn behind (orange, green when the order is paid). --}}
<table width="540pt" style="table-layout: fixed;">
    <tr>
        <td style="width: {{ 28 + $noteWidthPt + 14 }}pt;"></td>
        <td style="width: {{ $totalsWidthPt - 130 }}pt; height: {{ $duePt }}pt; vertical-align: middle; padding-left: 14pt; color: #ffffff; font-size: 15pt; font-weight: bold;">{{ $due['label'] }}</td>
        <td style="width: 130pt; height: {{ $duePt }}pt; vertical-align: middle; padding-right: 14pt; text-align: right; color: #ffffff; font-size: 20pt; font-weight: bold;">{{ $due['value'] }}</td>
        <td style="width: 28pt;"></td>
    </tr>
</table>
