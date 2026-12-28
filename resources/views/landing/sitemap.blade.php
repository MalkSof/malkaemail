{!! '<?xml version="1.0" encoding="UTF-8"?>' !!}
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:xhtml="http://www.w3.org/1999/xhtml">
@foreach ($urls as $url)
    <url>
        <loc>{{ $url }}</loc>
        @foreach ($urls as $locale => $alternate)
        <xhtml:link rel="alternate" hreflang="{{ $locale }}" href="{{ $alternate }}"/>
        @endforeach
        <xhtml:link rel="alternate" hreflang="x-default" href="{{ $urls['es'] }}"/>
    </url>
@endforeach
    <url>
        <loc>{{ route('guides.index') }}</loc>
    </url>
@foreach ($guides as $slug => $guide)
    <url>
        <loc>{{ route('guides.show', $slug) }}</loc>
        <lastmod>{{ $guide['updated'] }}</lastmod>
    </url>
@endforeach
</urlset>
