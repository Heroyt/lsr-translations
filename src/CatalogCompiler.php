<?php

declare(strict_types=1);

namespace Lsr\Translations;

use Gettext\Generator\MoGenerator;
use Gettext\Loader\MoLoader;
use Gettext\Loader\PoLoader;
use Gettext\Translation;
use Lsr\Translations\Php\PhpCatalogLoader;
use Lsr\Translations\Php\PhpCatalogWriter;

/**
 * Compiles a domain that is not compiled by `lsr/text-catalog` into the catalogs of both drivers:
 * `<locale>/LC_MESSAGES/<domain>.po` becomes `<domain>.mo` (native) and `<domain>.php` (php); a domain that only
 * ships an MO file gets its PHP catalog from the MO. Fuzzy entries are left out, as `msgfmt` does.
 *
 * Requires `gettext/gettext`.
 */
final readonly class CatalogCompiler
{
    public function __construct(private PhpCatalogWriter $writer = new PhpCatalogWriter()) {
    }

    /** @return 'po'|'mo'|null The source the catalogs were compiled from; `null` when the locale has neither. */
    public function compile(string $directory, string $locale, string $domain): ?string {
        $base = rtrim($directory, '/\\') . '/' . $locale . '/LC_MESSAGES/' . $domain;
        if (is_file($base . '.po')) {
            $translations = new PoLoader()->loadFile($base . '.po');
            foreach ($translations as $translation) {
                if ($translation instanceof Translation && $translation->getFlags()->has('fuzzy')) {
                    $translations->remove($translation);
                }
            }
            $translations->setDomain($domain);
            $this->writer->write($translations, $locale, PhpCatalogLoader::path($directory, $locale, $domain));
            AtomicFile::write($base . '.mo', new MoGenerator()->includeHeaders()->generateString($translations));
            return 'po';
        }
        if (is_file($base . '.mo')) {
            $this->writer->write(new MoLoader()->loadFile($base . '.mo'), $locale, PhpCatalogLoader::path($directory, $locale, $domain));
            return 'mo';
        }
        return null;
    }
}
