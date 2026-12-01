<?php

declare(strict_types=1);

namespace Tests\Laravel;

use Illuminate\Config\Repository;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Contracts\Translation\Loader;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Validator;
use Lsr\Translations\Laravel\TranslationsServiceProvider;
use Lsr\Translations\Localization;
use Lsr\Translations\MessageTranslator;
use Orchestra\Testbench\TestCase;
use Tests\Support\GettextFixture;

/** The Laravel integration, run once per driver by the concrete subclasses. */
abstract class TranslationsServiceProviderTestCase extends TestCase
{
    protected GettextFixture $fixture;
    protected string $domain;
    protected string $laravelDomain;

    abstract protected static function driver(): string;

    protected function setUp(): void {
        $this->fixture = new GettextFixture();
        $suffix = bin2hex(random_bytes(4));
        $this->domain = 'laravel_app_' . $suffix;
        $this->laravelDomain = 'laravel_' . $suffix;
        $this->fixture->write('cs_CZ', $this->domain, [[null, 'Hello %{name}', 'Ahoj %{name}']]);
        $this->fixture->write('de_DE', $this->domain, [[null, 'Hello %{name}', 'Hallo %{name}']]);
        mkdir($this->fixture->directory . '/lang/cs', 0777, true);
        file_put_contents($this->fixture->directory . '/lang/cs/validation.php', <<<'PHP'
<?php return [
    'accepted' => 'Soubor: accepted :attribute',
    'between' => ['string' => 'Soubor: between string'],
];
PHP);
        parent::setUp();
    }

    protected function tearDown(): void {
        parent::tearDown();
        if (isset($this->fixture)) {
            $this->fixture->restore();
        }
    }

    protected function getPackageProviders($app): array {
        return [TranslationsServiceProvider::class];
    }

    protected function defineEnvironment($app): void {
        $app->useLangPath($this->fixture->directory . '/lang');
        $config = $app->make(Repository::class);
        $config->set('app.locale', 'cs');
        $config->set('lsr-translations.driver', static::driver());
        $config->set('lsr-translations.directory', $this->fixture->directory);
        $config->set('lsr-translations.default_domain', $this->domain);
        $config->set('lsr-translations.default_language', 'en_US');
        $config->set('lsr-translations.supported_languages', ['cs_CZ', 'de_DE', 'en_US']);
        $config->set('lsr-translations.laravel.enabled', true);
        $config->set('lsr-translations.laravel.domain', $this->laravelDomain);
    }

    public function test_first_translation_uses_the_laravel_locale_and_follows_locale_changes(): void {
        $app = $this->application();
        $translator = $app->make(MessageTranslator::class);

        self::assertSame('Ahoj Ada', $translator->translate('Hello %{name}', format: ['name' => 'Ada']));
        $app->setLocale('de');
        self::assertSame('Hallo Ada', $translator->translate('Hello %{name}', format: ['name' => 'Ada']));
        $app->setLocale('cs');
        self::assertSame('Ahoj Ada', $translator->translate('Hello %{name}', format: ['name' => 'Ada']));
        $app->setLocale('de');
        self::assertSame('Hallo Ada', $translator->translate('Hello %{name}', format: ['name' => 'Ada']));
        self::assertSame('de_DE', $app->make(Localization::class)->locale()->code);
    }

    public function test_unsupported_laravel_locale_selects_the_default_language(): void {
        $app = $this->application();
        $translator = $app->make(MessageTranslator::class);
        $app->setLocale('fr');

        self::assertSame('en_US', $app->make(Localization::class)->locale()->code);
        self::assertSame('Hello Ada', $translator->translate('Hello %{name}', format: ['name' => 'Ada']));
    }

    public function test_octane_request_reapplies_the_sandbox_locale(): void {
        $app = $this->application();
        $localization = $app->make(Localization::class);
        $localization->setLocale('de');

        // Octane resets Laravel's locale for the next request without dispatching LocaleUpdated.
        $app->make(Dispatcher::class)->dispatch('Laravel\Octane\Events\RequestReceived', [(object) ['sandbox' => $app]]);

        self::assertSame('cs_CZ', $localization->locale()->code);
    }

    public function test_blade_directive_escapes_translated_output(): void {
        $this->fixture->write('cs_CZ', $this->domain . '_html', [[null, 'Hello %{name}', 'Ahoj <b>%{name}</b>']]);
        $this->application()->make(Repository::class)->set('lsr-translations.default_domain', $this->domain . '_html');

        self::assertSame(
            'Ahoj &lt;b&gt;&lt;i&gt;Ada&lt;/i&gt;&lt;/b&gt;',
            Blade::render("@gettext('Hello %{name}', format: ['name' => \$name])", ['name' => '<i>Ada</i>']),
        );
    }

    public function test_framework_messages_come_from_the_gettext_domain_and_fall_back_to_laravel_files(): void {
        $app = $this->application();
        $en = $this->englishValidation();
        self::assertIsString($en['required']);
        self::assertIsArray($en['between']);
        self::assertIsString($en['between']['numeric']);
        self::assertIsString($en['email']);
        $this->fixture->write('cs_CZ', $this->laravelDomain, [
            ['validation.required', $en['required'], 'Pole :attribute je povinné.'],
            ['validation.between.numeric', $en['between']['numeric'], ':attribute musí být mezi :min a :max.'],
            ['validation.accepted', 'An outdated English text', 'Zastaralý překlad'],
        ]);
        $app->setLocale('cs');

        self::assertSame('Pole jméno je povinné.', __('validation.required', ['attribute' => 'jméno']));
        self::assertSame('x musí být mezi 1 a 5.', __('validation.between.numeric', ['attribute' => 'x', 'min' => 1, 'max' => 5]));
        // A changed source text and keys missing from the domain keep Laravel's files, then the fallback locale.
        self::assertSame('Soubor: accepted x', __('validation.accepted', ['attribute' => 'x']));
        self::assertSame('Soubor: between string', __('validation.between.string'));
        self::assertSame(str_replace(':attribute', 'mail', $en['email']), __('validation.email', ['attribute' => 'mail']));
        self::assertSame('Pole name je povinné.', Validator::make(['name' => ''], ['name' => 'required'])->errors()->first('name'));

        // Loading another locale's group does not change the active locale.
        self::assertSame(str_replace(':attribute', 'x', $en['required']), __('validation.required', ['attribute' => 'x'], 'de'));
        self::assertSame('cs_CZ', $app->make(Localization::class)->locale()->code);
        self::assertSame('Ahoj Ada', $app->make(MessageTranslator::class)->translate('Hello %{name}', format: ['name' => 'Ada']));

        $app->setLocale('en');
        self::assertSame(str_replace(':attribute', 'x', $en['required']), __('validation.required', ['attribute' => 'x']));
    }

    protected function application(): Application {
        self::assertNotNull($this->app);
        return $this->app;
    }

    /** @return array<array-key, mixed> */
    protected function englishValidation(): array {
        $loader = $this->application()->make('translation.loader');
        self::assertInstanceOf(Loader::class, $loader);
        /** @var array<array-key, mixed> */
        return $loader->load('en', 'validation', '*');
    }
}
