<?php

declare(strict_types=1);

namespace Lsr\Translations\Laravel;

use Closure;
use Illuminate\Contracts\Translation\Loader;
use Lsr\Translations\Localization;
use Lsr\Translations\MessageTranslator;

/**
 * Serves Laravel's framework groups (`validation`, `auth`, ...) from a gettext domain, through the configured
 * driver. It decorates Laravel's file loader:
 *
 * - every string leaf of the group in the source locale's files is a gettext message: the context is the dotted
 *   Laravel key (`validation.between.numeric`), the msgid its source text;
 * - translated leaves are laid over the requested locale's files; a key missing from the domain, or whose source
 *   text changed, keeps Laravel's file value (an entry translated to its source text counts as missing);
 * - `:attribute` placeholders and `{0}|[1,*]` choices pass through: Laravel replaces them after loading;
 * - JSON translations, other groups, namespaced groups, the source locale and unsupported locales pass through.
 */
final class GettextTranslationLoader implements Loader
{
    /**
     * @param Closure(): Localization $localization Resolves the current (request-scoped) localization.
     * @param Closure(): MessageTranslator $translator Resolves the current (request-scoped) translator.
     * @param list<string> $groups Laravel groups served from the domain.
     * @param string $sourceLocale Laravel locale whose files hold the msgids.
     */
    public function __construct(
        public readonly Loader $files,
        private readonly Closure $localization,
        private readonly Closure $translator,
        private readonly string $domain,
        private readonly array $groups,
        private readonly string $sourceLocale,
    ) {
    }

    /**
     * @param string $locale
     * @param string $group
     * @param string|null $namespace
     * @return array<array-key, mixed>
     */
    public function load($locale, $group, $namespace = null): array {
        /** @var array<array-key, mixed> $lines */
        $lines = $this->files->load($locale, $group, $namespace);
        if (
            ($namespace !== null && $namespace !== '*')
            || $locale === $this->sourceLocale
            || ! in_array($group, $this->groups, true)
        ) {
            return $lines;
        }
        $localization = ($this->localization)();
        if ( ! $localization->supports($locale)) {
            return $lines;
        }
        /** @var array<array-key, mixed> $source */
        $source = $this->files->load($this->sourceLocale, $group, $namespace);
        $translator = ($this->translator)();
        $translated = $localization->withLocale(
            $locale,
            fn (): array => $this->translateLines($translator, $source, $group),
        );
        return array_replace_recursive($lines, $translated);
    }

    /**
     * @param string $namespace
     * @param string $hint
     */
    public function addNamespace($namespace, $hint): void {
        $this->files->addNamespace($namespace, $hint);
    }

    /** @param string $path */
    public function addJsonPath($path): void {
        $this->files->addJsonPath($path);
    }

    /** @return array<string, string> */
    public function namespaces(): array {
        /** @var array<string, string> */
        return $this->files->namespaces();
    }

    /**
     * Forwards the rest of the decorated loader's API (`addPath()`, `paths()`, ...).
     *
     * @param array<array-key, mixed> $arguments
     */
    public function __call(string $method, array $arguments): mixed {
        return $this->files->{$method}(...$arguments);
    }

    /**
     * @param array<array-key, mixed> $source
     * @return array<array-key, mixed>
     */
    private function translateLines(MessageTranslator $translator, array $source, string $prefix): array {
        $translated = [];
        foreach ($source as $key => $value) {
            $context = $prefix . '.' . $key;
            if (is_array($value)) {
                $nested = $this->translateLines($translator, $value, $context);
                if ($nested !== []) {
                    $translated[$key] = $nested;
                }
            } elseif (is_string($value) && $value !== '') {
                $text = $translator->translate($value, context: $context, domain: $this->domain);
                if ($text !== $value) {
                    $translated[$key] = $text;
                }
            }
        }
        return $translated;
    }
}
