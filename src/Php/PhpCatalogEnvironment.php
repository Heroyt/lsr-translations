<?php

declare(strict_types=1);

namespace Lsr\Translations\Php;

use Lsr\Translations\DomainBindings;
use Lsr\Translations\Locale;
use Lsr\Translations\LocaleEnvironment;

/**
 * Locale environment of the `php` driver: the active locale lives in this object, not in the process, so two
 * instances (two requests, two threads) translate independently. Scope one instance to one request or job.
 */
final class PhpCatalogEnvironment implements LocaleEnvironment
{
    public readonly string $defaultDomain;
    public readonly string $directory;
    /** @var array<string, string> Additional text domain => language directory. */
    public readonly array $domains;
    public readonly PhpCatalogLoader $loader;
    private readonly DomainBindings $bindings;
    private ?Locale $locale = null;

    /**
     * @param string $directory Language directory containing `<locale>/LC_MESSAGES/<domain>.php`.
     * @param array<array-key, mixed> $domains Additional domain => directory map.
     * @param PhpCatalogLoader|null $loader Share one loader between instances to reuse loaded catalogs.
     */
    public function __construct(
        string $defaultDomain,
        string $directory,
        array $domains = [],
        ?PhpCatalogLoader $loader = null,
    ) {
        $this->bindings = new DomainBindings($defaultDomain, $directory, $domains);
        $this->defaultDomain = $defaultDomain;
        $this->directory = $directory;
        $this->domains = $this->bindings->domains;
        $this->loader = $loader ?? new PhpCatalogLoader();
    }

    /** Return a copy (sharing the loader, without an active locale) that also binds `$domain`. */
    public function withDomain(string $domain, ?string $directory = null): self {
        return new self(
            $this->defaultDomain,
            $this->directory,
            [...$this->domains, $domain => $directory ?? $this->directory],
            $this->loader,
        );
    }

    /** @return array<string, string> Every bound domain => directory, starting with the default domain. */
    public function bindings(): array {
        return $this->bindings->all();
    }

    public function apply(Locale $locale): void {
        $this->locale = $locale;
    }

    public function locale(): ?Locale {
        return $this->locale;
    }

    /** @return PhpCatalog|null The active locale's catalog of `$domain`; `null` when unbound or not compiled. */
    public function catalog(string $domain): ?PhpCatalog {
        $directory = $this->bindings()[$domain] ?? null;
        if ($this->locale === null || $directory === null) {
            return null;
        }
        return $this->loader->load($directory, $this->locale->code, $domain);
    }
}
