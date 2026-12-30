@props(['title', 'description', 'url', 'locale', 'structuredData', 'urls' => [], 'type' => 'website', 'cover' => false])
@php($home = \App\Http\Controllers\LandingController::url($locale))
<!DOCTYPE html>
<html lang="{{ $locale }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }}</title>
    <meta name="description" content="{{ $description }}">
    <link rel="canonical" href="{{ $url }}">
    @foreach ($urls as $code => $alternate)
    <link rel="alternate" hreflang="{{ $code }}" href="{{ $alternate }}">
    @endforeach
    @if ($urls)
    <link rel="alternate" hreflang="x-default" href="{{ $urls['es'] }}">
    @endif

    <meta property="og:type" content="{{ $type }}">
    <meta property="og:site_name" content="Malka Mail">
    <meta property="og:title" content="{{ $title }}">
    <meta property="og:description" content="{{ $description }}">
    <meta property="og:url" content="{{ $url }}">
    <meta property="og:locale" content="{{ $locale === 'es' ? 'es_AR' : 'en_US' }}">
    <meta property="og:image" content="{{ asset("landing/social-{$locale}.png") }}">
    <meta property="og:image:width" content="1200">
    <meta property="og:image:height" content="630">
    <meta property="og:image:alt" content="{{ __('landing.hero.title') }}">
    <meta name="twitter:card" content="summary_large_image">

    <link rel="icon" href="/favicon.svg" type="image/svg+xml">
    <link rel="apple-touch-icon" href="/landing/icon-180.png">
    <meta name="theme-color" content="{{ $cover ? '#1f45b8' : '#e9eff9' }}">

    @fonts
    @vite('resources/css/landing.css')
    <script type="application/ld+json">{!! json_encode(['@context' => 'https://schema.org', '@graph' => $structuredData], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_THROW_ON_ERROR) !!}</script>
</head>
<body @class(['cover' => $cover])>
    <a class="skip" href="#content">{{ __('landing.nav.skip') }}</a>

    <header class="top wrap">
        <a class="brand" href="{{ $home }}">
            <svg viewBox="0 0 24 24" aria-hidden="true"><rect class="back" width="24" height="24" rx="5"/><path class="mark" d="M4 18V7.500l8 5.800 8-5.800V18h-3.500v-4.300L12 17l-4.500-3.300V18Z"/></svg>
            Malka Mail
        </a>
        <nav>
            <a class="wide" href="{{ $home }}#features">{{ __('landing.nav.features') }}</a>
            <a class="wide" href="{{ $home }}#prices">{{ __('landing.nav.prices') }}</a>
            <a class="wide" href="{{ $home }}#options">{{ __('landing.nav.options') }}</a>
            <a class="wide" href="{{ $home }}#questions">{{ __('landing.nav.questions') }}</a>
            @if ($locale === 'es')
                <a class="wide" href="{{ route('guides.index') }}">{{ __('landing.guides.nav') }}</a>
            @endif
            <a class="login" href="{{ route('login') }}">{{ __('landing.nav.login') }}</a>
        </nav>
    </header>

    <main id="content">
        {{ $slot }}
    </main>

    <footer class="wrap">
        <span>{{ __('landing.footer.made_by') }}</span>
        <a href="{{ config('malka.source_url') }}">{{ __('landing.footer.code') }}</a>
        @if ($locale === 'es')
            <a href="{{ route('guides.index') }}">{{ __('landing.guides.nav') }}</a>
        @endif
        <a href="{{ route('abuse.create') }}">{{ __('landing.footer.abuse') }}</a>
        @php($other = $locale === 'es' ? 'en' : 'es')
        <a href="{{ \App\Http\Controllers\LandingController::url($other) }}" hreflang="{{ $other }}" lang="{{ $other }}">{{ __('landing.footer.language') }}</a>
    </footer>
</body>
</html>
