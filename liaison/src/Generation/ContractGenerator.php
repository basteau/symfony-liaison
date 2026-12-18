<?php

declare(strict_types=1);

namespace Kuleuven\Liaison\Generation;

use Kuleuven\Liaison\ProjectLayout;
use LogicException;
use Symfony\Component\Filesystem\Path;
use Symfony\Component\Routing\RouteCollection;
use Symfony\Component\Serializer\Mapping\Factory\ClassMetadataFactory;
use Symfony\Component\Serializer\Mapping\Loader\AttributeLoader;
use Symfony\Component\Serializer\NameConverter\MetadataAwareNameConverter;
use Symfony\Component\Serializer\NameConverter\NameConverterInterface;

/** @internal Validate the complete output before any file is written. */
final class ContractGenerator
{
    /** @var list<string> */
    public array $diagnostics = [];

    public function __construct(
        private readonly ProjectLayout $layout = new ProjectLayout(),
        private readonly string $projectDir = '',
        private readonly ?NameConverterInterface $names = null,
    ) {}

    /** @return array<string, string> */
    public function generate(RouteCollection $routes, ?string $frontendDtos = null, string $defaultLocale = 'en'): array
    {
        $source = new Source();
        $names = $this->names ?? new MetadataAwareNameConverter(new ClassMetadataFactory(new AttributeLoader()));
        $types = new TypeScript($source, $names);
        $directories = $frontendDtos !== null
            ? [$frontendDtos]
            : array_map(fn(string $dir): string => ($this->projectDir ?: '.') . '/' . $dir, $this->layout->dtos);
        $this->diagnostics = [];
        foreach ($directories as $directory) {
            if (!is_dir($directory)) {
                continue;
            }
            foreach ($source->dtos($directory) as $class) {
                $types->named($class);
            }
        }
        $emitter = new EndpointEmitter($this->projectDir ?: (string) getcwd());
        $modules = $emitter->emit((new Discovery())->discover($routes), $types);
        array_push($this->diagnostics, ...$emitter->diagnostics);
        $files = [
            'translator.ts' => $this->layout->translations
                ? (string) file_get_contents(__DIR__ . '/../../templates/translator.ts.tpl')
                : "export const createTrans = (_locale: string) => undefined\n",
            'context.ts' => strtr((string) file_get_contents(__DIR__ . '/../../templates/context.ts.tpl'), [
                '"__LIAISON_DEFAULT_LOCALE__"' => json_encode($defaultLocale, JSON_THROW_ON_ERROR),
                '/*__LIAISON_PAGE_GROUPS__*/' => $this->pageGlobs(),
            ]),
            'liaison.ts' => <<<'TS'
                export { defineLiaison } from './context'
                export { useRouter, useForm, useQuery, useMutation, usePoll } from '#liaison-runtime'

                TS,
        ];
        if ($this->layout->translations) {
            $files['liaison.ts'] .= "import { useContext } from './context'\nexport function useTranslator() { return { trans: useContext().trans } }\n";
        }
        $owners = [];
        foreach ([$files, $modules, $types->modules()] as $group) {
            foreach ($group as $path => $content) {
                $key = strtolower($path);
                if (isset($owners[$key])) {
                    throw new LogicException("Conflicting generated modules: {$owners[$key]} and $path.");
                }
                $owners[$key] = $path;
                $files[$path] = $content;
            }
        }
        ksort($files);
        return $files;
    }

    private function pageGlobs(): string
    {
        $groups = [];
        foreach ($this->layout->pages as $prefix => $directory) {
            $base = Path::makeRelative('/' . $directory, '/' . $this->layout->generated);
            $base = str_starts_with($base, '../') ? $base : './' . $base;
            $prefix = $prefix === '*' ? '' : $prefix . '/';
            $groups[] = "['$prefix', import.meta.glob<DefineComponent>('./**/*.vue', {base: '$base', import: 'default'})]";
        }
        return implode(",\n", $groups);
    }
}
