@php
    $structuredData = [[
        '@type' => 'CollectionPage',
        'name' => __('landing.guides.title'),
        'url' => route('guides.index'),
        'inLanguage' => 'es',
    ]];
@endphp
<x-landing :title="__('landing.guides.title').' - Malka Mail'" :description="__('landing.guides.description')" :url="route('guides.index')" locale="es" :$structuredData>
    <div class="wrap reading">
        <h1>{{ __('landing.guides.title') }}</h1>
        <p class="lead">{{ __('landing.guides.description') }}</p>
        @include('landing.guide-list')
    </div>
</x-landing>
