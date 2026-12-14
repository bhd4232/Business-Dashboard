{{-- The bank request letter of an import (LC opening or TT payment), on the company's letterhead.
     Wording as in the owner's sample letters (2026-12-13). English on purpose: it goes to the bank. --}}
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $letter['subject'] }}</title>
    @include('trade.lc.partials.styles')
    <style>
        body { font-family: "Times New Roman", DejaVu Serif, serif; font-size: 13px; }
        .to p { margin: 0; }
        .details td { padding: 1px 8px 1px 0; vertical-align: top; }
        .underline { text-decoration: underline; font-size: 12px; }
    </style>
</head>
<body class="letter">
    @include('trade.lc.partials.letterhead')

    <p class="bold" style="margin-top: 16px;">Date: {{ $letter['date'] }}</p>

    <div class="to" style="margin-bottom: 12px;">
        <p>To</p>
        @foreach ($letter['to'] as $line)
            <p class="{{ $loop->first ? 'bold' : '' }}">{{ $line }}</p>
        @endforeach
    </div>

    <p class="bold">Subject: {{ $letter['subject'] }}</p>

    <p style="margin-top: 12px;">{{ $letter['greeting'][0] }}<br>{{ $letter['greeting'][1] }}</p>

    @foreach ($letter['body'] as $line)
        <p class="para">{{ $line }}</p>
    @endforeach

    <p class="underline" style="margin-bottom: 4px;">Please add following :</p>
    <table class="details" style="margin-bottom: 10px;">
        @foreach ($letter['details'] as [$label, $value])
            <tr>
                <td style="width: 130px;">{{ $label }}</td>
                <td class="{{ $label === 'H.S. Code' ? 'bold' : '' }}">: {{ $value }}</td>
            </tr>
        @endforeach
    </table>

    @foreach ($letter['after'] as $line)
        <p class="para" style="margin-bottom: 4px;">{{ $line }}</p>
    @endforeach

    <p style="margin-top: 14px;">{{ $letter['closing'][0] }}<br><span class="bold">{{ $letter['closing'][1] }}</span></p>

    <div class="sign">
        <p class="bold" style="margin: 0;">{{ $letter['company'] }}</p>
        @if ($signaturePath)<img src="{{ $signaturePath }}" alt="Signature">@endif
        @if ($letter['signatory_title'] !== '')<p style="margin: 0;">{{ $letter['signatory_title'] }}</p>@endif
    </div>
</body>
</html>
