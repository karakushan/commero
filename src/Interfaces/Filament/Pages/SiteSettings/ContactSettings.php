<?php

namespace Commero\Interfaces\Filament\Pages\SiteSettings;

use Commero\Interfaces\Filament\Pages\SiteSettings;

class ContactSettings extends SiteSettings
{
    protected static ?array $groupSections = ['contacts', 'addresses', 'social_links'];

    protected static ?string $slug = 'site-settings/contacts';

    protected static ?int $navigationSort = 2;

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
        return __('commero::admin.site_setting.groups.contacts');
    }
}
