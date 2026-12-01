<?php

declare(strict_types=1);

namespace Tests\Unit;

use Gettext\Translation;
use Gettext\Translations;
use Illuminate\Translation\ArrayLoader;
use Lsr\Translations\Laravel\LaravelCatalogExtractor;
use PHPUnit\Framework\TestCase;

final class LaravelCatalogExtractorTest extends TestCase
{
    public function test_merge_keeps_marks_and_seeds_translations(): void {
        $files = new ArrayLoader();
        $files->addMessages('en', 'validation', [
            'kept' => 'Kept :attribute',
            'changed' => 'Changed text',
            'revived' => 'Revived',
            'seeded' => 'Seeded',
            'between' => ['numeric' => 'Between :min and :max'],
            'count' => 3,
        ]);
        $files->addMessages('cs', 'validation', ['seeded' => 'Zaseto', 'between' => ['numeric' => 'Mezi :min a :max']]);
        $extractor = new LaravelCatalogExtractor($files, 'laravel', ['validation'], 'en');

        $existing = Translations::create('laravel', 'cs');
        $existing->add(Translation::create('validation.kept', 'Kept :attribute')->translate('Ponecháno :attribute'));
        $existing->add(Translation::create('validation.changed', 'Old text')->translate('Starý text'));
        $existing->add(Translation::create('validation.revived', 'Revived')->translate('Oživeno')->disable());
        $existing->add(Translation::create('validation.removed', 'Removed')->translate('Odebráno'));
        $template = $extractor->template();

        [$merged, $seeded] = $extractor->merge($template, 'cs_CZ', $existing, $extractor->leaves('cs'));

        self::assertCount(5, $template);
        self::assertSame(2, $seeded);
        self::assertSame('Ponecháno :attribute', $merged->find('validation.kept', 'Kept :attribute')?->getTranslation());
        $changed = $merged->find('validation.changed', 'Changed text');
        self::assertSame('Starý text', $changed?->getTranslation());
        self::assertTrue($changed->getFlags()->has('fuzzy'));
        self::assertSame('Old text', $changed->getPreviousOriginal());
        self::assertTrue($merged->find('validation.revived', 'Revived')?->getFlags()->has('fuzzy'));
        self::assertTrue($merged->find('validation.removed', 'Removed')?->isDisabled());
        $seededEntry = $merged->find('validation.seeded', 'Seeded');
        self::assertNotNull($seededEntry);
        self::assertSame('Zaseto', $seededEntry->getTranslation());
        self::assertFalse($seededEntry->getFlags()->has('fuzzy'));
        self::assertSame('Mezi :min a :max', $merged->find('validation.between.numeric', 'Between :min and :max')?->getTranslation());
        self::assertSame([3, '(n == 1) ? 0 : ((n >= 2 && n <= 4) ? 1 : 2)'], $merged->getHeaders()->getPluralForm());
    }
}
