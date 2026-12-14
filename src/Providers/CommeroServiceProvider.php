<?php

namespace Commero\Providers;

use Commero\Commands\GenerateMediaCommand;
use Commero\Commands\InstallCommand;
use Commero\Contracts\ContentBlockHydrator;
use Commero\Contracts\ContentBlockRegistry;
use Commero\Domain\Catalog\Domain\Contracts\AttributeRepositoryInterface;
use Commero\Domain\Catalog\Domain\Contracts\CategoryRepositoryInterface;
use Commero\Domain\Catalog\Domain\Contracts\ProductRepositoryInterface;
use Commero\Domain\Catalog\Infrastructure\Repositories\EloquentAttributeRepository;
use Commero\Domain\Catalog\Infrastructure\Repositories\EloquentCategoryRepository;
use Commero\Domain\Catalog\Infrastructure\Repositories\EloquentProductRepository;
use Commero\Http\Middleware\SetCountryFromUrl;
use Commero\Interfaces\Filament\Resources\BrandResource;
use Commero\Interfaces\Filament\Resources\BrandResource\Pages\CreateBrand;
use Commero\Interfaces\Filament\Resources\BrandResource\Pages\EditBrand;
use Commero\Models\SiteSetting;
use Commero\Models\User as CommeroUser;
use Commero\Providers\Filament\AdminPanelProvider;
use Commero\Support\ContentBlocks\EmptyContentBlockRegistry;
use Commero\Support\ContentBlocks\NullContentBlockHydrator;
use Commero\Support\Filament\RichEditorImagePlugin;
use Commero\Support\Locales;
use Commero\Support\Permissions;
use Filament\Forms\Components\RichEditor;
use Filament\Support\Assets\Js;
use Filament\Support\Facades\FilamentAsset;
use Filament\Support\Facades\FilamentView;
use Filament\View\PanelsRenderHook;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Spatie\Permission\Models\Role;

class CommeroServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        require_once $this->packagePath('src/Support/helpers.php');

        $this->loadTranslationsFrom($this->packagePath('lang'), 'commero');
        $this->mergePackageConfig();
        $this->configureMediaLibrary();
        $this->synchronizeAuthModel();
        $this->synchronizeApplicationLocales();
        $this->registerContentBlockInfrastructure();
        $this->registerFilamentPanelProvider();
        $this->registerConsoleCommands();

        // One instance per request: HTML <head> and sitemaps share hreflang clusters.
        $this->app->scopedIf(\Commero\Support\Seo\HreflangAlternates::class);
        $this->app->bind(ProductRepositoryInterface::class, EloquentProductRepository::class);
        $this->app->bind(CategoryRepositoryInterface::class, EloquentCategoryRepository::class);
        $this->app->bind(AttributeRepositoryInterface::class, EloquentAttributeRepository::class);
    }

    public function boot(): void
    {
        $this->app->setLocale(Locales::default());
        $this->configureShieldNotificationPermissions();
        $this->configureMailSender();
        $this->registerSchemaMacros();
        $this->registerPolicies();
        $this->registerMiddleware();
        $this->configureMediaLibrary();
        $this->configureRichEditors();
        $this->registerFilamentAssetsAndHooks();

        if (! $this->app->routesAreCached()) {
            Route::middleware('web')->group($this->packagePath('routes/web.php'));
        }

        $this->loadViewsFrom($this->packagePath('resources/views'), 'commero');
        Blade::anonymousComponentPath($this->packagePath('resources/views/components'), 'commero');
        $this->loadViewsFrom(config('commero.theme_view_path', resource_path('views/shophats')), 'shophats');
        $this->loadMigrationsFrom($this->packagePath('database/migrations'));
        $this->publishes([
            $this->packagePath('config/commero.php') => config_path('commero.php'),
        ], 'commero-config');

        $this->publishes([
            $this->packagePath('lang') => lang_path('vendor/commero'),
        ], 'commero-lang');
    }

    private function packagePath(string $path = ''): string
    {
        return dirname(__DIR__, 2).'/'.ltrim($path, '/');
    }

    private function registerSchemaMacros(): void
    {
        Blueprint::macro('localizedSlugConstraint', function (array $columns = ['locale', 'slug'], ?string $name = null): void {
            /** @var Blueprint $this */
            $this->unique($columns, $name);
        });
    }

    private function registerFilamentPanelProvider(): void
    {
        if ($this->hostApplicationHasPanelProvider()) {
            return;
        }

        $this->app->register(AdminPanelProvider::class);
    }

    private function registerFilamentAssetsAndHooks(): void
    {
        FilamentAsset::register([
            Js::make('store-location-picker', $this->packagePath('resources/js/store-location-picker.js')),
        ], 'commero');

        if (! $this->hostApplicationHasPanelProvider()) {
            return;
        }

        FilamentView::registerRenderHook(
            PanelsRenderHook::PAGE_HEADER_ACTIONS_BEFORE,
            fn (): string => view('commero::filament.components.page-language-switcher')->render(),
            scopes: [CreateBrand::class, EditBrand::class, BrandResource::class],
        );
    }

    private function configureRichEditors(): void
    {
        RichEditor::configureUsing(function (RichEditor $editor): void {
            $editor
                ->fileAttachments(true)
                ->fileAttachmentsDisk('public')
                ->fileAttachmentsDirectory('content/editor')
                ->fileAttachmentsVisibility('public')
                ->fileAttachmentsAcceptedFileTypes([
                    'image/png',
                    'image/jpeg',
                    'image/gif',
                    'image/webp',
                ])
                ->plugins([
                    RichEditorImagePlugin::make(),
                ])
                ->resizableImages(true)
                // Filament's default toolbar only offers H2/H3; SEO/content text needs H4 as well.
                ->toolbarButtons(fn (RichEditor $component): array => self::withHeadingFour($component->getDefaultToolbarButtons()));
        });
    }

    /**
     * @param  array<string | array<string>>  $buttons
     * @return array<string | array<string>>
     */
    private static function withHeadingFour(array $buttons): array
    {
        return array_map(function (string | array $group): string | array {
            if (! is_array($group) || ! in_array('h3', $group, true) || in_array('h4', $group, true)) {
                return $group;
            }

            $position = array_search('h3', $group, true) + 1;

            return [...array_slice($group, 0, $position), 'h4', ...array_slice($group, $position)];
        }, $buttons);
    }

    private function mergePackageConfig(): void
    {
        $defaults = require $this->packagePath('config/commero.php');
        $overrides = (array) config('commero', []);

        config([
            'commero' => array_replace_recursive($defaults, $overrides),
        ]);
    }

    private function configureShieldNotificationPermissions(): void
    {
        $packagePermissions = [
            Permissions::RECEIVE_ORDER_NOTIFICATIONS => __('commero::app.order_notifications.permission_order'),
            Permissions::RECEIVE_MARKETING_LEAD_NOTIFICATIONS => __('commero::app.order_notifications.permission_lead'),
            Permissions::RECEIVE_PRODUCT_REVIEW_NOTIFICATIONS => __('commero::app.order_notifications.permission_review'),
        ];

        $hostPermissions = (array) config('filament-shield.custom_permissions', []);

        config([
            'filament-shield.custom_permissions' => array_replace($packagePermissions, $hostPermissions),
            'filament-shield.shield_resource.tabs.custom_permissions' => true,
        ]);
    }

    private function configureMailSender(): void
    {
        try {
            $setting = SiteSetting::query()->first();
        } catch (\Throwable) {
            return;
        }

        if (! $setting instanceof SiteSetting) {
            return;
        }

        $fromAddress = $setting->getRawOriginal('mail_from_email');
        $fromName = $setting->getRawOriginal('mail_from_name');

        config([
            'mail.from.address' => filled($fromAddress) ? $fromAddress : config('mail.from.address'),
            'mail.from.name' => filled($fromName) ? $fromName : config('mail.from.name'),
        ]);
    }

    private function synchronizeApplicationLocales(): void
    {
        config([
            'app.locale' => Locales::default(),
            'app.fallback_locale' => Locales::fallback(),
            'app.supported_locales' => Locales::supported(),
        ]);
    }

    private function synchronizeAuthModel(): void
    {
        $configuredModel = config('auth.providers.users.model');

        if (is_string($configuredModel) && $configuredModel !== '' && class_exists($configuredModel)) {
            return;
        }

        config([
            'auth.providers.users.model' => CommeroUser::class,
        ]);
    }

    private function hostApplicationHasPanelProvider(): bool
    {
        $filamentProvidersPath = app_path('Providers/Filament');

        if (! is_dir($filamentProvidersPath)) {
            return false;
        }

        return File::glob($filamentProvidersPath.'/*PanelProvider.php') !== [];
    }

    private function registerConsoleCommands(): void
    {
        if (! $this->app->runningInConsole()) {
            return;
        }

        $this->commands([
            InstallCommand::class,
            GenerateMediaCommand::class,
        ]);
    }

    private function configureMediaLibrary(): void
    {
        if (! is_array(config('filesystems.disks.private'))) {
            $privateDisk = (array) config('filesystems.disks.local', []);
            unset($privateDisk['url'], $privateDisk['serve']);
            $privateDisk['visibility'] = 'private';
            config(['filesystems.disks.private' => $privateDisk]);
        }

        config([
            'media-library.disk_name' => config('commero.media.original_disk', 'private'),
            'media-library.conversions_disk_name' => config('commero.media.conversion_disk', 'public'),
            'media-library.queue_connection_name' => config('commero.media.queue.connection') ?: config('queue.default'),
            'media-library.queue_name' => config('commero.media.queue.queue', 'media'),
        ]);
    }

    protected function resolveConfiguredClass(string $configKey, string $fallback): string
    {
        $configured = config($configKey, $fallback);

        return is_string($configured) && class_exists($configured)
            ? $configured
            : $fallback;
    }

    private function registerContentBlockInfrastructure(): void
    {
        $this->app->bind(ContentBlockRegistry::class, fn () => $this->app->make(
            $this->resolveConfiguredClass(
                'commero.content_blocks.registry',
                EmptyContentBlockRegistry::class,
            )
        ));

        $this->app->bind(ContentBlockHydrator::class, fn () => $this->app->make(
            $this->resolveConfiguredClass(
                'commero.content_blocks.hydrator',
                NullContentBlockHydrator::class,
            )
        ));
    }

    private function registerPolicies(): void
    {
        $policyDir = $this->packagePath('src/Policies');

        foreach (File::glob($policyDir.'/*Policy.php') as $policyFile) {
            $policyBaseName = pathinfo($policyFile, PATHINFO_FILENAME);
            $modelBaseName = str_replace('Policy', '', $policyBaseName);
            $packagePolicyClass = 'Commero\\Policies\\'.$policyBaseName;
            $appPolicyClass = 'App\\Policies\\'.$policyBaseName;
            $policyClass = is_file(app_path('Policies/'.$policyBaseName.'.php')) && class_exists($appPolicyClass)
                ? $appPolicyClass
                : $packagePolicyClass;

            if ($modelBaseName === 'Role') {
                Gate::policy(Role::class, $policyClass);

                continue;
            }

            $packageModelClass = 'Commero\\Models\\'.$modelBaseName;
            $appModelClass = 'App\\Models\\'.$modelBaseName;

            if (class_exists($packageModelClass)) {
                Gate::policy($packageModelClass, $policyClass);
            }

            if (class_exists($appModelClass)) {
                Gate::policy($appModelClass, $policyClass);
            }
        }
    }

    private function registerMiddleware(): void
    {
        $this->app['router']->pushMiddlewareToGroup('web', SetCountryFromUrl::class);
    }
}
