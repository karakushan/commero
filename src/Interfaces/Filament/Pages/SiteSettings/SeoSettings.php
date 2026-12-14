<?php

namespace Commero\Interfaces\Filament\Pages\SiteSettings;

use Commero\Interfaces\Filament\Pages\SiteSettings;

class SeoSettings extends SiteSettings
{
    protected static ?array $groupSections = ['tracking_section', 'google_shopping_section', 'sitemap_section'];

    protected static ?string $slug = 'site-settings/seo';

    protected static ?int $navigationSort = 5;

    public static function getNavigationLabel(): string
    {
        return static::getGroupLabel();
    }

    public static function getNavigationParentItem(): ?string
    {
        return parent::getNavigationLabel();
    }

    public static function getGroupLabel(): string
    {
        return __('commero::admin.site_setting.groups.seo');
    }
}
