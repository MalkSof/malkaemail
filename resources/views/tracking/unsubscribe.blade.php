<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ __('Unsubscribe') }}</title>
    <style>
        body { font-family: system-ui, sans-serif; background: #f3f4f6; color: #111827; display: grid; place-items: center; min-height: 100vh; margin: 0; }
        main { background: #fff; border-radius: 12px; padding: 32px; max-width: 420px; margin: 16px; text-align: center; }
        h1 { font-size: 20px; margin: 0 0 12px; }
        p { line-height: 1.5; margin: 0 0 20px; color: #374151; }
        button { background: #111827; color: #fff; border: 0; border-radius: 8px; padding: 12px 24px; font-size: 16px; cursor: pointer; }
    </style>
</head>
<body>
    <main>
        @if ($done)
            <h1>{{ __('Done, you are unsubscribed') }}</h1>
            <p>{{ __('You will not receive more emails from :company.', ['company' => $company]) }}</p>
        @else
            <h1>{{ __('Do you want to unsubscribe?') }}</h1>
            <p>{{ __('You will stop receiving emails from :company.', ['company' => $company]) }}</p>
            <form method="post" action="{{ route('tracking.unsubscribe', $token) }}">
                <button type="submit">{{ __('Yes, unsubscribe me') }}</button>
            </form>
        @endif
        <p style="margin: 24px 0 0; font-size: 14px"><a href="{{ route('abuse.create', ['ref' => $token]) }}" style="color: inherit">{{ __('Report this email') }}</a></p>
    </main>
</body>
</html>
