<?php

declare(strict_types=1);

namespace Tests\Laravel;

use Gettext\Generator\PoGenerator;
use Gettext\Loader\PoLoader;
use Illuminate\Contracts\Console\Kernel;
use Lsr\Translations\Localization;
use Lsr\Translations\MessageTranslator;
use Lsr\Translations\Php\PhpTranslator;

final class PhpDriverTest extends TranslationsServiceProviderTestCase
{
    protected static function driver(): string {
        return 'php';
    }

    public function test_each_scope_keeps_its_own_locale(): void {
        $app = $this->application();
        $first = $app->make(MessageTranslator::class);
        self::assertInstanceOf(PhpTranslator::class, $first);
        $app->make(Localization::class)->setLocale('de');

        // Octane and queue workers flush scoped instances between requests and jobs.
        $app->forgetScopedInstances();
        $second = $app->make(MessageTranslator::class);

        self::assertNotSame($first, $second);
        self::assertSame('Hallo Ada', $first->translate('Hello %{name}', format: ['name' => 'Ada']));
        self::assertSame('Ahoj Ada', $second->translate('Hello %{name}', format: ['name' => 'Ada']));
    }

    public function test_extract_seeds_the_po_and_compile_serves_it_through_the_bridge(): void {
        $kernel = $this->application()->make(Kernel::class);
        $en = $this->englishValidation();
        self::assertIsString($en['required']);
        self::assertIsString($en['accepted']);
        $directory = $this->fixture->directory;
        $po = $directory . '/cs_CZ/LC_MESSAGES/' . $this->laravelDomain . '.po';

        self::assertSame(1, $kernel->call('translations:laravel:extract', ['locales' => ['xx']]));
        self::assertSame(0, $kernel->call('translations:laravel:extract', ['locales' => ['cs']]));
        self::assertStringContainsString('msgctxt "validation.between.numeric"', (string) file_get_contents($directory . '/' . $this->laravelDomain . '.pot'));
        $catalog = new PoLoader()->loadFile($po);
        self::assertSame('Soubor: accepted :attribute', $catalog->find('validation.accepted', $en['accepted'])?->getTranslation());
        $required = $catalog->find('validation.required', $en['required']);
        self::assertNotNull($required);
        self::assertFalse($required->isTranslated());

        $required->translate('Vyplňte :attribute.');
        file_put_contents($po, new PoGenerator()->generateString($catalog));
        // A second extract keeps the translation.
        self::assertSame(0, $kernel->call('translations:laravel:extract', ['locales' => ['cs']]));
        self::assertSame(0, $kernel->call('translations:compile', ['--domain' => [$this->laravelDomain]]));
        self::assertStringContainsString('Compiled cs_CZ/' . $this->laravelDomain . ' from PO into MO and PHP.', $kernel->output());
        self::assertFileExists($directory . '/cs_CZ/LC_MESSAGES/' . $this->laravelDomain . '.mo');

        self::assertSame('Vyplňte x.', __('validation.required', ['attribute' => 'x']));
        self::assertSame('Soubor: accepted x', __('validation.accepted', ['attribute' => 'x']));
    }
}
