<?php

declare(strict_types=1);

namespace Lsr\Translations\Laravel;

use Illuminate\Config\Repository;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\Translation\Loader;
use Illuminate\Foundation\Events\LocaleUpdated;
use Illuminate\Support\ServiceProvider;
use Illuminate\View\Compilers\BladeCompiler;
use InvalidArgumentException;
use Lsr\Translations\CatalogCompiler;
use Lsr\Translations\Console\CompileTranslationsCommand;
use Lsr\Translations\DomainBindings;
use Lsr\Translations\GettextEnvironment;
use Lsr\Translations\GettextTranslator;
use Lsr\Translations\Laravel\Console\ExtractLaravelTranslationsCommand;
use Lsr\Translations\LocaleEnvironment;
use Lsr\Translations\Localization;
use Lsr\Translations\MessageTranslator;
use Lsr\Translations\Php\PhpCatalogEnvironment;
use Lsr\Translations\Php\PhpCatalogLoader;
use Lsr\Translations\Php\PhpTranslator;
use Lsr\Translations\SupportedLanguages;
use Lsr\Translations\TranslationDriver;

/**
 * Laravel adapter: Laravel owns the locale (`App::setLocale()`), this provider mirrors it into the configured
 * driver (`lsr-translations.driver`: `native` gettext or `php` catalogs).
 *
 * The localization, the locale environment and the translator are scoped bindings, so Octane and queue workers
 * start every request or job with fresh state; under the `php` driver the active locale lives only there.
 * Unsupported Laravel locales select the configured default language.
 */
final class TranslationsServiceProvider extends ServiceProvider
{
    private const string OCTANE_REQUEST_RECEIVED = 'Laravel\Octane\Events\RequestReceived';
    private const string DRIVER_KEY = 'lsr-translations.driver';

    public function register(): void {
        $this->mergeConfigFrom(self::configFile(), 'lsr-translations');

        $this->app->singleton(
            SupportedLanguages::class,
            static fn (Application $app): SupportedLanguages => new SupportedLanguages(
                self::config($app)->array('lsr-translations.supported_languages'),
            ),
        );
        $this->app->singleton(GettextEnvironment::class, static function (Application $app): GettextEnvironment {
            $bindings = self::bindings(self::config($app));
            return new GettextEnvironment($bindings->defaultDomain, $bindings->directory, $bindings->domains);
        });
        $this->app->singleton(PhpCatalogLoader::class);
        $this->app->scoped(PhpCatalogEnvironment::class, static function (Application $app): PhpCatalogEnvironment {
            $bindings = self::bindings(self::config($app));
            return new PhpCatalogEnvironment(
                $bindings->defaultDomain,
                $bindings->directory,
                $bindings->domains,
                $app->make(PhpCatalogLoader::class),
            );
        });
        $this->app->scoped(
            LocaleEnvironment::class,
            static fn (Application $app): LocaleEnvironment => match (self::driver($app)) {
                TranslationDriver::Native => $app->make(GettextEnvironment::class),
                TranslationDriver::Php => $app->make(PhpCatalogEnvironment::class),
            },
        );
        $this->app->scoped(Localization::class, static function (Application $app): Localization {
            $localization = new Localization(
                $app->make(SupportedLanguages::class),
                $app->make(LocaleEnvironment::class),
                self::config($app)->string('lsr-translations.default_language'),
            );
            self::select($localization, $app->getLocale());
            return $localization;
        });
        $this->app->singleton(GettextTranslator::class, static function (Application $app): GettextTranslator {
            // Resolving the localization applies the application locale before the first translation.
            $app->make(Localization::class);
            return new GettextTranslator(self::config($app)->string('lsr-translations.default_domain'));
        });
        $this->app->scoped(PhpTranslator::class, static function (Application $app): PhpTranslator {
            $app->make(Localization::class);
            return new PhpTranslator(
                $app->make(PhpCatalogEnvironment::class),
                self::config($app)->string('lsr-translations.default_domain'),
            );
        });
        $this->app->scoped(
            MessageTranslator::class,
            static fn (Application $app): MessageTranslator => match (self::driver($app)) {
                TranslationDriver::Native => $app->make(GettextTranslator::class),
                TranslationDriver::Php => $app->make(PhpTranslator::class),
            },
        );

        $this->app->bind(
            CompileTranslationsCommand::class,
            static fn (Application $app): CompileTranslationsCommand => new CompileTranslationsCommand(
                new CatalogCompiler(),
                $app->make(SupportedLanguages::class),
                self::bindings(self::config($app))->all(),
            ),
        );
        $this->app->bind(
            ExtractLaravelTranslationsCommand::class,
            static function (Application $app): ExtractLaravelTranslationsCommand {
                $config = self::config($app);
                $files = $app->make('translation.loader');
                assert($files instanceof Loader);
                $domain = $config->string('lsr-translations.laravel.domain', 'laravel');
                return new ExtractLaravelTranslationsCommand(
                    new LaravelCatalogExtractor(
                        $files instanceof GettextTranslationLoader ? $files->files : $files,
                        $domain,
                        self::groups($config),
                        $config->string('lsr-translations.laravel.source_locale', 'en'),
                    ),
                    $app->make(SupportedLanguages::class),
                    $config->string('lsr-translations.directory'),
                    $domain,
                );
            },
        );

        // Laravel's framework groups through the gettext domain (opt-in).
        $this->app->extend('translation.loader', static function (mixed $files, Application $app): mixed {
            $config = self::config($app);
            if ( ! $config->boolean('lsr-translations.laravel.enabled', false) || ! $files instanceof Loader) {
                return $files;
            }
            return new GettextTranslationLoader(
                $files,
                static fn (): Localization => $app->make(Localization::class),
                static fn (): MessageTranslator => $app->make(MessageTranslator::class),
                $config->string('lsr-translations.laravel.domain', 'laravel'),
                self::groups($config),
                $config->string('lsr-translations.laravel.source_locale', 'en'),
            );
        });
    }

    public function boot(Dispatcher $events): void {
        self::driver($this->app)->assertAvailable(self::DRIVER_KEY);

        $this->publishes(
            [self::configFile() => $this->app->configPath('lsr-translations.php')],
            'lsr-translations-config',
        );
        if ($this->app->runningInConsole()) {
            $this->commands([CompileTranslationsCommand::class, ExtractLaravelTranslationsCommand::class]);
        }

        $events->listen(LocaleUpdated::class, function (LocaleUpdated $event): void {
            $this->synchronize($event->locale);
        });
        // Octane reuses the worker process and resets Laravel's locale without LocaleUpdated.
        $events->listen(self::OCTANE_REQUEST_RECEIVED, function (object $event): void {
            $sandbox = property_exists($event, 'sandbox') ? $event->sandbox : null;
            $this->synchronize(($sandbox instanceof Application ? $sandbox : $this->app)->getLocale());
        });

        $this->callAfterResolving('blade.compiler', static function (BladeCompiler $blade): void {
            $blade->directive(
                'gettext',
                static fn (string $expression): string => '<?php echo e(app(\\' . MessageTranslator::class
                    . '::class)->translate(' . $expression . ')); ?>',
            );
        });
    }

    private function synchronize(string $locale): void {
        // An unresolved localization applies the current Laravel locale when it is first resolved.
        if ($this->app->resolved(Localization::class)) {
            self::select($this->app->make(Localization::class), $locale);
        }
    }

    private static function select(Localization $localization, string $locale): void {
        $localization->setLocale(
            $localization->supports($locale) ? $locale : $localization->defaultLanguage()->id,
        );
    }

    private static function driver(Application $app): TranslationDriver {
        return TranslationDriver::fromConfig(self::config($app)->get(self::DRIVER_KEY), self::DRIVER_KEY);
    }

    /** The configured domains plus, when the Laravel bridge is enabled, its domain. */
    private static function bindings(Repository $config): DomainBindings {
        $directory = $config->string('lsr-translations.directory');
        $domains = [];
        foreach ($config->array('lsr-translations.domains') as $domain => $domainDirectory) {
            if ($domainDirectory !== null && ! is_string($domainDirectory)) {
                throw new InvalidArgumentException('lsr-translations.domains values must be directories or null.');
            }
            $domains[(string) $domain] = $domainDirectory ?? $directory;
        }
        $bindings = new DomainBindings($config->string('lsr-translations.default_domain'), $directory, $domains);
        $laravelDomain = $config->string('lsr-translations.laravel.domain', 'laravel');
        return $config->boolean('lsr-translations.laravel.enabled', false) && ! isset($bindings->all()[$laravelDomain])
            ? $bindings->withDomain($laravelDomain)
            : $bindings;
    }

    /** @return list<string> */
    private static function groups(Repository $config): array {
        $groups = [];
        foreach ($config->array('lsr-translations.laravel.groups', ['validation', 'auth', 'passwords', 'pagination']) as $group) {
            if ( ! is_string($group) || $group === '') {
                throw new InvalidArgumentException('lsr-translations.laravel.groups must be a list of group names.');
            }
            $groups[] = $group;
        }
        return $groups;
    }

    private static function config(Application $app): Repository {
        return $app->make(Repository::class);
    }

    private static function configFile(): string {
        return dirname(__DIR__, 2) . '/config/lsr-translations.php';
    }
}
