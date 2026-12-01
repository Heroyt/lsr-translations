<?php

declare(strict_types=1);

namespace Lsr\Translations;

use InvalidArgumentException;

/**
 * Text domains and their language directories (`<directory>/<locale>/LC_MESSAGES/<domain>.{mo,php}`), shared by
 * both drivers' environments.
 */
final readonly class DomainBindings
{
    /** @var array<string, string> Additional text domain => language directory. */
    public array $domains;

    /**
     * @param string $defaultDomain Domain used for messages without a domain.
     * @param string $directory Language directory of the default domain.
     * @param array<array-key, mixed> $domains Additional domain => directory map.
     */
    public function __construct(
        public string $defaultDomain,
        public string $directory,
        array $domains = [],
    ) {
        self::assertDomain($defaultDomain);
        self::assertDirectory($directory);
        $normalized = [];
        foreach ($domains as $domain => $domainDirectory) {
            $domain = (string) $domain;
            self::assertDomain($domain);
            if ( ! is_string($domainDirectory)) {
                throw new InvalidArgumentException('The directory of text domain "' . $domain . '" must be a string.');
            }
            self::assertDirectory($domainDirectory);
            $normalized[$domain] = rtrim($domainDirectory, '/\\');
        }
        $this->domains = $normalized;
    }

    /** Return a copy that also binds `$domain`, by default to the main language directory. */
    public function withDomain(string $domain, ?string $directory = null): self {
        return new self($this->defaultDomain, $this->directory, [...$this->domains, $domain => $directory ?? $this->directory]);
    }

    /** @return array<string, string> Every bound domain => directory, starting with the default domain. */
    public function all(): array {
        $bindings = [$this->defaultDomain => rtrim($this->directory, '/\\')];
        foreach ($this->domains as $domain => $directory) {
            $bindings[$domain] = $directory;
        }
        return $bindings;
    }

    private static function assertDomain(string $domain): void {
        if (preg_match('/^[A-Za-z0-9][A-Za-z0-9_.-]*$/D', $domain) !== 1) {
            throw new InvalidArgumentException('Text domain "' . $domain . '" must be a safe ASCII filename component.');
        }
    }

    private static function assertDirectory(string $directory): void {
        if (trim($directory) === '' || str_contains($directory, "\0")) {
            throw new InvalidArgumentException('The language directory must be a non-empty filesystem path.');
        }
    }
}
