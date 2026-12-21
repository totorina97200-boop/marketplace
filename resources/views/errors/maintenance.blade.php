<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ config('app.name') }} — Maintenance</title>
</head>
<body style="margin:0;min-height:100vh;display:grid;place-items:center;background:#111;color:#fff;font-family:Arial,sans-serif;">
    <main style="max-width:38rem;padding:2rem;text-align:center;">
        <h1>{{ config('app.name') }}</h1>
        <p>{{ $siteConfiguration->maintenance_message ?: 'Le site est temporairement indisponible pour maintenance.' }}</p>
    </main>
</body>
</html>
