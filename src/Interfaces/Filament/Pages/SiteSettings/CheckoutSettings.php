<?php

namespace Commero\Interfaces\Filament\Pages\SiteSettings;

use Commero\Interfaces\Filament\Pages\SiteSettings;

class CheckoutSettings extends SiteSettings
{
    protected static ?array $groupSections = ['delivery_section', 'payments_section', 'privat_payparts_section', 'monobank_parts_section'];

    protected static ?string $slug = 'site-settings/checkout';

    protected static ?int $navigationSort = 4;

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
        return __('commero::admin.site_setting.groups.checkout');
    }
}
