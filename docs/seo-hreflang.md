# hreflang and XML sitemaps

`Commero\Support\Seo\HreflangAlternates` is the single source of hreflang
clusters. The XML sitemaps (`SitemapBuilder`) and the HTML `<head>` both read
from it, so their alternates are always identical.

## Rules

A locale is part of a cluster only when that language version really exists:

- the entity is published (products, pages, posts);
- it has its own translation with its own slug for the locale (no fallback to
  another locale's slug, the home page or another entity);
- the translation is not `noindex`.

`x-default` points to the default-locale version of the same page and is
omitted when there is none. URLs are absolute, end with a slash and carry no
query string, except `?page=N` on pagination pages. No HTTP requests are made.

## HTML

Render the links in the layout:

```blade
@foreach (app(\Commero\Support\Seo\HreflangAlternates::class)->linksForRequest($seo, request()) as $alternate)
    <link rel="alternate" hreflang="{{ $alternate['hreflang'] }}" href="{{ $alternate['href'] }}">
@endforeach
```

`linksForRequest()` resolves the entity from the current route and returns
nothing for error pages, `noindex` pages, pages whose canonical points
elsewhere, fallback renderings of a locale without its own translation and
pagination pages which do not exist. The page number is taken from
`$seo['canonical']`.

## Configuration

```php
// config/commero.php
'seo' => [
    // locale => hreflang, when locale codes are not valid hreflang values
    'hreflang' => ['ua-ru' => 'ru-UA'],
    // fixed-path routes rendered from a CMS page: route name => page slug
    'page_routes' => ['home' => 'home', 'contacts.index' => 'contacts'],
],
```

## Extending

Extend the class and bind the subclass to
`Commero\Support\Seo\HreflangAlternates` (scoped). Typical overrides:
`postModel()`, `postUrl()`, `postCategoryUrl()`, `postIsVisibleInLocale()`,
`resolveLinkedEntity()` for custom link entity types, `isIndexable()`,
`excludedRoutes()`, `blogPostsPerPage()`.

## Sitemap entries

Each entry's `alternates` item is `['locale', 'hreflang', 'href']`; `locale`
is kept for views written against the previous format.
