<?php

declare(strict_types=1);

namespace Lsr\Translations\Console;

use InvalidArgumentException;
use Lsr\Translations\CatalogCompiler;
use Lsr\Translations\SupportedLanguages;
use RuntimeException;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(
    name: 'translations:compile',
    description: 'Compile the PO files of the configured text domains into MO (native) and PHP (php driver) catalogs.',
)]
final class CompileTranslationsCommand extends Command
{
    /** @param array<string, string> $bindings Text domain => language directory. */
    public function __construct(
        private readonly CatalogCompiler $compiler,
        private readonly SupportedLanguages $languages,
        private readonly array $bindings,
    ) {
        parent::__construct();
    }

    protected function configure(): void {
        $this->addOption('domain', 'd', InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY, 'Compile only these text domains.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int {
        /** @var list<string> $only */
        $only = $input->getOption('domain');
        $unknown = array_diff($only, array_keys($this->bindings));
        if ($unknown !== []) {
            $output->writeln('<error>Unknown text domain: ' . OutputFormatter::escape(implode(', ', $unknown)) . '</error>');
            return Command::FAILURE;
        }
        $failed = false;
        foreach ($this->bindings as $domain => $directory) {
            if ($only !== [] && ! in_array($domain, $only, true)) {
                continue;
            }
            foreach ($this->languages->codes() as $locale) {
                $name = OutputFormatter::escape($locale . '/' . $domain);
                try {
                    $source = $this->compiler->compile($directory, $locale, $domain);
                } catch (InvalidArgumentException | RuntimeException $exception) {
                    $output->writeln('<error>' . $name . ': ' . OutputFormatter::escape($exception->getMessage()) . '</error>');
                    $failed = true;
                    continue;
                }
                $output->writeln(match ($source) {
                    'po' => 'Compiled ' . $name . ' from PO into MO and PHP.',
                    'mo' => 'Compiled ' . $name . ' from MO into PHP.',
                    null => '<comment>Skipped ' . $name . ': no PO or MO file.</comment>',
                });
            }
        }
        return $failed ? Command::FAILURE : Command::SUCCESS;
    }
}
