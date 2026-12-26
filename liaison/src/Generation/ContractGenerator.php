<?php

declare(strict_types=1);

namespace Basteau\Liaison\Generation;

use Basteau\Liaison\ProjectLayout;
use LogicException;
use Symfony\Component\Routing\RouteCollection;
use Symfony\Component\Serializer\Mapping\Factory\ClassMetadataFactory;
use Symfony\Component\Serializer\Mapping\Factory\ClassMetadataFactoryInterface;
use Symfony\Component\Serializer\Mapping\Loader\AttributeLoader;
use Symfony\Component\Serializer\NameConverter\MetadataAwareNameConverter;
use Symfony\Component\Serializer\NameConverter\NameConverterInterface;
use Symfony\Component\Validator\Mapping\Factory\MetadataFactoryInterface;
use Symfony\Component\Validator\Validation;
use Symfony\Contracts\Service\ServiceProviderInterface;

/** @internal Validate the complete output before any file is written. */
final class ContractGenerator
{
    public function __construct(
        private readonly ProjectLayout $layout = new ProjectLayout(),
        private readonly string $projectDir = '',
        private readonly ClassMetadataFactoryInterface $metadata = new ClassMetadataFactory(new AttributeLoader()),
        private readonly ?NameConverterInterface $names = null,
        private readonly ?ServiceProviderInterface $providers = null,
        private readonly ?MetadataFactoryInterface $validation = null,
    ) {}

    /**
     * @param list<string> $enabledLocales
     * @return array<string, string>
     */
    public function generate(RouteCollection $routes, string $defaultLocale = 'en', array $enabledLocales = []): array
    {
        $root = $this->projectDir ?: (string) getcwd();
        $dtos = new DtoFields($this->metadata);
        $names = $this->names ?? new MetadataAwareNameConverter($this->metadata);
        $types = new TypeScript($root, $dtos, $names);
        foreach ($this->layout->dtos as $dir) {
            foreach (Source::dtos($root, $dir) as $class) {
                $types->dto($class);
            }
        }
        $files = $this->runtime($defaultLocale);
        $pages = new PageContracts();
        $contracts = [];
        if ($this->providers !== null) {
            $providers = array_values($this->providers->getProvidedServices());
            $contracts = $pages->generate($root, $this->layout->analysis, $types, $providers);
            if ($this->layout->errorPage !== null) {
                // ErrorPageSubscriber renders this page, not a controller that PHPStan can inspect.
                $contracts['pages/'
                    . $this->layout->errorPage
                    . '.d.ts'] ??= "export type Props = { status: number }\n";
            }
        }
        self::add($files, $contracts);
        $sources = new PageSources($this->layout);
        self::add($files, $sources->modules($root, $contracts));
        $framework = $sources->framework($root);
        if ($framework !== null && isset($contracts['shared.d.ts'])) {
            $module = (string) file_get_contents(__DIR__ . "/../../../frontend/inertia/$framework.ts");
            self::add($files, ['inertia.ts' => $module]);
        }
        $validation = $this->validation ?? Validation::createValidatorBuilder()
            ->enableAttributeMapping()
            ->getValidator();
        $fields = new FormFields($dtos, $names, new FieldRules($validation), $types->locations, $framework === 'react');
        $emitter = new EndpointEmitter($pages->components, $enabledLocales, $fields);
        $discovery = new Discovery();
        self::add($files, $emitter->emit($discovery->discover($routes), $types));
        array_push($types->problems, ...$discovery->unenrolled($routes, $pages->components));
        if ($types->problems) {
            throw new LogicException(
                "Cannot generate Liaison contracts:\n- " . implode("\n- ", array_unique($types->problems)),
            );
        }
        self::add($files, $types->modules());
        foreach ($files as $path => $source) {
            $files[$path] = str_ends_with($path, '.d.ts')
                ? DeclarationMap::embed($source, $root, "$root/{$this->layout->generated}/$path")
                : DeclarationMap::strip($source);
        }
        ksort($files);
        return $files;
    }

    /**
     * @param array<string, string> $files
     * @param iterable<string, string> $modules
     */
    private static function add(array &$files, iterable $modules): void
    {
        $taken = array_change_key_case($files);
        foreach ($modules as $path => $source) {
            // Paths that only differ in case are one file on macOS and Windows.
            $key = strtolower($path);
            if (isset($taken[$key])) {
                throw new LogicException("Two classes or methods generate the same file, $path. Rename one of them.");
            }
            $taken[$key] = $files[$path] = $source;
        }
    }

    /** @return array<string, string> */
    private function runtime(string $defaultLocale): array
    {
        $locale = json_encode($defaultLocale, JSON_THROW_ON_ERROR);
        $files = [
            'server.ts' => "export { serve } from './runtime/server'\n",
            'liaison.ts' => strtr(
                <<<'TS'
                    import { pages } from './pages'
                    import { createLiaison } from './runtime/index'
                    IMPORT
                    export const { resolve, start } = createLiaison({ pages, defaultLocale: LOCALETRANS })
                    export type {
                      Endpoint, FieldAttributes, ParamsOf, QueryOf, RequestOf, ResponseOf, Target,
                    } from './runtime/index'

                    TS,
                [
                    'IMPORT' => $this->layout->translations ? "import { createTrans } from './translator'\n" : '',
                    'LOCALE' => $locale,
                    'TRANS' => $this->layout->translations ? ', createTrans' : '',
                ],
            ),
        ];
        if ($this->layout->translations) {
            $files['translator.ts'] = (string) file_get_contents(__DIR__ . '/../../templates/translator.ts.tpl');
            $files['translations.ts'] = "export { trans } from './translator'\n";
        }
        foreach (glob(__DIR__ . '/../../../frontend/runtime/*.ts') ?: [] as $file) {
            if (basename($file) !== 'vite.ts') {
                $files['runtime/' . basename($file)] = (string) file_get_contents($file);
            }
        }
        return $files;
    }
}
