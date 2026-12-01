<?php

declare(strict_types=1);

namespace Tests\Laravel;

use Lsr\Translations\GettextTranslator;
use Lsr\Translations\MessageTranslator;
use Tests\Support\GettextFixture;

final class NativeDriverTest extends TranslationsServiceProviderTestCase
{
    protected static function driver(): string {
        return 'native';
    }

    protected function setUp(): void {
        if ( ! extension_loaded('gettext') || ! GettextFixture::supportsLocales('cs_CZ', 'de_DE', 'en_US')) {
            self::markTestSkipped('The native driver needs ext-gettext and the cs_CZ, de_DE and en_US locales.');
        }
        parent::setUp();
    }

    public function test_native_driver_binds_the_gettext_translator(): void {
        self::assertInstanceOf(GettextTranslator::class, $this->application()->make(MessageTranslator::class));
    }
}
