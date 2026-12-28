<!DOCTYPE html>
<html lang="{{ $locale }}" dir="{{ $locale === 'ar' ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('referrals.unavailable_title') }}</title>
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;700&display=swap" rel="stylesheet">
    <style>
        body { font-family: Cairo, sans-serif; background: #fffbeb; color: #1c1917; margin: 0; min-height: 100vh; display: grid; place-items: center; }
        .box { width: min(32rem, calc(100% - 2rem)); background: #fff; padding: 2rem; border-radius: 1.5rem; box-shadow: 0 10px 30px rgba(28,25,23,.08); text-align: center; }
        a { display: inline-flex; margin-top: 1rem; background: #eab308; color: #1c1917; text-decoration: none; font-weight: 800; border-radius: 999px; padding: .8rem 1.2rem; }
    </style>
</head>
<body>
    <div class="box">
        <h1>{{ __('referrals.unavailable_title') }}</h1>
        <p>{{ __('referrals.unavailable_body') }}</p>
        <a href="{{ url('/join') }}">{{ __('referrals.go_home') }}</a>
    </div>
</body>
</html>
