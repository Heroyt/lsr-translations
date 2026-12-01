<?php

declare(strict_types=1);

namespace Lsr\Translations\Php;

use Closure;

/** One locale's compiled messages of one text domain, loaded from `<locale>/LC_MESSAGES/<domain>.php`. */
final readonly class PhpCatalog
{
    /**
     * @param array<string, string|non-empty-list<string>> $messages Keyed like MO: `context\x04msgid` or `msgid`;
     *     plural entries hold every form.
     * @param Closure(int): int $plural Plural form index for a count, compiled from the CLDR formula.
     * @param positive-int $pluralCount Number of plural forms of the locale.
     */
    public function __construct(
        public array $messages,
        private Closure $plural,
        public int $pluralCount,
    ) {
    }

    /** @return string|non-empty-list<string>|null */
    public function message(string $id): string | array | null {
        return $this->messages[$id] ?? null;
    }

    public function pluralIndex(int $count): int {
        return ($this->plural)($count);
    }
}
