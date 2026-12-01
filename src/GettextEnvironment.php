<?php

declare(strict_types=1);

namespace Lsr\Translations;

/**
 * Applies a locale to the process-global native gettext state (`native` driver).
 *
 * `setlocale()`, the environment and domain bindings are shared by the whole PHP process (and every
 * thread of a ZTS build). Apply locales sequentially; concurrent requests in one process need isolated
 * workers or the `php` driver.
 */
final readonly class GettextEnvironment implements LocaleEnvironment
{
    /** @var array<string, string> Additional text domain => language directory. */
    public array $domains;
    private DomainBindings $bindings;

    /**
     * @param string $defaultDomain Domain selected with `textdomain()` and used for messages without a domain.
     * @param string $directory Language directory containing `<locale>/LC_MESSAGES/<domain>.mo`.
     * @param array<array-key, mixed> $domains Additional domain => directory map.
     */
    public function __construct(
        public string $defaultDomain,
        public string $directory,
        array $domains = [],
    ) {
        $this->bindings = new DomainBindings($defaultDomain, $directory, $domains);
        $this->domains = $this->bindings->domains;
    }

    /** Return a copy that also binds `$domain`, by default to the main language directory. */
    public function withDomain(string $domain, ?string $directory = null): self {
        return new self($this->defaultDomain, $this->directory, [...$this->domains, $domain => $directory ?? $this->directory]);
    }

    /** @return array<string, string> Every bound domain => directory, starting with the default domain. */
    public function bindings(): array {
        return $this->bindings->all();
    }

    public function apply(Locale $locale): void {
        foreach (['LANGUAGE', 'LANG', 'LC_ALL'] as $variable) {
            putenv($variable . '=' . $locale->code);
        }
        $candidates = [
            $locale->code,
            $locale->code . '.UTF8',
            $locale->code . '.UTF-8',
            $locale->code . '.utf-8',
            $locale->language->name,
        ];
        setlocale(LC_ALL, $candidates);
        setlocale(LC_MESSAGES, $candidates);

        foreach ($this->bindings() as $domain => $directory) {
            bindtextdomain((string) $domain, $directory);
            bind_textdomain_codeset((string) $domain, 'UTF-8');
        }
        // Re-selecting the default domain also invalidates GNU gettext's translation cache. Without it the first
        // applied locale keeps being served (verified with GNU libintl on glibc and musl).
        textdomain($this->defaultDomain);
    }
}
