<?php

declare(strict_types=1);

namespace Tests\Unit;

use InvalidArgumentException;
use LogicException;
use Lsr\Translations\TranslationDriver;
use PHPUnit\Framework\TestCase;

final class TranslationDriverTest extends TestCase
{
    public function test_an_unknown_driver_names_the_configuration_key(): void {
        self::assertSame(TranslationDriver::Php, TranslationDriver::fromConfig('php'));
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('lsr-translations.driver must be "native" or "php", string "auto" given.');
        TranslationDriver::fromConfig('auto');
    }

    public function test_native_without_the_extension_is_an_error_naming_the_key(): void {
        TranslationDriver::Php->assertAvailable(gettextLoaded: false);
        TranslationDriver::Native->assertAvailable(gettextLoaded: true);
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('lsr-translations.driver is "native", which requires ext-gettext.');
        TranslationDriver::Native->assertAvailable(gettextLoaded: false);
    }
}
