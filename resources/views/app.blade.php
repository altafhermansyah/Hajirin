@php
    $seoData = $seo ?? \App\Support\Seo::defaults(request());
@endphp
<!DOCTYPE html>
<html lang="id">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <title inertia>{{ $seoData['title'] }}</title>
        <meta name="description" content="{{ $seoData['description'] }}" head-key="description">
        <meta name="robots" content="{{ $seoData['robots'] }}">
        <meta name="theme-color" content="#0D1B2A">
        <link rel="canonical" href="{{ $seoData['canonical'] }}">
        <link rel="icon" type="image/svg+xml" href="/hajirin_icon.svg">
        <link rel="alternate icon" href="/favicon.ico">

        <meta property="og:site_name" content="{{ \App\Support\Seo::SITE_NAME }}">
        <meta property="og:locale" content="id_ID">
        <meta property="og:type" content="{{ $seoData['type'] }}">
        <meta property="og:title" content="{{ $seoData['og_title'] }}">
        <meta property="og:description" content="{{ $seoData['description'] }}">
        <meta property="og:url" content="{{ $seoData['canonical'] }}">
        <meta property="og:image" content="{{ $seoData['image'] }}">
        <meta property="og:image:alt" content="{{ $seoData['image_alt'] }}">

        <meta name="twitter:card" content="summary_large_image">
        <meta name="twitter:title" content="{{ $seoData['og_title'] }}">
        <meta name="twitter:description" content="{{ $seoData['description'] }}">
        <meta name="twitter:image" content="{{ $seoData['image'] }}">

        @foreach ($seoData['json_ld'] ?? [] as $schema)
            <script type="application/ld+json">{!! \App\Support\Seo::encodeJsonLd($schema) !!}</script>
        @endforeach

        @fonts
        @viteReactRefresh
        @vite(['resources/css/app.css', 'resources/js/app.jsx'])
        @inertiaHead
    </head>
    <body class="bg-white font-sans text-navy antialiased">
        @inertia
    </body>
</html>
