<?php

namespace Commero\Support\Seo;

use Commero\Models\Category;
use Commero\Models\CityCategory;
use Commero\Models\Link;
use Commero\Models\Page;
use Commero\Models\Post;
use Commero\Models\PostCategory;
use Commero\Models\Product;
use Commero\Support\Locales;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Route;
use Throwable;

/**
 * Single source of truth for hreflang clusters.
 *
 * The HTML <head> (linksForRequest) and every XML sitemap (SitemapBuilder)
 * build their alternate links here, so the two can never drift apart.
 *
 * A locale is part of a cluster only when that language version really
 * exists: the entity is published, it has its own translation with its own
 * slug for the locale, and the translation is indexable. Nothing is ever
 * substituted with another locale's slug, the home page or another entity.
 * URLs are built from translation data and routing only - no HTTP requests.
 *
 * Host projects adapt it by extending the class and binding the subclass to
 * this class name; the protected methods are the extension points.
 */
class HreflangAlternates
{
    protected const PRIVACY_ROUTE = 'privacy.policy';

    protected const PRIVACY_PAGE_SLUG = 'politika-konfidencijnosti';

    /** @var array<string, array<string, array<string, string>>>|null type => id => locale => slug */
    private ?array $preloadedLinks = null;

    /** @var array<string, array<string, string>> "type:id" => locale => slug */
    private array $linkCache = [];

    /** @var array<string, ?Page> */
    private array $pageCache = [];

    /**
     * Load every entity link in one query. Used by the sitemap, which walks all entities.
     */
    public function preloadLinks(): void
    {
        if ($this->preloadedLinks !== null) {
            return;
        }

        $this->preloadedLinks = [];

        foreach (Link::query()->get(['entity_type', 'entity_id', 'locale', 'slug']) as $link) {
            $this->preloadedLinks[(string) $link->entity_type][(string) $link->entity_id][(string) $link->locale] = (string) $link->slug;
        }
    }

    /**
     * @return array<string, string> locale => absolute URL
     */
    public function forProduct(Product $product): array
    {
        if ($product->status !== 'published') {
            return [];
        }

        return $this->collect(function (string $locale) use ($product): ?string {
            $translation = $this->indexableTranslation($product, $locale);

            return $translation === null
                ? null
                : $this->routeUrl('product.show', $locale, ['slug' => $translation->slug]);
        });
    }

    /**
     * @return array<string, string>
     */
    public function forCategory(Category $category): array
    {
        return $this->forLinkedEntity($category, Link::ENTITY_CATEGORY);
    }

    /**
     * @return array<string, string>
     */
    public function forCityCategory(CityCategory $cityCategory): array
    {
        return $this->forLinkedEntity($cityCategory, Link::ENTITY_CITY_CATEGORY);
    }

    /**
     * @return array<string, string>
     */
    public function forPage(Page $page): array
    {
        if (! $this->isPublished($page)) {
            return [];
        }

        $slugs = $this->translations($page)->pluck('slug')->filter()->all();

        foreach ($this->pageBoundRoutes() as $routeName => $pageSlug) {
            if (in_array($pageSlug, $slugs, true)) {
                return $this->forStaticRoute((string) $routeName);
            }
        }

        $reservedSlugs = (array) config('commero.routing.reserved_root_slugs', []);

        return $this->collect(function (string $locale) use ($page, $reservedSlugs): ?string {
            if ($this->indexableTranslation($page, $locale) === null) {
                return null;
            }

            $slug = $this->linkSlugs(Link::ENTITY_PAGE, $page->getKey())[$locale] ?? null;

            if (! filled($slug) || in_array($slug, $reservedSlugs, true)) {
                return null;
            }

            return $this->pathUrl($slug, $locale);
        });
    }

    /**
     * @return array<string, string>
     */
    public function forPost(Post $post): array
    {
        if (! $this->isPublished($post)) {
            return [];
        }

        return $this->collect(function (string $locale) use ($post): ?string {
            if (! $this->postIsVisibleInLocale($post, $locale)) {
                return null;
            }

            $translation = $this->indexableTranslation($post, $locale);

            return $translation === null ? null : $this->postUrl((string) $translation->slug, $locale);
        });
    }

    /**
     * @return array<string, string>
     */
    public function forPostCategory(PostCategory $category): array
    {
        return $this->collect(function (string $locale) use ($category): ?string {
            $translation = $this->indexableTranslation($category, $locale);

            return $translation === null ? null : $this->postCategoryUrl((string) $translation->slug, $locale);
        });
    }

    /**
     * Query for the project's post model (host projects may extend Post).
     */
    public function postQuery(): Builder
    {
        return $this->postModel()::query();
    }

    /**
     * Fixed-path pages (home, catalog, sale, blog index...). $baseRoute is the
     * route name without the "localized." prefix.
     *
     * @return array<string, string>
     */
    public function forStaticRoute(string $baseRoute): array
    {
        if (in_array($baseRoute, $this->excludedRoutes(), true)) {
            return [];
        }

        if ($baseRoute === static::PRIVACY_ROUTE) {
            $page = $this->pageBySlug(static::PRIVACY_PAGE_SLUG);

            return $page === null ? [] : $this->forPage($page);
        }

        $pageSlug = $this->pageBoundRoutes()[$baseRoute] ?? null;
        $page = $pageSlug === null ? null : $this->pageBySlug((string) $pageSlug);

        return $this->collect(function (string $locale) use ($baseRoute, $page): ?string {
            if ($page !== null && $this->isNoindex($this->exactTranslation($page, $locale))) {
                return null;
            }

            return $this->routeUrl($baseRoute, $locale);
        });
    }

    /**
     * Cluster of the page being rendered, resolved from its route.
     *
     * @return array<string, string>
     */
    public function forRequest(Request $request): array
    {
        return $this->resolveRequest($request)['urls'];
    }

    /**
     * Final list of links for a cluster, x-default included.
     *
     * x-default points to the default-locale version of the same page and is
     * omitted when there is none. "locale" is kept next to "hreflang" for
     * views written against the previous sitemap entry format.
     *
     * @param  array<string, string>  $urls  locale => absolute URL
     * @return array<int, array{locale: string, hreflang: string, href: string}>
     */
    public function links(array $urls, int $page = 1): array
    {
        $links = [];

        foreach ($urls as $locale => $url) {
            $links[] = [
                'locale' => (string) $locale,
                'hreflang' => Hreflang::fromLocale((string) $locale),
                'href' => $this->pageUrl($url, $page),
            ];
        }

        $default = $urls[Locales::default()] ?? null;

        if ($links !== [] && $default !== null) {
            $links[] = [
                'locale' => Hreflang::X_DEFAULT,
                'hreflang' => Hreflang::X_DEFAULT,
                'href' => $this->pageUrl($default, $page),
            ];
        }

        return $links;
    }

    /**
     * Links for the <head> of the current page.
     *
     * Returns nothing for pages which must not be part of a cluster: error
     * pages, noindex pages, pages canonicalised to another URL, fallback
     * renderings of a locale without its own translation and pagination
     * pages which do not exist.
     *
     * @param  array<string, mixed>  $seo
     * @return array<int, array{locale: string, hreflang: string, href: string}>
     */
    public function linksForRequest(array $seo, Request $request): array
    {
        $canonical = (string) ($seo['canonical'] ?? '');

        if ($canonical === '' || ! $this->isIndexable($seo, $request)) {
            return [];
        }

        $resolved = $this->resolveRequest($request);
        $urls = $resolved['urls'];
        $locale = Locales::resolve($request->route('locale') ?? app()->getLocale());

        if (! isset($urls[$locale]) || ! $this->samePath($urls[$locale], $canonical)) {
            return [];
        }

        $page = $this->pageNumber($canonical);

        if ($page > 1 && $resolved['pageCount'] !== null) {
            $urls = array_filter(
                $urls,
                fn (string $url, string $candidate): bool => $resolved['pageCount']($candidate) >= $page,
                ARRAY_FILTER_USE_BOTH,
            );

            if (! isset($urls[$locale])) {
                return [];
            }
        }

        return $this->links($urls, $page);
    }

    /**
     * Routes rendered from a CMS page that lives at a fixed, non-translated
     * path: route name => page slug. They exist in every locale; the page only
     * contributes its robots setting.
     *
     * @return array<string, string>
     */
    protected function pageBoundRoutes(): array
    {
        return (array) config('commero.seo.page_routes', [
            'home' => 'home',
            'contacts.index' => 'contacts',
        ]);
    }

    /**
     * Routes which never get hreflang (error pages, redirects).
     *
     * @return array<int, string>
     */
    protected function excludedRoutes(): array
    {
        return ['errors.404'];
    }

    /**
     * @param  array<string, mixed>  $seo
     */
    protected function isIndexable(array $seo, Request $request): bool
    {
        return ! str_contains(strtolower((string) ($seo['robots'] ?? '')), 'noindex');
    }

    /**
     * @return class-string<Post>
     */
    protected function postModel(): string
    {
        return Post::class;
    }

    protected function postIsVisibleInLocale(Post $post, string $locale): bool
    {
        return true;
    }

    protected function postUrl(string $slug, string $locale): ?string
    {
        return $this->routeUrl('post.show', $locale, ['slug' => $slug]);
    }

    protected function postCategoryUrl(string $slug, string $locale): ?string
    {
        return $this->routeUrl('blog.category', $locale, ['slug' => $slug]);
    }

    protected function blogPostsPerPage(): int
    {
        return 9;
    }

    /**
     * Posts listed on the blog of a locale; used to know how many pagination pages it has.
     */
    protected function blogPostsQuery(string $locale, ?int $postCategoryId = null): Builder
    {
        return $this->postQuery()
            ->published()
            ->when($postCategoryId !== null, fn (Builder $query) => $query->where('post_category_id', $postCategoryId));
    }

    /**
     * @return array{urls: array<string, string>, pageCount: (callable(string): int)|null}
     */
    protected function resolveRequest(Request $request): array
    {
        $route = $request->route();

        if (! $route instanceof RoutingRoute || ! filled($route->getName())) {
            return $this->cluster([]);
        }

        $routeName = (string) $route->getName();
        $baseRoute = str_starts_with($routeName, 'localized.') ? substr($routeName, 10) : $routeName;
        $locale = Locales::resolve($route->parameter('locale') ?? app()->getLocale());
        $slug = (string) ($route->parameter('slug') ?? '');

        if (in_array($baseRoute, $this->excludedRoutes(), true)) {
            return $this->cluster([]);
        }

        if ($baseRoute === 'entity-links.show') {
            return $slug === '' ? $this->cluster([]) : $this->resolveEntityLink($slug, $locale);
        }

        if ($baseRoute === 'product.show') {
            $product = $slug === '' ? null : Product::query()
                ->with('translations')
                ->whereExactLocalizedSlug($slug, $locale)
                ->first();

            return $this->cluster($product ? $this->forProduct($product) : []);
        }

        if ($baseRoute === 'post.show') {
            $post = $slug === '' ? null : $this->postQuery()
                ->with('translations')
                ->whereExactLocalizedSlug($slug, $locale)
                ->first();

            return $this->cluster($post ? $this->forPost($post) : []);
        }

        if ($baseRoute === 'blog.category') {
            $category = $slug === '' ? null : PostCategory::query()
                ->with('translations')
                ->whereExactLocalizedSlug($slug, $locale)
                ->first();

            return $category ? $this->postCategoryCluster($category) : $this->cluster([]);
        }

        $parameters = Arr::except($route->parametersWithoutNulls(), ['locale']);

        if ($baseRoute === static::PRIVACY_ROUTE) {
            $parameters = Arr::except($parameters, ['slug']);
        }

        if ($parameters !== []) {
            return $this->cluster([]);
        }

        return $this->cluster(
            $this->forStaticRoute($baseRoute),
            $baseRoute === 'blog.index'
                ? fn (string $candidate): int => $this->blogPageCount($candidate)
                : null,
        );
    }

    /**
     * @return array{urls: array<string, string>, pageCount: (callable(string): int)|null}
     */
    protected function resolveEntityLink(string $slug, string $locale): array
    {
        $link = Link::query()->forLocale($locale)->where('slug', $slug)->first();

        return $link ? $this->resolveLinkedEntity($link) : $this->cluster([]);
    }

    /**
     * @return array{urls: array<string, string>, pageCount: (callable(string): int)|null}
     */
    protected function resolveLinkedEntity(Link $link): array
    {
        $id = $link->entity_id;

        return $this->cluster(match ($link->entity_type) {
            Link::ENTITY_CATEGORY => ($category = Category::query()->with('translations')->find($id))
                ? $this->forCategory($category) : [],
            Link::ENTITY_CITY_CATEGORY => ($cityCategory = CityCategory::query()->with('translations')->find($id))
                ? $this->forCityCategory($cityCategory) : [],
            Link::ENTITY_PAGE => ($page = Page::query()->with('translations')->find($id))
                ? $this->forPage($page) : [],
            default => [],
        });
    }

    /**
     * @return array{urls: array<string, string>, pageCount: (callable(string): int)|null}
     */
    protected function postCategoryCluster(PostCategory $category): array
    {
        return $this->cluster(
            $this->forPostCategory($category),
            fn (string $candidate): int => $this->blogPageCount($candidate, (int) $category->getKey()),
        );
    }

    /**
     * @param  array<string, string>  $urls
     * @param  (callable(string): int)|null  $pageCount  number of pagination pages per locale
     * @return array{urls: array<string, string>, pageCount: (callable(string): int)|null}
     */
    protected function cluster(array $urls, ?callable $pageCount = null): array
    {
        return ['urls' => $urls, 'pageCount' => $pageCount];
    }

    protected function blogPageCount(string $locale, ?int $postCategoryId = null): int
    {
        $posts = $this->blogPostsQuery($locale, $postCategoryId)->count();

        return max(1, (int) ceil($posts / max(1, $this->blogPostsPerPage())));
    }

    /**
     * @return array<string, string>
     */
    protected function forLinkedEntity(Model $entity, string $entityType): array
    {
        return $this->collect(function (string $locale) use ($entity, $entityType): ?string {
            if ($this->indexableTranslation($entity, $locale) === null) {
                return null;
            }

            $slug = $this->linkSlugs($entityType, $entity->getKey())[$locale] ?? null;

            return filled($slug) ? $this->pathUrl($slug, $locale) : null;
        });
    }

    /**
     * @param  callable(string): ?string  $urlForLocale
     * @return array<string, string>
     */
    protected function collect(callable $urlForLocale): array
    {
        $urls = [];

        foreach (Locales::supported() as $locale) {
            $url = $urlForLocale($locale);

            if (filled($url)) {
                $urls[$locale] = $url;
            }
        }

        return $urls;
    }

    /**
     * The locale's own translation, only when it has its own slug and is indexable.
     */
    protected function indexableTranslation(Model $model, string $locale): ?object
    {
        $translation = $this->exactTranslation($model, $locale);

        if ($translation === null || ! filled($translation->slug ?? null) || $this->isNoindex($translation)) {
            return null;
        }

        return $translation;
    }

    protected function exactTranslation(Model $model, string $locale): ?object
    {
        return $this->translations($model)->firstWhere('locale', $locale);
    }

    protected function translations(Model $model): Collection
    {
        if (! $model->relationLoaded('translations')) {
            $model->load('translations');
        }

        return $model->getRelation('translations');
    }

    protected function isNoindex(?object $translation): bool
    {
        return str_contains(strtolower((string) ($translation->robots ?? '')), 'noindex');
    }

    protected function isPublished(Model $model): bool
    {
        if ($model->status !== 'published') {
            return false;
        }

        $publishedAt = $model->published_at;

        return $publishedAt === null || now()->greaterThanOrEqualTo($publishedAt);
    }

    /**
     * @return array<string, string> locale => slug
     */
    protected function linkSlugs(string $entityType, int|string $entityId): array
    {
        if ($this->preloadedLinks !== null) {
            return $this->preloadedLinks[$entityType][(string) $entityId] ?? [];
        }

        return $this->linkCache[$entityType.':'.$entityId] ??= Link::query()
            ->forEntity($entityType, $entityId)
            ->pluck('slug', 'locale')
            ->map(fn ($slug): string => (string) $slug)
            ->all();
    }

    protected function pageBySlug(string $slug): ?Page
    {
        if (! array_key_exists($slug, $this->pageCache)) {
            $this->pageCache[$slug] = Page::query()
                ->published()
                ->with('translations')
                ->whereHas('translations', fn ($query) => $query->where('slug', $slug))
                ->first();
        }

        return $this->pageCache[$slug];
    }

    protected function routeUrl(string $baseRoute, string $locale, array $parameters = []): ?string
    {
        $routeName = Locales::isDefault($locale) ? $baseRoute : 'localized.'.$baseRoute;

        if (! Route::has($routeName)) {
            return null;
        }

        try {
            return $this->absolute(route(
                $routeName,
                Locales::isDefault($locale) ? $parameters : ['locale' => $locale, ...$parameters],
            ));
        } catch (Throwable) {
            return null;
        }
    }

    protected function pathUrl(string $slug, string $locale): string
    {
        return $this->absolute(Locales::path('/'.$slug, $locale));
    }

    /**
     * Absolute URL with a trailing slash and without query string or fragment.
     */
    protected function absolute(string $url): string
    {
        $url = preg_match('/^https?:\/\//i', $url) ? $url : url('/'.ltrim($url, '/'));

        return rtrim(strtok($url, '?#') ?: $url, '/').'/';
    }

    protected function pageUrl(string $url, int $page): string
    {
        return $page > 1 ? CatalogPagination::forUrl($url, $page) : $url;
    }

    protected function pageNumber(string $url): int
    {
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

        return max(1, (int) ($query['page'] ?? 1));
    }

    protected function samePath(string $first, string $second): bool
    {
        $path = static fn (string $url): string => rawurldecode(trim((string) parse_url($url, PHP_URL_PATH), '/'));

        return $path($first) === $path($second);
    }
}
