<?php

namespace Commero\Interfaces\Filament\Resources;

use Commero\Interfaces\Filament\Resources\ProductResource\Pages;
use Commero\Models\AttributeOption;
use Commero\Models\Category;
use Commero\Models\CategoryTranslation;
use Commero\Models\Currency;
use Commero\Models\PageTranslation;
use Commero\Models\PostCategoryTranslation;
use Commero\Models\PostTranslation;
use Commero\Models\Product;
use Commero\Models\ProductAttribute;
use Commero\Models\ProductTranslation;
use Commero\Models\SiteSetting;
use Commero\Support\Filament\AdminLocales;
use Commero\Support\Filament\RichContentCustomBlocks\VideoEmbedBlock;
use Commero\Support\Filament\RichEditorCustomBlockAction;
use Commero\Support\Filament\RichEditorDocumentNormalizer;
use Commero\Support\Filament\RichEditorImageAction;
use Commero\Support\Locales;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\RichEditor\RichEditorTool;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

class ProductResource extends AdminResource
{
    protected static ?string $model = Product::class;

    protected static ?int $navigationSort = 1;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-shopping-bag';

    public static function getNavigationLabel(): string
    {
        return __('commero::admin.resources.product.navigation');
    }

    public static function getNavigationGroup(): string|\UnitEnum|null
    {
        return __('commero::admin.navigation.catalog');
    }

    public static function getModelLabel(): string
    {
        return __('commero::admin.resources.product.singular');
    }

    public static function getPluralModelLabel(): string
    {
        return __('commero::admin.resources.product.plural');
    }

    protected static function requiresSku(mixed $livewire): bool
    {
        return $livewire instanceof Pages\EditProduct && (bool) config('commero.products.sku_required', true);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Hidden::make('active_locale_context')
                ->dehydrated(),
            Tabs::make('Product Tabs')
                ->columnSpanFull()
                ->tabs([
                    Tabs\Tab::make(__('commero::admin.product.tabs.main'))
                        ->icon('heroicon-o-information-circle')
                        ->schema([
                            ...static::mainTranslationSections(),
                            Select::make('brand_id')
                                ->label(__('commero::admin.product.brand_id'))
                                ->relationship(
                                    'brand',
                                    'name',
                                    fn (Builder $query): Builder => $query->withTranslationsFor(app()->getLocale()),
                                )
                                ->searchable()
                                ->preload()
                                ->columnSpan(1),
                            Select::make('status')
                                ->options([
                                    'draft' => __('commero::admin.product.status.draft'),
                                    'published' => __('commero::admin.product.status.published'),
                                ])
                                ->label(__('commero::admin.common.status'))
                                ->required()
                                ->default('draft')
                                ->columnSpan(1),
                            Select::make('type')
                                ->options([
                                    'simple' => __('commero::admin.product.type.simple'),
                                    'variant' => __('commero::admin.product.type.variant'),
                                ])
                                ->label(__('commero::admin.common.type'))
                                ->required()
                                ->default('simple')
                                ->live()
                                ->columnSpan(1),
                            TextInput::make('sku')
                                ->label(__('commero::admin.common.sku'))
                                ->nullable()
                                ->dehydrateStateUsing(fn (?string $state): ?string => filled($state) ? trim($state) : null)
                                ->required(fn ($livewire): bool => static::requiresSku($livewire))
                                ->unique(ignoreRecord: true)
                                ->visible(fn (callable $get): bool => $get('type') === 'simple')
                                ->columnSpan(1),
                            TextInput::make('price')
                                ->label(__('commero::admin.common.price'))
                                ->numeric()
                                ->inputMode('decimal')
                                ->minValue(0)
                                ->required()
                                ->visible(fn (callable $get): bool => $get('type') === 'simple')
                                ->hidden(fn ($livewire): bool => (bool) data_get($livewire, 'data.multi_currency_code') && data_get($livewire, 'data.multi_currency_code') !== Currency::getBaseCode())
                                ->columnSpan(1),
                            TextInput::make('old_price')
                                ->label(__('commero::admin.product.variants.old_price'))
                                ->numeric()
                                ->inputMode('decimal')
                                ->minValue(0)
                                ->visible(fn (callable $get): bool => $get('type') === 'simple')
                                ->hidden(fn ($livewire): bool => (bool) data_get($livewire, 'data.multi_currency_code') && data_get($livewire, 'data.multi_currency_code') !== Currency::getBaseCode())
                                ->columnSpan(1),
                            Select::make('stock_status')
                                ->label(__('commero::admin.common.availability'))
                                ->options([
                                    'in_stock' => __('commero::admin.product.stock_status.in_stock'),
                                    'out_of_stock' => __('commero::admin.product.stock_status.out_of_stock'),
                                    'preorder' => __('commero::admin.product.stock_status.preorder'),
                                    'always_in_stock' => __('commero::admin.product.stock_status.always_in_stock'),
                                ])
                                ->default('always_in_stock')
                                ->afterStateHydrated(function (Select $component, ?string $state): void {
                                    $component->state($state ?? 'always_in_stock');
                                })
                                ->dehydrateStateUsing(fn (?string $state): ?string => $state === 'always_in_stock' ? null : $state)
                                ->required()
                                ->live()
                                ->columnSpan(1),
                            TextInput::make('stock_qty')
                                ->label(__('commero::admin.common.stock_quantity'))
                                ->numeric()
                                ->integer()
                                ->minValue(1)
                                ->default(1)
                                ->required(fn (callable $get): bool => $get('stock_status') === 'in_stock')
                                ->visible(fn (callable $get): bool => $get('stock_status') === 'in_stock')
                                ->dehydrated(fn (callable $get): bool => $get('stock_status') === 'in_stock')
                                ->columnSpan(1),
                            Select::make('category_ids')
                                ->label(__('commero::admin.product.category_ids'))
                                ->multiple()
                                ->options(fn (): array => static::getLocalizedHierarchySelectOptions(Category::class))
                                ->getOptionLabelFromRecordUsing(fn (Category $record): string => static::formatLocalizedHierarchySelectLabel($record))
                                ->preload()
                                ->optionsLimit(500)
                                ->searchable()
                                ->columnSpanFull(),
                            Select::make('multi_currency_code')
                                ->label(__('commero::admin.product.multi_currency.select_currency'))
                                ->options(function (): array {
                                    return Currency::orderBy('sort')
                                        ->get()
                                        ->mapWithKeys(fn (Currency $currency): array => [$currency->code => "{$currency->code} ({$currency->symbol})"])
                                        ->all();
                                })
                                ->live()
                                ->visible(function (): bool {
                                    return SiteSetting::query()->first()?->isMultiCurrencyEnabled() ?? false;
                                })
                                ->columnSpan(1),
                            TextInput::make('multi_currency_price')
                                ->label(fn ($livewire): string => __('commero::admin.product.multi_currency.price_in', [
                                    'currency' => data_get($livewire, 'data.multi_currency_code', ''),
                                ]))
                                ->numeric()
                                ->inputMode('decimal')
                                ->minValue(0)
                                ->visible(fn (callable $get): bool => filled($get('multi_currency_code')) && $get('multi_currency_code') !== Currency::getBaseCode())
                                ->columnSpan(1),
                            TextInput::make('multi_currency_old_price')
                                ->label(fn ($livewire): string => __('commero::admin.product.multi_currency.old_price_in', [
                                    'currency' => data_get($livewire, 'data.multi_currency_code', ''),
                                ]))
                                ->numeric()
                                ->inputMode('decimal')
                                ->minValue(0)
                                ->visible(fn (callable $get): bool => filled($get('multi_currency_code')) && $get('multi_currency_code') !== Currency::getBaseCode())
                                ->columnSpan(1),
                        ])->columns(3),
                    Tabs\Tab::make(__('commero::admin.product.tabs.gallery'))
                        ->icon('heroicon-o-photo')
                        ->schema([
                            FileUpload::make('gallery_uploads')
                                ->label(__('commero::admin.product.gallery.bulk_upload'))
                                ->helperText(__('commero::admin.product.gallery.bulk_upload_hint'))
                                ->disk('public')
                                ->directory('catalog/products/manual')
                                ->visibility('public')
                                ->image()
                                ->multiple()
                                ->reorderable()
                                ->appendFiles()
                                ->columnSpanFull(),
                            Repeater::make('images')->label('Зображення')
                                ->schema([
                                    FileUpload::make('path')
                                        ->label('Файл')
                                        ->disk('public')
                                        ->directory('catalog/products/manual')
                                        ->visibility('public')
                                        ->image()
                                        ->nullable()
                                        ->required(fn ($livewire): bool => $livewire instanceof Pages\EditProduct),
                                    TextInput::make('alt')->label('Alt текст'),
                                    TextInput::make('sort')->label('Сортування')->numeric()->default(10)->required(),
                                    Checkbox::make('is_primary')->label('Головне зображення'),
                                ])
                                ->defaultItems(0)
                                ->columns(2)
                                ->columnSpanFull(),
                        ]),
                    Tabs\Tab::make(__('commero::admin.product.tabs.characteristics'))
                        ->icon('heroicon-o-list-bullet')
                        ->schema([
                            Section::make(__('commero::admin.product.characteristics.section_title'))
                                ->schema([
                                    Repeater::make('attribute_values')
                                        ->label(__('commero::admin.product.characteristics.label'))
                                        ->schema([
                                            Select::make('attribute_id')
                                                ->label(__('commero::admin.product.characteristics.attribute'))
                                                ->options(fn (): array => static::getAttributeSelectOptions())
                                                ->searchable()
                                                ->preload()
                                                ->live()
                                                ->required()
                                                ->disableOptionsWhenSelectedInSiblingRepeaterItems()
                                                ->columnSpan(1),
                                            Checkbox::make('is_priority')
                                                ->label(__('commero::admin.product.characteristics.is_priority'))
                                                ->columnSpan(1),
                                            Select::make('value_option_id')
                                                ->label(__('commero::admin.common.value'))
                                                ->multiple()
                                                ->options(fn (callable $get): array => static::getAttributeOptionSelectOptions($get('attribute_id')))
                                                ->searchable()
                                                ->preload()
                                                ->required(fn (callable $get): bool => in_array(static::getAttributeValueType($get('attribute_id')), ['select', 'option'], true))
                                                ->visible(fn (callable $get): bool => in_array(static::getAttributeValueType($get('attribute_id')), ['select', 'option'], true))
                                                ->columnSpan(1),
                                            Textarea::make('value_string')
                                                ->label(__('commero::admin.common.value'))
                                                ->rows(3)
                                                ->required(fn (callable $get): bool => in_array(static::getAttributeValueType($get('attribute_id')), ['string', 'text'], true))
                                                ->visible(fn (callable $get): bool => in_array(static::getAttributeValueType($get('attribute_id')), ['string', 'text'], true))
                                                ->columnSpan(1),
                                            TextInput::make('value_integer')
                                                ->label(__('commero::admin.common.value'))
                                                ->numeric()
                                                ->required(fn (callable $get): bool => static::getAttributeValueType($get('attribute_id')) === 'integer')
                                                ->visible(fn (callable $get): bool => static::getAttributeValueType($get('attribute_id')) === 'integer')
                                                ->columnSpan(1),
                                            TextInput::make('value_numeric')
                                                ->label(__('commero::admin.common.value'))
                                                ->numeric()
                                                ->inputMode('decimal')
                                                ->required(fn (callable $get): bool => static::getAttributeValueType($get('attribute_id')) === 'numeric')
                                                ->visible(fn (callable $get): bool => static::getAttributeValueType($get('attribute_id')) === 'numeric')
                                                ->columnSpan(1),
                                            Toggle::make('value_boolean')
                                                ->label(__('commero::admin.common.value'))
                                                ->visible(fn (callable $get): bool => static::getAttributeValueType($get('attribute_id')) === 'boolean')
                                                ->columnSpan(1),
                                            Hidden::make('sort'),
                                        ])
                                        ->defaultItems(0)
                                        ->columns(2)
                                        ->collapsible()
                                        ->reorderable()
                                        ->itemLabel(fn (array $state): ?string => static::getAttributeItemLabel($state)),
                                ])
                                ->columnSpanFull(),
                        ]),
                    Tabs\Tab::make(__('commero::admin.product.tabs.variants'))
                        ->icon('heroicon-o-queue-list')
                        ->visible(fn (callable $get): bool => $get('type') === 'variant')
                        ->schema([
                            Section::make(__('commero::admin.product.variants.section_title'))
                                ->schema([
                                    Repeater::make('variants')
                                        ->label(__('commero::admin.product.variants.label'))
                                        ->schema([
                                            TextInput::make('name')
                                                ->label(__('commero::admin.common.name'))
                                                ->required(),
                                            TextInput::make('sku')
                                                ->label(__('commero::admin.common.sku'))
                                                ->nullable()
                                                ->dehydrateStateUsing(fn (?string $state): ?string => filled($state) ? trim($state) : null)
                                                ->required(fn ($livewire): bool => static::requiresSku($livewire)),
                                            TextInput::make('price')
                                                ->label(__('commero::admin.common.price'))
                                                ->numeric()
                                                ->inputMode('decimal')
                                                ->minValue(0)
                                                ->required()
                                                ->hidden(fn ($livewire): bool => (bool) data_get($livewire, 'data.multi_currency_code') && data_get($livewire, 'data.multi_currency_code') !== Currency::getBaseCode()),
                                            TextInput::make('old_price')
                                                ->label(__('commero::admin.product.variants.old_price'))
                                                ->numeric()
                                                ->inputMode('decimal')
                                                ->minValue(0)
                                                ->hidden(fn ($livewire): bool => (bool) data_get($livewire, 'data.multi_currency_code') && data_get($livewire, 'data.multi_currency_code') !== Currency::getBaseCode()),
                                            TextInput::make('multi_currency_price')
                                                ->label(fn ($livewire): string => __('commero::admin.product.multi_currency.price_in', [
                                                    'currency' => data_get($livewire, 'data.multi_currency_code', ''),
                                                ]))
                                                ->numeric()
                                                ->inputMode('decimal')
                                                ->minValue(0)
                                                ->visible(fn ($livewire): bool => (bool) data_get($livewire, 'data.multi_currency_code') && data_get($livewire, 'data.multi_currency_code') !== Currency::getBaseCode()),
                                            TextInput::make('multi_currency_old_price')
                                                ->label(fn ($livewire): string => __('commero::admin.product.multi_currency.old_price_in', [
                                                    'currency' => data_get($livewire, 'data.multi_currency_code', ''),
                                                ]))
                                                ->numeric()
                                                ->inputMode('decimal')
                                                ->minValue(0)
                                                ->visible(fn ($livewire): bool => (bool) data_get($livewire, 'data.multi_currency_code') && data_get($livewire, 'data.multi_currency_code') !== Currency::getBaseCode()),
                                            Select::make('status')
                                                ->label(__('commero::admin.common.availability'))
                                                ->options([
                                                    'in_stock' => __('commero::admin.product.stock_status.in_stock'),
                                                    'out_of_stock' => __('commero::admin.product.stock_status.out_of_stock'),
                                                    'preorder' => __('commero::admin.product.stock_status.preorder'),
                                                ])
                                                ->default('in_stock')
                                                ->required()
                                                ->live(),
                                            TextInput::make('stock_qty')
                                                ->label(__('commero::admin.common.stock_quantity'))
                                                ->numeric()
                                                ->integer()
                                                ->minValue(1)
                                                ->default(1)
                                                ->required(fn (callable $get): bool => $get('../../stock_status') !== 'always_in_stock' && $get('status') === 'in_stock')
                                                ->visible(fn (callable $get): bool => $get('../../stock_status') !== 'always_in_stock' && $get('status') === 'in_stock')
                                                ->dehydrated(fn (callable $get): bool => $get('../../stock_status') !== 'always_in_stock' && $get('status') === 'in_stock'),
                                            Select::make('attribute_option_ids')
                                                ->label(__('commero::admin.product.variants.attributes'))
                                                ->multiple()
                                                ->searchable()
                                                ->preload()
                                                ->options(function (): array {
                                                    $locale = app()->getLocale();

                                                    $attributesQuery = ProductAttribute::query()
                                                        ->whereHas('options');

                                                    // Older/imported catalogs can contain option-bearing attributes
                                                    // without any attribute explicitly marked as a variant axis.
                                                    // Keep the explicit axis scope when it exists, but do not leave
                                                    // the variant editor empty for those catalogs.
                                                    if (ProductAttribute::query()->where('is_variant_axis', true)->exists()) {
                                                        $attributesQuery->where('is_variant_axis', true);
                                                    }

                                                    return $attributesQuery
                                                        ->with(['options.translations'])
                                                        ->with('translations')
                                                        ->orderBy('sort')
                                                        ->orderBy('code')
                                                        ->get()
                                                        ->mapWithKeys(function (ProductAttribute $attribute) use ($locale): array {
                                                            $attrName = $attribute->translation($locale)?->name ?? $attribute->code;
                                                            $options = $attribute->options->mapWithKeys(function (AttributeOption $option) use ($locale, $attrName): array {
                                                                $label = $option->translation($locale)?->label ?? $option->value;

                                                                return [$option->id => "{$attrName}: {$label}"];
                                                            });

                                                            return $options->all();
                                                        })
                                                        ->all();
                                                }),
                                            Hidden::make('sort')
                                                ->default(0),
                                            Hidden::make('id'),
                                        ])
                                        ->columns(3)
                                        ->collapsible()
                                        ->reorderable()
                                        ->orderColumn('sort')
                                        ->itemLabel(fn (array $state): ?string => $state['name'] ?? null),
                                ])
                                ->visible(fn (callable $get): bool => $get('type') === 'variant')
                                ->columnSpanFull(),
                        ]),
                    Tabs\Tab::make(__('commero::admin.product.tabs.faq'))
                        ->icon('heroicon-o-question-mark-circle')
                        ->schema([
                            Section::make(__('commero::admin.product.faq.section_title'))
                                ->schema([
                                    Repeater::make('faqs')
                                        ->label(__('commero::admin.product.faq.label'))
                                        ->schema([
                                            Select::make('locale')
                                                ->label(__('commero::admin.common.locale'))
                                                ->options(collect(Locales::supported())->mapWithKeys(fn (string $locale): array => [$locale => __('commero::admin.locale_names.'.$locale)])->all())
                                                ->required(),
                                            TextInput::make('question')
                                                ->label(__('commero::admin.product.faq.question'))
                                                ->required()
                                                ->columnSpanFull(),
                                            Textarea::make('answer')
                                                ->label(__('commero::admin.product.faq.answer'))
                                                ->rows(4)
                                                ->required()
                                                ->columnSpanFull(),
                                            TextInput::make('sort')
                                                ->label(__('commero::admin.common.sort'))
                                                ->numeric()
                                                ->default(0)
                                                ->required(),
                                        ])
                                        ->defaultItems(0)
                                        ->columns(2)
                                        ->collapsible()
                                        ->reorderable(false)
                                        ->itemLabel(fn (array $state): ?string => $state['question'] ?? null),
                                ])
                                ->columnSpanFull(),
                        ]),
                    Tabs\Tab::make(__('commero::admin.product.tabs.relations'))
                        ->icon('heroicon-o-link')
                        ->schema([
                            Section::make(__('commero::admin.product.relations.section_title'))
                                ->schema([
                                    Select::make('color_related_product_ids')
                                        ->label(__('commero::admin.product.relations.color_related_product_ids'))
                                        ->helperText(__('commero::admin.product.relations.color_related_product_ids_hint'))
                                        ->multiple()
                                        ->searchable()
                                        ->preload()
                                        ->options(fn (?Product $record = null): array => static::getProductRelationOptions($record))
                                        ->columnSpanFull(),
                                    Select::make('bought_together_product_ids')
                                        ->label(__('commero::admin.product.relations.bought_together_product_ids'))
                                        ->helperText(__('commero::admin.product.relations.bought_together_product_ids_hint'))
                                        ->multiple()
                                        ->searchable()
                                        ->preload()
                                        ->options(fn (?Product $record = null): array => static::getProductRelationOptions($record))
                                        ->columnSpanFull(),
                                ])
                                ->columnSpanFull(),
                        ]),
                    Tabs\Tab::make(__('commero::admin.product.tabs.seo'))
                        ->icon('heroicon-o-magnifying-glass')
                        ->schema([
                            ...static::seoTranslationSections(),
                        ]),
                    Tabs\Tab::make(__('commero::admin.product.tabs.additional'))
                        ->icon('heroicon-o-adjustments-horizontal')
                        ->schema([
                            Toggle::make('is_hit_sales')
                                ->label(__('commero::admin.product.badges.is_hit_sales'))
                                ->default(false)
                                ->inline(false),
                            Toggle::make('is_on_sale')
                                ->label(__('commero::admin.product.badges.is_on_sale'))
                                ->default(false)
                                ->inline(false),
                            Toggle::make('is_new')
                                ->label(__('commero::admin.product.badges.is_new'))
                                ->default(false)
                                ->inline(false),
                        ])
                        ->columns(1),
                    Tabs\Tab::make(__('commero::admin.google_shopping.tab'))
                        ->icon('heroicon-o-shopping-bag')
                        ->schema([
                            Select::make('google_shopping_condition')
                                ->label(__('commero::admin.google_shopping.condition'))
                                ->options([
                                    'new' => __('commero::admin.google_shopping.conditions.new'),
                                    'used' => __('commero::admin.google_shopping.conditions.used'),
                                    'refurbished' => __('commero::admin.google_shopping.conditions.refurbished'),
                                ])
                                ->placeholder(__('commero::admin.google_shopping.conditions.new'))
                                ->native(false),
                            Toggle::make('google_shopping_exclude')
                                ->label(__('commero::admin.google_shopping.exclude_product'))
                                ->helperText(__('commero::admin.google_shopping.exclude_product_hint'))
                                ->default(false)
                                ->inline(false),
                        ])
                        ->columns(1),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('id')->label(__('commero::admin.common.id'))->searchable()->sortable(),
                ImageColumn::make('primaryImage.path')
                    ->label('')
                    ->disk('public')
                    ->imageSize(56)
                    ->square()
                    ->defaultImageUrl(fn (): string => asset('images/shophats/placeholders/image-placeholder.svg')),
                TextColumn::make('translation_name')
                    ->label(__('commero::admin.common.name'))
                    ->state(fn (Product $record): ?string => $record->translation(app()->getLocale())?->name)
                    ->searchable(query: function (Builder $query, string $search): Builder {
                        $search = trim($search);

                        return $query->where(function (Builder $builder) use ($search): void {
                            $builder
                                ->where('products.sku', 'like', "%{$search}%")
                                ->orWhere('products.search_text', 'like', "%{$search}%")
                                ->orWhereHas('translations', function (Builder $translations) use ($search): void {
                                    $translations
                                        ->where('name', 'like', "%{$search}%")
                                        ->orWhere('slug', 'like', "%{$search}%");
                                });
                        });
                    }),
                TextColumn::make('sku')
                    ->label(__('commero::admin.common.sku'))
                    ->state(fn (Product $record): ?string => $record->type === 'variant'
                        ? ($record->variants->first()?->sku ?? $record->sku)
                        : $record->sku)
                    ->searchable(query: function (Builder $query, string $search): Builder {
                        return $query->where(function (Builder $query) use ($search): void {
                            $query
                                ->where('products.sku', 'like', "%{$search}%")
                                ->orWhereHas('variants', fn (Builder $variants): Builder => $variants->where('sku', 'like', "%{$search}%"));
                        });
                    }),
                TextColumn::make('min_price')->label(__('commero::admin.common.price'))
                    ->state(fn (Product $record): string => format_money_amount($record->variants->min('price'), Currency::getBaseSymbol()))
                    ->sortable(query: fn (Builder $query, string $direction): Builder => $query->orderBy('variants_min_price', $direction)),
                TextColumn::make('stock_status')->label(__('commero::admin.common.availability'))
                    ->badge()
                    ->sortable()
                    ->formatStateUsing(fn (?string $state): string => __('commero::admin.product.stock_status.'.($state ?? 'always_in_stock')))
                    ->color(fn (?string $state): string => match ($state ?? 'always_in_stock') {
                        'in_stock' => 'success',
                        'out_of_stock' => 'danger',
                        'preorder' => 'warning',
                        'always_in_stock' => 'success',
                        default => 'gray',
                    })
                    ->icon(fn (?string $state): string => match ($state ?? 'always_in_stock') {
                        'in_stock' => 'heroicon-o-check-circle',
                        'out_of_stock' => 'heroicon-o-x-circle',
                        'preorder' => 'heroicon-o-clock',
                        'always_in_stock' => 'heroicon-o-inbox-stack',
                        default => 'heroicon-o-question-mark-circle',
                    }),
                TextColumn::make('categories')
                    ->label(__('commero::admin.common.categories'))
                    ->html()
                    ->state(fn (Product $record): string => $record->categories
                        ->map(fn ($category): ?string => $category->translation(app()->getLocale())?->name)
                        ->filter()
                        ->implode('<br>')),
            ])
            ->filters([
                SelectFilter::make('stock_status')
                    ->label(__('commero::admin.common.availability'))
                    ->options([
                        'in_stock' => __('commero::admin.product.stock_status.in_stock'),
                        'out_of_stock' => __('commero::admin.product.stock_status.out_of_stock'),
                        'preorder' => __('commero::admin.product.stock_status.preorder'),
                        'always_in_stock' => __('commero::admin.product.stock_status.always_in_stock'),
                    ]),
                SelectFilter::make('categories')
                    ->label(__('commero::admin.common.categories'))
                    ->relationship(
                        'categories',
                        'id',
                        fn (Builder $query): Builder => $query
                            ->withTranslationsFor(app()->getLocale())
                            ->orderBy('path'),
                    )
                    ->multiple()
                    ->searchable()
                    ->preload()
                    ->optionsLimit(500)
                    ->getOptionLabelFromRecordUsing(fn (Category $record): string => static::formatLocalizedHierarchySelectLabel($record))
                    ->getSearchResultsUsing(
                        fn (Select $component, ?string $search): array => static::getLocalizedRelationshipSearchResults($component, $search),
                    ),
            ])
            ->recordActions([
                static::getCloneAction(),
                Action::make('viewProduct')
                    ->label(__('commero::admin.product.actions.view_on_site'))
                    ->icon('heroicon-o-arrow-top-right-on-square')
                    ->url(fn (Product $record): ?string => static::getFrontendProductUrl($record))
                    ->openUrlInNewTab()
                    ->iconButton()
                    ->hidden(fn (Product $record): bool => blank(static::getFrontendProductUrl($record))),
                Action::make('reviews')
                    ->label(__('commero::admin.product_review.actions.view_reviews'))
                    ->icon('heroicon-o-chat-bubble-left-right')
                    ->url(fn (Product $record): string => ProductReviewResource::getUrl('index', [
                        'filters' => [
                            'product_id' => ['value' => (string) $record->id],
                        ],
                    ]))
                    ->iconButton(),
                EditAction::make()->iconButton(),
                DeleteAction::make()->iconButton(),
            ])
            ->toolbarActions([
                CreateAction::make(),
                DeleteBulkAction::make(),
            ]);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->withTranslationsFor(app()->getLocale())
            ->with([
                'categories.translations',
                'primaryImage',
                'variants',
            ]);
    }

    public static function getFrontendProductUrl(Product $product, ?string $locale = null): ?string
    {
        $product = $product->loadMissing('translations');
        $activeLocale = Locales::resolve($locale ?? app()->getLocale());
        $activeTranslation = $product->translation($activeLocale);

        if (filled($activeTranslation?->slug)) {
            return static::buildFrontendProductUrl($activeLocale, $activeTranslation->slug);
        }

        $defaultTranslation = $product->translation(Locales::default());

        if (filled($defaultTranslation?->slug)) {
            return static::buildFrontendProductUrl(
                Locales::isDefault($activeLocale) ? Locales::default() : $activeLocale,
                $defaultTranslation->slug,
            );
        }

        $translationWithSlug = $product->translations
            ->first(fn ($translation): bool => filled($translation->slug));

        if (filled($translationWithSlug?->slug) && filled($translationWithSlug?->locale)) {
            return static::buildFrontendProductUrl(
                Locales::isDefault($activeLocale) ? $translationWithSlug->locale : $activeLocale,
                $translationWithSlug->slug,
            );
        }

        return null;
    }

    private static function buildFrontendProductUrl(string $locale, string $slug): string
    {
        return Locales::isDefault($locale)
            ? route('product.show', ['slug' => $slug])
            : route('localized.product.show', ['locale' => $locale, 'slug' => $slug]);
    }

    private static function getProductRelationOptions(?Product $record = null): array
    {
        $locale = app()->getLocale();

        return Product::query()
            ->when($record?->exists, fn (Builder $query): Builder => $query->whereKeyNot($record->getKey()))
            ->withTranslationsFor($locale)
            ->orderByDesc('products.id')
            ->limit(250)
            ->get()
            ->mapWithKeys(function (Product $product) use ($locale): array {
                $name = $product->translation($locale)?->name ?? $product->sku ?? (string) $product->id;
                $sku = filled($product->sku) ? " ({$product->sku})" : '';

                return [$product->id => "#{$product->id} {$name}{$sku}"];
            })
            ->all();
    }

    public static function getAttributeSelectOptions(): array
    {
        $locale = app()->getLocale();

        return ProductAttribute::query()
            ->with(['group', 'translations'])
            ->orderBy('sort')
            ->orderBy('code')
            ->get()
            ->mapWithKeys(function (ProductAttribute $attribute) use ($locale): array {
                $name = $attribute->translation($locale)?->name ?? $attribute->code;
                $groupName = $attribute->group?->name;
                $group = filled($groupName) && $groupName !== $name ? "{$groupName}: " : '';

                return [$attribute->id => "{$group}{$name}"];
            })
            ->all();
    }

    public static function getAttributeOptionSelectOptions(mixed $attributeId): array
    {
        $locale = app()->getLocale();
        $attributeId = (int) $attributeId;

        if ($attributeId <= 0) {
            return [];
        }

        return AttributeOption::query()
            ->where('attribute_id', $attributeId)
            ->with('translations')
            ->orderBy('sort')
            ->orderBy('value')
            ->get()
            ->mapWithKeys(fn (AttributeOption $option): array => [
                $option->id => $option->translation($locale)?->label ?? $option->value,
            ])
            ->all();
    }

    public static function getAttributeValueType(mixed $attributeId): ?string
    {
        $attributeId = (int) $attributeId;

        if ($attributeId <= 0) {
            return null;
        }

        return ProductAttribute::query()->whereKey($attributeId)->value('value_type');
    }

    public static function getAttributeItemLabel(array $state): ?string
    {
        $attributeId = (int) ($state['attribute_id'] ?? 0);

        if ($attributeId <= 0) {
            return null;
        }

        $locale = app()->getLocale();
        $attribute = ProductAttribute::query()->with('translations')->find($attributeId);

        return $attribute?->translation($locale)?->name ?? $attribute?->code;
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListProducts::route('/'),
            'create' => Pages\CreateProduct::route('/create'),
            'edit' => Pages\EditProduct::route('/{record}/edit'),
        ];
    }

    /**
     * @return array<int, Grid>
     */
    protected static function mainTranslationSections(): array
    {
        return array_map(fn (string $locale): Grid => Grid::make(2)
            ->schema([
                TextInput::make("translations.{$locale}.name")
                    ->label(__('commero::admin.common.name'))
                    ->required($locale === Locales::default())
                    ->live(onBlur: true)
                    ->afterStateUpdated(function ($state, $old, $get, $set, ?Product $record) use ($locale): void {
                        $slugPath = "translations.{$locale}.slug";
                        $currentSlug = $get($slugPath);
                        $previousGeneratedSlug = static::generateUniqueSiteSlug((string) $old, $record);

                        if (filled($currentSlug) && $currentSlug !== $previousGeneratedSlug) {
                            return;
                        }

                        $set($slugPath, static::generateUniqueSiteSlug((string) $state, $record));
                    })
                    ->columnSpanFull()
                    ->dehydratedWhenHidden(),
                Textarea::make("translations.{$locale}.description")
                    ->label(__('commero::admin.common.description'))
                    ->rows(4)
                    ->columnSpanFull()
                    ->dehydratedWhenHidden(),
                RichEditor::make("translations.{$locale}.full_description")
                    ->label(__('commero::admin.common.full_description'))
                    ->json()
                    ->registerActions([
                        RichEditorCustomBlockAction::make(),
                    ])
                    ->afterStateHydrated(function (RichEditor $component, $state): void {
                        $component->state(RichEditorDocumentNormalizer::ensureTrailingParagraph($state));
                    })
                    ->toolbarButtons([
                        ['bold', 'italic', 'underline', 'strike', 'subscript', 'superscript', 'link'],
                        ['h2', 'h3', 'h4'],
                        ['alignStart', 'alignCenter', 'alignEnd'],
                        ['blockquote', 'codeBlock', 'bulletList', 'orderedList'],
                        ['table', 'attachFiles', RichEditorImageAction::NAME],
                        ['undo', 'redo'],
                    ])
                    ->customBlocks([
                        VideoEmbedBlock::class,
                    ])
                    ->tools([
                        RichEditorTool::make('videoEmbed')
                            ->label(__('commero::admin.resources.post.editor.video_embed.label'))
                            ->action(
                                action: 'customBlock',
                                arguments: "{ id: 'video-embed', mode: 'insert' }",
                            )
                            ->icon(Heroicon::OutlinedPlayCircle),
                    ])
                    ->enableToolbarButtons([
                        'videoEmbed',
                    ])
                    ->disableToolbarButtons([
                        'customBlocks',
                    ])
                    ->columnSpanFull()
                    ->extraAttributes([
                        'class' => 'hat-shop-rich-editor',
                        'style' => '--hat-shop-rich-editor-min-height: 24rem; min-height: var(--hat-shop-rich-editor-min-height);',
                    ])
                    ->dehydratedWhenHidden(),
            ])
            ->columnSpanFull()
            ->hidden(fn ($livewire): bool => data_get($livewire, 'activeLocale') !== $locale), AdminLocales::supported());
    }

    /**
     * @return array<int, Grid>
     */
    protected static function seoTranslationSections(): array
    {
        return array_map(fn (string $locale): Grid => Grid::make(2)
            ->schema([
                TextInput::make("translations.{$locale}.slug")
                    ->label(__('commero::admin.common.slug'))
                    ->live(onBlur: true)
                    ->afterStateHydrated(function ($state, $get, $set, ?Product $record) use ($locale): void {
                        if (filled($state)) {
                            return;
                        }

                        $set(
                            "translations.{$locale}.slug",
                            static::generateUniqueSiteSlug((string) $get("translations.{$locale}.name"), $record),
                        );
                    })
                    ->afterStateUpdated(function ($state, $get, $set, ?Product $record) use ($locale): void {
                        $source = filled($state)
                            ? (string) $state
                            : (string) $get("translations.{$locale}.name");

                        $set(
                            "translations.{$locale}.slug",
                            static::generateUniqueSiteSlug($source, $record),
                        );
                    })
                    ->columnSpanFull()
                    ->dehydratedWhenHidden(),
                Select::make("translations.{$locale}.robots")
                    ->label(__('commero::admin.product.seo.robots'))
                    ->options(function (callable $get) use ($locale): array {
                        $options = [
                            'index, follow' => __('commero::admin.product.seo.robots_options.index_follow'),
                            'noindex, follow' => __('commero::admin.product.seo.robots_options.noindex_follow'),
                            'index, nofollow' => __('commero::admin.product.seo.robots_options.index_nofollow'),
                            'noindex, nofollow' => __('commero::admin.product.seo.robots_options.noindex_nofollow'),
                        ];
                        $currentValue = $get("translations.{$locale}.robots");

                        if (filled($currentValue) && ! array_key_exists($currentValue, $options)) {
                            $options[$currentValue] = $currentValue;
                        }

                        return $options;
                    })
                    ->nullable()
                    ->default('index, follow')
                    ->afterStateHydrated(function (Select $component, ?string $state): void {
                        if (blank($state)) {
                            $component->state('index, follow');
                        }
                    })
                    ->columnSpan(1)
                    ->dehydratedWhenHidden(),
                Textarea::make("translations.{$locale}.meta_title")
                    ->label(__('commero::admin.product.seo.meta_title'))
                    ->rows(2)
                    ->maxLength(255)
                    ->columnSpan(1)
                    ->dehydratedWhenHidden(),
                Textarea::make("translations.{$locale}.meta_description")
                    ->label(__('commero::admin.product.seo.meta_description'))
                    ->rows(2)
                    ->maxLength(500)
                    ->columnSpan(1)
                    ->dehydratedWhenHidden(),
            ])
            ->columnSpanFull()
            ->hidden(fn ($livewire): bool => data_get($livewire, 'activeLocale') !== $locale), AdminLocales::supported());
    }

    public static function normalizeSlug(?string $value): string
    {
        return Str::slug((string) $value);
    }

    /**
     * @param  array<int, string>  $reservedSlugs
     */
    public static function generateUniqueSiteSlug(?string $value, ?Product $record = null, array $reservedSlugs = []): ?string
    {
        $baseSlug = static::normalizeSlug($value);

        if ($baseSlug === '') {
            return null;
        }

        $slug = $baseSlug;
        $suffix = 2;

        while (in_array($slug, $reservedSlugs, true) || static::siteSlugExists($slug, $record)) {
            $slug = "{$baseSlug}-{$suffix}";
            $suffix++;
        }

        return $slug;
    }

    protected static function siteSlugExists(string $slug, ?Product $record = null): bool
    {
        $productId = $record?->getKey();

        return ProductTranslation::query()
            ->where('slug', $slug)
            ->when($productId, fn (Builder $query): Builder => $query->where('product_id', '!=', $productId))
            ->exists()
            || CategoryTranslation::query()->where('slug', $slug)->exists()
            || PostCategoryTranslation::query()->where('slug', $slug)->exists()
            || PostTranslation::query()->where('slug', $slug)->exists()
            || PageTranslation::query()->where('slug', $slug)->exists();
    }
}
