<?php

declare(strict_types=1);

namespace Tests\Parity;

use Lsr\Translations\GettextEnvironment;
use Lsr\Translations\GettextTranslator;
use Lsr\Translations\Localization;
use Lsr\Translations\MessageTranslator;
use Lsr\Translations\Php\PhpCatalogEnvironment;
use Lsr\Translations\Php\PhpTranslator;
use Lsr\Translations\SupportedLanguages;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tests\Support\GettextFixture;
use Throwable;

/** One fixture set, written as MO and as a PHP catalog, must translate identically through both drivers. */
final class DriverParityTest extends TestCase
{
    private GettextFixture $fixture;
    private string $domain;
    private string $otherDomain;

    protected function setUp(): void {
        $this->fixture = new GettextFixture();
        // Unique domains avoid native gettext's per-process catalog cache between tests.
        $suffix = bin2hex(random_bytes(4));
        $this->domain = 'parity_' . $suffix;
        $this->otherDomain = 'parity_other_' . $suffix;

        $this->fixture->write('cs_CZ', $this->domain, [
            [null, 'Hello %{name}', 'Ahoj %{name}'],
            [null, 'Open', 'Otevřít'],
            ['menu', 'Open', 'Otevřít menu'],
            [null, '%d player', ['%d hráč', '%d hráči', '%d hráčů'], '%d players'],
            ['team', '%{count} member', ['%{count} člen', '%{count} členové', '%{count} členů'], '%{count} members'],
            [null, 'Score %s of %s', 'Skóre %s z %s'],
        ]);
        $this->fixture->write('de_DE', $this->domain, [
            [null, 'Hello %{name}', 'Hallo %{name}'],
            ['menu', 'Open', 'Menü öffnen'],
            [null, '%d player', ['%d Spieler', '%d Spieler'], '%d players'],
        ]);
        $this->fixture->write('cs_CZ', $this->otherDomain, [[null, 'Hello %{name}', 'Nazdar %{name}']]);
    }

    protected function tearDown(): void {
        $this->fixture->restore();
    }

    /** @return iterable<string, array{string}> */
    public static function drivers(): iterable {
        yield 'native' => ['native'];
        yield 'php' => ['php'];
    }

    #[DataProvider('drivers')]
    public function test_singular_context_and_formatting(string $driver): void {
        [, $translator] = $this->runtime($driver);

        self::assertSame('Ahoj Ada', $translator->translate('Hello %{name}', format: ['name' => 'Ada']));
        self::assertSame('Otevřít', $translator->translate('Open'));
        self::assertSame('Otevřít menu', $translator->translate('Open', context: 'menu'));
        self::assertSame('Skóre 3 z 5', $translator->translate('Score %s of %s', format: [3, 5]));
        self::assertSame('Nazdar Ada', $translator->translate('Hello %{name}', domain: $this->otherDomain, format: ['name' => 'Ada']));
        self::assertSame('', $translator->translate(''));
    }

    #[DataProvider('drivers')]
    public function test_untranslated_messages_strip_the_context_and_keep_the_msgid(string $driver): void {
        [, $translator] = $this->runtime($driver);

        self::assertSame('Close', $translator->translate('Close', context: 'menu'));
        self::assertSame('Bye Ada', $translator->translate('Bye %{name}', format: ['name' => 'Ada']));
        self::assertSame('Hello Ada', $translator->translate('Hello %{name}', domain: 'unbound_' . $this->domain, format: ['name' => 'Ada']));
    }

    #[DataProvider('drivers')]
    public function test_plural_and_contextual_plural(string $driver): void {
        [, $translator] = $this->runtime($driver);

        foreach ([1 => '1 hráč', 3 => '3 hráči', 5 => '5 hráčů', 0 => '0 hráčů', 22 => '22 hráčů'] as $count => $expected) {
            self::assertSame($expected, $translator->translate('%d player', '%d players', $count, format: [$count]));
        }
        foreach ([1 => '1 člen', 4 => '4 členové', 11 => '11 členů'] as $count => $expected) {
            self::assertSame($expected, $translator->translate('%{count} member', '%{count} members', $count, context: 'team', format: ['count' => $count]));
        }
        // Untranslated plurals follow the germanic n == 1 rule, as native gettext does.
        self::assertSame('1 light', $translator->translate('%d light', '%d lights', 1, format: [1]));
        self::assertSame('5 lights', $translator->translate('%d light', '%d lights', 5, format: [5]));
        self::assertSame('2 members', $translator->translate('%{count} member', '%{count} members', 2, context: 'crew', format: ['count' => 2]));
        // A singular lookup of a plural entry returns its first form.
        self::assertSame('%d hráč', $translator->translate('%d player'));
    }

    #[DataProvider('drivers')]
    public function test_switching_locales_back_and_forth_follows_the_active_locale(string $driver): void {
        [$localization, $translator] = $this->runtime($driver);

        foreach (['de' => 'Hallo Ada', 'cs_CZ' => 'Ahoj Ada', 'de_DE' => 'Hallo Ada', 'cs' => 'Ahoj Ada'] as $locale => $expected) {
            $localization->setLocale($locale);
            self::assertSame($expected, $translator->translate('Hello %{name}', format: ['name' => 'Ada']), $locale);
            self::assertSame($locale === 'de' || $locale === 'de_DE' ? '2 Spieler' : '2 hráči', $translator->translate('%d player', '%d players', 2, format: [2]));
        }
    }

    #[DataProvider('drivers')]
    public function test_with_locale_restores_the_previous_locale(string $driver): void {
        [$localization, $translator] = $this->runtime($driver);

        self::assertSame('Menü öffnen', $localization->withLocale('de', static fn (): string => $translator->translate('Open', context: 'menu')));
        self::assertSame('cs_CZ', $localization->locale()->code);
        self::assertSame('Otevřít menu', $translator->translate('Open', context: 'menu'));

        $failure = null;
        try {
            $localization->withLocale('de', static function () use ($localization): string {
                $localization->setLocale('cs');
                $localization->setLocale('de');
                throw new RuntimeException('callback failed');
            });
        } catch (Throwable $exception) {
            $failure = $exception->getMessage();
        }
        self::assertSame('callback failed', $failure);
        self::assertSame('cs_CZ', $localization->locale()->code);
        self::assertSame('Ahoj Ada', $translator->translate('Hello %{name}', format: ['name' => 'Ada']));
    }

    /** @return array{Localization, MessageTranslator} */
    private function runtime(string $driver): array {
        $languages = new SupportedLanguages(['cs_CZ', 'de_DE']);
        $domains = [$this->otherDomain => $this->fixture->directory];
        if ($driver === 'native') {
            if ( ! extension_loaded('gettext') || ! GettextFixture::supportsLocales('cs_CZ', 'de_DE')) {
                self::markTestSkipped('The native driver needs ext-gettext and the cs_CZ and de_DE locales.');
            }
            $localization = new Localization($languages, new GettextEnvironment($this->domain, $this->fixture->directory, $domains), 'cs_CZ');
            return [$localization, new GettextTranslator($this->domain)];
        }
        $environment = new PhpCatalogEnvironment($this->domain, $this->fixture->directory, $domains);
        return [new Localization($languages, $environment, 'cs_CZ'), new PhpTranslator($environment, $this->domain)];
    }
}
