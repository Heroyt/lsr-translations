<?php

declare(strict_types=1);

namespace Lsr\Translations;

/**
 * Where the active locale of a translation driver lives.
 *
 * {@see GettextEnvironment} applies it to the process-global native gettext state (`native` driver);
 * {@see Php\PhpCatalogEnvironment} keeps it in the object itself (`php` driver).
 */
interface LocaleEnvironment
{
    /** Make `$locale` the locale of every translation that follows. */
    public function apply(Locale $locale): void;
}
