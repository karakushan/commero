<?php

namespace Commero\Interfaces\Filament\Pages;

use BezhanSalleh\FilamentShield\Traits\HasPageShield;
use Commero\Forms\Components\StoreLocationPicker;
use Commero\Marketing\GoogleShopping\GoogleShoppingFeed;
use Commero\Models\Page as CmsPage;
use Commero\Models\SiteSetting;
use Commero\Rules\FlexibleUrl;
use Commero\Support\EntityLinkService;
use Commero\Support\Filament\AdminLocales;
use Commero\Support\Locales;
use Commero\Support\Seo\SitemapBuilder;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Validation\ValidationException;

class SiteSettings extends Page
{
    use HasPageShield;

    protected const ACTIVE_LOCALE_FIELD = 'active_locale_context';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-cog-6-tooth';

    protected static ?int $navigationSort = 1;

    protected string $view = 'commero::filament.pages.site-settings';

    public ?array $data = [];

    public string $activeLocale = '';

    public function mount(): void
    {
        $this->activeLocale = $this->resolveActiveLocale();
        $this->form->fill($this->getFormState());
    }

    /**
     * Top-level form sections shown on this page; null shows all of them.
     *
     * @var array<int, string>|null
     */
    protected static ?array $groupSections = ['general_section', 'price_currency_section'];

    /**
     * Settings pages, one per group, to register in a Filament panel.
     *
     * @return array<int, class-string<Page>>
     */
    public static function pages(): array
    {
        return [
            SiteSettings::class,
            SiteSettings\ContactSettings::class,
            SiteSettings\MailSettings::class,
            SiteSettings\CheckoutSettings::class,
            SiteSettings\SeoSettings::class,
        ];
    }

    public static function getNavigationLabel(): string
    {
        return __('commero::admin.resources.site_setting.navigation');
    }

    /**
     * Every group page is guarded by the permission of the main settings page.
     */
    protected static function getPagePermission(): ?string
    {
        $page = \BezhanSalleh\FilamentShield\Facades\FilamentShield::getPages()[SiteSettings::class] ?? null;

        return $page ? array_key_first($page['permissions']) : null;
    }

    /**
     * @param  array<string, mixed>  $sections
     * @return array<int, mixed>
     */
    protected function onlyGroupSections(array $sections): array
    {
        if (static::$groupSections === null) {
            return array_values($sections);
        }

        return array_values(array_filter(
            $sections,
            fn (string $key): bool => $key === 'active_locale' || in_array($key, static::$groupSections, true),
            ARRAY_FILTER_USE_KEY,
        ));
    }

    public static function getNavigationGroup(): string|\UnitEnum|null
    {
        return __('commero::admin.navigation.system');
    }

    public function getTitle(): string
    {
        return __('commero::admin.resources.site_setting.navigation').': '.static::getGroupLabel();
    }

    public static function getGroupLabel(): string
    {
        return __('commero::admin.site_setting.groups.general');
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Form::make($this->onlyGroupSections([
                    'active_locale' => Hidden::make(static::ACTIVE_LOCALE_FIELD)
                        ->dehydrated(),
                    'general_section' => Section::make(__('commero::admin.site_setting.general_section'))
                        ->schema([
                            TextInput::make('site_name')->label(__('commero::admin.site_setting.site_name'))->maxLength(255),
                            FileUpload::make('logo_path')
                                ->label(__('commero::admin.site_setting.logo_path'))
                                ->disk('public')
                                ->directory('settings')
                                ->visibility('public')
                                ->image(),
                            FileUpload::make('footer_logo_path')
                                ->label(__('commero::admin.site_setting.footer_logo_path'))
                                ->disk('public')
                                ->directory('settings')
                                ->visibility('public')
                                ->image(),
                            FileUpload::make('favicon_svg_path')
                                ->label(__('commero::admin.site_setting.favicon_svg_path'))
                                ->disk('public')
                                ->directory('settings/favicons')
                                ->visibility('public')
                                ->acceptedFileTypes(['image/svg+xml'])
                                ->helperText(__('commero::admin.site_setting.favicon_svg_path_hint')),
                            FileUpload::make('favicon_png_path')
                                ->label(__('commero::admin.site_setting.favicon_png_path'))
                                ->disk('public')
                                ->directory('settings/favicons')
                                ->visibility('public')
                                ->acceptedFileTypes(['image/png'])
                                ->image()
                                ->helperText(__('commero::admin.site_setting.favicon_png_path_hint')),
                        ])
                        ->columns(2),
                    'mail_section' => Section::make(__('commero::admin.site_setting.mail_section'))
                        ->visible(fn (): bool => $this->activeLocale === Locales::default())
                        ->schema([
                            TextInput::make('mail_from_email')
                                ->label(__('commero::admin.site_setting.mail_from_email'))
                                ->email()
                                ->maxLength(255)
                                ->helperText(__('commero::admin.site_setting.mail_from_email_hint')),
                            TextInput::make('mail_from_name')
                                ->label(__('commero::admin.site_setting.mail_from_name'))
                                ->maxLength(255)
                                ->helperText(__('commero::admin.site_setting.mail_from_name_hint')),
                        ])
                        ->columns(2),
                    'delivery_section' => Section::make(__('commero::admin.site_setting.delivery_section'))
                        ->schema([
                            Select::make('merchant_return_link')
                                ->label(__('commero::admin.site_setting.merchant_return_link'))
                                ->helperText(__('commero::admin.site_setting.merchant_return_link_hint'))
                                ->placeholder(__('commero::admin.site_setting.merchant_return_link_placeholder'))
                                ->options(fn (): array => $this->getMerchantReturnPolicyPageOptions())
                                ->searchable()
                                ->native(false),
                            TextInput::make('nova_poshta_api_key')
                                ->label(__('commero::admin.site_setting.nova_poshta_api_key'))
                                ->password()
                                ->revealable()
                                ->autocomplete('off')
                                ->helperText(__('commero::admin.site_setting.nova_poshta_api_key_hint'))
                                ->maxLength(255),
                            TextInput::make('nova_post_api_key')
                                ->label(__('commero::admin.site_setting.nova_post_api_key'))
                                ->password()
                                ->revealable()
                                ->autocomplete('off')
                                ->helperText(__('commero::admin.site_setting.nova_post_api_key_hint'))
                                ->maxLength(255),
                        ]),
                    'payments_section' => Section::make(__('commero::admin.site_setting.payments_section'))
                        ->visible(fn (): bool => $this->activeLocale === Locales::default())
                        ->description(fn (): string => __('commero::admin.site_setting.liqpay_hint', ['url' => route('payment.callback', ['gateway' => 'liqpay'])]))
                        ->schema([
                            TextInput::make('liqpay_public_key')
                                ->label(__('commero::admin.site_setting.liqpay_public_key'))
                                ->autocomplete('off')
                                ->maxLength(255),
                            TextInput::make('liqpay_private_key')
                                ->label(__('commero::admin.site_setting.liqpay_private_key'))
                                ->password()
                                ->revealable()
                                ->autocomplete('off')
                                ->maxLength(255),
                            Toggle::make('liqpay_sandbox')
                                ->label(__('commero::admin.site_setting.liqpay_sandbox')),
                        ])
                        ->columns(2),
                    'privat_payparts_section' => Section::make(__('commero::admin.site_setting.privat_payparts_section'))
                        ->visible(fn (): bool => $this->activeLocale === Locales::default())
                        ->description(fn (): string => __('commero::admin.site_setting.privat_payparts_hint', ['url' => route('payment.callback', ['gateway' => 'privat-payparts'])]))
                        ->schema([
                            TextInput::make('privat_payparts_store_id')
                                ->label(__('commero::admin.site_setting.privat_payparts_store_id'))
                                ->autocomplete('off')
                                ->maxLength(255),
                            TextInput::make('privat_payparts_password')
                                ->label(__('commero::admin.site_setting.privat_payparts_password'))
                                ->password()
                                ->revealable()
                                ->autocomplete('off')
                                ->maxLength(255),
                            TextInput::make('privat_payparts_max_parts')
                                ->label(__('commero::admin.site_setting.max_parts'))
                                ->numeric()
                                ->minValue(2)
                                ->maxValue(36)
                                ->placeholder((string) config('commero.payments.privat_payparts.max_parts')),
                            Toggle::make('privat_payparts_hold')
                                ->label(__('commero::admin.site_setting.privat_payparts_hold'))
                                ->helperText(__('commero::admin.site_setting.privat_payparts_hold_hint')),
                        ])
                        ->columns(2),
                    'tracking_section' => Section::make(__('commero::admin.site_setting.tracking_section'))
                        ->visible(fn (): bool => $this->activeLocale === Locales::default())
                        ->description(__('commero::admin.site_setting.tracking_hint'))
                        ->schema([
                            TextInput::make('google_tag_manager_id')
                                ->label(__('commero::admin.site_setting.google_tag_manager_id'))
                                ->placeholder('GTM-XXXXXXX')
                                ->maxLength(64),
                            TextInput::make('google_analytics_id')
                                ->label(__('commero::admin.site_setting.google_analytics_id'))
                                ->placeholder('G-XXXXXXXXXX')
                                ->maxLength(64),
                            TextInput::make('facebook_pixel_id')
                                ->label(__('commero::admin.site_setting.facebook_pixel_id'))
                                ->maxLength(64),
                            Textarea::make('head_code')
                                ->label(__('commero::admin.site_setting.head_code'))
                                ->helperText(__('commero::admin.site_setting.head_code_hint'))
                                ->rows(4)
                                ->columnSpanFull(),
                            Textarea::make('body_code')
                                ->label(__('commero::admin.site_setting.body_code'))
                                ->helperText(__('commero::admin.site_setting.body_code_hint'))
                                ->rows(4)
                                ->columnSpanFull(),
                        ])
                        ->columns(3),
                    'google_shopping_section' => Section::make(__('commero::admin.site_setting.google_shopping_section'))
                        ->visible(fn (): bool => $this->activeLocale === Locales::default())
                        ->description(fn (): string => __('commero::admin.site_setting.google_shopping_hint', ['url' => GoogleShoppingFeed::url()]))
                        ->schema([
                            Toggle::make('google_shopping_enabled')
                                ->label(__('commero::admin.site_setting.google_shopping_enabled')),
                            TextInput::make('google_shopping_category_id')
                                ->label(__('commero::admin.site_setting.google_shopping_category_id'))
                                ->helperText(__('commero::admin.google_shopping.product_category_id_hint'))
                                ->numeric()
                                ->minValue(1),
                        ])
                        ->columns(2),
                    'sitemap_section' => Section::make(__('commero::admin.site_setting.sitemap_section'))
                        ->visible(fn (): bool => $this->activeLocale === Locales::default() && $this->getSitemapOptions() !== [])
                        ->description(fn (): string => __('commero::admin.site_setting.sitemap_hint', ['url' => url('/'.ltrim((string) config('commero.sitemap.index_path', 'sitemap.xml'), '/'))]))
                        ->schema([
                            CheckboxList::make('sitemap_enabled_maps')
                                ->label(__('commero::admin.site_setting.sitemap_enabled_maps'))
                                ->options(fn (): array => $this->getSitemapOptions())
                                ->bulkToggleable()
                                ->columns(2),
                        ]),
                    'monobank_parts_section' => Section::make(__('commero::admin.site_setting.monobank_parts_section'))
                        ->visible(fn (): bool => $this->activeLocale === Locales::default())
                        ->description(fn (): string => __('commero::admin.site_setting.monobank_parts_hint', ['url' => route('payment.callback', ['gateway' => 'monobank-parts'])]))
                        ->schema([
                            TextInput::make('monobank_parts_store_id')
                                ->label(__('commero::admin.site_setting.monobank_parts_store_id'))
                                ->autocomplete('off')
                                ->maxLength(255),
                            TextInput::make('monobank_parts_secret')
                                ->label(__('commero::admin.site_setting.monobank_parts_secret'))
                                ->password()
                                ->revealable()
                                ->autocomplete('off')
                                ->maxLength(255),
                            TextInput::make('monobank_parts_max_parts')
                                ->label(__('commero::admin.site_setting.max_parts'))
                                ->numeric()
                                ->minValue(3)
                                ->maxValue(25)
                                ->placeholder((string) config('commero.payments.monobank_installments.max_parts')),
                            Toggle::make('monobank_parts_sandbox')
                                ->label(__('commero::admin.site_setting.monobank_parts_sandbox')),
                        ])
                        ->columns(2),
                    'price_currency_section' => Section::make(__('commero::admin.site_setting.price_currency_section'))
                        ->schema([
                            Toggle::make('multi_currency_enabled')
                                ->label(__('commero::admin.site_setting.multi_currency_enabled'))
                                ->live(),
                            Select::make('country_source')
                                ->label(__('commero::admin.site_setting.country_source'))
                                ->options([
                                    'cookie' => __('commero::admin.site_setting.country_source_cookie'),
                                    'url' => __('commero::admin.site_setting.country_source_url'),
                                ])
                                ->visible(fn (callable $get): bool => (bool) $get('multi_currency_enabled')),
                            Toggle::make('show_price_decimals')
                                ->label(__('commero::admin.site_setting.show_price_decimals')),
                        ])
                        ->columns(2),
                    'contacts' => Section::make(__('commero::admin.site_setting.contacts'))
                        ->schema([
                            Repeater::make('contacts')
                                ->label(__('commero::admin.site_setting.contacts'))
                                ->schema([
                                    TextInput::make('identifier')
                                        ->label(__('commero::admin.common.identifier'))
                                        ->required()
                                        ->alphaDash()
                                        ->maxLength(50)
                                        ->placeholder('phone')
                                        ->helperText(__('commero::admin.site_setting.contact_identifier_hint')),
                                    FileUpload::make('icon')
                                        ->label(__('commero::admin.common.icon'))
                                        ->disk('public')
                                        ->directory('settings/contacts')
                                        ->visibility('public')
                                        ->image(),
                                    TextInput::make('label')
                                        ->label(__('commero::admin.common.label'))
                                        ->required(fn ($livewire): bool => data_get($livewire, 'activeLocale') === Locales::default()),
                                    TextInput::make('value')
                                        ->label(__('commero::admin.common.value'))
                                        ->required(fn ($livewire): bool => data_get($livewire, 'activeLocale') === Locales::default()),
                                ])
                                ->columns(4)
                                ->columnSpanFull(),
                        ]),
                    'addresses' => Section::make(__('commero::admin.site_setting.addresses'))
                        ->description(__('commero::admin.site_setting.addresses_hint'))
                        ->visible(fn (): bool => $this->activeLocale === Locales::default())
                        ->schema([
                            TextInput::make('google_maps_api_key')
                                ->label(__('commero::admin.site_setting.google_maps_api_key'))
                                ->password()
                                ->revealable()
                                ->autocomplete('off')
                                ->live()
                                ->helperText(__('commero::admin.site_setting.google_maps_api_key_hint'))
                                ->maxLength(2048)
                                ->columnSpanFull(),
                            Repeater::make('addresses')
                                ->label(__('commero::admin.site_setting.addresses'))
                                ->visible(fn (callable $get): bool => filled($get('google_maps_api_key')))
                                ->schema([
                                    TextInput::make('label')
                                        ->label(__('commero::admin.common.label'))
                                        ->helperText(__('commero::admin.site_setting.address_label_hint'))
                                        ->maxLength(255),
                                    Select::make('locale')
                                        ->label(__('commero::admin.site_setting.address_locale'))
                                        ->options(AdminLocales::options())
                                        ->default(Locales::default())
                                        ->required(),
                                    StoreLocationPicker::make('location')
                                        ->label(__('commero::admin.site_setting.address_location_picker'))
                                        ->columnSpanFull(),
                                ])
                                ->columns(2)
                                ->columnSpanFull(),
                        ]),
                    'social_links' => Section::make(__('commero::admin.site_setting.social_links'))
                        ->schema([
                            Repeater::make('social_links')
                                ->label(__('commero::admin.site_setting.social_links'))
                                ->schema([
                                    TextInput::make('identifier')
                                        ->label(__('commero::admin.common.identifier'))
                                        ->required()
                                        ->alphaDash()
                                        ->maxLength(50)
                                        ->placeholder('instagram')
                                        ->helperText(__('commero::admin.site_setting.social_identifier_hint')),
                                    FileUpload::make('icon')
                                        ->label(__('commero::admin.common.icon'))
                                        ->disk('public')
                                        ->directory('settings/social-links')
                                        ->visibility('public')
                                        ->image(),
                                    TextInput::make('label')
                                        ->label(__('commero::admin.common.label'))
                                        ->required(fn ($livewire): bool => data_get($livewire, 'activeLocale') === Locales::default()),
                                    TextInput::make('url')
                                        ->label(__('commero::admin.common.url'))
                                        ->rule(new FlexibleUrl)
                                        ->validationAttribute(__('commero::admin.common.url'))
                                        ->validationMessages([
                                            'required' => __('commero::validation.required', ['attribute' => __('commero::admin.common.url')]),
                                        ])
                                        ->required(fn ($livewire): bool => data_get($livewire, 'activeLocale') === Locales::default()),
                                ])
                                ->columns(4)
                                ->columnSpanFull(),
                        ]),
                ]))
                    ->livewireSubmitHandler('save')
                    ->footer([
                        Actions::make([
                            Action::make('save')
                                ->label(__('commero::admin.common.save'))
                                ->submit('save')
                                ->keyBindings(['mod+s']),
                        ]),
                    ]),
            ])
            ->record($this->getRecord())
            ->statePath('data');
    }

    public function save(): void
    {
        // A group page renders only part of the form: keep every field it does
        // not show at its stored value.
        $data = array_replace($this->getFormState(), $this->form->getState());
        $activeLocale = $this->resolveActiveLocale($data[static::ACTIVE_LOCALE_FIELD] ?? null);

        $this->ensureUniqueIdentifiers($data['contacts'] ?? [], 'contacts');
        $this->ensureUniqueIdentifiers($data['social_links'] ?? [], 'social_links');

        $record = $this->getRecord() ?? new SiteSetting;
        $record->fill($this->prepareRecordData($record, $data, $activeLocale));
        $record->save();

        if ($record->wasRecentlyCreated) {
            $this->form->record($record)->saveRelationships();
        }

        $this->activeLocale = $activeLocale;
        $this->form->fill($this->getFormState($record));

        Notification::make()
            ->success()
            ->title(__('commero::admin.site_setting.saved'))
            ->send();
    }

    protected function getRecord(): ?SiteSetting
    {
        return SiteSetting::query()->first();
    }

    protected function getMerchantReturnPolicyPageOptions(): array
    {
        $locale = $this->resolveActiveLocale();
        $pages = CmsPage::query()
            ->published()
            ->whereHas('translations', fn ($query) => $query->where('locale', $locale))
            ->with(['translations' => fn ($query) => $query->where('locale', $locale)])
            ->orderBy('sort')
            ->orderBy('id')
            ->get();
        $pageLinks = app(EntityLinkService::class);

        $options = [];

        foreach ($pages as $page) {
            $translation = $page->translations->firstWhere('locale', $locale);

            if (! $translation || blank($translation->slug)) {
                continue;
            }

            $pageUrl = $pageLinks->pageUrl($page, $locale);

            if (filled($pageUrl)) {
                $options[url($pageUrl)] = $translation->title;
            }
        }

        $currentValue = $this->getRecord()?->getMerchantReturnLinkForLocale($locale, false);

        if (filled($currentValue) && ! array_key_exists($currentValue, $options)) {
            $options = [
                $currentValue => __('commero::admin.site_setting.merchant_return_link_saved_value', [
                    'url' => $currentValue,
                ]),
            ] + $options;
        }

        return $options;
    }

    public function updatedActiveLocale(?string $locale): void
    {
        $this->activeLocale = in_array($locale, AdminLocales::supported(), true)
            ? (string) $locale
            : Locales::default();

        data_set($this, 'data.'.static::ACTIVE_LOCALE_FIELD, $this->activeLocale);
    }

    protected function ensureUniqueIdentifiers(array $items, string $key): void
    {
        $duplicates = collect($items)
            ->pluck('identifier')
            ->filter()
            ->map(fn (string $identifier): string => mb_strtolower(trim($identifier)))
            ->duplicates()
            ->unique()
            ->values();

        if ($duplicates->isEmpty()) {
            return;
        }

        throw ValidationException::withMessages([
            "data.{$key}" => __('commero::admin.site_setting.identifier_unique', [
                'identifiers' => $duplicates->implode(', '),
            ]),
        ]);
    }

    /**
     * Configured sitemaps: map key => its public path.
     *
     * @return array<string, string>
     */
    protected function getSitemapOptions(): array
    {
        return collect((array) config('commero.sitemap.maps', []))
            ->mapWithKeys(fn (mixed $path, mixed $map): array => [(string) $map => '/'.ltrim((string) $path, '/')])
            ->all();
    }

    /**
     * Store the switched-off maps, so maps added to the config later start enabled.
     * Maps no longer in the config keep their saved state.
     *
     * @param  array<int, mixed>  $enabled
     * @param  array<int, mixed>  $previouslyDisabled
     * @return array<int, string>|null
     */
    protected function disabledSitemapMaps(array $enabled, array $previouslyDisabled): ?array
    {
        $configured = array_keys($this->getSitemapOptions());
        $enabled = array_map('strval', $enabled);

        $disabled = array_values(array_unique([
            ...array_diff($configured, $enabled),
            ...array_diff(array_map('strval', $previouslyDisabled), $configured),
        ]));

        return $disabled === [] ? null : $disabled;
    }

    protected function getFormState(?SiteSetting $record = null): array
    {
        $record ??= $this->getRecord();
        $activeLocale = $this->resolveActiveLocale();

        return [
            static::ACTIVE_LOCALE_FIELD => $activeLocale,
            'site_name' => $record?->getSiteNameForLocale($activeLocale, false),
            'merchant_return_link' => $record?->getMerchantReturnLinkForLocale($activeLocale, false),
            'mail_from_email' => $record?->getRawOriginal('mail_from_email'),
            'mail_from_name' => $record?->getRawOriginal('mail_from_name'),
            'logo_path' => $record?->getLogoPathForLocale($activeLocale, false),
            'footer_logo_path' => $record?->getFooterLogoPathForLocale($activeLocale, false),
            'favicon_svg_path' => $record?->getRawOriginal('favicon_svg_path'),
            'favicon_png_path' => $record?->getRawOriginal('favicon_png_path'),
            'nova_poshta_api_key' => $record?->getAttribute('nova_poshta_api_key'),
            'nova_post_api_key' => $record?->getAttribute('nova_post_api_key'),
            'google_maps_api_key' => $record?->getAttribute('google_maps_api_key'),
            'liqpay_public_key' => $record?->getAttribute('liqpay_public_key'),
            'liqpay_private_key' => $record?->getAttribute('liqpay_private_key'),
            'liqpay_sandbox' => (bool) $record?->getRawOriginal('liqpay_sandbox'),
            'privat_payparts_store_id' => $record?->getAttribute('privat_payparts_store_id'),
            'privat_payparts_password' => $record?->getAttribute('privat_payparts_password'),
            'privat_payparts_hold' => (bool) ($record?->getRawOriginal('privat_payparts_hold') ?? true),
            'privat_payparts_max_parts' => $record?->getRawOriginal('privat_payparts_max_parts'),
            'monobank_parts_store_id' => $record?->getAttribute('monobank_parts_store_id'),
            'monobank_parts_secret' => $record?->getAttribute('monobank_parts_secret'),
            'monobank_parts_sandbox' => (bool) $record?->getRawOriginal('monobank_parts_sandbox'),
            'monobank_parts_max_parts' => $record?->getRawOriginal('monobank_parts_max_parts'),
            'google_tag_manager_id' => $record?->getRawOriginal('google_tag_manager_id'),
            'google_analytics_id' => $record?->getRawOriginal('google_analytics_id'),
            'facebook_pixel_id' => $record?->getRawOriginal('facebook_pixel_id'),
            'head_code' => $record?->getRawOriginal('head_code'),
            'body_code' => $record?->getRawOriginal('body_code'),
            'google_shopping_enabled' => (bool) ($record?->getRawOriginal('google_shopping_enabled') ?? true),
            'google_shopping_category_id' => $record?->getRawOriginal('google_shopping_category_id'),
            'sitemap_enabled_maps' => array_values(array_diff(
                array_keys($this->getSitemapOptions()),
                array_map('strval', (array) ($record?->sitemap_disabled_maps ?? [])),
            )),
            'contacts' => $record?->getEditableContactsForLocale($activeLocale) ?? [],
            'addresses' => collect($record?->getEditableAddresses() ?? [])
                ->map(fn (array $item): array => [
                    'label' => $item['label'] ?? null,
                    'locale' => $item['locale'] ?? Locales::default(),
                    'location' => [
                        'address' => $item['address'] ?? null,
                        'coordinates' => $item['coordinates'] ?? null,
                    ],
                ])
                ->values()
                ->all(),
            'social_links' => $record?->getEditableSocialLinksForLocale($activeLocale) ?? [],
            'multi_currency_enabled' => (bool) $record?->getRawOriginal('multi_currency_enabled'),
            'country_source' => $record?->country_source,
            'show_price_decimals' => (bool) $record?->getRawOriginal('show_price_decimals'),
        ];
    }

    protected function prepareRecordData(SiteSetting $record, array $data, string $activeLocale): array
    {
        $preparedData = [
            'mail_from_email' => $this->normalizeTextValue($data['mail_from_email'] ?? $record->getRawOriginal('mail_from_email')),
            'mail_from_name' => $this->normalizeTextValue($data['mail_from_name'] ?? $record->getRawOriginal('mail_from_name')),
            'favicon_svg_path' => $this->normalizeTextValue($data['favicon_svg_path'] ?? null),
            'favicon_png_path' => $this->normalizeTextValue($data['favicon_png_path'] ?? null),
            'nova_poshta_api_key' => $data['nova_poshta_api_key'] ?? null,
            'nova_post_api_key' => array_key_exists('nova_post_api_key', $data) ? $this->normalizeTextValue($data['nova_post_api_key']) : $record->nova_post_api_key,
            'google_maps_api_key' => $data['google_maps_api_key'] ?? null,
            'liqpay_public_key' => array_key_exists('liqpay_public_key', $data) ? $this->normalizeTextValue($data['liqpay_public_key']) : $record->liqpay_public_key,
            'liqpay_private_key' => array_key_exists('liqpay_private_key', $data) ? $this->normalizeTextValue($data['liqpay_private_key']) : $record->liqpay_private_key,
            'liqpay_sandbox' => array_key_exists('liqpay_sandbox', $data) ? (bool) $data['liqpay_sandbox'] : (bool) $record->liqpay_sandbox,
            'privat_payparts_store_id' => array_key_exists('privat_payparts_store_id', $data) ? $this->normalizeTextValue($data['privat_payparts_store_id']) : $record->privat_payparts_store_id,
            'privat_payparts_password' => array_key_exists('privat_payparts_password', $data) ? $this->normalizeTextValue($data['privat_payparts_password']) : $record->privat_payparts_password,
            'privat_payparts_hold' => array_key_exists('privat_payparts_hold', $data) ? (bool) $data['privat_payparts_hold'] : (bool) ($record->privat_payparts_hold ?? true),
            'privat_payparts_max_parts' => array_key_exists('privat_payparts_max_parts', $data) ? (((int) $data['privat_payparts_max_parts']) ?: null) : $record->privat_payparts_max_parts,
            'monobank_parts_store_id' => array_key_exists('monobank_parts_store_id', $data) ? $this->normalizeTextValue($data['monobank_parts_store_id']) : $record->monobank_parts_store_id,
            'monobank_parts_secret' => array_key_exists('monobank_parts_secret', $data) ? $this->normalizeTextValue($data['monobank_parts_secret']) : $record->monobank_parts_secret,
            'monobank_parts_sandbox' => array_key_exists('monobank_parts_sandbox', $data) ? (bool) $data['monobank_parts_sandbox'] : (bool) $record->monobank_parts_sandbox,
            'monobank_parts_max_parts' => array_key_exists('monobank_parts_max_parts', $data) ? (((int) $data['monobank_parts_max_parts']) ?: null) : $record->monobank_parts_max_parts,
            'google_tag_manager_id' => array_key_exists('google_tag_manager_id', $data) ? $this->normalizeTextValue($data['google_tag_manager_id']) : $record->google_tag_manager_id,
            'google_analytics_id' => array_key_exists('google_analytics_id', $data) ? $this->normalizeTextValue($data['google_analytics_id']) : $record->google_analytics_id,
            'facebook_pixel_id' => array_key_exists('facebook_pixel_id', $data) ? $this->normalizeTextValue($data['facebook_pixel_id']) : $record->facebook_pixel_id,
            'head_code' => array_key_exists('head_code', $data) ? $this->normalizeTextValue($data['head_code']) : $record->head_code,
            'body_code' => array_key_exists('body_code', $data) ? $this->normalizeTextValue($data['body_code']) : $record->body_code,
            'google_shopping_enabled' => array_key_exists('google_shopping_enabled', $data) ? (bool) $data['google_shopping_enabled'] : (bool) ($record->google_shopping_enabled ?? true),
            'google_shopping_category_id' => array_key_exists('google_shopping_category_id', $data) ? (((int) $data['google_shopping_category_id']) ?: null) : $record->google_shopping_category_id,
            'sitemap_disabled_maps' => array_key_exists('sitemap_enabled_maps', $data)
                ? $this->disabledSitemapMaps((array) $data['sitemap_enabled_maps'], (array) ($record->sitemap_disabled_maps ?? []))
                : $record->sitemap_disabled_maps,
            'multi_currency_enabled' => (bool) ($data['multi_currency_enabled'] ?? false),
            'country_source' => $data['multi_currency_enabled'] ? ($data['country_source'] ?? null) : null,
            'show_price_decimals' => (bool) ($data['show_price_decimals'] ?? false),
        ];

        if (Locales::isDefault($activeLocale)) {
            $preparedData['site_name'] = $this->normalizeTextValue($data['site_name'] ?? null);
            $preparedData['merchant_return_link'] = $this->normalizeTextValue($data['merchant_return_link'] ?? null);
            $preparedData['logo_path'] = $this->normalizeTextValue($data['logo_path'] ?? null);
            $preparedData['footer_logo_path'] = $this->normalizeTextValue($data['footer_logo_path'] ?? null);
            $preparedData['contacts'] = $this->normalizeLocalizedItems($data['contacts'] ?? [], ['label', 'value']);
            $preparedData['addresses'] = $this->normalizeAddresses($data['addresses'] ?? []);
            $preparedData['social_links'] = $this->normalizeLocalizedItems($data['social_links'] ?? [], ['label', 'url']);

            return $preparedData;
        }

        $siteNameTranslations = $record->site_name_translations ?? [];
        $merchantReturnLinkTranslations = $record->merchant_return_link_translations ?? [];
        $logoPathTranslations = $record->logo_path_translations ?? [];
        $footerLogoPathTranslations = $record->footer_logo_path_translations ?? [];
        $contactsTranslations = $record->contacts_translations ?? [];
        $socialLinksTranslations = $record->social_links_translations ?? [];

        $siteNameTranslations[$activeLocale] = $this->normalizeTextValue($data['site_name'] ?? null);
        $merchantReturnLinkTranslations[$activeLocale] = $this->normalizeTextValue($data['merchant_return_link'] ?? null);
        $logoPathTranslations[$activeLocale] = $this->normalizeTextValue($data['logo_path'] ?? null);
        $footerLogoPathTranslations[$activeLocale] = $this->normalizeTextValue($data['footer_logo_path'] ?? null);
        $contactsTranslations[$activeLocale] = $this->normalizeLocalizedItems($data['contacts'] ?? [], ['label', 'value']);
        $socialLinksTranslations[$activeLocale] = $this->normalizeLocalizedItems($data['social_links'] ?? [], ['label', 'url']);

        $preparedData['site_name_translations'] = $this->filterEmptyTranslationValues($siteNameTranslations);
        $preparedData['merchant_return_link_translations'] = $this->filterEmptyTranslationValues($merchantReturnLinkTranslations);
        $preparedData['logo_path_translations'] = $this->filterEmptyTranslationValues($logoPathTranslations);
        $preparedData['footer_logo_path_translations'] = $this->filterEmptyTranslationValues($footerLogoPathTranslations);
        $preparedData['contacts_translations'] = $this->filterEmptyTranslationItemLists($contactsTranslations, ['label', 'value']);
        $preparedData['social_links_translations'] = $this->filterEmptyTranslationItemLists($socialLinksTranslations, ['label', 'url']);

        return $preparedData;
    }

    protected function filterEmptyTranslationValues(array $translations): array
    {
        return collect($translations)
            ->map(fn (mixed $value): ?string => $this->normalizeTextValue($value))
            ->filter(fn (mixed $value): bool => filled($value))
            ->all();
    }

    protected function filterEmptyTranslationItemLists(array $translations, array $translatableFields): array
    {
        return collect($translations)
            ->map(function (mixed $items) use ($translatableFields): array {
                return collect($this->normalizeLocalizedItems((array) $items, $translatableFields))
                    ->filter(function (array $item) use ($translatableFields): bool {
                        foreach ($translatableFields as $field) {
                            if (filled($item[$field] ?? null)) {
                                return true;
                            }
                        }

                        return false;
                    })
                    ->values()
                    ->all();
            })
            ->filter(fn (array $items): bool => $items !== [])
            ->all();
    }

    protected function normalizeLocalizedItems(array $items, array $translatableFields): array
    {
        return collect($items)
            ->map(function (mixed $item) use ($translatableFields): ?array {
                if (! is_array($item)) {
                    return null;
                }

                $identifier = $this->normalizeTextValue($item['identifier'] ?? null);

                if (! filled($identifier)) {
                    return null;
                }

                $normalized = [
                    'identifier' => $identifier,
                    'icon' => $this->normalizeTextValue($item['icon'] ?? null),
                ];

                foreach ($translatableFields as $field) {
                    $normalized[$field] = $this->normalizeTextValue($item[$field] ?? null);
                }

                return $normalized;
            })
            ->filter()
            ->values()
            ->all();
    }

    protected function normalizeAddresses(array $items): array
    {
        return collect($items)
            ->map(function (mixed $item): ?array {
                if (! is_array($item)) {
                    return null;
                }

                $label = $this->normalizeTextValue($item['label'] ?? null);
                $location = is_array($item['location'] ?? null) ? $item['location'] : [];
                $address = $this->normalizeTextValue($location['address'] ?? $item['address'] ?? null);
                $coordinates = $this->normalizeTextValue($location['coordinates'] ?? $item['coordinates'] ?? null);

                if (! filled($label) && ! filled($address) && ! filled($coordinates)) {
                    return null;
                }

                return [
                    'label' => $label,
                    'address' => $address,
                    'coordinates' => $coordinates,
                    'locale' => Locales::resolve($this->normalizeTextValue($item['locale'] ?? null) ?? Locales::default()),
                ];
            })
            ->filter()
            ->values()
            ->all();
    }

    protected function resolveActiveLocale(?string $locale = null): string
    {
        $locale = $locale
            ?? data_get($this, 'data.'.static::ACTIVE_LOCALE_FIELD)
            ?? request()->query('lang')
            ?? $this->activeLocale;

        if (! in_array($locale, AdminLocales::supported(), true)) {
            $locale = Locales::default();
        }

        return $locale;
    }

    protected function normalizeTextValue(mixed $value): ?string
    {
        $value = is_string($value) ? trim($value) : null;

        return filled($value) ? $value : null;
    }
}
