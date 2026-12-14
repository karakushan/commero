<?php

namespace Commero\Support\Seo;

use Commero\Models\Category;
use Commero\Models\CityCategory;
use Commero\Models\Page;
use Commero\Models\PostCategory;
use Commero\Models\Product;
use Commero\Marketing\Tracking;
use Commero\Support\EntityLinkService;
use DateTimeInterface;

/**
 * XML sitemaps built on the same hreflang clusters as the HTML <head>
 * (see HreflangAlternates), so both always list identical alternates.
 *
 * Every available language version gets its own <url> entry carrying the
 * full cluster of its translation group. Pagination pages are never listed.
 */
class SitemapBuilder
{
    private ?array $maps = null;

    private readonly HreflangAlternates $alternates;

    public function __construct(
        private readonly EntityLinkService $entityLinkService,
        ?HreflangAlternates $alternates = null,
    ) {
        $this->alternates = $alternates ?? app(HreflangAlternates::class);
    }

    /**
     * @return array<int, array{loc: string, lastmod: ?string}>
     */
    public function index(): array
    {
        return collect($this->mapPaths())
            ->map(function (string $path, string $map): array {
                $entries = $this->entries($map);

                return [
                    'loc' => $this->absoluteUrl($path),
                    'lastmod' => collect($entries)
                        ->pluck('lastmod')
                        ->filter()
                        ->sortDesc()
                        ->first(),
                ];
            })
            ->values()
            ->all();
    }

    /**
     * @return array<int, array{loc: string, lastmod: ?string, alternates: array<int, array{locale: string, hreflang: string, href: string}>}>
     */
    public function entries(string $map): array
    {
        return $this->allMaps()[$map] ?? [];
    }

    /**
     * A map is served and listed in the index only when it is configured
     * and not switched off in the site settings.
     */
    public static function isEnabled(string $map): bool
    {
        return array_key_exists($map, (array) config('commero.sitemap.maps', []))
            && ! in_array($map, static::disabledMaps(), true);
    }

    /**
     * @return array<int, string>
     */
    public static function disabledMaps(): array
    {
        return array_values(array_map(
            'strval',
            (array) (Tracking::setting()?->sitemap_disabled_maps ?? []),
        ));
    }

    /**
     * @return array<string, string>
     */
    private function mapPaths(): array
    {
        return array_filter(
            array_map(
                static fn (mixed $path): string => ltrim((string) $path, '/'),
                (array) config('commero.sitemap.maps', []),
            ),
            static fn (string $path, string $map): bool => static::isEnabled($map),
            ARRAY_FILTER_USE_BOTH,
        );
    }

    /**
     * @return array<string, array<int, array{loc: string, lastmod: ?string, alternates: array<int, array{locale: string, hreflang: string, href: string}>}>>
     */
    private function allMaps(): array
    {
        if ($this->maps !== null) {
            return $this->maps;
        }

        $this->alternates->preloadLinks();

        $maps = [];
        $seen = [];

        foreach (array_keys($this->mapPaths()) as $map) {
            $maps[$map] = [];

            foreach ($this->clusters((string) $map) as [$urls, $lastmod]) {
                $links = $this->alternates->links($urls);

                foreach ($urls as $loc) {
                    $dedupeKey = rtrim($loc, '/');

                    if (isset($seen[$dedupeKey])) {
                        continue;
                    }

                    $seen[$dedupeKey] = true;
                    $maps[$map][] = [
                        'loc' => $loc,
                        'lastmod' => $lastmod instanceof DateTimeInterface ? $lastmod->format(DATE_ATOM) : null,
                        'alternates' => $links,
                    ];
                }
            }
        }

        return $this->maps = $maps;
    }

    /**
     * Translation groups of a map: [locale => URL] with the last modification date.
     *
     * @return iterable<int, array{0: array<string, string>, 1: ?DateTimeInterface}>
     */
    private function clusters(string $map): iterable
    {
        switch ($map) {
            case 'static':
                foreach ((array) config('commero.sitemap.static_routes', []) as $routeName) {
                    yield [$this->alternates->forStaticRoute((string) $routeName), null];
                }
                break;

            case 'categories':
                foreach (Category::query()->with('translations')->get() as $category) {
                    yield [$this->alternates->forCategory($category), $category->updated_at];
                }

                foreach (CityCategory::query()->with('translations')->get() as $cityCategory) {
                    yield [$this->alternates->forCityCategory($cityCategory), $cityCategory->updated_at];
                }
                break;

            case 'products':
                foreach (Product::query()->where('status', 'published')->with('translations')->lazy(500) as $product) {
                    yield [$this->alternates->forProduct($product), $product->updated_at];
                }
                break;

            case 'blog':
                foreach ($this->alternates->postQuery()->published()->with('translations')->get() as $post) {
                    yield [$this->alternates->forPost($post), $post->updated_at];
                }

                $categories = PostCategory::query()
                    ->whereHas('posts', fn ($query) => $query->published())
                    ->with('translations')
                    ->get();

                foreach ($categories as $category) {
                    yield [$this->alternates->forPostCategory($category), $category->updated_at];
                }
                break;

            case 'pages':
                foreach (Page::query()->published()->with('translations')->get() as $page) {
                    yield [$this->alternates->forPage($page), $page->updated_at];
                }
                break;
        }
    }

    private function absoluteUrl(string $value): string
    {
        return preg_match('/^https?:\/\//i', $value)
            ? $value
            : url('/'.ltrim($value, '/'));
    }
}
