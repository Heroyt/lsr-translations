<?php

declare(strict_types=1);

namespace Lsr\Translations\Laravel\Console;

use Gettext\Generator\PoGenerator;
use Gettext\Loader\PoLoader;
use Gettext\Translation;
use Lsr\Translations\AtomicFile;
use Lsr\Translations\Laravel\LaravelCatalogExtractor;
use Lsr\Translations\SupportedLanguages;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(
    name: 'translations:laravel:extract',
    description: 'Write the POT of Laravel\'s framework groups and merge it into the PO files of the given locales.',
)]
final class ExtractLaravelTranslationsCommand extends Command
{
    public function __construct(
        private readonly LaravelCatalogExtractor $extractor,
        private readonly SupportedLanguages $languages,
        private readonly string $directory,
        private readonly string $domain,
    ) {
        parent::__construct();
    }

    protected function configure(): void {
        $this->addArgument(
            'locales',
            InputArgument::IS_ARRAY,
            'Laravel locales (cs) whose PO files are merged and seeded from their Laravel language files. A locale that is not supported yet must be given as language_COUNTRY (de_DE).',
        );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int {
        /** @var list<string> $locales */
        $locales = $input->getArgument('locales');
        $targets = [];
        foreach ($locales as $locale) {
            $code = $this->languages->supports($locale)
                ? $this->languages->resolve($locale)->code
                : (preg_match('/^[a-z]{2,3}_[A-Z]{2}$/D', $locale) === 1 ? $locale : null);
            if ($code === null) {
                $output->writeln('<error>' . OutputFormatter::escape($locale) . ' is not a supported language; give it as language_COUNTRY.</error>');
                return Command::FAILURE;
            }
            $targets[$locale] = $code;
        }

        $directory = rtrim($this->directory, '/\\');
        $poGenerator = new PoGenerator();
        $template = $this->extractor->template();
        AtomicFile::write($directory . '/' . $this->domain . '.pot', $poGenerator->generateString($template) . "\n");
        $output->writeln(sprintf('Extracted %d Laravel messages into %s.pot.', count($template), OutputFormatter::escape($this->domain)));

        foreach ($targets as $locale => $code) {
            $path = $directory . '/' . $code . '/LC_MESSAGES/' . $this->domain . '.po';
            // laravel-lang names most locales by language only (`cs`), a few by region (`pt_BR`).
            $seedLocale = $locale;
            $seed = $this->extractor->leaves($locale);
            $language = explode('_', $locale)[0];
            if ($seed === [] && $language !== $locale) {
                $seedLocale = $language;
                $seed = $this->extractor->leaves($language);
            }
            [$catalog, $seeded] = $this->extractor->merge(
                $template,
                $code,
                is_file($path) ? new PoLoader()->loadFile($path) : null,
                $seed,
            );
            AtomicFile::write($path, $poGenerator->generateString($catalog) . "\n");
            $missing = 0;
            foreach ($catalog as $translation) {
                if ($translation instanceof Translation && ! $translation->isDisabled() && ! $translation->isTranslated()) {
                    $missing++;
                }
            }
            $output->writeln(sprintf(
                '%s: %d seeded from Laravel\'s "%s" files, %d untranslated.',
                OutputFormatter::escape($code . '/' . $this->domain . '.po'),
                $seeded,
                OutputFormatter::escape($seedLocale),
                $missing,
            ));
        }
        return Command::SUCCESS;
    }
}
