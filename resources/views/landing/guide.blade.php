@php
    $home = \App\Http\Controllers\LandingController::url('es');
    $organization = ['@type' => 'Organization', 'name' => 'Malka Digital', 'url' => $home, 'logo' => asset('landing/icon-512.png')];
    $structuredData = [
        [
            '@type' => 'Article',
            'headline' => $guide['title'],
            'description' => $guide['description'],
            'url' => $url,
            'mainEntityOfPage' => $url,
            'image' => asset('landing/social-es.png'),
            'datePublished' => $guide['published'],
            'dateModified' => $guide['updated'],
            'inLanguage' => 'es',
            'author' => $organization,
            'publisher' => $organization,
        ],
        [
            '@type' => 'BreadcrumbList',
            'itemListElement' => [
                ['@type' => 'ListItem', 'position' => 1, 'name' => __('landing.guides.title'), 'item' => route('guides.index')],
                ['@type' => 'ListItem', 'position' => 2, 'name' => $guide['title'], 'item' => $url],
            ],
        ],
    ];
@endphp
<x-landing :title="$guide['title']" :description="$guide['description']" :$url locale="es" type="article" :$structuredData>
    <article class="wrap reading">
        <a href="{{ route('guides.index') }}">{{ __('landing.guides.title') }}</a>
        <h1>{{ $guide['title'] }}</h1>
        <p class="note">{{ __('landing.footer.made_by') }}. {{ __('landing.guides.updated', ['date' => \Illuminate\Support\Carbon::parse($guide['updated'])->locale('es')->isoFormat('LL')]) }}</p>
        <div class="prose">{!! $html !!}</div>
    </article>
    <aside class="wrap reading">
        <h2>{{ __('landing.guides.more') }}</h2>
        @include('landing.guide-list')
    </aside>
</x-landing>
