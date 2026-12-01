<?php

declare(strict_types=1);

return [
    /*
     * Translation runtime: `native` (ext-gettext, MO files, process-global locale) or `php` (compiled PHP
     * catalogs, no extension or OS locales, safe in threaded runtimes). Not auto-detected: `native` without
     * ext-gettext fails at boot.
     */
    'driver' => env('TRANSLATIONS_DRIVER', 'native'),

    /*
     * Language directory with `<locale>/LC_MESSAGES/<domain>.{po,mo,php}` files. Kept apart from Laravel's
     * PHP/JSON translation files.
     */
    'directory' => lang_path('gettext'),

    // Domain selected with textdomain() and used by translate() calls without an explicit domain.
    'default_domain' => 'messages',

    // Additional text domains: domain => language directory, or null to use `directory`.
    'domains' => [],

    // Language used when the Laravel locale is not supported.
    'default_language' => 'en_US',

    // Supported `language_COUNTRY` locales. Laravel locales such as `cs` resolve to `cs_CZ`.
    'supported_languages' => ['en_US'],

    /*
     * Laravel's framework messages through gettext: the groups below are served from `domain` (context = the
     * dotted Laravel key, msgid = the `source_locale` text). Keys missing from the domain keep Laravel's files.
     * Create the PO files with `php artisan translations:laravel:extract cs`, compile them with
     * `php artisan translations:compile`.
     */
    'laravel' => [
        'enabled' => false,
        'domain' => 'laravel',
        'groups' => ['validation', 'auth', 'passwords', 'pagination'],
        'source_locale' => 'en',
    ],
];
