<?php

declare(strict_types=1);

namespace Lsr\Translations\Php;

use Closure;
use UnexpectedValueException;

/**
 * Loads compiled PHP catalogs. Catalogs are trusted build output (like the text catalog's PHP cache): they are
 * `require`d, so opcache keeps them in shared memory. Loaded and missing files are memoized for the lifetime of
 * this object, as native gettext does for MO files; deploy new catalogs with a worker restart.
 */
final class PhpCatalogLoader
{
    /** @var array<string, PhpCatalog|null> */
    private array $catalogs = [];

    public static function path(string $directory, string $locale, string $domain): string {
        return rtrim($directory, '/\\') . '/' . $locale . '/LC_MESSAGES/' . $domain . '.php';
    }

    /** @return PhpCatalog|null `null` when the locale has no catalog for the domain. */
    public function load(string $directory, string $locale, string $domain): ?PhpCatalog {
        $path = self::path($directory, $locale, $domain);
        if (array_key_exists($path, $this->catalogs)) {
            return $this->catalogs[$path];
        }
        return $this->catalogs[$path] = is_file($path) ? self::read($path) : null;
    }

    private static function read(string $path): PhpCatalog {
        $data = (static fn (string $file): mixed => require $file)($path);
        if (
            ! is_array($data)
            || ($data['formatVersion'] ?? null) !== PhpCatalogWriter::FORMAT_VERSION
            || ! is_array($data['messages'] ?? null)
            || ! ($data['plural'] ?? null) instanceof Closure
            || ! is_int($data['pluralCount'] ?? null)
            || $data['pluralCount'] < 1
        ) {
            throw new UnexpectedValueException('Invalid PHP translation catalog (expected format version ' . PhpCatalogWriter::FORMAT_VERSION . '): ' . $path);
        }
        /** @var array<string, string|non-empty-list<string>> $messages */
        $messages = $data['messages'];
        /** @var Closure(int): int $plural */
        $plural = $data['plural'];
        return new PhpCatalog($messages, $plural, $data['pluralCount']);
    }
}
