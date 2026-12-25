<?php

declare(strict_types=1);

require __DIR__ . '/../../../vendor/autoload.php';

use Basteau\Liaison\Generation\ContractGenerator;
use Basteau\Liaison\Generation\TranslationExporter;
use Basteau\Liaison\ProjectLayout;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Routing\RouteCollection;
use Symfony\Component\Translation\Loader\YamlFileLoader;
use Symfony\Component\Translation\MessageCatalogue;
use Symfony\UX\Translator\MessageParameters\Extractor\IntlMessageParametersExtractor;
use Symfony\UX\Translator\MessageParameters\Extractor\MessageParametersExtractor;
use Symfony\UX\Translator\MessageParameters\Printer\TypeScriptMessageParametersPrinter;
use Symfony\UX\Translator\TranslationsDumper;

$catalogues = [];
foreach (['en', 'fr'] as $locale) {
    $catalogue = new MessageCatalogue($locale);
    foreach (['messages', 'messages+intl-icu'] as $domain) {
        $catalogue->addCatalogue((new YamlFileLoader())->load(
            __DIR__ . "/../../../fixtures/app/translations/{$domain}.{$locale}.yaml",
            $locale,
            $domain,
        ));
    }
    $catalogue->add([
        'ui.shared' => '%name%',
        'ui.mixed' => '%name%',
        'ui.brace' => '{{ name }}',
    ]);
    $catalogue->add([
        'ui.shared' => '%count% errors',
        'ui.mixed' => 'Invalid',
        'ui.validator' => '%count% errors',
    ], 'validators');
    $catalogue->add([
        'ui.number' => '{amount, number}',
        'ui.date' => '{at, date}',
        'ui.time' => '{at, time}',
        'ui.select' => '{gender, select, female {She} other {They}}',
        'ui.nested' => '{gender, select, female {{name} has {count, number}} other {{name}}}',
        'ui.repeated' => '{count, plural, one {{count} item} other {{count} items}}',
    ], 'messages+intl-icu');
    $catalogues[] = $catalogue;
}
$catalogues[0]->set('ui.only_english', 'English fallback');
$catalogues[1]->addFallbackCatalogue($catalogues[0]);
$exporter = new TranslationExporter(
    new TranslationsDumper(
        new MessageParametersExtractor(),
        new IntlMessageParametersExtractor(),
        new TypeScriptMessageParametersPrinter(),
        new Filesystem(),
    ),
);
foreach ([$argv[1] => ['messages', 'validators'], $argv[1] . '/validators' => ['validators']] as $dir => $domains) {
    $layout = new ProjectLayout(translations: ['domains' => $domains, 'keys_patterns' => ['ui.*']]);
    $files = (new ContractGenerator($layout))->generate(new RouteCollection());
    $exporter->dump($catalogues, $dir . '/translations', $domains, ['ui.*'], 'en');
    foreach (['translator.ts', 'translations.ts'] as $file) {
        file_put_contents($dir . '/' . $file, $files[$file]);
    }
}
