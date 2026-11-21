<!doctype html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $voucher->voucher_number }}</title>
    <style>
        body { margin: 0; min-height: 100vh; display: grid; place-items: center; background: #f3f4f6; color: #111827; font-family: system-ui, -apple-system, "Segoe UI", sans-serif; }
        main { background: #fff; border: 1px solid #e5e7eb; border-radius: 14px; padding: 28px 24px; width: min(420px, calc(100vw - 32px)); text-align: center; }
        h1 { font-size: 1.15rem; margin: 0 0 8px; }
        p { margin: 0; color: #4b5563; line-height: 1.5; }
        .no { margin-top: 14px; font-size: .9rem; color: #6b7280; }
    </style>
</head>
<body>
    <main>
        <h1>{{ match ($reason) {
            'paid' => __('This voucher has been paid'),
            'rejected' => __('This voucher was rejected'),
            'cancelled' => __('This voucher was cancelled'),
            default => __('This voucher was removed'),
        } }}</h1>
        <p>{{ __('This link only works while the voucher is waiting to be paid, so there is nothing to pay here now.') }}</p>
        <p class="no">{{ $voucher->voucher_number }}</p>
    </main>
</body>
</html>
