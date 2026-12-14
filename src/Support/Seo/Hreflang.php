<?php

namespace Commero\Support\Seo;

final class Hreflang
{
    public const X_DEFAULT = 'x-default';

    /**
     * hreflang value for an application locale.
     *
     * Projects whose locale codes are not valid hreflang values (for example
     * market-language prefixes such as "ua-ru") map them in
     * config('commero.seo.hreflang'): ['ua-ru' => 'ru-UA', ...].
     */
    public static function fromLocale(string $locale): string
    {
        if ($locale === self::X_DEFAULT) {
            return self::X_DEFAULT;
        }

        $map = (array) config('commero.seo.hreflang', []);

        return (string) ($map[$locale] ?? $map[strtolower($locale)] ?? $locale);
    }
}
