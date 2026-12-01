<?php

declare(strict_types=1);

namespace Lsr\Translations\Php;

use InvalidArgumentException;
use Lsr\Translations\MessageFormatter;
use Lsr\Translations\MessageTranslator;
use Stringable;

/**
 * Translator of the `php` driver. It reads the active locale of its {@see PhpCatalogEnvironment} and behaves like
 * native gettext: untranslated messages fall back to the msgid (`n == 1`) or the untranslated plural.
 */
final readonly class PhpTranslator implements MessageTranslator
{
    public function __construct(
        private PhpCatalogEnvironment $environment,
        private string $defaultDomain,
    ) {
        if ($defaultDomain === '') {
            throw new InvalidArgumentException('The default text domain must not be empty.');
        }
    }

    public function translate(
        string | Stringable $message,
        ?string $plural = null,
        int $num = 1,
        ?string $context = null,
        ?string $domain = null,
        array $format = [],
    ): string {
        $message = (string) $message;
        if ($message === '') {
            return '';
        }
        $catalog = $this->environment->catalog($domain ?? $this->defaultDomain);
        $entry = $catalog?->message($context === null || $context === '' ? $message : $context . "\x04" . $message);

        if ($plural === null || $plural === '') {
            $translated = is_array($entry) ? $entry[0] : ($entry ?? $message);
        } else {
            $form = $catalog === null || $entry === null ? null : ((array) $entry)[$catalog->pluralIndex($num)] ?? null;
            $translated = $form === null || $form === '' ? ($num === 1 ? $message : $plural) : $form;
        }

        return MessageFormatter::format($translated, $format);
    }
}
