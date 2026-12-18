<?php

declare(strict_types=1);

namespace Kuleuven\Liaison\Generation;

use LogicException;
use ReflectionMethod;
use Symfony\Component\Filesystem\Path;

/** @internal Emit data-only endpoint modules from discovered route families. */
final class EndpointEmitter
{
    /** @var list<string> */
    public array $diagnostics = [];

    public function __construct(
        private readonly string $projectDir,
    ) {}

    /**
     * @param array<string, RouteFamily> $families
     * @return array<string, string>
     */
    public function emit(array $families, TypeScript $types): array
    {
        $groups = [];
        foreach ($families as $name => $family) {
            $groups[$family->class][$family->controller->name][$name] = $family;
        }
        $files = [];
        $locations = [];
        foreach ($groups as $class => $methods) {
            $base = str_replace('\\', '/', $class);
            $exports = [];
            foreach ($methods as $method => $routes) {
                $location = $this->location($routes[array_key_first($routes)]->controller);
                // Re-export names can be JS keywords, as in Symfony's new() and delete() actions.
                if ($method === 'default' && array_key_exists('__invoke', $methods)) {
                    throw new LogicException(
                        "$class::default ($location) conflicts with the default export of __invoke().",
                    );
                }
                $path = "$base/$method.ts";
                $source = $this->methodSource($path, $routes, $types, $location);
                $this->put($files, $locations, $path, $source, "$class::$method ($location)");
                $export = $method === '__invoke' ? 'default' : $method;
                $exports[] = "export { default as $export } from './" . basename($base) . "/$method'";
            }
            $this->put($files, $locations, "$base.ts", implode("\n", $exports), $class);
        }
        ksort($files);
        return $files;
    }

    /** @param non-empty-array<string, RouteFamily> $routes */
    private function methodSource(string $path, array $routes, TypeScript $types, string $location): string
    {
        $module = new TypeModule($path, 'Endpoint');
        $single = count($routes) === 1;
        $parts = [];
        $entries = [];
        foreach ($routes as $name => $family) {
            $symbol = $single ? 'endpoint' : 'endpoint' . count($entries);
            $transport = Transport::forFamily($family);
            $doc = "{$family->class}::{$family->controller->name} ($name), $location";
            if ($transport->diagnostic !== null) {
                $this->diagnostics[] = $doc . ': ' . $transport->diagnostic;
            }
            $wire = EndpointTypes::render($family, $transport, $types, $module);
            $parts[] = EndpointDefinition::render($family, $transport, $symbol, $doc, $wire);
            $entries[] = json_encode($name, JSON_THROW_ON_ERROR) . ": $symbol";
        }
        $parts[] = $single ? 'export default endpoint' : 'export default { ' . implode(', ', $entries) . ' } as const';

        return "import type { Endpoint } from '#liaison-runtime'\n" . $module->imports() . implode("\n", $parts);
    }

    /** @param array<string, string> $files @param array<string, string> $locations */
    private function put(array &$files, array &$locations, string $path, string $source, string $location): void
    {
        $key = strtolower($path);
        if (isset($locations[$key])) {
            throw new LogicException("Conflicting module $path: {$locations[$key]} and $location.");
        }
        $locations[$key] = $location;
        $files[$path] = $source . "\n";
    }

    private function location(ReflectionMethod $method): string
    {
        $file = $method->getFileName();
        return $file ? Path::makeRelative($file, $this->projectDir) . ':' . $method->getStartLine() : 'unknown';
    }
}
