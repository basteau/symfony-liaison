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
    ) {}

    /**
     * @param list<string> $enabledLocales
     * @return array<string, string>
     */
    public function generate(RouteCollection $routes, string $defaultLocale = 'en', array $enabledLocales = []): array
    {
        $root = $this->projectDir ?: (string) getcwd();
        $types = new TypeScript(
            $root,
            new DtoFields($this->metadata),
            $this->names ?? new MetadataAwareNameConverter($this->metadata),
        );
        foreach ($this->layout->dtos as $dir) {
            foreach (Source::dtos($root, $dir) as $class) {
                $types->dto($class);
            }
        }
        $files = $this->runtime($defaultLocale);
        $pages = new PageContracts();
        if ($this->providers !== null) {
            $providers = array_values($this->providers->getProvidedServices());
            $contracts = $pages->generate($root, $this->layout->analysis, $types, $providers);
            (new PageSources($this->layout))->check($root, $contracts);
            self::add($files, $contracts);
        }
        $emitter = new EndpointEmitter($root, $pages->components, $enabledLocales);
        self::add($files, $emitter->emit((new Discovery())->discover($routes), $types));
        if ($types->problems) {
            throw new LogicException(
                "Cannot generate Liaison contracts:\n- " . implode("\n- ", array_unique($types->problems)),
            );
        }
        self::add($files, $types->modules());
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
        $files = [
            'context.ts' => strtr((string) file_get_contents(__DIR__ . '/../../templates/context.ts.tpl'), [
                '"__LIAISON_DEFAULT_LOCALE__"' => json_encode($defaultLocale, JSON_THROW_ON_ERROR),
                '/*__LIAISON_PAGE_GROUPS__*/' => (new PageSources($this->layout))->globs(),
                '/*__LIAISON_TRANSLATOR__*/' => $this->layout->translations
                    ? 'import { createTrans } from "./translator";'
                    : '',
                '/*__LIAISON_TRANS__*/' => $this->layout->translations ? 'await createTrans(locale)' : 'undefined',
            ]),
            'tanstack.ts' => "export * from './runtime/tanstack'\n",
            'colada.ts' => "export * from './runtime/colada'\n",
            'server.ts' => "export { serve } from './runtime/server'\n",
            'liaison.ts' => <<<'TS'
                export { defineLiaison } from './context'
                export {
                  mount, useRouter, createRouter, request, RequestError, isValidationError,
                  useSubmission, useForm, usePoll,
                } from '#liaison-runtime'
                export type {
                  LiaisonOptions, RoutingContext, Endpoint, Target, ParamsOf, QueryOf,
                  RequestOf, ResponseOf, Validation, Failure, SubmissionResult, VisitOptions,
                } from '#liaison-runtime'

                TS,
        ];
        if ($this->layout->translations) {
            $files['translator.ts'] = (string) file_get_contents(__DIR__ . '/../../templates/translator.ts.tpl');
            $files['translations.ts'] = "export { useTranslator } from './translator'\n";
        }
        foreach (glob(__DIR__ . '/../../../frontend/runtime/*.ts') ?: [] as $file) {
            if (basename($file) !== 'vite.ts') {
                $files['runtime/' . basename($file)] = (string) file_get_contents($file);
            }
        }
        return $files;
    }
}
