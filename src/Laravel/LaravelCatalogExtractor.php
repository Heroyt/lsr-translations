<?php

declare(strict_types=1);

namespace Lsr\Translations\Laravel;

use Gettext\Translation;
use Gettext\Translations;
use Illuminate\Contracts\Translation\Loader;
use RuntimeException;

/**
 * Builds the gettext template of Laravel's framework groups and merges it into a locale's PO catalog, the
 * source of the domain served by {@see GettextTranslationLoader}. Requires `gettext/gettext`.
 */
final readonly class LaravelCatalogExtractor
{
    /**
     * @param Loader $files Laravel's file loader (not the gettext decorator).
     * @param list<string> $groups
     */
    public function __construct(
        private Loader $files,
        private string $domain,
        private array $groups,
        private string $sourceLocale,
    ) {
    }

    /** The POT: one entry per string leaf, context = dotted Laravel key, msgid = source-locale text. */
    public function template(): Translations {
        $template = Translations::create($this->domain);
        $template->setDescription('Laravel framework messages extracted from the "' . $this->sourceLocale . '" language files.');
        foreach ($this->leaves($this->sourceLocale) as $context => $text) {
            $template->add(Translation::create($context, $text));
        }
        return $template;
    }

    /** @return array<string, string> Dotted Laravel key => text of every string leaf of the groups in `$locale`. */
    public function leaves(string $locale): array {
        $leaves = [];
        foreach ($this->groups as $group) {
            /** @var array<array-key, mixed> $lines */
            $lines = $this->files->load($locale, $group, '*');
            $this->flatten($lines, $group, $leaves);
        }
        return $leaves;
    }

    /**
     * Merge the template into a locale's catalog. Existing translations are kept; a translation whose source text
     * changed becomes fuzzy (with the previous msgid), as does a revived obsolete one; keys no longer in the
     * template become obsolete; untranslated entries are seeded from `$seed`.
     *
     * @param string $locale Gettext locale (`cs_CZ`), used for a new catalog's Language and Plural-Forms headers.
     * @param array<string, string> $seed Dotted Laravel key => translation, typically {@see leaves()} of the locale.
     * @return array{0: Translations, 1: int} The catalog and the number of seeded entries.
     */
    public function merge(Translations $template, string $locale, ?Translations $existing, array $seed = []): array {
        $merged = Translations::create($this->domain, preg_replace('/[.@].*$/D', '', $locale) ?? $locale);
        $merged->getHeaders()->setLanguage($locale);
        if ($existing !== null) {
            foreach ($existing->getHeaders() as $name => $value) {
                if (is_string($name) && is_string($value)) {
                    $merged->getHeaders()->set($name, $value);
                }
            }
        }
        $merged->setDomain($this->domain);

        $active = [];
        $obsolete = [];
        foreach ($existing ?? [] as $translation) {
            if ( ! $translation instanceof Translation || $translation->getContext() === null) {
                continue;
            }
            if ($translation->isDisabled()) {
                $obsolete[$translation->getContext()] = $translation;
            } else {
                $active[$translation->getContext()] = $translation;
            }
        }

        $seeded = 0;
        $contexts = [];
        foreach ($template as $source) {
            if ( ! $source instanceof Translation || $source->getContext() === null) {
                throw new RuntimeException('The Laravel translation template contains an entry without a context.');
            }
            $context = $source->getContext();
            $contexts[$context] = true;
            $entry = clone $source;
            $previous = $active[$context] ?? $obsolete[$context] ?? null;
            if ($previous !== null && $previous->isTranslated()) {
                $entry->translate((string) $previous->getTranslation());
                foreach ($previous->getComments() as $comment) {
                    if (is_string($comment)) {
                        $entry->getComments()->add($comment);
                    }
                }
                foreach ($previous->getFlags() as $flag) {
                    if (is_string($flag)) {
                        $entry->getFlags()->add($flag);
                    }
                }
                if ($previous->getOriginal() !== $source->getOriginal()) {
                    $entry->setPreviousOriginal($previous->getOriginal());
                    $entry->getFlags()->add('fuzzy');
                } elseif ( ! isset($active[$context])) {
                    $entry->getFlags()->add('fuzzy');
                }
            } elseif (($seed[$context] ?? '') !== '') {
                $entry->translate($seed[$context]);
                $seeded++;
            }
            $merged->add($entry);
        }
        foreach ([...$active, ...$obsolete] as $context => $translation) {
            if ( ! isset($contexts[$context])) {
                $gone = clone $translation;
                $gone->disable();
                $merged->add($gone);
            }
        }
        return [$merged, $seeded];
    }

    /**
     * @param array<array-key, mixed> $lines
     * @param array<string, string> $leaves
     */
    private function flatten(array $lines, string $prefix, array &$leaves): void {
        foreach ($lines as $key => $value) {
            $context = $prefix . '.' . $key;
            if (is_array($value)) {
                $this->flatten($value, $context, $leaves);
            } elseif (is_string($value) && $value !== '') {
                $leaves[$context] = $value;
            }
        }
    }
}
