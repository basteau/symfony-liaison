<?php

declare(strict_types=1);

namespace Basteau\Liaison\Tests\Generation;

use Basteau\Liaison\Generation\ContractGenerator;
use Basteau\Liaison\Generation\TranslationExporter;
use Basteau\Liaison\ProjectLayout;
use InvalidArgumentException;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Routing\RouteCollection;
use Symfony\Component\Translation\MessageCatalogue;
use Symfony\UX\Translator\MessageParameters\Extractor\IntlMessageParametersExtractor;
use Symfony\UX\Translator\MessageParameters\Extractor\MessageParametersExtractor;
use Symfony\UX\Translator\MessageParameters\Printer\TypeScriptMessageParametersPrinter;
use Symfony\UX\Translator\TranslationsDumper;

final class TranslationExporterTest extends TestCase
{
    private string $directory;
    private TranslationExporter $exporter;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/liaison-translations-' . bin2hex(random_bytes(5));
        $this->exporter = new TranslationExporter(
            new TranslationsDumper(
                new MessageParametersExtractor(),
                new IntlMessageParametersExtractor(),
                new TypeScriptMessageParametersPrinter(),
                new Filesystem(),
            ),
        );
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->directory);
    }

    public function testOnlyEnabledTranslationsHaveAPublicEntryAndLazyLoader(): void
    {
        $routes = new RouteCollection();
        $disabled = (new ContractGenerator())->generate($routes);
        self::assertArrayNotHasKey('translations.ts', $disabled);
        self::assertArrayNotHasKey('translator.ts', $disabled);
        self::assertStringNotContainsString('createTrans', $disabled['liaison.ts']);

        $layout = new ProjectLayout(translations: ['domains' => ['validators'], 'keys_patterns' => ['ui.*']]);
        $enabled = (new ContractGenerator($layout))->generate($routes);
        self::assertSame("export { trans } from './translator'\n", $enabled['translations.ts']);
        self::assertStringContainsString('./translations/loader.js', $enabled['translator.ts']);
        self::assertStringContainsString(', createTrans }', $enabled['liaison.ts']);
    }

    /** @return iterable<string, array{string, string, string, string, string}> */
    public static function drift(): iterable
    {
        yield 'classic names' => ['messages', 'Hello %name%', 'messages', 'Bonjour %prenom%', 'mismatched placeholder'];
        yield 'ICU number/date' => [
            'messages+intl-icu',
            '{at, number}',
            'messages+intl-icu',
            '{at, date}',
            'mismatched placeholder',
        ];
        yield 'ICU nested required names' => [
            'messages+intl-icu',
            '{g, select, other {{name}}}',
            'messages+intl-icu',
            '{g, select, other {{prenom}}}',
            'mismatched placeholder',
        ];
        yield 'classic/ICU' => ['messages', 'Hello %name%', 'messages+intl-icu', 'Bonjour {name}', 'mixed classic/ICU'];
        yield 'classic/ICU without params' => [
            'messages',
            'Hello',
            'messages+intl-icu',
            'Bonjour',
            'mixed classic/ICU',
        ];
    }

    #[DataProvider('drift')]
    public function testRejectsDriftBeforeTouchingOutputInEitherOrder(
        string $englishDomain,
        string $english,
        string $frenchDomain,
        string $french,
        string $reason,
    ): void {
        $catalogues = [
            new MessageCatalogue('en', [$englishDomain => ['ui.test' => $english]]),
            new MessageCatalogue('fr', [$frenchDomain => ['ui.test' => $french]]),
        ];
        (new Filesystem())->dumpFile($this->directory . '/index.js', 'previous valid output');
        foreach ([$catalogues, array_reverse($catalogues)] as $order) {
            try {
                $this->exporter->dump($order, $this->directory, ['messages'], ['ui.*'], 'en');
                self::fail('Expected schema validation to fail.');
            } catch (LogicException $error) {
                foreach (['messages/ui.test', 'en', 'fr', $reason] as $part) {
                    self::assertStringContainsString($part, $error->getMessage());
                }
            }
            self::assertStringEqualsFile($this->directory . '/index.js', 'previous valid output');
        }
    }

    public function testExportsWithRealUxAndHonorsBothAllowlists(): void
    {
        $en = new MessageCatalogue('en', [
            'messages' => ['ui.hello' => 'Hello %name%', 'ui.private' => '%secret%', 'private.other' => 'secret'],
            'messages+intl-icu' => [
                'ui.count' => '{count, plural, one {{count} item} other {{count} items}}',
                'ui.select' => '{g, select, male {He} other {They}}',
            ],
            'validators' => ['ui.hello' => '%count% errors'],
            'private' => ['ui.internal' => 'Private text'],
        ]);
        $fr = new MessageCatalogue('fr', [
            'messages' => ['ui.hello' => 'Bonjour %name%', 'ui.private' => '%different%'],
            'messages+intl-icu' => ['ui.select' => '{g, select, female {Elle} other {Autre}}'],
        ]);
        $fr->addFallbackCatalogue($en);
        $this->exporter->dump([$fr], $this->directory, ['messages', 'validators'], ['ui.*', '!ui.private'], 'en');
        $types = (string) file_get_contents($this->directory . '/index.d.ts');
        self::assertStringContainsString("'count': number", $types);
        self::assertStringContainsString("'validators'", $types);
        self::assertStringNotContainsString('ui.private', $types);
        self::assertStringNotContainsString('ui.internal', $types);
        self::assertStringNotContainsString('private.other', $types);
        self::assertFileExists($this->directory . '/locales/en.js');
        self::assertFileExists($this->directory . '/locales/fr.js');
        self::assertStringContainsString(
            'import("./locales/fr.js")',
            (string) file_get_contents($this->directory . '/loader.js'),
        );
    }

    public function testReportsPublicMessagesThatFallBackToAnotherLanguage(): void
    {
        $en = new MessageCatalogue('en', [
            'messages' => ['ui.save' => 'Save', 'ui.color' => 'Color', 'private.key' => 'Secret'],
            'messages+intl-icu' => ['ui.count' => '{count, number}'],
        ]);
        $fr = new MessageCatalogue('fr', ['messages' => ['ui.color' => 'Couleur', 'ui.french' => 'Bonjour']]);
        $fr->addFallbackCatalogue($en);
        // A region only holds what differs from its language.
        $british = new MessageCatalogue('en_GB', ['messages' => ['ui.color' => 'Colour', 'ui.french' => 'Hello']]);
        $british->addFallbackCatalogue($en);

        $missing = $this->exporter->dump([$fr, $british, $en], $this->directory, ['messages'], ['ui.*'], 'en');
        self::assertSame(['fr', 'en'], array_keys($missing));
        self::assertEqualsCanonicalizing(['messages/ui.save', 'messages/ui.count'], $missing['fr']);
        self::assertSame(['messages/ui.french'], $missing['en']);
    }

    public function testFallbackSchemasAreValidated(): void
    {
        $en = new MessageCatalogue('en', ['messages' => ['ui.hello' => '%name%']]);
        $fr = new MessageCatalogue('fr', ['messages' => ['ui.hello' => '%prenom%']]);
        $fr->addFallbackCatalogue($en);
        $this->expectException(LogicException::class);
        $this->expectExceptionMessageMatches('/messages\/ui\.hello/');
        $this->exporter->dump([$fr], $this->directory, ['messages'], ['ui.*'], 'en');
    }

    public function testMalformedIcuHasActionableDiagnostics(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessageMatches('/Invalid translation "messages\/ui\.bad" in locale "en"/');
        $this->exporter->dump(
            [new MessageCatalogue('en', ['messages+intl-icu' => ['ui.bad' => '{broken']])],
            $this->directory,
            ['messages'],
            ['ui.*'],
            'en',
        );
    }

    public function testIgnoresParameterOrderAndSelectBranchDifferences(): void
    {
        $this->exporter->dump(
            [
                new MessageCatalogue('en', [
                    'messages' => ['ui.order' => '%a% %b%'],
                    'messages+intl-icu' => ['ui.select' => '{g, select, male {{n, number}} other {{n, number}}}'],
                ]),
                new MessageCatalogue('fr', [
                    'messages' => ['ui.order' => '%b% %a%'],
                    'messages+intl-icu' => ['ui.select' => '{g, select, female {{n, number}} other {{n, number}}}'],
                ]),
            ],
            $this->directory,
            ['messages'],
            ['ui.*'],
            'en',
        );
        self::assertFileExists($this->directory . '/index.d.ts');
    }

    /** @return iterable<string, array{list<string>, list<string>, string}> */
    public static function invalidConfig(): iterable
    {
        yield 'no domains' => [[], ['ui.*'], 'en'];
        yield 'no keys' => [['messages'], [], 'en'];
        yield 'only exclusions' => [['messages'], ['!private.*'], 'en'];
        yield 'blank patterns' => [['messages'], [' ', '! '], 'en'];
        yield 'internal ICU domain' => [['messages+intl-icu'], ['ui.*'], 'en'];
        yield 'blank domain' => [[''], ['ui.*'], 'en'];
        yield 'missing default' => [['messages'], ['ui.*'], 'de'];
    }

    /**
     * @param list<string> $domains
     * @param list<string> $patterns
     */
    #[DataProvider('invalidConfig')]
    public function testRejectsUnsafeExportConfiguration(array $domains, array $patterns, string $defaultLocale): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->exporter->dump([new MessageCatalogue('en')], $this->directory, $domains, $patterns, $defaultLocale);
    }
}
