<?php

declare(strict_types=1);

namespace Tests\Unit;

use Gettext\Generator\PoGenerator;
use Gettext\Loader\MoLoader;
use Gettext\Translation;
use Gettext\Translations;
use Lsr\Translations\CatalogCompiler;
use Lsr\Translations\Php\PhpCatalogLoader;
use Lsr\Translations\Php\PhpCatalogWriter;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tests\Support\GettextFixture;
use UnexpectedValueException;

final class PhpCatalogTest extends TestCase
{
    private GettextFixture $fixture;

    protected function setUp(): void {
        $this->fixture = new GettextFixture();
    }

    protected function tearDown(): void {
        $this->fixture->restore();
    }

    public function test_plural_rules_come_from_cldr_for_the_base_language(): void {
        self::assertSame(3, PhpCatalogWriter::pluralRule('cs_CZ')[0]);
        self::assertSame(3, PhpCatalogWriter::pluralRule('cs_CZ.UTF-8')[0]);
        self::assertSame(2, PhpCatalogWriter::pluralRule('de_DE')[0]);
        self::assertSame(6, PhpCatalogWriter::pluralRule('ar')[0]);
        $this->expectException(RuntimeException::class);
        PhpCatalogWriter::pluralRule('xx_YY');
    }

    public function test_the_plural_rule_never_comes_from_the_catalog_header(): void {
        $translations = Translations::create('messages', 'cs_CZ');
        $translations->getHeaders()->set('Plural-Forms', 'nplurals=3; plural=system("id");');

        $generated = new PhpCatalogWriter()->generate($translations, 'cs_CZ');

        self::assertStringNotContainsString('system', $generated);
        self::assertStringContainsString('static fn (int $n): int => (int) (($n == 1) ? 0 : (($n >= 2 && $n <= 4) ? 1 : 2))', $generated);
    }

    public function test_a_catalog_whose_plural_count_differs_from_cldr_is_refused(): void {
        $translations = Translations::create('messages', 'cs_CZ');
        $translations->getHeaders()->setPluralForm(2, 'n != 1');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('cs_CZ: the catalog declares 2 plural forms, CLDR (gettext/languages) has 3.');
        new PhpCatalogWriter()->generate($translations, 'cs_CZ');
    }

    public function test_compiler_writes_mo_and_php_from_po_without_fuzzy_untranslated_or_obsolete_entries(): void {
        $translations = Translations::create('extra', 'cs_CZ');
        $translations->add(Translation::create(null, 'Yes')->translate('Ano'));
        $fuzzy = Translation::create(null, 'No')->translate('Ne');
        $fuzzy->getFlags()->add('fuzzy');
        $translations->add($fuzzy);
        $translations->add(Translation::create(null, 'Maybe'));
        $obsolete = Translation::create(null, 'Gone')->translate('Pryč');
        $obsolete->disable();
        $translations->add($obsolete);
        $translations->add(Translation::create('quote', "It's \"%{x}\"\n")->translate("Je to \"%{x}\"\n';"));
        $directory = $this->fixture->directory . '/cs_CZ/LC_MESSAGES';
        mkdir($directory, 0777, true);
        file_put_contents($directory . '/extra.po', new PoGenerator()->generateString($translations));

        self::assertSame('po', new CatalogCompiler()->compile($this->fixture->directory, 'cs_CZ', 'extra'));

        $catalog = new PhpCatalogLoader()->load($this->fixture->directory, 'cs_CZ', 'extra');
        self::assertNotNull($catalog);
        self::assertSame(['Yes' => 'Ano', "quote\x04It's \"%{x}\"\n" => "Je to \"%{x}\"\n';"], $catalog->messages);
        self::assertSame([0, 1, 1, 2, 2], array_map($catalog->pluralIndex(...), [1, 2, 4, 5, 0]));
        $mo = new MoLoader()->loadFile($directory . '/extra.mo');
        self::assertSame('Ano', $mo->find(null, 'Yes')?->getTranslation());
        self::assertNull($mo->find(null, 'No'));
        self::assertStringNotContainsString('eval', (string) file_get_contents($directory . '/extra.php'));

        // Without a PO the MO is the source.
        unlink($directory . '/extra.po');
        unlink($directory . '/extra.php');
        self::assertSame('mo', new CatalogCompiler()->compile($this->fixture->directory, 'cs_CZ', 'extra'));
        self::assertFileExists($directory . '/extra.php');
        self::assertNull(new CatalogCompiler()->compile($this->fixture->directory, 'de_DE', 'extra'));
    }

    public function test_loader_memoizes_missing_catalogs_and_rejects_foreign_files(): void {
        $loader = new PhpCatalogLoader();
        self::assertNull($loader->load($this->fixture->directory, 'cs_CZ', 'missing'));

        $directory = $this->fixture->directory . '/cs_CZ/LC_MESSAGES';
        mkdir($directory, 0777, true);
        file_put_contents($directory . '/foreign.php', "<?php return ['messages' => []];\n");
        $this->expectException(UnexpectedValueException::class);
        $loader->load($this->fixture->directory, 'cs_CZ', 'foreign');
    }
}
