<?php

declare(strict_types=1);

namespace Kuleuven\Liaison\Generation;

use Kuleuven\Liaison\ProjectLayout;
use LogicException;
use Symfony\Component\Filesystem\Path;
use Symfony\Component\Routing\RouteCollection;

/** @internal Validate the complete output before any file is written. */
final class ContractGenerator
{
    /** @var list<string> */
    public array $diagnostics = [];

    public function __construct(
        private readonly ProjectLayout $layout = new ProjectLayout(),
        private readonly string $projectDir = '',
    ) {}

    /** @return array<string, string> */
    public function generate(RouteCollection $routes, ?string $frontendDtos = null, string $defaultLocale = 'en'): array
    {
        $source = new Source();
        $types = new TypeScript($source);
        $directories = $frontendDtos !== null
            ? [$frontendDtos]
            : array_map(fn(string $dir): string => ($this->projectDir ?: '.') . '/' . $dir, $this->layout->dtos);
        $this->diagnostics = [];
        foreach ($directories as $directory) {
            if (!is_dir($directory)) {
                continue;
            }
            foreach ($source->dtos($directory) as $class) {
                if (!$this->layout->isPublic($class)) {
                    $this->diagnostics[] = "$class has no public import. Configure liaison.namespaces and rerun liaison:install.";
                }
                $types->named($class);
            }
        }
        $emitter = new EndpointEmitter($this->layout, $this->projectDir ?: (string) getcwd());
        $modules = $emitter->emit(new Discovery()->discover($routes), $types);
        array_push($this->diagnostics, ...$emitter->diagnostics);
        $files = [
            'context.ts' => strtr((string) file_get_contents(__DIR__ . '/../../templates/context.ts'), [
                '"__LIAISON_DEFAULT_LOCALE__"' => json_encode($defaultLocale, JSON_THROW_ON_ERROR),
                '/*__LIAISON_PAGE_GROUPS__*/' => $this->pageGlobs(),
            ]),
            'liaison.ts' => <<<'TS'
                import { useContext } from './context'
                export { defineLiaison } from './context'
                export { useRouter, useForm, useQuery, useMutation, usePoll } from '@kuleuven/liaison-vue'
                export function useTranslator() { return { trans: useContext().trans } }

                TS,
        ];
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
