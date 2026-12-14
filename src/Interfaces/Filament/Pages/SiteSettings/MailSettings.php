<?php

namespace Commero\Interfaces\Filament\Pages\SiteSettings;

use Commero\Interfaces\Filament\Pages\SiteSettings;

class MailSettings extends SiteSettings
{
    protected static ?array $groupSections = ['mail_section'];

    protected static ?string $slug = 'site-settings/mail';

    protected static ?int $navigationSort = 3;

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
        return __('commero::admin.site_setting.groups.mail');
    }
}
