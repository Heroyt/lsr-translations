<?php

declare(strict_types=1);

namespace Lsr\Translations;

use InvalidArgumentException;
use LogicException;

/**
 * The configured translation runtime. There is no auto-detection: an image that loses `ext-gettext` must fail
 * loudly instead of silently switching drivers.
 */
enum TranslationDriver: string
{
    /** Native gettext: MO files, process-global locale, needs `ext-gettext` (and OS locales on glibc). */
    case Native = 'native';
    /** Compiled PHP catalogs: no extension, no OS locales, the locale lives in a request-scoped object. */
    case Php = 'php';

    /** @param string $key Configuration key named in the error. */
    public static function fromConfig(mixed $value, string $key = 'lsr-translations.driver'): self {
        $driver = is_string($value) ? self::tryFrom($value) : null;
        if ($driver === null) {
            throw new InvalidArgumentException(
                $key . ' must be "native" or "php", ' . get_debug_type($value) . (is_string($value) ? ' "' . $value . '"' : '') . ' given.',
            );
        }
        return $driver;
    }

    /**
     * @param string $key Configuration key named in the error.
     * @param bool|null $gettextLoaded Whether `ext-gettext` is loaded; `null` checks the running process.
     */
    public function assertAvailable(string $key = 'lsr-translations.driver', ?bool $gettextLoaded = null): void {
        if ($this === self::Native && ! ($gettextLoaded ?? extension_loaded('gettext'))) {
            throw new LogicException(
                $key . ' is "native", which requires ext-gettext. Install ext-gettext or select the "php" driver.',
            );
        }
    }
}
