@php echo '<?xml version="1.0" encoding="UTF-8"?>'; @endphp
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:xhtml="http://www.w3.org/1999/xhtml">
@foreach ($urls as $url)
    <url>
        <loc>{{ $url['loc'] }}</loc>
        @if (filled($url['lastmod']))
            <lastmod>{{ $url['lastmod'] }}</lastmod>
        @endif
        {{-- Alternates come from Commero\Support\Seo\HreflangAlternates, the same source as the HTML <head>. --}}
        @foreach ($url['alternates'] as $alternate)
            <xhtml:link rel="alternate" hreflang="{{ $alternate['hreflang'] ?? $alternate['locale'] }}" href="{{ $alternate['href'] }}" />
        @endforeach
    </url>
@endforeach
</urlset>
