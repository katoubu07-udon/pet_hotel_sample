<!DOCTYPE html>
<html lang="ja">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    @php
        $pageTitle = trim($pageTitle ?? '');
        $faviconPath = 'images/favicon-32.png';
        $touchIconPath = 'images/apple-touch-icon.png';
    @endphp
    <title>{{ $pageTitle === '' ? 'わんこのおうち｜ペットホテル・トリミング' : $pageTitle.'｜わんこのおうち' }}</title>
    @if (is_file(public_path($faviconPath)))
        <link rel="icon" type="image/png" sizes="32x32" href="{{ asset($faviconPath) }}?v={{ filemtime(public_path($faviconPath)) }}">
    @endif
    @if (is_file(public_path($touchIconPath)))
        <link rel="apple-touch-icon" sizes="180x180" href="{{ asset($touchIconPath) }}?v={{ filemtime(public_path($touchIconPath)) }}">
    @endif
    {{-- CSSとJavaScriptを読み込む --}}
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body>
    @include('partials.header')
    <main class="container site-main">
        @if (config('app.env') === 'demo')
            <p class="demo-notice">就職活動用の公開デモです。実在する施設ではなく、実際の予約はできません。入力には架空の情報を使用し、個人情報や私的な写真は登録しないでください。</p>
        @endif
        {{-- 各ページの本文を表示する --}}
        @yield('content')
    </main>
    @include('partials.footer')
    @include('partials.mobile-navigation')
</body>
</html>
